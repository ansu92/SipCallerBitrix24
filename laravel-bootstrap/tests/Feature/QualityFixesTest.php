<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendDispatchToSipCaller;
use App\Models\CampaignDispatch;
use App\Models\Portal;
use App\Services\Bitrix24\Bitrix24Client;
use App\Services\Bitrix24\Bitrix24RobotService;
use App\Services\Portal\EmbeddedPortalContext;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Hallazgos de calidad de la auditoría: B4, H3, H5, D3, D6, U5, M1, M3.
 */
class QualityFixesTest extends TestCase
{
    use RefreshDatabase;

    private Portal $portal;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sipcaller.webhook_secret' => 'shh']);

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
        $this->portal->sipCallerAccounts()->create([
            'account_id' => 'acc-1',
            'api_key_token' => 'k',
            'is_active' => true,
        ]);
    }

    private function fakeApis(): void
    {
        Http::fake([
            'api.sipcaller.com/*/campaigns?*' => Http::response(['items' => [
                ['id' => 'c1', 'name' => 'Cobros', 'state' => 'Active', 'varNames' => ['Balance', 'Name']],
            ]]),
            'api.sipcaller.com/*' => Http::response(['ok' => true]),
            '*' => Http::response(['result' => true]),
        ]);
    }

    private function robotPayload(string $documentType = 'CCrmDocumentLead', string $values = '100, Ana'): array
    {
        return [
            'document_id' => ['crm', $documentType, 'LEAD_42'],
            'properties' => ['campaign_id' => 'c1', 'phone_number' => '+34 600 00 00 00', 'campaign_var_values_ordered' => $values],
            'auth' => ['domain' => 'acme.bitrix24.com', 'member_id' => 'member-acme', 'application_token' => 'app-token'],
        ];
    }

    // --- D3 / D6 / H3 / U5 ----------------------------------------------------------

    public function test_refresh_robot_reregisters_once_with_one_campaign_request_and_localized_texts(): void
    {
        $this->fakeApis();

        $this->post('/settings/sipcaller/refresh-robot', [
            'bx_ctx' => app(EmbeddedPortalContext::class)->issue($this->portal),
        ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('status', __('app.robot_refresh_ok'));

        $urls = Http::recorded()->map(fn (array $pair) => $pair[0]->url())->all();
        $this->assertCount(1, array_filter($urls, fn ($u) => str_contains($u, 'bizproc.robot.delete')));
        $this->assertCount(1, array_filter($urls, fn ($u) => str_contains($u, 'bizproc.robot.add')));
        $this->assertCount(1, array_filter($urls, fn ($u) => str_contains($u, '/campaigns?')));
    }

    public function test_robot_registration_payload(): void
    {
        $this->fakeApis();

        app(Bitrix24RobotService::class)->reRegister($this->portal);

        $campaignRequests = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), '/campaigns?'));
        $this->assertCount(1, $campaignRequests);

        [$add] = Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), 'bizproc.robot.add'))->first();
        $this->assertSame('SipCaller: enviar a campaña', $add['NAME']['la']);
        $this->assertSame('SipCaller: send to campaign', $add['NAME']['en']);
        $this->assertSame('Cobros  [Balance | Name]', $add['PROPERTIES']['campaign_id']['Options']['c1']);
        $this->assertStringContainsString('Balance → Name', $add['PROPERTIES']['campaign_var_values_ordered']['Description']['la']);
    }

    public function test_install_binds_the_uninstall_event(): void
    {
        config(['bitrix24.auto_register_robot' => false]);
        Http::fake(['*' => Http::response(['result' => ['ID' => 1]])]);

        $this->postJson('/api/bitrix24/install', ['auth' => [
            'access_token' => 'x', 'domain' => 'acme.bitrix24.com', 'member_id' => 'member-acme',
        ]])->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'event.bind.json')
            && $r['event'] === 'ONAPPUNINSTALL'
            && $r['handler'] === route('bitrix24.uninstall'));
    }

    // --- D6 -------------------------------------------------------------------------

    public function test_campaign_list_is_cached_between_dispatches(): void
    {
        $this->fakeApis();

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertOk();
        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertOk();

        $this->assertCount(1, Http::recorded(fn (HttpRequest $r) => str_contains($r->url(), '/campaigns?')));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/numbers')
            && $r->data() === [['number' => '+34 600 00 00 00', 'varValues' => ['100', 'Ana']]]
            && str_contains(urldecode($r->url()), 'varNames=["Balance","Name"]'));
    }

    // --- H5 -------------------------------------------------------------------------

    public function test_unknown_document_type_is_not_assumed_to_be_a_lead(): void
    {
        $this->fakeApis();

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload('Bitrix\\Crm\\Integration\\BizProc\\Document\\Dynamic'))
            ->assertOk();

        $this->assertSame(0, (int) CampaignDispatch::query()->sole()->bitrix_entity_type_id);
    }

    // --- B4 -------------------------------------------------------------------------

    public function test_phone_comparison_ignores_format(): void
    {
        $this->assertTrue(PhoneNumber::same(PhoneNumber::digits('+34 600 00 00 00'), PhoneNumber::digits('34600000000')));
        $this->assertTrue(PhoneNumber::same(PhoneNumber::digits('0034 600-000-000'), PhoneNumber::digits('600000000')));
        $this->assertFalse(PhoneNumber::same(PhoneNumber::digits('600000000'), PhoneNumber::digits('600000001')));
        $this->assertFalse(PhoneNumber::same(PhoneNumber::digits('0000'), PhoneNumber::digits('10000')));
    }

    public function test_webhook_finds_the_dispatch_with_a_differently_formatted_number(): void
    {
        $this->fakeApis();
        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertOk();

        $this->postJson('/api/webhooks/sipcaller', [
            'accountId' => 'acc-1', 'campaignId' => 'c1', 'number' => '34600000000', 'outcome' => 'answered',
        ], ['X-SipCaller-Signature' => 'shh'])->assertOk();

        $this->assertSame('answered', CampaignDispatch::query()->sole()->status);
    }

    // --- M1 -------------------------------------------------------------------------

    public function test_with_a_real_queue_the_robot_answers_immediately_and_queues_the_send(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $this->fakeApis();

        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())
            ->assertStatus(202)
            ->assertJson(['status' => 'queued']);

        $this->assertSame('pending', CampaignDispatch::query()->sole()->status);
        Queue::assertPushed(SendDispatchToSipCaller::class);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/numbers'));
    }

    public function test_queued_job_sends_and_marks_as_sent(): void
    {
        config(['queue.default' => 'database']);
        Queue::fake();
        $this->fakeApis();
        $this->postJson('/api/bitrix24/robot/execute', $this->robotPayload())->assertStatus(202);

        app()->call([new SendDispatchToSipCaller(CampaignDispatch::query()->sole()), 'handle']);

        $this->assertSame('sent', CampaignDispatch::query()->sole()->status);
    }

    // --- M3 -------------------------------------------------------------------------

    public function test_expired_token_error_code_triggers_a_refresh_and_retry(): void
    {
        config(['bitrix24.client_id' => 'id', 'bitrix24.client_secret' => 'secret']);
        Http::fake([
            'oauth.bitrix.info/*' => Http::response(['access_token' => 'fresh', 'refresh_token' => 'r2', 'expires_in' => 3600]),
            'acme.bitrix24.com/rest/profile.json' => Http::sequence()
                ->push(['error' => 'expired_token', 'error_description' => 'The access token provided has expired.'], 401)
                ->push(['result' => ['ID' => 1]]),
        ]);

        $result = app(Bitrix24Client::class)->call($this->portal, 'profile');

        $this->assertSame(['ID' => 1], $result['result']);
        $this->assertSame('fresh', $this->portal->fresh()->access_token);
    }
}
