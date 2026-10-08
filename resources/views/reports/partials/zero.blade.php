{{-- «صفر نتائج في هذا النطاق» — منفصلة عن «البيانات لم تصل بعد». --}}
<div class="m08-empty">
    <span class="text-muted flex"><x-icon name="chart" class="w-6 h-6" /></span>
    <h2 class="font-display">{{ __('m08.states.zero_title') }}</h2>
    <p>{{ $hint ?? __('m08.states.zero_hint', ['filters' => $scopeLabel]) }}</p>
</div>
