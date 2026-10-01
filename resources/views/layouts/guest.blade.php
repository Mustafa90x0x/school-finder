<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="rtl">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'School Finder') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased min-h-screen bg-background text-ink">
        <div class="min-h-screen flex flex-col">
            <div class="flex flex-1 items-center justify-center px-4 py-12">
                <div class="w-full max-w-md">
                    <div class="mb-8 flex flex-col items-center gap-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-primary-600 text-white font-display font-bold bidi-ltr shadow-card">
                            {{ config('schoolfinder.brand.short') }}
                        </div>
                        <div class="text-center">
                            <div class="text-lg font-semibold font-display">{{ config('schoolfinder.brand.fullname') }}</div>
                            <div class="text-xs text-muted">{{ config('schoolfinder.brand.name_ar') }}</div>
                        </div>
                    </div>

                    {{ $slot }}
                </div>
            </div>
        </div>

        @stack('scripts')
    </body>
</html>