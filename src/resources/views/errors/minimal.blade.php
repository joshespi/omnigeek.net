<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title')</title>
    {{-- Self-contained on purpose: 500/503 may mean the DB or asset pipeline is down,
         and 429 shouldn't run nav queries for a client we're throttling — so these
         pages can't depend on the app layout. Styled like public/offline.html. --}}
    @include('partials.dark-mode-head')
    <link rel="stylesheet" href="/theme-vars.css">
    <link rel="stylesheet" href="/status-page.css">
</head>
<body>
    <main>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="/">Back to the feed</a>
    </main>
</body>
</html>
