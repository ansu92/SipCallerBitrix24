<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Cubre los arreglos de la auditoría: B1 (application_token en la primera instalación),
 * S1 (verificación de origen en install / robot / uninstall) y S2 (endpoints OAuth fijos).
 */
class Bitrix24SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const DOMAIN = 'acme.bitrix24.com';

    private const OAUTH = 'https://oauth.bitrix.info/oauth/token/';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bitrix24.auto_register_robot' => false,
            'bitrix24.auto_register_activity' => false,
            'bitrix24.client_id' => 'local.test',
            'bitrix24.client_secret' => 'super-secret',
        ]);
    }

    private function fakeBitrix(bool $tokenValid = true): void
    {
        Http::fake([
            self::DOMAIN.'/rest/app.info.json' => $tokenValid
                ? Http::response(['result' => ['ID' => 157, 'CODE' => 'local.test']])
                : Http::response(['error' => 'invalid_token', 'error_description' => 'The access token provided is invalid.'], 401),
            'api.sipcaller.com/*' => Http::response(['items' => []]),
            '*' => Http::response(['result' => true]),
        ]);
    }

    private function installPayload(array $auth = []): array
    {
        return ['event' => 'ONAPPINSTALL', 'auth' => array_merge([
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'expires_in' => 3600,
            'domain' => self::DOMAIN,
            'member_id' => 'member-acme',
            'application_token' => 'app-token-acme',
        ], $auth)];
    }

    private function makePortal(array $attributes = []): Portal
    {
        return Portal::query()->forceCreate(array_merge([
            'member_id' => 'member-acme',
            'portal_domain' => self::DOMAIN,
            'language_code' => 'es',
            'access_token' => 'access-1',
            'refresh_token' => 'refresh-1',
            'client_endpoint' => 'https://'.self::DOMAIN.'/rest/',
            'server_endpoint' => self::OAUTH,
            'application_token' => 'app-token-acme',
            'expires_at' => now()->addHour(),
            'installed_at' => now(),
            'app_status' => 'T',
        ], $attributes));
    }

    private function robotPayload(array $auth = []): array
    {
        return [
            'document_id' => ['crm', 'CCrmDocumentLead', 'LEAD_42'],
            'properties' => [
                'campaign_id' => 'camp-1',
                'phone_number' => '+34600000000',
                'campaign_var_values_ordered' => 'x',
                'bitrix_entity_type_id' => 1,
                'bitrix_entity_id' => 42,
            ],
            'auth' => array_merge([
                'access_token' => 'access-2',
                'refresh_token' => 'refresh-2',
                'expires_in' => 3600,
                'domain' => self::DOMAIN,
                'member_id' => 'member-acme',
                'application_token' => 'app-token-acme',
            ], $auth),
        ];
    }

    private function addSipCallerAccount(Portal $portal): void
    {
        $portal->sipCallerAccounts()->create([
            'account_id' => 'acc-1',
            'api_key_token' => 'sip-key',
            'is_active' => true,
        ]);
    }

    // --- B1 -------------------------------------------------------------------------

    public function test_first_install_stores_the_application_token(): void
    {
        $this->fakeBitrix();

        $this->postJson('/api/bitrix24/install', $this->installPayload())->assertOk();

        $this->assertSame('app-token-acme', Portal::query()->sole()->application_token);
    }

    public function test_reinstall_without_application_token_keeps_the_stored_one(): void
    {
        $this->fakeBitrix();
        $this->makePortal();

        $this->postJson('/api/bitrix24/install', $this->installPayload(['application_token' => '']))->assertOk();

        $this->assertSame('app-token-acme', Portal::query()->sole()->application_token);
    }

    public function test_install_from_bitrix_goes_straight_to_the_dashboard_over_https(): void
    {
        config(['trustedproxy.proxies' => '*']);
        $this->fakeBitrix();

        $response = $this->withHeaders(['Accept' => 'text/html', 'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'sipcaller.example.com'])
            ->post('/api/bitrix24/install', $this->installPayload());

        // Sin pantalla intermedia: redireccion directa al panel, en https (dentro del iframe de Bitrix24)
        $response->assertRedirect();
        $this->assertStringStartsWith('https://', (string) $response->headers->get('Location'));
        $this->assertStringNotContainsString('nueva pesta', (string) $response->getContent());
    }

    // --- S1: install --------------------------------------------------------------

    public function test_install_rejects_domains_that_are_not_bitrix24_portals(): void
    {
        $this->fakeBitrix();

        $this->postJson('/api/bitrix24/install', $this->installPayload(['domain' => 'evil.example.com']))
            ->assertForbidden();

        $this->assertSame(0, Portal::query()->count());
    }

    public function test_install_rejects_an_access_token_the_portal_does_not_accept(): void
    {
        $this->fakeBitrix(tokenValid: false);

        $this->postJson('/api/bitrix24/install', $this->installPayload())->assertForbidden();

        $this->assertSame(0, Portal::query()->count());
    }

    public function test_install_with_a_known_member_id_and_another_domain_is_rejected_without_deleting(): void
    {
        Http::fake(['*' => Http::response(['result' => ['ID' => 157]])]);
        $victim = $this->makePortal();
        $victim->sipCallerAccounts()->create(['account_id' => 'acc-1', 'api_key_token' => 'k', 'is_active' => true]);

        $this->postJson('/api/bitrix24/install', $this->installPayload(['domain' => 'attacker.bitrix24.com']))
            ->assertStatus(409);

        $victim->refresh();
        $this->assertSame(self::DOMAIN, $victim->portal_domain);
        $this->assertSame('app-token-acme', $victim->application_token);
        $this->assertSame(1, $victim->sipCallerAccounts()->count());
    }

    // --- S2 ------------------------------------------------------------------------

    public function test_install_ignores_endpoints_sent_in_the_request(): void
    {
        $this->fakeBitrix();

        $this->postJson('/api/bitrix24/install', $this->installPayload([
            'server_endpoint' => 'https://evil.example.com/steal/',
            'client_endpoint' => 'https://evil.example.com/?x='.self::DOMAIN,
        ]))->assertOk();

        $portal = Portal::query()->sole();
        $this->assertSame(self::OAUTH, $portal->server_endpoint);
        $this->assertSame('https://'.self::DOMAIN.'/rest/', $portal->client_endpoint);
    }

    public function test_robot_call_cannot_change_the_oauth_endpoint(): void
    {
        $this->fakeBitrix();
        $portal = $this->makePortal();
        $this->addSipCallerAccount($portal);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload([
            'server_endpoint' => 'https://evil.example.com/steal/',
            'client_endpoint' => 'https://evil.example.com/rest/',
        ]))->assertOk();

        $portal->refresh();
        $this->assertSame(self::OAUTH, $portal->server_endpoint);
        $this->assertSame('https://'.self::DOMAIN.'/rest/', $portal->client_endpoint);
    }

    public function test_token_refresh_never_sends_the_client_secret_to_a_stored_foreign_endpoint(): void
    {
        $this->fakeBitrix();
        // Portal contaminado antes del arreglo.
        $portal = $this->makePortal([
            'server_endpoint' => 'https://evil.example.com/steal/',
            'client_endpoint' => 'https://evil.example.com/rest/',
            'expires_at' => now()->subMinute(),
        ]);

        app(Bitrix24Client::class)->call($portal, 'profile');

        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'evil.example.com'));
        Http::assertSent(fn (HttpRequest $request) => $request->url() === self::OAUTH
            && $request['client_secret'] === 'super-secret');
    }

    // --- S1: robot / uninstall ------------------------------------------------------

    public function test_robot_execution_with_a_wrong_application_token_is_rejected(): void
    {
        $this->fakeBitrix();
        $portal = $this->makePortal();
        $this->addSipCallerAccount($portal);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload(['application_token' => 'forged']))
            ->assertUnauthorized();
        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload(['application_token' => '']))
            ->assertUnauthorized();

        $this->assertSame(0, CampaignDispatch::query()->count());
        $this->assertSame('access-1', $portal->refresh()->access_token);
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'sipcaller'));
    }

    public function test_robot_execution_with_the_right_application_token_dispatches(): void
    {
        $this->fakeBitrix();
        $portal = $this->makePortal();
        $this->addSipCallerAccount($portal);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())
            ->assertOk()
            ->assertJson(['status' => 'sent']);

        $this->assertSame(1, CampaignDispatch::query()->count());
        $this->assertSame('access-2', $portal->refresh()->access_token);
    }

    public function test_portal_without_stored_token_trusts_the_first_one_and_then_enforces_it(): void
    {
        $this->fakeBitrix();
        $portal = $this->makePortal(['application_token' => null]);
        $this->addSipCallerAccount($portal);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertOk();
        $this->assertSame('app-token-acme', $portal->refresh()->application_token);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload(['application_token' => 'forged']))
            ->assertUnauthorized();
    }

    public function test_uninstall_requires_the_application_token(): void
    {
        $portal = $this->makePortal();
        $event = fn (string $token) => ['event' => 'ONAPPUNINSTALL', 'auth' => [
            'domain' => self::DOMAIN,
            'member_id' => 'member-acme',
            'application_token' => $token,
        ]];

        $this->postJson('/api/bitrix24/uninstall', $event('forged'))->assertUnauthorized();
        $this->assertNull($portal->refresh()->uninstalled_at);

        $this->postJson('/api/bitrix24/uninstall', $event('app-token-acme'))->assertOk();
        $this->assertNotNull($portal->refresh()->uninstalled_at);
    }
}
