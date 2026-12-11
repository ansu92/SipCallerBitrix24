<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Bitrix24\Bitrix24RobotService;
use App\Services\Portal\EmbeddedPortalContext;
use App\Services\Portal\PortalContextService;
use App\Services\SipCaller\SipCallerClient;
use App\Services\SipCaller\SipCallerSettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class SipCallerSettingsController extends Controller
{
    public function __construct(
        private readonly PortalContextService $portalContextService,
        private readonly SipCallerSettingsService $settingsService,
        private readonly SipCallerClient $sipCallerClient,
        private readonly Bitrix24RobotService $robotService,
    ) {}

    public function edit(Request $request): View
    {
        $portal = $this->portalContextService->resolveFromRequest($request);
        $account = $portal?->activeSipCallerAccount;
        $campaignOptions = [];
        $connectionError = null;

        if ($portal !== null && $account !== null && $request->boolean('load_campaigns')) {
            try {
                // El botón "Cargar campañas" pide siempre la lista actual.
                $campaignOptions = $this->sipCallerClient->campaignOptions($account, fresh: true);
            } catch (Throwable $exception) {
                $connectionError = $exception->getMessage();
            }
        }

        return view('settings.sipcaller', [
            'portal' => $portal,
            'account' => $account,
            'campaignOptions' => $campaignOptions,
            'connectionError' => $connectionError,
            'context' => [
                'member_id' => $portal?->member_id,
                'portal_domain' => $portal?->portal_domain,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $portal = $this->portalContextService->resolveFromRequest($request);

        if ($portal === null) {
            return back()
                ->withInput()
                ->withErrors(['portal' => __('app.portal_not_installed')]);
        }

        $current = $portal->activeSipCallerAccount;

        $data = $request->validate(rules: [
            'account_id' => ['required', 'string'],
            // Vacío = mantener la clave guardada (la vista ya no la reenvía al navegador).
            'api_key_token' => [$current === null ? 'required' : 'nullable', 'string'],
            // Un secreto real no tiene espacios ni saltos de línea: así se evita guardar por error
            // un bloque de texto pegado (pasó en producción y todas las firmas fallaban).
            'webhook_secret' => ['nullable', 'string', 'max:255', 'regex:/^\S+$/'],
        ], messages: [
            'webhook_secret.max' => __('app.webhook_secret_invalid'),
            'webhook_secret.regex' => __('app.webhook_secret_invalid'),
        ]);

        $sameAccount = $current !== null && $current->account_id === $data['account_id'];

        if (($data['api_key_token'] ?? '') === '') {
            if (! $sameAccount) {
                return back()
                    ->withInput($request->except(['api_key_token', 'webhook_secret']))
                    ->withErrors(['api_key_token' => __('app.api_key_required_for_new_account')]);
            }
            $data['api_key_token'] = $current->api_key_token;
        }

        if (($data['webhook_secret'] ?? '') === '') {
            $data['webhook_secret'] = $sameAccount ? (string) ($current->webhook_secret ?? '') : '';
        }

        try {
            $campaignsResponse = $this->settingsService->verifyCredentials($data);
        } catch (Throwable $exception) {
            return back()
                ->withInput($request->except(['api_key_token', 'webhook_secret']))
                ->withErrors(['sipcaller' => __('app.sipcaller_validation_failed', ['message' => $exception->getMessage()])]);
        }

        $account = $this->settingsService->upsert($portal, $data, $campaignsResponse);

        return redirect()->route('settings.sipcaller.edit', $this->contextParams($request, ['load_campaigns' => 1]))
            ->with('status', __('app.sipcaller_settings_saved', ['account' => $account->account_id]));
    }

    /**
     * Parámetros para redirigir dentro de la UI embebida sin perder el contexto verificado.
     */
    private function contextParams(Request $request, array $extra = []): array
    {
        return array_filter(array_merge([
            EmbeddedPortalContext::PARAM => $this->portalContextService->contextToken($request),
            'LANG' => $request->input('LANG'),
        ], $extra), static fn ($v) => $v !== null && $v !== '');
    }

    public function refreshRobot(Request $request): RedirectResponse
    {
        $portal = $this->portalContextService->resolveFromRequest($request);

        if ($portal === null) {
            return back()
                ->withErrors(['portal' => __('app.portal_not_installed')]);
        }

        try {
            $this->robotService->reRegister($portal);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['sipcaller' => __('app.robot_refresh_failed', ['message' => $exception->getMessage()])]);
        }

        return redirect()->route('settings.sipcaller.edit', $this->contextParams($request, ['load_campaigns' => 1]))
            ->with('status', __('app.robot_refresh_ok'));
    }
}
