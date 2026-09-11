@extends('layouts.bitrix24-embedded')
@php
    if (! isset($bitrixContext)) {
        $bitrixContext = [
            'domain' => request()->input('DOMAIN') ?? request()->input('portal_domain') ?? request()->input('auth.domain') ?? null,
            'language' => app()->getLocale(),
            'placement' => request()->input('PLACEMENT') ?? null,
        ];
    }
    if (! isset($endpoints)) {
        $endpoints = [];
    }
    if (! isset($portalSummary)) {
        $portalSummary = ['installed' => false, 'member_id' => null, 'active_account_id' => null];
    }
@endphp

@section('content')
    <div class="content-header">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900" style="margin:0;">{{ __('app.dashboard_title') }}</h1>
            <p class="muted" style="margin-top:0.35rem;">{{ __('app.dashboard_description') }}</p>
        </div>
        <div class="status-chip {{ $portalSummary['installed'] ? 'good' : '' }}">
            @if ($portalSummary['installed'])
                ✅ {{ __('app.portal_detected') }}
            @else
                ⚠️ {{ __('app.portal_missing') }}
            @endif
        </div>
    </div>

    <div class="grid-cards" style="margin-bottom:1rem;">
        <div class="card col-8">
            <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.configuration_status_title') }}</h2>
            <ul class="clean stack-sm">
                <li>
                    <span class="badge {{ $portalSummary['installed'] ? 'badge-ok' : 'badge-err' }}">
                        {{ $portalSummary['installed'] ? __('app.portal_detected') : __('app.portal_missing') }}
                    </span>
                </li>
                <li>
                    @if ($portalSummary['active_account_id'])
                        <span class="badge badge-info">
                            {{ __('app.active_account_configured', ['account' => e($portalSummary['active_account_id'])]) }}
                        </span>
                    @else
                        <span class="badge badge-pending">{{ __('app.active_account_missing') }}</span>
                    @endif
                </li>
                <li class="muted">
                    <strong>{{ mb_strtoupper(__('app.portal_domain')) }}:</strong>
                    <span class="mono">{{ $bitrixContext['domain'] ?: __('app.not_available') }}</span>
                </li>
                <li class="muted">
                    <strong>{{ mb_strtoupper(__('app.placement')) }}:</strong>
                    {{ $bitrixContext['placement'] ?: __('app.embedded_app') }}
                </li>
            </ul>
            <div class="divider"></div>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <a class="btn btn-primary" href="{{ bxRoute('settings.sipcaller.edit', [], $baseParams) }}">
                    🔌 {{ __('app.open_settings') }}
                </a>
                <a class="btn btn-ghost" href="{{ bxRoute('app.status', [], $baseParams) }}">
                    📊 {{ __('app.menu_status') }}
                </a>
            </div>
        </div>

        <div class="card col-4">
            <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.embedded_howto_title') }}</h2>
            <ol style="margin:0; padding-left:1.1rem;" class="stack-sm muted">
                <li>{{ __('app.embedded_howto_line1') }}</li>
                <li>{{ __('app.embedded_howto_line2') }}</li>
                <li>{{ __('app.embedded_howto_line3') }}</li>
            </ol>
        </div>
    </div>

    <div class="grid-cards" style="margin-bottom:1rem;">
        <div class="card col-6">
            <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.mvp_scope') }}</h2>
            <ul class="clean stack-sm muted">
                <li>✅ {{ __('app.scope_installation') }}</li>
                <li>✅ {{ __('app.scope_robot') }}</li>
                <li>✅ {{ __('app.scope_webhook') }}</li>
                <li>✅ {{ __('app.scope_multilingual') }}</li>
            </ul>
        </div>

        <div class="card col-6">
            <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.available_endpoints') }}</h2>
            <ul class="clean stack-sm">
                @foreach ($endpoints as $label => $endpoint)
                    <li>
                        <div style="font-weight:600; color:#0f172a;">{{ $label }}</div>
                        <div class="mono" style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:0.55rem; padding:0.4rem 0.55rem; margin-top:0.25rem; word-break:break-all;">
                            {{ $endpoint }}
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.next_steps_title') }}</h2>
        <ol style="margin:0; padding-left:1.1rem;" class="stack-sm muted">
            <li>{{ __('app.next_step_env') }}</li>
            <li>{{ __('app.next_step_migrate') }}</li>
            <li>{{ __('app.next_step_credentials') }}</li>
            <li>{{ __('app.next_step_fields') }}</li>
        </ol>
    </div>
@endsection
