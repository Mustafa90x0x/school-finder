@php
/*
 * الإسناد (ملف التسليم ص 6): لا تُعرض أرقام الحملات في التقارير بلا ثلاثة معاً —
 * نموذج الإسناد، ونافذته، وإصدار التعريف. ما لم يُعتمد يظهر بين [ ] ولا يُفترض.
 */
$attr = config('schoolfinder.attribution');
$pending = '[ ' . __('messages.reports.attribution.pending') . ' ]';
$parts = [
    __('messages.reports.attribution.model') => ($attr['model_codified'] ?? false) ? __('messages.reports.attribution.model_manual') : $pending,
    __('messages.reports.attribution.window') => ($attr['model_codified'] ?? false) && ! empty($attr['window_days'])
        ? __('messages.reports.attribution.window_days', ['days' => $attr['window_days']])
        : $pending,
    __('messages.reports.attribution.version') => ! empty($attr['definition_version']) ? $attr['definition_version'] : $pending,
];
@endphp

<section class="sf-card p-4" aria-label="{{ __('messages.reports.attribution.title') }}">
    <h2 class="text-sm font-semibold font-display">{{ __('messages.reports.attribution.title') }}</h2>
    <dl class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3">
        @foreach ($parts as $label => $value)
            <div class="rounded-lg bg-background px-3 py-2">
                <dt class="text-[11px] text-muted">{{ $label }}</dt>
                <dd class="mt-0.5 text-sm font-semibold {{ str_starts_with($value, '[') ? 'text-amber-700' : 'text-ink' }}">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="mt-3 text-xs text-muted">{{ __('messages.reports.attribution.hint') }}</p>
</section>
