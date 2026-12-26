<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @isset($robots)<meta name="robots" content="{{ $robots }}">@endisset
    <title inertia>{{ config('app.name') }}</title>
    @php($userTheme = auth()->check() ? (auth()->user()->appearanceSettings()['theme'] ?? 'dark') : null)
    <script>try{if(localStorage.getItem('candra.sidebar')==='collapsed')document.documentElement.dataset.sidebar='collapsed';var ut=@json($userTheme);var resolved=ut==='system'?(window.matchMedia('(prefers-color-scheme: light)').matches?'light':'dark'):(ut||localStorage.getItem('candra.theme')||'dark');if(resolved==='light')document.documentElement.dataset.theme='light';else delete document.documentElement.dataset.theme;}catch(e){}</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>{!! \App\Support\Appearance::css(auth()->user()) !!}</style>
    @inertiaHead
</head>
<body class="bg-canvas text-ink antialiased">
    @inertia
</body>
</html>
