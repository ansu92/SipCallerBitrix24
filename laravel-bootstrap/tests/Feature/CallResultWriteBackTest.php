<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Models\SipCallerAccount;
use App\Services\Integration\CallResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Al terminar la llamada, el resultado del webhook CallEnded se escribe en el lead enviado.
 */
class CallResultWriteBackTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'secreto-de-la-cuenta';

    private Portal $portal;

    private SipCallerAccount $account;

    private bool $fieldsExist = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sipcaller.webhook_secret' => null, 'queue.default' => 'sync', 'sipcaller.crm_writeback' => true]);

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

        // userfield.list vacío salvo que la prueba diga que los campos ya existen.
        Http::fake(fn (HttpRequest $r) => Http::response([
            'result' => str_contains($r->url(), 'userfield.list') && $this->fieldsExist
                ? [['ID' => '7', 'FIELD_NAME' => $r['filter']['FIELD_NAME']]]
                : (str_contains($r->url(), 'userfield.list') ? [['ID' => '3', 'FIELD_NAME' => 'UF_CRM_OTRO']] : []),
        ]));
    }

    private function dispatchFor(int $entityTypeId = 1, int $entityId = 279): CampaignDispatch
    {
        return CampaignDispatch::query()->create([
            'portal_id' => $this->portal->id,
            'sipcaller_account_id' => $this->account->id,
            'bitrix_entity_type_id' => $entityTypeId,
            'bitrix_entity_id' => $entityId,
            'campaign_id' => 'camp-1',
            'phone_number' => '+34600000000',
            'status' => 'sent',
        ]);
    }

    /** Forma real de "CallEnded" (apiVersion 2); los valores son de ejemplo. */
    private function callEnded(string $id = 'evt_1', array $details = []): array
    {
        return [
            'id' => $id,
            'object' => 'event',
            'apiVersion' => 2,
            'createdAt' => '2026-12-11T14:09:50Z',
            'type' => 'CallEnded',
            'data' => [
                'customer' => ['id' => 'c1', 'name' => 'Cliente'],
                'campaign' => ['id' => 'camp-1', 'name' => 'Prueba B24', 'varNames' => []],
                'callDetails' => array_merge([
                    'callId' => 'call-1',
                    'number' => '+34 600 000 000',
                    'calledNumber' => '34600000000',
                    'attempt' => 1,
                    'startedAt' => '2026-12-11T14:08:00Z',
                    'ringResult' => 'Answered',
                    'sipResponse' => ['code' => 200, 'descrip' => 'OK'],
                    'answeredAt' => '2026-12-11T14:08:10Z',
                    'answerType' => 'Human',
                    'endedAt' => '2026-12-11T14:09:35Z',
                    'endType' => 'HangupByCustomer',
                    'voicemailLeft' => false,
                    'interactionResults' => ['interesado' => 'sí'],
                    'transcription' => [
                        ['speaker' => 'agent', 'text' => 'Hola, le llamo de la empresa.'],
                        ['speaker' => 'customer', 'text' => 'Sí, dígame.'],
                    ],
                ], $details),
            ],
        ];
    }

    private function send(array $payload)
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $t = (string) time();

        return $this->call('POST', '/api/webhooks/sipcaller', [], [], [],
            $this->transformHeadersToServerVars([
                'Sip-Caller-Signature' => 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, self::SECRET),
                'Content-Type' => 'application/json',
            ]), $body);
    }

    public function test_the_call_result_is_written_to_the_lead_that_was_sent(): void
    {
        $dispatch = $this->dispatchFor();

        $this->send($this->callEnded())->assertOk();

        $this->assertSame('Answered', $dispatch->refresh()->status);

        // Se crean los campos que faltan, con etiqueta en el idioma del portal.
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.lead.userfield.add')
            && $r['fields']['FIELD_NAME'] === 'SC_RESULT'
            && $r['fields']['USER_TYPE_ID'] === 'string'
            && $r['fields']['LABEL'] === 'SipCaller: resultado');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.lead.userfield.add')
            && $r['fields']['FIELD_NAME'] === 'SC_CALL_DATE'
            && $r['fields']['USER_TYPE_ID'] === 'datetime');

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.lead.update')
            && (int) $r['id'] === 279
            && $r['fields']['UF_CRM_SC_RESULT'] === 'Answered'
            && $r['fields']['UF_CRM_SC_END_TYPE'] === 'HangupByCustomer'
            && $r['fields']['UF_CRM_SC_ANSWERED'] === 1
            && $r['fields']['UF_CRM_SC_DURATION'] === 85
            && $r['fields']['UF_CRM_SC_ATTEMPT'] === 1
            && $r['fields']['UF_CRM_SC_CAMPAIGN'] === 'Prueba B24'
            && $r['fields']['UF_CRM_SC_CALL_DATE'] === '2026-12-11T14:09:35+00:00'
            && $r['fields']['UF_CRM_SC_INTERACT'] === 'interesado: sí'
            && $r['fields']['UF_CRM_SC_TRANSCRIPT'] === "agent: Hola, le llamo de la empresa.\ncustomer: Sí, dígame.");

        Http::assertSent(function (HttpRequest $r): bool {
            if (! str_contains($r->url(), 'crm.timeline.comment.add')) {
                return false;
            }
            $comment = $r['fields']['COMMENT'];

            return $r['fields']['ENTITY_TYPE'] === 'lead'
                && (int) $r['fields']['ENTITY_ID'] === 279
                && str_contains($comment, 'Resultado: Answered')
                && str_contains($comment, 'Contestada: Sí (Human)')
                && str_contains($comment, 'Duración: 01:25')
                && str_contains($comment, 'Respuesta SIP: 200 OK')
                && str_contains($comment, 'customer: Sí, dígame.');
        });
    }

    public function test_fields_are_checked_once_and_a_repeated_event_is_not_written_twice(): void
    {
        $this->dispatchFor();

        $this->send($this->callEnded('evt_1'))->assertOk();
        $this->send($this->callEnded('evt_1'))->assertOk();
        $this->send($this->callEnded('evt_2'))->assertOk();

        $count = fn (string $method): int => count(Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), $method)));
        $this->assertSame(2, $count('crm.timeline.comment.add'));
        $this->assertSame(2, $count('crm.lead.update'));
        $this->assertSame(9, $count('crm.lead.userfield.list'));
    }

    public function test_existing_fields_are_not_created_again(): void
    {
        $this->fieldsExist = true;
        $this->dispatchFor(2, 15);

        $this->send($this->callEnded())->assertOk();

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'userfield.add'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.deal.update') && (int) $r['id'] === 15);
    }

    public function test_a_smart_process_item_only_gets_the_comment(): void
    {
        $this->dispatchFor(1032, 5);

        $this->send($this->callEnded())->assertOk();

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'userfield') || str_contains($r->url(), '.update'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'crm.timeline.comment.add')
            && $r['fields']['ENTITY_TYPE'] === 'dynamic_1032');
    }

    public function test_it_can_be_turned_off(): void
    {
        config(['sipcaller.crm_writeback' => false]);
        $this->dispatchFor();

        $this->send($this->callEnded())->assertOk();

        Http::assertNothingSent();
    }

    public function test_an_unanswered_call_has_no_duration_and_tolerates_missing_data(): void
    {
        $result = CallResult::fromPayload($this->callEnded(details: [
            'ringResult' => 'NoAnswer',
            'answeredAt' => null,
            'answerType' => null,
            'interactionResults' => [],
            'transcription' => null,
            'sipResponse' => ['code' => 480, 'descrip' => 'Temporarily Unavailable'],
        ]));

        $this->assertNotNull($result);
        $this->assertFalse($result->answered);
        $this->assertNull($result->durationSeconds);
        $this->assertNull($result->transcription);
        $this->assertSame('480 Temporarily Unavailable', $result->sipResponse);
        $this->assertNull(CallResult::fromPayload(['outcome' => 'answered']));
    }
}
