<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Webhook\SipCallerWebhookController;
use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Models\WebhookReceipt;
use App\Services\Portal\EmbeddedPortalContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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
        // Los webhooks v2 escriben el resultado en Bitrix24 (se prueba en CallResultWriteBackTest).
        Http::fake(['*' => Http::response(['result' => []])]);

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

    // --- Formato real de SipCaller (visto en producción el 2026-12-11) ---------------

    private function v2Body(): string
    {
        // Sin accountId: la cuenta se identifica por el secreto que valida la firma.
        return json_encode([
            'id' => 'evt_1',
            'object' => 'event',
            'apiVersion' => 2,
            'createdAt' => '2026-12-11T13:50:55Z',
            'type' => 'CallEnded',
            'data' => [
                'customer' => ['number' => '+34 600 000 000'],
                'campaign' => ['id' => 'camp-1'],
                'callDetails' => ['outcome' => 'Success'],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function sendV2(string $signature)
    {
        return $this->call('POST', '/api/webhooks/sipcaller', [], [], [],
            $this->transformHeadersToServerVars(['Sip-Caller-Signature' => $signature, 'Content-Type' => 'application/json']),
            $this->v2Body());
    }

    private function sipCallerSignature(string $secret, ?int $time = null): string
    {
        $t = (string) ($time ?? time());

        return 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$this->v2Body(), $secret);
    }

    public function test_sipcaller_v2_webhook_is_accepted_with_the_account_secret_and_linked_to_the_dispatch(): void
    {
        config(['sipcaller.webhook_secret' => 'otro-secreto-del-entorno']);
        $dispatch = CampaignDispatch::query()->create([
            'portal_id' => $this->portal->id,
            'sipcaller_account_id' => $this->account->id,
            'bitrix_entity_type_id' => 1,
            'bitrix_entity_id' => 279,
            'campaign_id' => 'camp-1',
            'phone_number' => '+34600000000',
            'status' => 'sent',
        ]);

        $this->sendV2($this->sipCallerSignature(self::SECRET))->assertOk();

        $receipt = WebhookReceipt::query()->sole();
        $this->assertSame($this->portal->id, (int) $receipt->portal_id);
        $this->assertSame($this->account->id, (int) $receipt->sipcaller_account_id);
        $this->assertSame('processed', $receipt->status);
        $this->assertSame('Success', $dispatch->refresh()->status);
    }

    public function test_sipcaller_v2_webhook_is_rejected_with_a_wrong_or_old_signature(): void
    {
        $this->sendV2($this->sipCallerSignature('otro'))->assertUnauthorized();
        $this->sendV2($this->sipCallerSignature(self::SECRET, time() - 3600))->assertUnauthorized();
        $this->sendV2('t='.time().',v1=')->assertUnauthorized();

        $this->assertSame(0, WebhookReceipt::query()->count());
    }

    public function test_status_page_shows_why_a_dispatch_failed(): void
    {
        Http::fake();
        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload(['campaign_id' => 'camp-1', 'phone_number' => '']))
            ->assertStatus(422);

        $ctx = app(EmbeddedPortalContext::class)->issue($this->portal);

        $this->get('/app/status?bx_ctx='.urlencode($ctx))
            ->assertOk()
            ->assertSee('falta teléfono en el robot', false);
    }

    public function test_the_last_rejected_webhook_is_kept_without_secrets_for_later_analysis(): void
    {
        $this->sendV2($this->sipCallerSignature('secreto-equivocado'))->assertUnauthorized();

        $kept = Cache::get(SipCallerWebhookController::LAST_REJECTED_KEY);

        $this->assertSame($this->v2Body(), $kept['body']);
        $this->assertStringStartsWith('t=', $kept['headers']['sip-caller-signature']);
        $this->assertStringNotContainsString(self::SECRET, json_encode($kept));
    }

    public function test_a_hex_secret_is_also_accepted_when_sipcaller_uses_its_raw_bytes(): void
    {
        $hex = str_repeat('ab12', 10);
        $this->account->forceFill(['webhook_secret' => $hex])->save();
        $t = (string) time();

        $bytes = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$this->v2Body(), (string) hex2bin($hex));
        $this->sendV2($bytes)->assertOk();

        $plain = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$this->v2Body(), $hex);
        $this->sendV2($plain)->assertOk();
    }
}
