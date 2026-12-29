<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @php
            $ogTitle       = $ogTitle       ?? config('app.name');
            $ogDescription = $ogDescription ?? config('app.name').' — a small mini-blog for geeks. Open to read; posting is invite-only.';
            $ogImage       = $ogImage       ?? \App\Support\SiteMedia::ogDefaultUrl();
            $ogUrl         = $ogUrl         ?? url()->current();
            $ogType        = $ogType        ?? 'website';
            $pageTitle     = $ogTitle === config('app.name') ? $ogTitle : $ogTitle.' — '.config('app.name');
        @endphp

        <title>{{ $pageTitle }}</title>

        <meta name="description" content="{{ $ogDescription }}">
        <meta name="robots" content="{{ $robots ?? 'index,follow' }}">
        <link rel="canonical" href="{{ $ogUrl }}">
        <link rel="alternate" type="application/rss+xml" title="{{ config('app.name') }}" href="{{ route('feed') }}">
        @isset($feedUrl)
            <link rel="alternate" type="application/rss+xml" title="{{ $pageTitle }}" href="{{ $feedUrl }}">
        @endisset

        <!-- Open Graph -->
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:title"       content="{{ $ogTitle }}">
        <meta property="og:description" content="{{ $ogDescription }}">
        <meta property="og:url"         content="{{ $ogUrl }}">
        <meta property="og:type"        content="{{ $ogType }}">
        @isset($ogPublished)
            <meta property="article:published_time" content="{{ $ogPublished }}">
        @endisset
        @if ($ogImage)
            <meta property="og:image" content="{{ $ogImage }}">
            {{-- Only the built-in icon has a known size; uploads come in any shape. --}}
            @if ($ogImage === asset(\App\Support\SiteMedia::OG_FALLBACK))
                <meta property="og:image:width"  content="512">
                <meta property="og:image:height" content="512">
            @endif
        @endif

        <!-- Twitter Card -->
        <meta name="twitter:card"        content="{{ $ogImage ? 'summary_large_image' : 'summary' }}">
        <meta name="twitter:title"       content="{{ $ogTitle }}">
        <meta name="twitter:description" content="{{ $ogDescription }}">
        @if ($ogImage)
            <meta name="twitter:image" content="{{ $ogImage }}">
        @endif

        <!-- Favicon -->
        <link rel="icon" type="image/png" sizes="512x512" href="/icons/web-app-manifest-512x512.png">
        <link rel="icon" type="image/png" sizes="192x192" href="/icons/web-app-manifest-192x192.png">

        <!-- PWA -->
        <link rel="manifest" href="/manifest.json">
        <meta name="theme-color" content="#7c3aed">
        <meta name="mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
        <meta name="apple-mobile-web-app-title" content="OmniGeek">
        <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">

        <!-- Fonts -->
        @include('partials.editorial-fonts')
        @include('partials.dark-mode-head')

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="bg-editorial-canvas font-sans text-editorial-body antialiased">
        <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-editorial-surface focus:px-4 focus:py-3 focus:text-editorial-heading">Skip to content</a>
        <div class="flex min-h-screen flex-col">
            <livewire:layout.navigation />

            <!-- Page Heading -->
            @if (isset($header))
                <header class="border-b border-editorial-border bg-editorial-surface">
                    <div class="site-container py-6 text-editorial-heading">
                        {{ $header }}
                    </div>
                </header>
            @endif

            <!-- Page Content -->
            <main id="main-content" tabindex="-1" class="flex-1 scroll-mt-16">
                {{ $slot }}
            </main>
            <x-site-footer />
        </div>

        @auth
        <div
            x-data="{ open: false }"
            x-on:open-compose.window="open = true"
            x-on:close-compose.window="open = false"
            x-on:keydown.escape.window="open = false"
            x-show="open"
            x-cloak
            x-trap.noscroll="open"
            role="dialog"
            aria-modal="true"
            aria-labelledby="compose-title"
            class="fixed inset-0 z-50 flex items-start justify-center pt-16 px-4"
        >
            {{-- backdrop --}}
            <div class="absolute inset-0 bg-black/50" @click="open = false"></div>

            {{-- modal panel --}}
            <div class="relative z-10 w-full max-w-4xl editorial-panel p-6 max-h-[85vh] overflow-y-auto">
                <div class="flex items-center justify-between mb-4">
                    <h2 id="compose-title" class="text-base font-semibold text-editorial-heading">New post</h2>
                    <button @click="open = false" aria-label="Close" class="text-editorial-muted hover:text-editorial-heading text-xl leading-none">&times;</button>
                </div>
                <livewire:compose-post />
            </div>
        </div>
        @endauth
    </body>
</html>
