@extends('layouts.bitrix24-embedded')
@php
    if (! isset($portal)) {
        $portal = null;
    }
    if (! isset($activeAccount)) {
        $activeAccount = null;
    }
    if (! isset($dispatches)) {
        $dispatches = collect();
    }
    if (! isset($receipts)) {
        $receipts = collect();
    }
    if (! isset($context)) {
        $context = [
            'member_id' => request()->input('member_id') ?? request()->input('MEMBER_ID') ?? request()->input('auth.member_id') ?? ($portal?->member_id ?? null),
            'portal_domain' => request()->input('portal_domain') ?? request()->input('DOMAIN') ?? request()->input('auth.domain') ?? ($portal?->portal_domain ?? null),
            'lang' => request()->input('LANG') ?? request()->input('LANGUAGE_ID') ?? app()->getLocale(),
            'placement' => request()->input('PLACEMENT'),
        ];
    }
    if (! isset($bitrixContext)) {
        $bitrixContext = [
            'domain' => $context['portal_domain'] ?? null,
            'language' => app()->getLocale(),
            'placement' => $context['placement'] ?? null,
        ];
    }
@endphp

@php
    $entityLabel = static function (?int $typeId, ?int $id): string {
        if ($typeId === null && $id === null) {
            return __('app.not_available');
        }
        $map = [
            1 => __('app.entity_type_lead', ['id' => $id ?? '']),
            2 => __('app.entity_type_deal', ['id' => $id ?? '']),
            3 => __('app.entity_type_contact', ['id' => $id ?? '']),
            4 => __('app.entity_type_company', ['id' => $id ?? '']),
        ];

        return $map[$typeId] ?? __('app.entity_type_generic', ['type_id' => $typeId ?? '?', 'id' => $id ?? '']);
    };

    $dispatchBadgeClass = static fn (string $status): string => match ($status) {
        'sent' => 'badge-sent',
        'failed', 'error' => 'badge-err',
        'processed' => 'badge-ok',
        default => 'badge-pending',
    };

    $receiptBadgeClass = static fn (string $status): string => match ($status) {
        'processed', 'ok' => 'badge-ok',
        'failed', 'error' => 'badge-err',
        default => 'badge-info',
    };
@endphp

@section('content')
    <div class="content-header">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900" style="margin:0;">{{ __('app.status_title') }}</h1>
            <p class="muted" style="margin-top:0.35rem;">{{ __('app.status_description') }}</p>
        </div>
        <div>
            <a href="{{ bxRoute('settings.sipcaller.edit', [], $baseParams) }}" class="btn btn-primary">
                🔌 {{ __('app.go_to_settings_button') }}
            </a>
        </div>
    </div>

    <div class="grid-cards" style="margin-bottom: 1rem;">
        <div class="card col-6">
            <h2 style="margin:0 0 0.75rem; font-size:1.05rem;">{{ __('app.status_summary_title') }}</h2>
            <ul class="clean stack-sm">
                <li>
                    <span class="badge {{ $portal ? 'badge-ok' : 'badge-err' }}">
                        {{ $portal ? __('app.status_summary_portal_installed') : __('app.status_summary_portal_not_installed') }}
                    </span>
                </li>
                <li>
                    @if ($activeAccount)
                        <span class="badge badge-info">
                            {{ __('app.status_summary_account_active', ['account' => e($activeAccount->account_id)]) }}
                        </span>
                    @else
                        <span class="badge badge-pending">
                            {{ __('app.status_summary_account_missing') }}
                        </span>
                    @endif
                </li>
                <li class="muted">
                    @if (($activeAccount?->default_campaign_id) !== null)
                        {{ __('app.status_summary_campaign_default', ['campaign' => e($activeAccount->default_campaign_id)]) }}
                    @else
                        {{ __('app.status_summary_campaign_missing') }}
                    @endif
                </li>
            </ul>
        </div>

        <div class="card col-6">
            <h2 style="margin:0 0 0.75rem; font-size:1.05rem;">{{ __('app.embedded_howto_title') }}</h2>
            <ol style="margin:0; padding-left:1.1rem;" class="stack-sm muted">
                <li>{{ __('app.embedded_howto_line1') }}</li>
                <li>{{ __('app.embedded_howto_line2') }}</li>
                <li>{{ __('app.embedded_howto_line3') }}</li>
            </ol>
        </div>
    </div>

    <div class="card">
        <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.dispatches_title') }}</h2>
        @if ($dispatches->isEmpty())
            <p class="muted">{{ __('app.dispatches_empty') }}</p>
        @else
            <div style="overflow-x: auto;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.dispatches_col_id') }}</th>
                            <th>{{ __('app.dispatches_col_campaign') }}</th>
                            <th>{{ __('app.dispatches_col_phone') }}</th>
                            <th>{{ __('app.dispatches_col_contact') }}</th>
                            <th>{{ __('app.dispatches_col_entity') }}</th>
                            <th>{{ __('app.dispatches_col_status') }}</th>
                            <th>{{ __('app.dispatches_col_created') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dispatches as $dispatch)
                            <tr>
                                <td class="mono">#{{ $dispatch->id }}</td>
                                <td class="mono">{{ $dispatch->campaign_id }}</td>
                                <td>{{ $dispatch->phone_number }}</td>
                                <td>{{ $dispatch->contact_name ?: __('app.not_available') }}</td>
                                <td>{{ $entityLabel((int) $dispatch->bitrix_entity_type_id, (int) $dispatch->bitrix_entity_id) }}</td>
                                <td><span class="badge {{ $dispatchBadgeClass((string) ($dispatch->status ?? 'pending')) }}">{{ $dispatch->status ?? 'pending' }}</span></td>
                                <td class="muted">{{ $dispatch->created_at?->format('Y-m-d H:i:s') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card" style="margin-top: 1rem;">
        <h2 style="margin:0 0 0.85rem; font-size:1.05rem;">{{ __('app.receipts_title') }}</h2>
        @if ($receipts->isEmpty())
            <p class="muted">{{ __('app.receipts_empty') }}</p>
        @else
            <div style="overflow-x: auto;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.receipts_col_id') }}</th>
                            <th>{{ __('app.receipts_col_event') }}</th>
                            <th>{{ __('app.receipts_col_source') }}</th>
                            <th>{{ __('app.receipts_col_status') }}</th>
                            <th>{{ __('app.receipts_col_created') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($receipts as $receipt)
                            <tr>
                                <td class="mono">#{{ $receipt->id }}</td>
                                <td class="mono">{{ $receipt->external_event_id ?? '-' }}</td>
                                <td>{{ $receipt->source ?? 'webhook' }}</td>
                                <td><span class="badge {{ $receiptBadgeClass((string) ($receipt->status ?? 'received')) }}">{{ $receipt->status ?? 'received' }}</span></td>
                                <td class="muted">{{ $receipt->created_at?->format('Y-m-d H:i:s') ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
