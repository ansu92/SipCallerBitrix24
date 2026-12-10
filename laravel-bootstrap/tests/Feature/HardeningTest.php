<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\WebhookReceipt;
use App\Providers\AppServiceProvider;
use App\Services\Portal\EmbeddedPortalContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Auditoría S7 (tokens en logs / payloads), S8 (cifrado), S9 (CSP), S10 (XSS) y S12 (throttle).
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function portal(): Portal
    {
        $portal = Portal::query()->forceCreate([
            'member_id' => 'member-acme',
            'portal_domain' => 'acme.bitrix24.com',
            'language_code' => 'es',
            'access_token' => 'PLAIN-ACCESS',
            'refresh_token' => 'PLAIN-REFRESH',
            'client_endpoint' => 'https://acme.bitrix24.com/rest/',
            'server_endpoint' => 'https://oauth.bitrix.info/oauth/token/',
            'application_token' => 'PLAIN-APP-TOKEN',
            'expires_at' => now()->addHour(),
            'installed_at' => now(),
            'app_status' => 'T',
        ]);
        $portal->sipCallerAccounts()->create([
            'account_id' => 'acc-1',
            'api_key_token' => 'PLAIN-API-KEY',
            'webhook_secret' => 'PLAIN-WEBHOOK',
            'is_active' => true,
        ]);

        return $portal;
    }

    // --- S8 -------------------------------------------------------------------------

    public function test_secrets_are_encrypted_at_rest_and_readable_through_the_models(): void
    {
        $portal = $this->portal();

        $rawPortal = (array) DB::table('portals')->first();
        $rawAccount = (array) DB::table('sipcaller_accounts')->first();

        foreach (['access_token', 'refresh_token', 'application_token'] as $column) {
            $this->assertStringNotContainsString('PLAIN', (string) $rawPortal[$column], $column);
        }
        foreach (['api_key_token', 'webhook_secret'] as $column) {
            $this->assertStringNotContainsString('PLAIN', (string) $rawAccount[$column], $column);
        }

        $this->assertSame('PLAIN-ACCESS', $portal->fresh()->access_token);
        $this->assertSame('PLAIN-API-KEY', $portal->sipCallerAccounts()->sole()->api_key_token);
        $this->assertArrayNotHasKey('access_token', $portal->fresh()->toArray());
    }

    // --- S7 -------------------------------------------------------------------------

    public function test_install_log_and_stored_payload_do_not_contain_tokens(): void
    {
        config(['bitrix24.auto_register_robot' => false]);
        Http::fake(['*' => Http::response(['result' => ['ID' => 1]])]);
        $logged = [];
        Log::listen(function ($event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        $this->postJson('/api/bitrix24/install', ['auth' => [
            'access_token' => 'SECRET-ACCESS',
            'refresh_token' => 'SECRET-REFRESH',
            'application_token' => 'SECRET-APP',
            'domain' => 'acme.bitrix24.com',
            'member_id' => 'member-acme',
        ]])->assertOk();

        $haystack = implode("\n", $logged).json_encode(Portal::query()->sole()->installation_payload);
        $this->assertNotSame('', implode('', $logged));
        foreach (['SECRET-ACCESS', 'SECRET-REFRESH', 'SECRET-APP'] as $secret) {
            $this->assertStringNotContainsString($secret, $haystack);
        }
    }

    public function test_robot_payload_is_stored_without_tokens(): void
    {
        $this->portal();
        Http::fake(['*' => Http::response(['items' => []])]);

        $this->postJson('/api/bitrix24/robot/execute', [
            'document_id' => ['crm', 'CCrmDocumentLead', 'LEAD_1'],
            'properties' => ['campaign_id' => 'c1', 'phone_number' => '600'],
            'auth' => [
                'access_token' => 'SECRET-ACCESS-2',
                'refresh_token' => 'SECRET-REFRESH-2',
                'domain' => 'acme.bitrix24.com',
                'member_id' => 'member-acme',
                'application_token' => 'PLAIN-APP-TOKEN',
            ],
        ])->assertOk();

        $stored = json_encode(CampaignDispatch::query()->sole()->payload);
        $this->assertStringNotContainsString('SECRET-ACCESS-2', $stored);
        $this->assertStringNotContainsString('PLAIN-APP-TOKEN', $stored);
        $this->assertStringContainsString('LEAD_1', $stored);
    }

    public function test_webhook_receipt_does_not_store_the_plain_secret(): void
    {
        $this->portal();

        $this->postJson('/api/webhooks/sipcaller', ['accountId' => 'acc-1'], ['X-SipCaller-Signature' => 'PLAIN-WEBHOOK'])
            ->assertOk();

        $this->assertStringStartsWith('sha256:', WebhookReceipt::query()->sole()->signature);
    }

    // --- S9 -------------------------------------------------------------------------

    public function test_only_bitrix24_can_frame_the_app(): void
    {
        $csp = $this->get('/up')->headers->get('Content-Security-Policy');

        $this->assertStringStartsWith('frame-ancestors ', $csp);
        $this->assertStringNotContainsString(' * ', $csp.' ');
        $this->assertStringContainsString('https://*.bitrix24.com', $csp);
        $this->assertStringContainsString('https://*.bitrix24.es', $csp);
    }

    // --- S10 ------------------------------------------------------------------------

    public function test_robot_placement_escapes_campaign_and_request_data(): void
    {
        $portal = $this->portal();
        Http::fake(['api.sipcaller.com/*' => Http::response(['items' => [[
            'id' => 'c1',
            'name' => "Evil</script><script>alert('name')</script>",
            'state' => 'Active',
            'varNames' => ["Na'me", '<img src=x onerror=alert(1)>'],
        ]]])]);

        $html = $this->get('/bitrix24/placement/robot?'.http_build_query([
            'bx_ctx' => app(EmbeddedPortalContext::class)->issue($portal),
            'PLACEMENT_OPTIONS' => ['current_values' => ['contact_name' => '</script><script>alert(2)</script>']],
        ]))->assertOk()->getContent();

        $this->assertStringNotContainsString("<script>alert('name')", $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        $this->assertStringNotContainsString("data-varnames='[\"Na'me", $html);
        $this->assertStringNotContainsString('JSON.stringify(additionalVars, JSON_', $html);

        // El JavaScript inline sigue siendo válido con esos datos.
        preg_match_all('#<script>(.*?)</script>#s', $html, $m);
        $file = tempnam(sys_get_temp_dir(), 'placement').'.js';
        file_put_contents($file, implode("\n;\n", $m[1]));
        exec('node --check '.escapeshellarg($file).' 2>&1', $out, $code);
        @unlink($file);
        if ($code === 127) {
            $this->markTestIncomplete('node no está disponible para validar el JS.');
        }
        $this->assertSame(0, $code, implode("\n", $out));
    }

    // --- S12 ------------------------------------------------------------------------

    public function test_api_endpoints_are_rate_limited(): void
    {
        config(['bitrix24.rate_limits.lifecycle' => 2]);
        $this->refreshApplicationRateLimits();

        $this->postJson('/api/bitrix24/uninstall', [])->assertStatus(404);
        $this->postJson('/api/bitrix24/uninstall', [])->assertStatus(404);
        $this->postJson('/api/bitrix24/uninstall', [])->assertStatus(429);
    }

    private function refreshApplicationRateLimits(): void
    {
        // Los limitadores leen la config al registrarse: se vuelven a registrar con el valor del test.
        (new AppServiceProvider($this->app))->boot();
    }
}
