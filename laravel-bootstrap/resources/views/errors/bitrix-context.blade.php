<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('app.bitrix_context_title') }}</title>
    <style>
        body{margin:0;font:16px/1.55 system-ui,sans-serif;background:#f5f7f9;color:#101418;display:grid;place-items:center;min-height:100vh;padding:16px;box-sizing:border-box}
        main{max-width:520px;background:#fff;border:1px solid #e3e7ec;border-radius:8px;padding:28px}
        h1{font-size:22px;margin:0 0 10px}
        p{margin:0;color:#56606b}
    </style>
</head>
<body>
<main>
    <h1>{{ __('app.bitrix_context_title') }}</h1>
    <p>{{ __('app.bitrix_context_body') }}</p>
</main>
</body>
</html>
