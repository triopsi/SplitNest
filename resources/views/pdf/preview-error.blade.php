<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('pdf.preview.error') }} · {{ config('app.name') }}</title>
    <style>
        *{box-sizing:border-box}body{margin:0;padding:1.5rem;font:1rem/1.6 system-ui,sans-serif;background:#f3f7f6;color:#173e42}main{max-width:42rem;margin:8vh auto;padding:1.5rem;background:white;border:1px solid #d5e1df;border-radius:1rem;overflow-wrap:anywhere}h1{font-size:1.5rem}a{display:inline-block;padding:.75rem 0;color:#087f75}li{margin:.5rem 0}
        @media(prefers-color-scheme:dark){body{background:#09090b;color:#d8f0ec}main{background:#182728;border-color:#34494b}a{color:#66dac4}}
    </style>
</head>
<body>
    <main>
        <p>{{ config('app.name') }}</p>
        <h1>{{ __('pdf.preview.error') }}</h1>
        <p>{{ __('pdf.preview.error_help') }}</p>
        <ul>@foreach($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        <a href="{{ $backUrl }}">{{ __('pdf.preview.back') }}</a>
    </main>
</body>
</html>
