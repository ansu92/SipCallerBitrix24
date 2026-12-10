<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\Portal\EmbeddedPortalContext;
use App\Services\Portal\PortalContextService;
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
    ) {
    }

    public function edit(Request $request): View
    {
        $portal = $this->portalContextService->resolveFromRequest($request);
        $account = $portal?->sipCallerAccounts()->where('is_active', true)->first();
        $campaignOptions = [];
        $connectionError = null;

        if ($portal !== null && $account !== null && $request->boolean('load_campaigns')) {
            try {
                $campaignsResponse = $this->settingsService->verifyCredentials([
                    'account_id' => $account->account_id,
                    'api_key_token' => $account->api_key_token,
                ]);
                $campaignOptions = $this->settingsService->extractCampaignOptions($campaignsResponse);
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

        $current = $portal->sipCallerAccounts()->where('is_active', true)->first();

        $data = $request->validate([
            'account_id' => ['required', 'string'],
            // Vacío = mantener la clave guardada (la vista ya no la reenvía al navegador).
            'api_key_token' => [$current === null ? 'required' : 'nullable', 'string'],
            'webhook_secret' => ['nullable', 'string'],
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
            $robotService = app(\App\Services\Bitrix24\Bitrix24RobotService::class);

            try {
                $robotCode = (string) config('bitrix24.default_robot_code');
                app(\App\Services\Bitrix24\Bitrix24Client::class)->call($portal, 'bizproc.robot.delete', ['CODE' => $robotCode]);
            } catch (\Throwable) {
            }

            try {
                $activityCode = (string) config('bitrix24.default_activity_code');
                if ($activityCode !== '') {
                    app(\App\Services\Bitrix24\Bitrix24Client::class)->call($portal, 'bizproc.activity.delete', ['CODE' => $activityCode]);
                }
            } catch (\Throwable) {
            }

            $robot = $robotService->registerRobot($portal);

            return redirect()->route('settings.sipcaller.edit', $this->contextParams($request, ['load_campaigns' => 1]))->with('status', 'Robot refrescado OK. Nueva lista de campañas SipCaller cargada en Bitrix. Ctrl+Shift+R en automatizaciones.');
        } catch (\Throwable $exception) {
            return back()
                ->withErrors(['sipcaller' => 'Error refrescando robot en Bitrix: ' . $exception->getMessage()
                    . ' → Si es "access denied" o "auth expired", haz REINSTALAR la App Local 157 en DevOps Bitrix antes de volver a intentar.']);
        }
    }
}
