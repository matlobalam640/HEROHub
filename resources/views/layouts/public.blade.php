<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ config('app.name', 'HERO Membership Portal') }}</title>
        @include('layouts.partials.favicon')
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700|montserrat:500,600,700,800|open-sans:400,500,600,700&display=swap" rel="stylesheet" />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased text-slate-900" style="background:#f5f6f8">
        @include('layouts.partials.hero-site-brand-bar', ['portalLabel' => 'Membership Payment'])
        <main>
            {{ $slot }}
        </main>
        <footer class="px-4 py-6 text-center text-xs text-slate-500">
            © {{ now()->year }} HERO Client Rescue S.A.
        </footer>
        @stack('scripts')
    </body>
</html>
