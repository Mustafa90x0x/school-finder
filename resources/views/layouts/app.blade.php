@props([
    'active' => null,
    'crumbs' => [],
    'title' => null,
])

@php
$pageTitle = trim(preg_replace('/\s+/', ' ', (string) $title)) !== ''
    ? trim((string) $title) . ' — ' . config('app.name')
    : config('app.name');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $pageTitle }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased min-h-screen bg-background text-ink">
        <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:start-2 focus:z-[70] sf-btn sf-btn-secondary">{{ __('messages.shell.skip_to_content') }}</a>

        <div class="flex min-h-screen">

            <x-sidebar :active="$active" />

            <div class="flex-1 min-w-0 flex flex-col">
                <x-topbar :crumbs="$crumbs" :title="$title" />

                <main id="main" class="flex-1 w-full max-w-[1600px] mx-auto pb-24 lg:pb-0">
                    @isset($header)
                        {{ $header }}
                    @endisset

                    {{ $slot }}
                </main>
            </div>
        </div>

        <x-mobile-nav :active="$active" />

        <x-toast />

        @php($sfFl = session('sf_toast'))
        @if ($sfFl)
            <script>
                window.addEventListener('load', () => {
                    window.setTimeout(() => {
                        window.dispatchEvent(new CustomEvent('sf-toast', { detail: @json($sfFl) }));
                    }, 120);
                });
            </script>
        @endif

        @stack('scripts')
    </body>
</html>