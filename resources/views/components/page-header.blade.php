@props([
    'title' => '',
    'subtitle' => null,
])

{{-- عنوان الصفحة: h1 واحد لكل صفحة (فحص الوصولية الأول في ملف التسليم). الأزرار في الطرف المقابل. --}}
<div {{ $attributes->merge(['class' => 'px-4 lg:px-8 pt-6 lg:pt-8 pb-4']) }}>
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl lg:text-[2rem] font-bold font-display leading-tight">{{ $title }}</h1>
                @isset($badge){{ $badge }}@endisset
            </div>
            @if ($subtitle)
                <p class="text-sm text-muted mt-1.5">{{ $subtitle }}</p>
            @endif
        </div>
        @if (isset($actions))
            <div class="flex flex-wrap items-center gap-2 shrink-0 max-w-full">
                {{ $actions }}
            </div>
        @endif
    </div>

    {{-- طبقة التنقل الثانية: تبويبات الموديول تحت عنوان الصفحة مباشرة (ملف التسليم ص 8). --}}
    @if (isset($tabs))
        <div class="mt-5">
            {{ $tabs }}
        </div>
    @endif
</div>
