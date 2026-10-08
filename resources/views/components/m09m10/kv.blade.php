@props(['k', 'muted' => false])
{{-- صف «مفتاح / قيمة» داخل بطاقة. القيمة في الـ slot؛ muted للعناصر المعلقة بين قوسين. --}}
<div {{ $attributes->merge(['class' => 'flex items-start justify-between gap-4 py-2.5 border-b border-[#EEEBE4] text-[13px]']) }}>
    <span class="text-muted shrink-0 max-w-[55%]">{{ $k }}</span>
    <span @class(['text-left', 'font-semibold text-ink' => ! $muted, 'text-muted' => $muted])>{{ $slot }}</span>
</div>
