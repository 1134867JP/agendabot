<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="marca">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">

        <title inertia>{{ config('app.name', 'Agendabot') }}</title>

        @php
            $meta = array_merge([
                'titulo' => 'Agendabot: seu WhatsApp agenda enquanto você trabalha',
                'descricao' => 'Clientes marcam, remarcam e confirmam o horário sozinhos pelo WhatsApp, 24 horas por dia.',
            ], $meta ?? []);
        @endphp
        <meta name="description" content="{{ $meta['descricao'] }}">
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="Agendabot">
        <meta property="og:locale" content="pt_BR">
        <meta property="og:title" content="{{ $meta['titulo'] }}">
        <meta property="og:description" content="{{ $meta['descricao'] }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ asset('images/og.png') }}">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">

        <!-- Favicon -->
        <link rel="icon"             href="/favicon.svg"        type="image/svg+xml">
        <link rel="icon"             href="/favicon.ico"        sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">
        <meta name="theme-color"     content="#171c1a">

        <!-- App instalável -->
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="Agendabot">
        <meta name="apple-mobile-web-app-status-bar-style" content="black">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Archivo:ital,wdth,wght@0,62..125,100..900;1,62..125,400&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @routes(nonce: Vite::cspNonce())
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/Pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
