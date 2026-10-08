{{-- White-label section — port of WhiteLabelSection (src/components/white-label-drawer.tsx
     lines 110-133). The "اكتشف النظام الخاص" trigger opens the white-label drawer,
     which is mounted separately with the other drawers. --}}
@php
    $items = [
        ['palette', 'شعار مؤسستك', 'هوية تظهر في الواجهة الأساسية.'],
        ['sparkles', 'ألوانك', 'تجربة متسقة مع العلامة.'],
        ['globe', 'واجهة مؤسسية', 'لغة وتصميم يخصان المؤسسة.'],
        ['code-2', 'نماذجك', 'تواصل وتقديم باسم المؤسسة.'],
        ['mail', 'إشعاراتك', 'رسائل تصل بنفس الهوية.'],
        ['shield-check', 'تقاريرك', 'رؤية إدارية موحدة.'],
        ['users', 'تطبيق الجوال', 'امتداد لهوية المؤسسة.'],
        ['layers', 'رحلة واحدة', 'من أول تواصل حتى القبول.'],
    ];
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
@endphp
<section data-scroll-reveal id="white-label" aria-labelledby="white-label-heading" class="closing-section bg-ink text-primary-foreground">
    <div class="mx-auto grid max-w-6xl items-start gap-10 px-5 py-16 sm:px-6 lg:grid-cols-[1fr_2fr] lg:gap-16 lg:py-24">
        <div class="min-w-0">
            <p class="text-start text-xs font-semibold text-mint" dir="ltr">White-Label</p>
            <h2 id="white-label-heading" class="mt-4 text-[30px] font-bold leading-snug sm:text-4xl lg:text-5xl">نظام <span class="text-mint">باسم مؤسستك.</span></h2>
            <p class="mt-6 text-base text-primary-foreground/80">المنصة تعمل خلف هوية مؤسستك، بحيث يرى ولي الأمر مؤسستك وهويتها أولًا — لا اسم التقنية التي تشغّل التجربة.</p>
            <p class="mt-5 text-sm text-primary-foreground/70">اسم واحد في الواجهة والنماذج والرسائل، ورحلة قبول متصلة يديرها فريقك.</p>
            <div class="mt-8">
                <button type="button" aria-haspopup="dialog" x-on:click="openDrawer('white-label')"
                    class="{{ $btnBase }} h-12 bg-mint px-4 py-2 shadow text-mint-foreground hover:bg-mint/90">اكتشف النظام الخاص<i data-lucide="arrow-left"></i></button>
            </div>
        </div>
        <div class="grid min-w-0 gap-x-8 sm:grid-cols-2 lg:gap-x-10">
            @foreach ($items as $i => [$icon, $title, $text])
                <article class="flex min-w-0 items-center gap-4 border-b border-primary-foreground/15 py-6 lg:py-7">
                    <span aria-hidden="true" class="text-xs font-medium text-primary-foreground/50" dir="ltr">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-lg font-semibold">{{ $title }}</h3>
                        <p class="mt-1 text-sm text-primary-foreground/70">{{ $text }}</p>
                    </div>
                    <span class="grid size-12 shrink-0 place-items-center rounded-lg border border-mint/20 bg-ink-2 text-mint"><i data-lucide="{{ $icon }}" class="size-6"></i></span>
                </article>
            @endforeach
        </div>
    </div>
</section>
