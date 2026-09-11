@extends('layouts.bitrix24-embedded')
@php
    if (! isset($portal)) {
        $portal = null;
    }
    if (! isset($account)) {
        $account = null;
    }
    if (! isset($campaignOptions)) {
        $campaignOptions = [];
    }
    if (! isset($connectionError)) {
        $connectionError = null;
    }
    if (! isset($context)) {
        $context = [
            'member_id' => request()->input('member_id') ?? request()->input('MEMBER_ID') ?? request()->input('auth.member_id') ?? null,
            'portal_domain' => request()->input('portal_domain') ?? request()->input('DOMAIN') ?? request()->input('auth.domain') ?? null,
        ];
    }
@endphp

@section('content')
    <div class="content-header">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900" style="margin:0;">{{ __('app.sipcaller_settings_title') }}</h1>
            <p class="muted" style="margin-top:0.35rem;">{{ __('app.sipcaller_settings_description') }}</p>
        </div>
        <div>
            <a class="btn btn-ghost" href="{{ bxRoute('app.status', [], $baseParams) }}">
                📊 {{ __('app.menu_status') }}
            </a>
        </div>
    </div>

    @if ($connectionError)
        <div class="flash flash-warn">{{ $connectionError }}</div>
    @endif

    <div class="grid-cards">
        <div class="card col-8">
            <h2 style="margin:0 0 1rem; font-size:1.05rem;">{{ __('app.connection_form_title') }}</h2>

            <form method="POST" action="{{ route('settings.sipcaller.update') }}" class="stack-md">
                @csrf
                <input type="hidden" name="member_id" value="{{ old('member_id', $portal?->member_id ?? $context['member_id'] ?? '') }}">
                <input type="hidden" name="portal_domain" value="{{ old('portal_domain', $portal?->portal_domain ?? $context['portal_domain'] ?? '') }}">

                <div class="field">
                    <label for="account_id">{{ __('app.account_id') }}</label>
                    <input id="account_id" name="account_id" type="text" value="{{ old('account_id', $account?->account_id) }}" autocomplete="off" required>
                    <div class="muted">{{ __('app.settings_help_account_id') }}</div>
                </div>

                <div class="field">
                    <label for="api_key_token">{{ __('app.api_key_token') }}</label>
                    <input id="api_key_token" name="api_key_token" type="password" value="{{ old('api_key_token', $account?->api_key_token) }}" autocomplete="new-password" required>
                    <div class="muted">{{ __('app.settings_help_api_key') }}</div>
                </div>

                <div class="field">
                    <label for="webhook_secret">{{ __('app.webhook_secret') }}</label>
                    <input id="webhook_secret" name="webhook_secret" type="text" value="{{ old('webhook_secret', $account?->webhook_secret) }}" autocomplete="off">
                    <div class="muted">{{ __('app.settings_help_webhook_secret') }}</div>
                </div>

                <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                    <button type="submit" class="btn btn-primary">
                        💾 {{ __('app.save_settings') }}
                    </button>
                    <a class="btn btn-secondary"
                       href="{{ bxRoute('settings.sipcaller.edit', ['load_campaigns' => 1], $baseParams) }}">
                        📋 {{ __('app.load_campaigns') }}
                    </a>
                    <form method="POST" action="{{ route('settings.sipcaller.refresh_robot') }}" style="display:inline;" onsubmit="return confirm('Se actualizará la lista de campañas del robot en Bitrix con las campañas SipCaller ACTUALES. Continuar?');">
                        @csrf
                        <input type="hidden" name="member_id" value="{{ old('member_id', $portal?->member_id ?? $context['member_id'] ?? '') }}">
                        <input type="hidden" name="portal_domain" value="{{ old('portal_domain', $portal?->portal_domain ?? $context['portal_domain'] ?? '') }}">
                        <button type="submit" class="btn btn-secondary">
                            🔄 Refrescar robot (campañas SipCaller nuevas)
                        </button>
                    </form>
                    <a class="btn btn-ghost" href="{{ bxRoute('dashboard', [], $baseParams) }}">
                        🏠 {{ __('app.go_home_button') }}
                    </a>
                </div>
            </form>
        </div>

        <div class="col-4 stack-md">
            <div class="card">
                <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.connection_status_title') }}</h2>
                <ul class="clean stack-sm">
                    <li><span class="badge {{ $portal ? 'badge-ok' : 'badge-err' }}">{{ $portal ? __('app.portal_detected') : __('app.portal_missing') }}</span></li>
                    <li><span class="badge {{ $account ? 'badge-info' : 'badge-pending' }}">{{ $account ? __('app.active_account_detected') : __('app.active_account_missing') }}</span></li>
                    <li><span class="badge {{ $campaignOptions !== [] ? 'badge-ok' : 'badge-pending' }}">
                        {{ $campaignOptions !== [] ? __('app.campaigns_loaded', ['count' => count($campaignOptions)]) : __('app.campaigns_not_loaded') }}
                    </span></li>
                </ul>
            </div>

            <div class="card">
                <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.settings_help_title') }}</h2>
                <ul class="clean stack-sm muted">
                    <li>🔹 <strong>{{ __('app.account_id') }}:</strong> {{ __('app.settings_help_account_id') }}</li>
                    <li>🔹 <strong>{{ __('app.api_key_token') }}:</strong> {{ __('app.settings_help_api_key') }}</li>
                    <li>🔹 <strong>{{ __('app.webhook_secret') }}:</strong> {{ __('app.settings_help_webhook_secret') }}</li>
                </ul>
            </div>

            <div class="card">
                <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.available_campaigns_title') }}</h2>
                @if ($campaignOptions === [])
                    <p class="muted">{{ __('app.no_campaigns_available') }}</p>
                @else
                    <ul class="clean stack-sm">
                        @foreach ($campaignOptions as $campaign)
                            <li style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:0.7rem; padding:0.55rem 0.7rem;">
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:0.6rem; flex-wrap:wrap;">
                                    <div style="font-weight:600; color:#0f172a;">{{ $campaign['name'] }}</div>
                                    <div style="display:flex; gap:0.4rem; flex-wrap:wrap;">
                                        @if(!empty($campaign['state']))
                                            <span style="background:{{ $campaign['state'] === 'Active' ? '#10b981' : '#94a3b8' }}; color:#fff; font-size:0.72rem; padding:0.15rem 0.5rem; border-radius:999px; font-weight:600;">
                                                {{ $campaign['state'] }}
                                            </span>
                                        @endif
                                        @if(isset($campaign['numbers_count']))
                                            <span class="muted" style="font-size:0.72rem;">
                                                {{ $campaign['numbers_count'] }} contacto(s) en cola
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <div class="mono muted">ID: {{ $campaign['id'] }}</div>
                                @if(!empty($campaign['var_names']))
                                    <div style="margin-top:0.35rem;">
                                    <div style="font-weight:600; font-size:0.78rem; color:#334155;">Variables que espera la campaña:</div>
                                    <div style="display:flex; gap:0.35rem; flex-wrap:wrap; margin-top:0.25rem;">
                                        @foreach($campaign['var_names'] as $vn)
                                            <span class="mono" style="background:#eef2ff; color:#4338ca; padding:0.1rem 0.45rem; border-radius:0.35rem; font-size:0.78rem;">
                                                {{ $vn }}
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
@endsection
