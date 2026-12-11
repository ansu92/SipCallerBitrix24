<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('app.app_name') }} · {{ config('app.name') }}</title>
        @include('partials.bitrix_context_qs')
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
        <style>
            body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; margin: 0; background: #f5f7fa; color: #111827; }
            *, *::before, *::after { box-sizing: border-box; }
            a { color: inherit; text-decoration: none; }
            button { font-family: inherit; }
            .app-shell { display: grid; grid-template-columns: 260px 1fr; min-height: 100vh; }
            .sidebar { background: #ffffff; border-right: 1px solid #e5e7eb; padding: 1.25rem 1rem; }
            .sidebar h2 { margin: 0 0 1rem; font-size: 0.9rem; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b; }
            .sidebar .brand { display: flex; align-items: center; gap: 0.6rem; margin-bottom: 1.25rem; }
            .sidebar .brand .pill { width: 2.2rem; height: 2.2rem; border-radius: 0.75rem; background: linear-gradient(135deg,#0ea5e9,#6366f1); display:flex; align-items:center; justify-content:center; color: white; font-weight: 700; }
            .sidebar nav { display: flex; flex-direction: column; gap: 0.25rem; }
            .nav-item { display: block; padding: 0.55rem 0.75rem; border-radius: 0.6rem; color: #334155; font-size: 0.9rem; font-weight: 500; }
            .nav-item:hover { background: #f1f5f9; color: #0f172a; }
            .nav-item.active { background: #eff6ff; color: #1d4ed8; box-shadow: inset 0 0 0 1px #dbeafe; }
            .sidebar .hint { margin-top: 1.5rem; padding: 0.75rem; border-radius: 0.7rem; background: #f8fafc; color: #475569; font-size: 0.75rem; line-height: 1.35rem; border: 1px solid #e2e8f0; }
            .content { padding: 1.5rem 1.75rem 3rem; min-width: 0; }
            .content-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
            .status-chip { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.8rem; padding: 0.35rem 0.7rem; border-radius: 9999px; background: #ecfeff; color: #0e7490; border: 1px solid #a5f3fc; }
            .status-chip.good { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
            .status-chip.warn { background: #fffbeb; color: #92400e; border-color: #fde68a; }
            .status-chip::before { content: ""; width: 0.5rem; height: 0.5rem; border-radius: 9999px; background: currentColor; flex: none; }
            .card { background: #ffffff; border: 1px solid #e5e7eb; border-radius: 1rem; padding: 1.25rem 1.25rem 1.35rem; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04); }
            .grid-cards { display: grid; grid-template-columns: repeat(12, 1fr); gap: 1rem; }
            .col-8 { grid-column: span 8 / span 8; }
            .col-4 { grid-column: span 4 / span 4; }
            .col-12 { grid-column: span 12 / span 12; }
            .col-6 { grid-column: span 6 / span 6; }
            .grid-cards > * { min-width: 0; }
            .btn { display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; border-radius: 0.65rem; padding: 0.6rem 1rem; font-size: 0.9rem; font-weight: 600; border: 1px solid transparent; cursor: pointer; }
            .btn-primary { background: #2563eb; color: #ffffff; }
            .btn-primary:hover { background: #1d4ed8; }
            .btn-secondary { background: #0f172a; color: #f8fafc; }
            .btn-secondary:hover { background: #1e293b; }
            .btn-ghost { background: transparent; color: #334155; border-color: #cbd5e1; }
            .btn-ghost:hover { background: #f8fafc; color: #0f172a; }
            .field { display: grid; gap: 0.35rem; margin-bottom: 0.9rem; }
            .field label { font-size: 0.85rem; font-weight: 600; color: #0f172a; }
            .field input, .field select { width: 100%; border-radius: 0.65rem; padding: 0.65rem 0.85rem; border: 1px solid #cbd5e1; font-size: 0.92rem; background: #ffffff; color: #0f172a; outline: none; }
            .field input:focus, .field select:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.18); }
            .table { width: 100%; border-collapse: collapse; font-size: 0.87rem; color: #0f172a; }
            .table th, .table td { padding: 0.6rem 0.75rem; text-align: left; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
            .table th { font-weight: 600; color: #334155; background: #f8fafc; border-bottom-color: #e2e8f0; }
            .badge { display: inline-flex; align-items: center; border-radius: 9999px; padding: 0.12rem 0.55rem; font-size: 0.72rem; font-weight: 600; }
            .badge-pending { background: #fff7ed; color: #9a3412; }
            .badge-sent { background: #ecfeff; color: #155e75; }
            .badge-ok { background: #ecfdf5; color: #065f46; }
            .badge-err { background: #fef2f2; color: #991b1b; }
            .badge-info { background: #eff6ff; color: #1d4ed8; }
            .flash { border-radius: 0.85rem; padding: 0.85rem 1rem; margin-bottom: 1rem; font-size: 0.9rem; }
            .flash-success { background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; }
            .flash-error { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; }
            .flash-warn { background: #fffbeb; color: #92400e; border: 1px solid #fde68a; }
            .stack-sm { display: grid; gap: 0.5rem; }
            .stack-md { display: grid; gap: 0.85rem; }
            .muted { color: #475569; font-size: 0.85rem; line-height: 1.35rem; }
            .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.8rem; }
            .divider { height: 1px; background: #e5e7eb; margin: 1rem 0; }
            ul.clean { list-style: none; padding: 0; margin: 0; }
            ul.marked li { position: relative; padding-left: 1rem; }
            ul.marked li::before { content: ""; position: absolute; left: 0; top: 0.6em; width: 0.375rem; height: 0.375rem; border-radius: 9999px; background: #94a3b8; }
            @media (max-width: 980px) {
                .app-shell { grid-template-columns: 1fr; }
                .sidebar { border-right: 0; border-bottom: 1px solid #e5e7eb; }
                .col-8, .col-4, .col-6 { grid-column: span 12 / span 12; }
            }
        </style>
    </head>
    <body>
        <div class="app-shell">
            <aside class="sidebar">
                <div class="brand">
                    <div class="pill">SB</div>
                    <div>
                        <div style="font-weight:700;color:#0f172a;">{{ __('app.app_name') }}</div>
                        <div class="muted" style="font-size:0.75rem;">{{ __('app.embedded_app') }}</div>
                    </div>
                </div>

                <h2>{{ __('app.navigation_title') }}</h2>
                <nav>
                    <a class="nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                       href="{{ bxRoute('dashboard', [], $baseParams) }}">
                        {{ __('app.menu_dashboard') }}
                    </a>
                    <a class="nav-item {{ request()->routeIs('settings.sipcaller.edit') ? 'active' : '' }}"
                       href="{{ bxRoute('settings.sipcaller.edit', [], $baseParams) }}">
                        {{ __('app.menu_settings') }}
                    </a>
                    <a class="nav-item {{ request()->routeIs('app.status') ? 'active' : '' }}"
                       href="{{ bxRoute('app.status', [], $baseParams) }}">
                        {{ __('app.menu_status') }}
                    </a>
                    <a class="nav-item {{ request()->routeIs('bitrix24.placement.robot') ? 'active' : '' }}"
                       href="{{ bxRoute('bitrix24.placement.robot', [], $baseParams) }}">
                        {{ __('app.menu_robot_placement') }}
                    </a>
                </nav>

                <div class="hint">
                    <strong style="color:#0f172a;">{{ mb_strtoupper(__('app.portal_domain')) }}:</strong><br>
                    <span class="mono">{{ $bitrixContext['domain'] ?? ($context['portal_domain'] ?? __('app.not_available')) }}</span>
                    <div class="divider"></div>
                    <strong style="color:#0f172a;">{{ mb_strtoupper(__('app.current_locale')) }}:</strong><br>
                    <span>{{ app()->getLocale() }}</span>
                </div>
            </aside>

            <main class="content">
                @if (session('status'))
                    <div class="flash flash-success">
                        {{ session('status') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="flash flash-error">
                        <ul class="clean stack-sm">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endisset

                @yield('content')
            </main>
        </div>
    </body>
</html>
