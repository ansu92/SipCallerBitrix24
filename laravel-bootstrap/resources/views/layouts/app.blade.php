<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name') }}</title>
        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @else
            <style>
                body { font-family: Arial, sans-serif; margin: 0; background: #f1f5f9; color: #0f172a; }
                .container { max-width: 72rem; margin: 0 auto; padding: 2rem 1rem; }
            </style>
        @endif
    </head>
    <body class="min-h-screen bg-slate-100 text-slate-900">
        <main class="container min-h-screen bg-slate-100 text-slate-900">
            @if (session('status'))
                <div style="margin-bottom: 1rem; border: 1px solid #bae6fd; background: #f0f9ff; color: #0c4a6e; border-radius: 1rem; padding: 1rem;">
                    {{ session('status') }}
                </div>
            @endif
            @yield('content')
        </main>
    </body>
</html>
