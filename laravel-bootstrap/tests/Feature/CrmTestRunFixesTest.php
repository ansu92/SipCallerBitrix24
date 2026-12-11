<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Fallos encontrados en las pruebas en el portal real (lead sin teléfono, webhook 401).
 */
class CrmTestRunFixesTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_'.'c2VjcmV0LWRlLXBydWViYS1wYXJhLWVsLXdlYmhvb2s=';

    private Portal $portal;

    private SipCallerAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sipcaller.webhook_secret' => null, 'sipcaller.webhook_crm_fields' => [], 'queue.default' => 'sync']);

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
            'webhook_secret' => self::SECRET,
            'is_active' => true,
        ]);
    }

    private function robotPayload(array $properties): array
    {
        return [
            'document_id' => ['crm', 'CCrmDocumentLead', 'LEAD_281'],
            'properties' => $properties,
            'auth' => ['domain' => 'acme.bitrix24.com', 'member_id' => 'member-acme', 'application_token' => 'app-token'],
        ];
    }

    public function test_a_lead_without_phone_is_recorded_as_failed_with_the_reason(): void
    {
        Http::fake();

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload(['campaign_id' => 'camp-1', 'phone_number' => '']))
            ->assertStatus(422)
            ->assertJson(['status' => 'failed']);

        $dispatch = CampaignDispatch::query()->sole();
        $this->assertSame('failed', $dispatch->status);
        $this->assertSame(281, (int) $dispatch->bitrix_entity_id);
        $this->assertStringContainsString('teléfono', (string) $dispatch->response_payload['error']);
        Http::assertNothingSent();
    }

    public function test_a_robot_call_with_a_wrong_token_still_leaves_no_record(): void
    {
        $payload = $this->robotPayload(['campaign_id' => 'camp-1', 'phone_number' => '']);
        $payload['auth']['application_token'] = 'forged';

        $this->postJson('/api/bitrix24/robot/execute', $payload)->assertUnauthorized();

        $this->assertSame(0, CampaignDispatch::query()->count());
    }

    private function body(): string
    {
        return json_encode(['accountId' => 'acc-1', 'campaignId' => 'camp-1', 'number' => '+34600000000', 'outcome' => 'Success'], JSON_THROW_ON_ERROR);
    }

    private function send(array $headers)
    {
        return $this->call('POST', '/api/webhooks/sipcaller', [], [], [], $this->transformHeadersToServerVars($headers + ['Content-Type' => 'application/json']), $this->body());
    }

    public function test_webhook_accepts_the_secret_as_a_bearer_token(): void
    {
        $this->send(['Authorization' => 'Bearer '.self::SECRET])->assertOk();
    }

    public function test_webhook_accepts_a_base64_hmac_in_a_common_header(): void
    {
        $this->send(['X-Signature' => base64_encode(hash_hmac('sha256', $this->body(), self::SECRET, true))])->assertOk();
    }

    public function test_webhook_accepts_standard_webhooks_signatures(): void
    {
        $id = 'msg_1';
        $ts = (string) time();
        $key = base64_decode(substr(self::SECRET, 6));
        $sig = base64_encode(hash_hmac('sha256', $id.'.'.$ts.'.'.$this->body(), $key, true));

        $this->send(['webhook-id' => $id, 'webhook-timestamp' => $ts, 'webhook-signature' => 'v1,'.$sig])->assertOk();

        // Firma antigua (fuera de la ventana de 5 minutos): rechazada.
        $old = (string) (time() - 3600);
        $oldSig = base64_encode(hash_hmac('sha256', $id.'.'.$old.'.'.$this->body(), $key, true));
        $this->send(['webhook-id' => $id, 'webhook-timestamp' => $old, 'webhook-signature' => 'v1,'.$oldSig])->assertUnauthorized();
    }

    public function test_rejected_webhook_logs_its_shape_without_secrets(): void
    {
        Log::spy();

        $this->send(['X-Signature' => 'not-the-secret-123', 'User-Agent' => 'SipCaller-Webhooks/2'])->assertUnauthorized();

        Log::shouldHaveReceived('warning')->withArgs(function (string $message, array $context): bool {
            $dump = json_encode($context);

            return str_contains($message, 'signature does not match')
                && $context['headers']['x-signature'] === '<18 chars, base64-like, prefix "">'
                && $context['headers']['user-agent'] === 'SipCaller-Webhooks/2'
                && $context['event'] === ['outcome' => 'Success']
                && ! str_contains($dump, 'not-the-secret')
                && ! str_contains($dump, self::SECRET);
        })->once();
    }
}
