<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }
        </style>

        {{-- Each icon's URL carries its file's modified time, so a browser that keeps
             favicons in a cache of its own (Safari) fetches a changed icon. --}}
        @php($iconVersion = fn (string $path): int => @filemtime(public_path($path)) ?: 0)
        <link rel="icon" href="/favicon.ico?v={{ $iconVersion('favicon.ico') }}" sizes="any">
        <link rel="icon" href="/images/regray_icon.png?v={{ $iconVersion('images/regray_icon.png') }}" type="image/png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v={{ $iconVersion('apple-touch-icon.png') }}">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- The title, description and link preview, in the HTML itself: search
             engines and link previews (Facebook, Viber) read them without running
             the page. A controller passes its own as `meta` (App\Support\PageMeta). --}}
        @php($meta = ($meta ?? null) instanceof \App\Support\PageMeta ? $meta : \App\Support\PageMeta::default())
        <meta name="description" content="{{ $meta->description }}">
        <link rel="canonical" href="{{ url()->current() }}">
        <meta property="og:type" content="{{ $meta->type }}">
        <meta property="og:site_name" content="{{ config('app.name') }}">
        <meta property="og:title" content="{{ $meta->fullTitle() }}">
        <meta property="og:description" content="{{ $meta->description }}">
        <meta property="og:url" content="{{ url()->current() }}">
        <meta property="og:image" content="{{ $meta->imageUrl() }}">
        <meta name="twitter:card" content="summary_large_image">
        {{-- The same for search engines alone. Every < and & is escaped, so no
             name in the catalog can close the tag. --}}
        @if ($structuredData = $meta->structuredData(url()->current()))
            <script type="application/ld+json">{!! json_encode($structuredData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
        @endif

        <x-inertia::head>
            <title>{{ $meta->fullTitle() }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
