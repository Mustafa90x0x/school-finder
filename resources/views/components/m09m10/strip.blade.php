@props(['tone' => 'info'])
{{-- شريط معلومة داخل البطاقة (رأس الجدول) أو تنبيه (أسفلها). --}}
<div {{ $attributes->class([
    'flex flex-wrap items-center gap-3 px-5 py-3 text-[13px]',
    'bg-[#FAF8F4] border-b border-[#EEEBE4] text-ink' => $tone === 'info',
    'bg-amber-100 text-amber-700 border-t border-[#F1DDB8]' => $tone === 'warn',
]) }}>
    <x-icon :name="$tone === 'warn' ? 'alert' : 'info'" class="w-4 h-4 shrink-0" />
    <span class="flex-1 min-w-0 leading-relaxed">{{ $slot }}</span>
    @isset($action){{ $action }}@endisset
</div>
