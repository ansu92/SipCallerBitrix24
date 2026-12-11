<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Portal;
use App\Services\Portal\EmbeddedPortalContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Auditoría S3: la UI embebida exige un portal verificado y no reenvía secretos.
 */
class SettingsPageTest extends TestCase
{
    use RefreshDatabase;

    private function portal(string $domain = 'acme.bitrix24.com', string $member = 'member-acme'): Portal
    {
        $portal = Portal::query()->forceCreate([
            'member_id' => $member,
            'portal_domain' => $domain,
            'language_code' => 'es',
            'access_token' => 'a',
            'refresh_token' => 'r',
            'client_endpoint' => 'https://'.$domain.'/rest/',
            'server_endpoint' => 'https://oauth.bitrix.info/oauth/token/',
            'application_token' => 'app-'.$member,
            'expires_at' => now()->addHour(),
            'installed_at' => now(),
            'app_status' => 'T',
        ]);
        $portal->sipCallerAccounts()->create([
            'account_id' => 'acc-'.$member,
            'api_key_token' => 'SECRET-KEY-'.$member,
            'webhook_secret' => 'WEBHOOK-SECRET-'.$member,
            'is_active' => true,
        ]);

        return $portal;
    }

    private function ctx(Portal $portal): string
    {
        return app(EmbeddedPortalContext::class)->issue($portal);
    }

    public function test_settings_are_not_reachable_without_a_verified_portal(): void
    {
        $portal = $this->portal();

        // Antes devolvía 200 con el primer portal de la base de datos.
        $this->get('/settings/sipcaller')->assertForbidden();
        // member_id / dominio en la query ya no bastan.
        $this->get('/settings/sipcaller?member_id='.$portal->member_id.'&portal_domain='.$portal->portal_domain)
            ->assertForbidden();
        $this->get('/app/status?DOMAIN='.$portal->portal_domain)->assertForbidden();
        $this->get('/settings/sipcaller?bx_ctx=forged')->assertForbidden();
    }

    public function test_settings_with_a_valid_context_never_print_the_secrets(): void
    {
        $portal = $this->portal();

        $this->get('/settings/sipcaller?bx_ctx='.urlencode($this->ctx($portal)))
            ->assertOk()
            ->assertSee('SipCaller')
            ->assertSee('acc-member-acme')
            ->assertDontSee('SECRET-KEY-member-acme')
            ->assertDontSee('WEBHOOK-SECRET-member-acme');
    }

    public function test_expired_context_is_rejected(): void
    {
        $portal = $this->portal();
        $token = $this->ctx($portal);

        $this->travel(9)->hours();

        $this->get('/settings/sipcaller?bx_ctx='.urlencode($token))->assertForbidden();
    }

    public function test_uninstalled_portal_context_is_rejected(): void
    {
        $portal = $this->portal();
        $token = $this->ctx($portal);
        $portal->forceFill(['uninstalled_at' => now()])->save();

        $this->get('/settings/sipcaller?bx_ctx='.urlencode($token))->assertForbidden();
    }

    public function test_entry_from_bitrix_with_a_valid_auth_id_is_accepted(): void
    {
        $this->portal();
        Http::fake(['acme.bitrix24.com/rest/app.info.json' => Http::response(['result' => ['ID' => 1]])]);

        $this->get('/?AUTH_ID=good&DOMAIN=acme.bitrix24.com&member_id=member-acme')
            ->assertOk()
            ->assertSee('bx_ctx=', false);
    }

    public function test_entry_from_bitrix_with_an_invalid_auth_id_is_rejected(): void
    {
        $this->portal();
        Http::fake(['acme.bitrix24.com/rest/app.info.json' => Http::response(['error' => 'invalid_token'], 401)]);

        $this->get('/?AUTH_ID=bad&DOMAIN=acme.bitrix24.com')->assertForbidden();
    }

    public function test_update_uses_the_context_portal_and_ignores_member_id_in_the_body(): void
    {
        $acme = $this->portal();
        $other = $this->portal('other.bitrix24.com', 'member-other');
        Http::fake(['api.sipcaller.com/*' => Http::response(['items' => []])]);

        $this->post('/settings/sipcaller', [
            'bx_ctx' => $this->ctx($acme),
            'member_id' => $other->member_id,
            'portal_domain' => $other->portal_domain,
            'account_id' => 'acc-member-acme',
            'api_key_token' => '',
            'webhook_secret' => '',
        ])->assertRedirect();

        $this->assertSame('SECRET-KEY-member-acme', $acme->sipCallerAccounts()->sole()->api_key_token);
        $this->assertSame('WEBHOOK-SECRET-member-acme', $acme->sipCallerAccounts()->sole()->webhook_secret);
        $this->assertSame('SECRET-KEY-member-other', $other->sipCallerAccounts()->sole()->api_key_token);
    }

    public function test_changing_the_account_requires_a_new_api_key(): void
    {
        $acme = $this->portal();
        Http::fake(['api.sipcaller.com/*' => Http::response(['items' => []])]);

        $this->post('/settings/sipcaller', [
            'bx_ctx' => $this->ctx($acme),
            'account_id' => 'another-account',
            'api_key_token' => '',
        ])->assertSessionHasErrors('api_key_token');

        Http::assertNothingSent();
    }

    public function test_refresh_robot_form_is_not_nested_in_the_save_form(): void
    {
        $html = $this->get('/settings/sipcaller?bx_ctx='.urlencode($this->ctx($this->portal())))->getContent();

        $saveStart = strpos($html, route('settings.sipcaller.update').'"');
        $saveEnd = strpos($html, '</form>', $saveStart);
        $refresh = strpos($html, route('settings.sipcaller.refresh_robot'));

        $this->assertNotFalse($refresh);
        $this->assertGreaterThan($saveEnd, $refresh);
    }

    public function test_refresh_robot_submits_without_a_browser_dialog(): void
    {
        // Bitrix24 bloquea confirm() en su iframe: devolvía "cancelar" y el formulario nunca se enviaba.
        $html = $this->get('/settings/sipcaller?bx_ctx='.urlencode($this->ctx($this->portal())))->getContent();

        $start = strpos($html, route('settings.sipcaller.refresh_robot'));
        $form = substr($html, (int) strrpos(substr($html, 0, (int) $start), '<form'), 600);

        $this->assertStringNotContainsString('confirm(', $form);
    }

    public function test_a_pasted_block_of_text_is_not_accepted_as_webhook_secret(): void
    {
        $portal = $this->portal();
        $portal->sipCallerAccounts()->create(['account_id' => 'acc-1', 'api_key_token' => 'k', 'webhook_secret' => 'old', 'is_active' => true]);

        foreach (['{"secret_source":"env", "headers": {...}}', str_repeat('a', 256)] as $bad) {
            $this->post('/settings/sipcaller', [
                'bx_ctx' => $this->ctx($portal),
                'account_id' => 'acc-1',
                'webhook_secret' => $bad,
            ])->assertSessionHasErrors('webhook_secret');
        }

        $this->assertSame('old', $portal->activeSipCallerAccount()->first()->webhook_secret);
    }
}
