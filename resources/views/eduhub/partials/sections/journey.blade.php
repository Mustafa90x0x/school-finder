{{-- Journey — port of src/routes/index.tsx lines 246-261. --}}
@php
    $steps = [
        ['search', 'اهتمام', 'استفسار أو تفاعل مع المؤسسة.'],
        ['message-square', 'متابعة', 'Lead واضح ومهام لفريقك.'],
        ['file-text', 'تقديم', 'طلب أونلاين ومستندات وتقييم.'],
        ['users', 'قرار', 'قبول ومقاعد ومتابعة النتائج.'],
    ];
@endphp
<section class="mx-auto grid max-w-6xl items-center gap-8 px-5 py-16 sm:px-6 lg:grid-cols-[1fr_3fr] lg:py-20">
    <div>
        <p class="text-xs font-semibold tracking-[0.2em] text-sky">كيف يعمل</p>
        <h2 class="mt-2 text-[28px] font-bold leading-[1.35] text-navy sm:text-3xl">رحلة بسيطة،<br><span class="text-sky">كل خطوة متصلة</span> بما بعدها.</h2>
        <p class="mt-3 text-muted-foreground">بدل أدوات منفصلة، يتحرك ولي الأمر داخل رحلة واضحة، وتتحرك بياناته مع فريقك من أول اهتمام حتى القبول والمتابعة.</p>
    </div>
    <ol class="grid overflow-hidden rounded-3xl border bg-card shadow-[var(--shadow-product)] sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($steps as $i => [$icon, $title, $text])
            <li class="group relative border-b p-7 transition-colors last:border-b-0 hover:bg-soft sm:[&:nth-child(odd)]:border-e lg:border-b-0 lg:border-e lg:last:border-e-0">
                <div class="flex items-center justify-between">
                    <span class="grid size-12 place-items-center rounded-xl bg-background shadow-sm ring-1 ring-border transition-transform duration-300 group-hover:scale-110"><i data-lucide="{{ $icon }}" class="size-5 text-navy"></i></span>
                    <span class="font-mono text-sm font-bold text-sky" dir="ltr">0{{ $i + 1 }}</span>
                </div>
                <div class="mt-6 text-lg font-bold text-navy">{{ $title }}</div>
                <p class="mt-1.5 text-sm leading-relaxed text-muted-foreground">{{ $text }}</p>
            </li>
        @endforeach
    </ol>
</section>
