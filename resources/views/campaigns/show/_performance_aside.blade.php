{{-- العمود الجانبي للأداء: الإسناد · ما يقرؤه القبول · ما تحدّده الباقة وما لا تحدّده. --}}
@php
    $attr = config('schoolfinder.attribution');
    $rows = fn (array $items) => $items;
@endphp
<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-attr-title">
    <h2 id="m07-attr-title" class="text-[15px] font-semibold font-display">{{ __('m07.show.attr_title') }}</h2>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.attr_model') }}</dt><dd class="font-semibold text-end">{{ __('m07.show.attr_model_pending') }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.attr_window') }}</dt><dd class="font-semibold text-end">{{ __('m07.show.attr_window_pending') }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.attr_version') }}</dt><dd class="font-semibold text-end">{{ filled($attr['definition_version'] ?? null) ? $attr['definition_version'] : __('m07.show.attr_version_pending') }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.attr_unattributed') }}</dt><dd class="font-semibold text-end">{{ $perf['unattributed_in_period'] === null ? '—' : Number::format($perf['unattributed_in_period']) }}</dd></div>
    </dl>
    <p class="mt-2 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('m07.show.attr_note') }}</p>
</section>

<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-adm-title">
    <h2 id="m07-adm-title" class="text-[15px] font-semibold font-display">{{ __('m07.show.adm_title') }}</h2>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex justify-between gap-4 py-2.5">
            <dt class="text-muted">{{ __('m07.show.adm_leads') }}</dt>
            <dd class="text-end"><a class="font-semibold text-primary-700 hover:underline" href="{{ route('leads.index', ['tab' => 'all', 'campaign' => $c->id]) }}">{{ __('m07.show.adm_leads_value', ['n' => $perf['admissions']['leads']]) }}</a></dd>
        </div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.adm_overdue') }}</dt><dd class="font-semibold text-end">{{ Number::format($perf['admissions']['overdue_followups']) }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.adm_applied') }}</dt><dd class="font-semibold text-end">{{ Number::format($perf['admissions']['reached_application']) }}</dd></div>
    </dl>
    <a href="{{ route('leads.index', ['tab' => 'campaigns']) }}" class="sf-btn sf-btn-secondary mt-3 w-full justify-center">{{ __('m07.show.adm_open') }}</a>
</section>

<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-scope-title">
    <h2 id="m07-scope-title" class="text-[15px] font-semibold font-display">{{ __('m07.show.scope_title') }}</h2>
    {{-- القيمة في سطر واحد كما في التصميم: التسمية لا تلتف وتأخذ عرضها، والقيمة تأخذ الباقي محاذاةً للطرف المقابل --}}
    <dl class="mt-1.5 divide-y divide-line text-[13px]">
        @foreach (['pkg', 'leads', 'limits', 'channels'] as $k)
            <div class="flex items-start justify-between gap-3 py-2"><dt class="text-muted whitespace-nowrap">{{ __('m07.show.scope_' . $k) }}</dt><dd class="font-semibold text-end">{{ __('m07.show.scope_' . $k . '_v') }}</dd></div>
        @endforeach
    </dl>
    <p class="mt-3 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('m07.show.scope_note') }}</p>
</section>
