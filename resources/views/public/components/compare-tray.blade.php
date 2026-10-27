@props(['items' => collect(config('sfpublic.branch_names'))->map(fn ($n) => config('sfpublic.org.name_ar').' — '.$n)->values()->all()])
{{-- درج المقارنة العائم: من نوع المؤسسة نفسها، والانتقال إلى شاشة المقارنة.
     فتح المقارنة للضيف — الحفظ يحتاج حسابًا (§7). --}}
<div class="schools-compare-tray" x-data="{ open: false }">
    <div class="max-w-6xl mx-auto px-4 py-2.5 flex items-center gap-3 text-sm">
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm md:hidden shrink-0" @click="open = !open" :aria-expanded="open.toString()">تفاصيل (2) ▾</button>

        <span class="hidden md:flex items-center gap-2 min-w-0 overflow-hidden">
            @foreach ($items as $item)
                <span class="sf-pill whitespace-nowrap overflow-hidden text-ellipsis">{{ $item }}</span>
            @endforeach
            <span class="text-xs text-muted whitespace-nowrap">مقارنة (2) · أضف ثالثة (الحد ٣)</span>
        </span>

        <a href="{{ route('schools.compare') }}" class="sf-btn sf-btn-primary sf-btn-sm ms-auto shrink-0">افتح المقارنة</a>
    </div>

    <div class="md:hidden px-4 pb-2.5" x-show="open" x-cloak>
        <div class="flex flex-col gap-1 items-start">
            @foreach ($items as $item)
                <span class="sf-pill">{{ $item }}</span>
            @endforeach
            <span class="text-xs text-muted">أضف من البحث — الحد ٣</span>
        </div>
    </div>
</div>
