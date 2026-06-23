<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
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
                'member_id' => $request->input('member_id')
                    ?? $request->input('MEMBER_ID')
                    ?? $request->input('auth.member_id'),
                'portal_domain' => $request->input('portal_domain')
                    ?? $request->input('DOMAIN')
                    ?? $request->input('auth.domain'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['nullable', 'string'],
            'portal_domain' => ['nullable', 'string'],
            'account_id' => ['required', 'string'],
            'api_key_token' => ['required', 'string'],
            'default_campaign_id' => ['nullable', 'string'],
            'webhook_secret' => ['nullable', 'string'],
        ]);

        $portal = $this->portalContextService->resolveFromRequest($request);

        if ($portal === null) {
            return back()
                ->withInput()
                ->withErrors(['portal' => __('app.portal_not_installed')]);
        }

        try {
            $campaignsResponse = $this->settingsService->verifyCredentials($data);
        } catch (Throwable $exception) {
            return back()
                ->withInput()
                ->withErrors(['sipcaller' => __('app.sipcaller_validation_failed', ['message' => $exception->getMessage()])]);
        }

        $account = $this->settingsService->upsert($portal, $data, $campaignsResponse);

        return redirect()->route('settings.sipcaller.edit', [
            'portal_domain' => $portal->portal_domain,
            'member_id' => $portal->member_id,
            'load_campaigns' => 1,
        ])->with('status', __('app.sipcaller_settings_saved', ['account' => $account->account_id]));
    }
}
