{{-- Team — port of src/routes/index.tsx lines 315-338 (wording is a draft
     awaiting the school's real details). --}}
@php
    $cards = [
        ['search', 'نبدأ من مسار العمل', 'قبل أي إعداد، نجلس مع فريقك ونمشي الرحلة كما تحدث اليوم: من أول سؤال حتى قرار القبول.'],
        ['users', 'نشتغل مع فريقك', 'التجهيز والتدريب والمتابعة تتم مع نفس الأشخاص الذين سيتعاملون مع النظام كل يوم.'],
        ['trending-up', 'نتابع بعد التشغيل', 'أول موسم هو الاختبار الحقيقي؛ نراجع معك الأرقام ونعدّل أي خطوة تتعطل فيها الرحلة.'],
    ];
@endphp
<section data-scroll-reveal id="team" aria-labelledby="team-heading" class="bg-background">
    <div class="mx-auto max-w-6xl px-5 py-14 sm:px-6 sm:py-16">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-xs font-semibold tracking-[0.2em] text-sky">من نحن</p>
            <h2 id="team-heading" class="mt-2 text-[28px] font-bold leading-[1.25] text-navy sm:text-3xl sm:leading-snug">فريق يعمل داخل المدارس،<br class="hidden sm:block"> <span class="text-sky">لا عليها من بعيد.</span></h2>
            <p class="mt-3 text-muted-foreground">بدأ EduHub من يوم عمل حقيقي: استفسارات في قنوات متفرقة، ومقاعد في ملف، وفريق قبول يحاول أن يتذكّر.</p>
        </div>
        <ul class="mt-9 grid gap-5 sm:grid-cols-3">
            @foreach ($cards as [$icon, $title, $text])
                <li class="rounded-2xl border bg-card p-6 shadow-[0_10px_30px_-12px_color-mix(in_oklab,var(--primary)_25%,transparent)]">
                    <span class="grid size-11 place-items-center rounded-xl bg-mint/15 text-navy ring-1 ring-mint/25"><i data-lucide="{{ $icon }}" class="size-5"></i></span>
                    <b class="mt-4 block text-navy">{{ $title }}</b>
                    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
        <p class="mt-6 text-center text-sm text-muted-foreground">اللي يتابع معك هو نفسه من سأل عن مسار مؤسستك من البداية — لا رقمًا في قائمة.</p>
    </div>
</section>
