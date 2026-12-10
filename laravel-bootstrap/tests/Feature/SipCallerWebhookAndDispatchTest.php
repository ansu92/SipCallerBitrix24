<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Auditoría S5 (webhook), B2 (propiedades del robot) y B3 (envíos fallidos).
 */
class SipCallerWebhookAndDispatchTest extends TestCase
{
    use RefreshDatabase;

    private Portal $portal;

    private SipCallerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sipcaller.webhook_secret' => null, 'sipcaller.webhook_crm_fields' => []]);

        $this->portal = Portal::query()->forceCreate([
            'member_id' => 'member-acme',
            'portal_domain' => 'acme.bitrix24.com',
            'language_code' => 'es',
            'access_token' => 'a',
            'refresh_token' => 'r',
            'client_endpoint' => 'https://acme.bitrix24.com/rest/',
            'server_endpoint' => 'https://oauth.bitrix.info/oauth/token/',
            'application_token' => 'app-token',
            'expires_at' => now()->addHour(),
            'installed_at' => now(),
            'app_status' => 'T',
        ]);
        $this->account = $this->portal->sipCallerAccounts()->create([
            'account_id' => 'acc-1',
            'api_key_token' => 'k',
            'is_active' => true,
        ]);
    }

    private function dispatch(): CampaignDispatch
    {
        return CampaignDispatch::query()->create([
            'portal_id' => $this->portal->id,
            'sipcaller_account_id' => $this->account->id,
            'bitrix_entity_type_id' => 1,
            'bitrix_entity_id' => 42,
            'bitrix_document_id' => '',
            'campaign_id' => 'camp-1',
            'phone_number' => '+34600000000',
            'contact_name' => '',
            'status' => 'sent',
            'payload' => [],
        ]);
    }

    private function webhook(array $extra = []): array
    {
        return array_merge([
            'accountId' => 'acc-1',
            'campaignId' => 'camp-1',
            'number' => '+34600000000',
            'outcome' => 'answered',
        ], $extra);
    }

    // --- S5 -------------------------------------------------------------------------

    public function test_webhook_is_rejected_when_no_secret_is_configured(): void
    {
        $dispatch = $this->dispatch();

        $this->postJson('/api/webhooks/sipcaller', $this->webhook())->assertUnauthorized();

        $this->assertSame('sent', $dispatch->refresh()->status);
    }

    public function test_webhook_signature_is_required_and_checked(): void
    {
        config(['sipcaller.webhook_secret' => 'shh']);
        $this->dispatch();

        $this->postJson('/api/webhooks/sipcaller', $this->webhook())->assertUnauthorized();
        $this->postJson('/api/webhooks/sipcaller', $this->webhook(), ['X-SipCaller-Signature' => 'wrong'])
            ->assertUnauthorized();
        $this->postJson('/api/webhooks/sipcaller', $this->webhook(), ['X-SipCaller-Signature' => 'shh'])
            ->assertOk();
    }

    public function test_webhook_accepts_an_hmac_of_the_body(): void
    {
        $this->account->forceFill(['webhook_secret' => 'per-account'])->save();
        $dispatch = $this->dispatch();
        $body = json_encode($this->webhook());

        $this->call('POST', '/api/webhooks/sipcaller', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SIPCALLER_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, 'per-account'),
        ], $body)->assertOk();

        $this->assertSame('answered', $dispatch->refresh()->status);
    }

    public function test_webhook_only_writes_whitelisted_crm_fields(): void
    {
        config([
            'sipcaller.webhook_secret' => 'shh',
            'sipcaller.webhook_crm_fields' => ['UF_CRM_RESULT'],
        ]);
        $this->dispatch();
        Http::fake(['*' => Http::response(['result' => true])]);

        $this->postJson('/api/webhooks/sipcaller', $this->webhook(['crm_fields' => [
            'UF_CRM_RESULT' => 'answered',
            'ASSIGNED_BY_ID' => 1,
            'OPPORTUNITY' => 999999,
        ]]), ['X-SipCaller-Signature' => 'shh'])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.item.update')
            && $r['fields'] === ['UF_CRM_RESULT' => 'answered']
            && (int) $r['id'] === 42);
    }

    public function test_webhook_does_not_touch_the_crm_when_no_fields_are_allowed(): void
    {
        config(['sipcaller.webhook_secret' => 'shh']);
        $this->dispatch();
        Http::fake();

        $this->postJson('/api/webhooks/sipcaller', $this->webhook(['crm_fields' => ['TITLE' => 'x']]),
            ['X-SipCaller-Signature' => 'shh'])->assertOk();

        Http::assertNothingSent();
    }

    // --- B2 / B3 --------------------------------------------------------------------

    private function robotPayload(): array
    {
        // Lo que envía Bitrix24: solo las propiedades declaradas por el robot.
        return [
            'document_id' => ['crm', 'CCrmDocumentLead', 'LEAD_42'],
            'properties' => [
                'campaign_id' => 'camp-1',
                'phone_number' => '+34600000000',
                'campaign_var_values_ordered' => '',
            ],
            'auth' => [
                'domain' => 'acme.bitrix24.com',
                'member_id' => 'member-acme',
                'application_token' => 'app-token',
            ],
        ];
    }

    public function test_robot_works_without_entity_properties_and_reads_them_from_document_id(): void
    {
        Http::fake(['api.sipcaller.com/*' => Http::response(['items' => []])]);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertOk();

        $dispatch = CampaignDispatch::query()->sole();
        $this->assertSame(1, (int) $dispatch->bitrix_entity_type_id);
        $this->assertSame(42, (int) $dispatch->bitrix_entity_id);
        $this->assertSame('sent', $dispatch->status);
    }

    public function test_a_sipcaller_error_marks_the_dispatch_as_failed(): void
    {
        Http::fake([
            'api.sipcaller.com/*/campaigns?*' => Http::response(['items' => []]),
            'api.sipcaller.com/*' => Http::response(['error' => 'boom'], 500),
        ]);

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())
            ->assertStatus(502)
            ->assertJson(['status' => 'failed']);

        $this->assertSame('failed', CampaignDispatch::query()->sole()->status);
    }
}
