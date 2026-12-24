<!DOCTYPE html>
<html lang="ru" @if (config('cinema.private')) data-private @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle ?? 'Kadriva — фильмы и сериалы' }}</title>
    <meta name="description" content="{{ $description ?? 'Kadriva — легальный каталог фильмов и сериалов с официальными вариантами просмотра.' }}">
    <meta name="theme-color" content="#141111">
    @if ($noindex ?? false)
    <meta name="robots" content="noindex, follow">
    @else
    <link rel="canonical" href="{{ $canonical ?? url()->current() }}">
    @endif
    <meta property="og:locale" content="ru_RU">
    <meta property="og:site_name" content="Kadriva">
    <meta property="og:type" content="{{ isset($title) ? ($title->type === 'series' ? 'video.tv_show' : 'video.movie') : 'website' }}">
    <meta property="og:title" content="{{ $pageTitle ?? 'Kadriva — фильмы и сериалы' }}">
    <meta property="og:description" content="{{ $description ?? 'Находите кино, сохраняйте избранное и выбирайте легальный способ просмотра.' }}">
    <meta property="og:url" content="{{ $canonical ?? url()->current() }}">
    @isset($image)<meta property="og:image" content="{{ $image }}">@endisset
    @isset($schema)<script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endisset
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="preconnect" href="https://image.tmdb.org">
    <link rel="preload" href="/fonts/kadriva/kadriva-sans-400.woff2" as="font" type="font/woff2" crossorigin>
    {{-- The static content stays visible only where the SPA cannot start. --}}
    <script>if ('noModule' in HTMLScriptElement.prototype) document.documentElement.classList.add('js');</script>
    <style>.js .static-page { display: none; }</style>
    @vite(['resources/js/app.js'])
</head>
<body>
    <div id="app">
        @isset($content)
        <div class="static-page shell page">
            <nav><a href="/">Kadriva</a> · <a href="/catalog">Каталог</a></nav>
            @include($content)
            <footer><p>{{ config('cinema.tmdb_notice') }}</p><p><a href="/privacy">Политика конфиденциальности</a></p></footer>
        </div>
        @endisset
    </div>
    <noscript><p class="shell">Для поиска, просмотра и личного кабинета включите JavaScript.</p></noscript>
</body>
</html>
