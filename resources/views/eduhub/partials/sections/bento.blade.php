{{-- Solutions bento — port of src/routes/index.tsx lines 263-305.
     Each card is a dialog trigger: openDrawer(id) dispatches the page bus
     (eduhub:open-drawer) that the matching drawer listens for. The profile
     card keeps anchor id "institution-profile" and signal id "features". --}}
@php
    $cards = [
        ['features', 'inquiries', 'message-square', 'Leads والاستفسارات', 'كل استفسار من أي قناة يصبح Lead له مالك وخطوة تالية وموعد.', 'lg:col-span-2 lg:row-span-2', true],
        ['admissions', 'admissions', 'file-text', 'القبول', 'من Lead إلى Application ثم قرار، دون فقدان السياق.', 'lg:col-span-2', false],
        ['seats', 'seats', 'users', 'المقاعد', 'السعة والمتاح لكل مرحلة لحظة بلحظة.', '', false],
        ['ads', 'ads', 'megaphone', 'الإعلانات الذكية', 'كل حملة مرتبطة بالـLeads التي صنعتها.', '', false],
        ['features', 'institution-profile', 'building-2', 'ملف المؤسسة', 'صفحة تقنع ولي الأمر قبل أول مكالمة.', '', false],
        ['reports', 'reports', 'bar-chart-3', 'التقارير', 'Funnel واضح من الاهتمام إلى القرار.', '', false],
        ['mobile-app', 'mobile-app', 'bell', 'تطبيق الجوال', 'إشعارات وتحديثات بهوية مؤسستك.', 'lg:col-span-2', false],
    ];
@endphp
<section id="features" aria-labelledby="solutions-heading" class="bg-soft">
    <div class="mx-auto max-w-6xl px-5 py-16 sm:px-6 lg:py-20">
        <div class="max-w-2xl">
            <p class="text-xs font-semibold tracking-[0.2em] text-sky">الحلول</p>
            <h2 id="solutions-heading" class="mt-2 text-[28px] font-bold leading-[1.35] text-navy sm:text-4xl">منصة واحدة <span class="text-sky">لكل مرحلة</span> في رحلة القبول.</h2>
            <p class="mt-3 text-muted-foreground">سبع وحدات تعمل معًا، فلا تضيع بيانات ولي الأمر بين أداة وأخرى.</p>
        </div>
        <ul class="mt-10 grid auto-rows-[minmax(150px,auto)] gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($cards as [$signal, $anchor, $icon, $title, $text, $span, $hero])
                <li id="{{ $anchor }}" {{ $span ? "class=\"{$span}\"" : '' }}>
                    <button type="button" aria-haspopup="dialog" x-on:click="openDrawer('{{ $signal }}')"
                        class="bento-card group flex h-full w-full flex-col justify-between rounded-3xl border p-7 text-start transition-shadow hover:shadow-[var(--shadow-product)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky/60 sm:p-8 {{ $hero ? 'border-primary-foreground/10 bg-ink text-primary-foreground' : 'border-border bg-card' }}">
                        <span class="grid size-14 place-items-center rounded-2xl ring-1 transition-colors {{ $hero ? 'bg-mint/15 text-mint ring-mint/30' : 'bg-soft text-navy ring-border group-hover:bg-mint/15 group-hover:ring-mint/25' }}"><i data-lucide="{{ $icon }}" class="size-6"></i></span>
                        <div class="mt-8">
                            <h3 class="font-heading font-bold {{ $hero ? 'text-2xl text-primary-foreground sm:text-3xl' : 'text-lg text-navy' }}">{{ $title }}</h3>
                            <p class="mt-2 text-sm leading-relaxed {{ $hero ? 'max-w-sm text-primary-foreground/75' : 'text-muted-foreground' }}">{{ $text }}</p>
                            <span class="mt-5 inline-flex items-center gap-1 text-sm font-semibold {{ $hero ? 'text-mint' : 'text-sky' }}">اكتشف المزيد<i data-lucide="arrow-left" class="size-4 transition-transform group-hover:-translate-x-1"></i></span>
                        </div>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>
</section>
