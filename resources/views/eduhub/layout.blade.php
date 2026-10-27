<!DOCTYPE html>
{{-- EduHub landing shell — port of src/routes/__root.tsx (html lang=ar dir=rtl,
     Google Fonts, meta/OG, favicon) plus SchoolPageLayout (skip link, single
     main landmark with header/footer siblings). Loads ONLY the eduhub CSS/JS
     build entries; the panel keeps resources/css/app.css untouched. --}}
<html lang="ar" dir="rtl" class="overflow-x-hidden">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', 'EduHub | حلول المؤسسات التعليمية')</title>
        <meta name="description" content="@yield('meta_description', 'منصة متكاملة تساعد المؤسسات التعليمية على الظهور أمام أولياء الأمور وإدارة الاستفسارات والقبول والمقاعد.')">
        <meta name="author" content="EduHub">
        <meta property="og:title" content="@yield('og_title', 'EduHub | من أول استفسار حتى قرار القبول')">
        <meta property="og:description" content="@yield('og_description', 'إدارة الاستفسارات والزيارات والقبول والمقاعد الشاغرة في منصة واحدة.')">
        <meta property="og:type" content="@yield('og_type', 'website')">
        <meta name="twitter:card" content="@yield('twitter_card', 'summary_large_image')">

        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Libre+Baskerville:wght@400;700&family=Noto+Naskh+Arabic:wght@500;600;700&display=swap">
        <link rel="icon" href="{{ asset('assets/eduhub/favicon.ico') }}" type="image/x-icon">

        @vite(['resources/css/eduhub.css', 'resources/js/eduhub.js'])
    </head>
    <body class="overflow-x-hidden">
        <div class="school-page min-h-screen overflow-x-hidden bg-background font-sans" x-data="eduhubPage()">
            <a href="#main-content" class="skip-navigation">تخطي التنقل إلى المحتوى الرئيسي</a>

            @hasSection('header')
                @yield('header')
            @else
                @include('eduhub.partials.header')
            @endif

            <main id="main-content" tabindex="-1" aria-label="المحتوى الرئيسي" class="overflow-x-hidden">
                {{-- واميض الإرسال بلا جافاسكربت: النجاح أو أول رسالة تحقق من الخادم. --}}
                @if (session('eduhub_flash'))
                    <p role="status" class="mx-auto mt-6 w-fit max-w-xl rounded-xl border border-mint/40 bg-mint/10 px-4 py-3 text-center text-sm font-semibold text-navy">{{ session('eduhub_flash') }}</p>
                @elseif ($errors->any())
                    <p role="alert" class="mx-auto mt-6 w-fit max-w-xl rounded-xl border border-destructive/30 bg-destructive/10 px-4 py-3 text-center text-sm font-semibold text-destructive">{{ $errors->first() }}</p>
                @endif

                @yield('content')
            </main>

            @include('eduhub.partials.footer')
        </div>

        @include('eduhub.partials.sticky-bar')
    </body>
</html>
