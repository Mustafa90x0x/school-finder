@extends('eduhub.layout')

@section('title', 'الأسئلة الشائعة | EduHub')
@section('meta_description', 'أجوبة أسئلة الإدارة عادةً قبل البدء مع EduHub: اسم المؤسسة وهويتها، الموديولات، التقديم والقبول، وربط الحملات بالعملاء المحتملين.')
@section('og_title', 'أسئلة الإدارة عادةً تبدأ من هنا | EduHub')
@section('og_description', 'هوية المؤسسة، نطاق البداية، رحلة التقديم والقبول، وربط الحملات بالـLeads — أسئلة تجاوبها قبل العرض التوضيحي.')
@section('og_type', 'article')
@section('twitter_card', 'summary')

@section('header')
    {{-- src/routes/questions.tsx lines 34-43 — compact header, no mobile nav. --}}
    @php
        $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
    @endphp
    <header class="site-header sticky top-0 z-40 border-b border-primary-foreground/10 bg-ink/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-5 py-3 sm:px-6">
            <a href="{{ route('eduhub.index') }}" aria-label="EduHub — العودة إلى الصفحة الرئيسية">
                @include('eduhub.partials.logo')
            </a>
            <a href="{{ url('/#contact') }}"
                class="{{ $btnBase }} h-11 bg-mint px-4 py-2 font-semibold shadow text-mint-foreground hover:bg-mint/90">اطلب عرضًا توضيحيًا<i data-lucide="arrow-left"></i></a>
        </div>
    </header>
@endsection

@section('content')
    @php
        $questions = [
            ['هل يمكن استخدام اسم وهوية المؤسسة؟', 'نعم. النسخة الاحترافية مصممة لتدعم تجربة White-Label بحيث تظهر هوية المؤسسة في الواجهات الرئيسية.'],
            ['هل يمكن البدء بموديولات محددة؟', 'يمكن تحديد نطاق البداية وفق احتياجات المؤسسة، ثم ربط بقية أجزاء الرحلة عند الحاجة.'],
            ['هل التقديم والقبول جزء من نفس الرحلة؟', 'نعم، الفكرة الأساسية أن ينتقل العميل المحتمل من الاستفسار والمتابعة إلى Application وتقييم وقرار دون فقدان السياق.'],
            ['كيف نحدد شكل التنفيذ المناسب؟', 'نبدأ بعرض توضيحي وفهم طريقة العمل الحالية، ثم يتم تحديد الموديولات والتكاملات المطلوبة بما يناسب طريقة التشغيل الفعلية.'],
            ['هل يمكن ربط الحملات بالـLeads؟', 'الهيكل المقترح يدعم تتبع مصدر الـLead وربطه بالحملة أو نقطة التواصل التي جاء منها لقياس الأداء الحقيقي.'],
        ];
        $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
    @endphp
    <section class="bg-background">
        <div class="mx-auto max-w-3xl px-5 py-12 sm:px-6 sm:py-16">
            <p class="text-xs font-semibold tracking-[0.2em] text-sky">قبل أن تبدأ</p>
            <h1 class="mt-2 text-[28px] font-bold leading-[1.25] text-navy sm:text-4xl sm:leading-snug">أسئلة الإدارة عادةً <span class="text-sky">تبدأ من هنا.</span></h1>
            <p class="mt-3 text-sm leading-relaxed text-muted-foreground md:text-base">شكل التنفيذ يعتمد على احتياج المؤسسة، الموديولات المطلوبة، وطريقة التشغيل الحالية. هذه أبرز الأسئلة التي يجيب عليها فريق EduHub بوضوح قبل العرض التوضيحي.</p>
            <div class="mt-8 divide-y rounded-2xl border bg-card">
                @foreach ($questions as [$question, $answer])
                    <details class="group px-5 py-4">
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 font-semibold text-navy">{{ $question }}<i data-lucide="plus" class="size-4 shrink-0 text-sky transition-transform group-open:rotate-45"></i></summary>
                        <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
            <div class="mt-8 rounded-2xl bg-ink p-6 text-center text-primary-foreground sm:p-8">
                <b class="text-lg">لم تجد إجابتك؟</b>
                <p class="mt-2 text-sm text-primary-foreground/75">اكتب لنا عن مؤسستك واحتياجك، ويرد عليك الفريق خلال يوم عمل واحد.</p>
                <a href="{{ url('/#contact') }}"
                    class="{{ $btnBase }} mt-5 h-11 bg-mint px-4 py-2 font-semibold shadow text-mint-foreground hover:bg-mint/90">تواصل مع EduHub<i data-lucide="arrow-left"></i></a>
            </div>
        </div>
    </section>
@endsection
