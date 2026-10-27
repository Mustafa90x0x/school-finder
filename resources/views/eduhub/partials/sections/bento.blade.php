{{-- Solutions bento — port of src/routes/index.tsx lines 263-305.
     Each card is a dialog trigger: openDrawer(id) dispatches the page bus
     (eduhub:open-drawer) that the matching drawer listens for. The profile
     card keeps anchor id "institution-profile" and signal id "features". --}}
@php
    $cards = [
        ['inquiries', 'inquiries', 'message-square', 'Leads والاستفسارات', 'كل استفسار من أي قناة يصبح Lead له مالك وخطوة تالية وموعد.', 'sm:col-span-2 sm:row-span-2', true],
        ['admissions', 'admissions', 'file-text', 'القبول', 'من Lead إلى Application ثم قرار، دون فقدان السياق.', 'sm:col-span-2', false],
        ['seats', 'seats', 'users', 'المقاعد', 'السعة والمتاح لكل مرحلة لحظة بلحظة.', '', false],
        ['ads', 'ads', 'megaphone', 'الإعلانات الذكية', 'كل حملة مرتبطة بالـLeads التي صنعتها.', '', false],
        ['features', 'institution-profile', 'building-2', 'ملف المؤسسة', 'صفحة تقنع ولي الأمر قبل أول مكالمة.', '', false],
        ['reports', 'reports', 'bar-chart-3', 'التقارير', 'Funnel واضح من الاهتمام إلى القرار.', '', false],
        ['mobile-app', 'mobile-app', 'bell', 'تطبيق الجوال', 'إشعارات وتحديثات بهوية مؤسستك.', 'sm:col-span-2', false],
    ];
@endphp
<section id="features" aria-labelledby="solutions-heading" class="bg-soft">
    <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-16 lg:py-20">
        <div class="max-w-2xl">
            <p class="text-xs font-semibold tracking-[0.2em] text-sky">الحلول</p>
            <h2 id="solutions-heading" class="mt-2 text-[24px] font-bold leading-[1.35] text-navy sm:text-3xl md:text-4xl">منصة واحدة <span class="text-sky">لكل مرحلة</span> في رحلة القبول.</h2>
            <p class="mt-2 text-sm text-muted-foreground sm:mt-3 sm:text-base">سبع وحدات تعمل معًا، فلا تضيع بيانات ولي الأمر بين أداة وأخرى.</p>
        </div>
        <ul class="mt-8 grid auto-rows-[minmax(140px,auto)] gap-3 sm:mt-10 sm:auto-rows-[minmax(150px,auto)] sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
            @foreach ($cards as [$signal, $anchor, $icon, $title, $text, $span, $hero])
                <li id="{{ $anchor }}" {{ $span ? "class=\"{$span}\"" : '' }}>
                    <button type="button" aria-haspopup="dialog" x-on:click="openDrawer('{{ $signal }}')"
                        class="bento-card group flex h-full w-full flex-col justify-between rounded-2xl border p-5 text-start transition-shadow hover:shadow-[var(--shadow-product)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky/60 sm:rounded-3xl sm:p-7 md:p-8 {{ $hero ? 'border-primary-foreground/10 bg-ink text-primary-foreground' : 'border-border bg-card' }}">
                        <span class="grid size-12 place-items-center rounded-xl ring-1 transition-colors sm:size-14 sm:rounded-2xl {{ $hero ? 'bg-mint/15 text-mint ring-mint/30' : 'bg-soft text-navy ring-border group-hover:bg-mint/15 group-hover:ring-mint/25' }}"><i data-lucide="{{ $icon }}" class="size-5 sm:size-6"></i></span>
                        <div class="mt-6 sm:mt-8">
                            <h3 class="font-heading font-bold {{ $hero ? 'text-xl text-primary-foreground sm:text-2xl md:text-3xl' : 'text-base text-navy sm:text-lg' }}">{{ $title }}</h3>
                            <p class="mt-1.5 text-sm leading-relaxed sm:mt-2 {{ $hero ? 'max-w-sm text-primary-foreground/75' : 'text-muted-foreground' }}">{{ $text }}</p>
                            <span class="mt-4 inline-flex items-center gap-1 text-sm font-semibold sm:mt-5 {{ $hero ? 'text-mint' : 'text-sky' }}">اكتشف المزيد<i data-lucide="arrow-left" class="size-4 transition-transform group-hover:-translate-x-1"></i></span>
                        </div>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>
</section>
