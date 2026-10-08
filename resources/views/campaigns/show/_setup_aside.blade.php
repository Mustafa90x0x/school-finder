{{-- العمود الجانبي للإعداد: قواعد التعديل · حالة التشغيل · الوجهة. --}}
<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-rules">
    <h2 id="m07-rules" class="text-[15px] font-semibold font-display">{{ __('m07.show.rules_title') }}</h2>
    <p class="mt-2 text-xs text-muted leading-relaxed">{{ __('m07.show.rules_body') }}</p>
</section>

<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-run">
    <h2 id="m07-run" class="text-[15px] font-semibold font-display">{{ __('m07.show.run_title') }}</h2>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex items-center justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.run_status') }}</dt><dd><span class="sf-badge badge-{{ $state['color'] }}">{{ $state['label'] }}</span></dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.run_reason') }}</dt><dd class="text-end {{ $state['reason'] ? 'font-semibold text-red-700' : 'text-muted' }}">{{ $state['reason'] ?? __('m07.show.run_reason_none') }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.run_end') }}</dt><dd class="font-semibold text-end">{{ $c->end_at?->translatedFormat('j F Y') ?? '—' }}</dd></div>
    </dl>
    <p class="mt-2 border-t border-line pt-3 text-xs text-muted leading-relaxed">{{ __('m07.show.run_note') }}</p>
</section>

@php
    $pathModule = ['visit' => 'M03', 'inquiry' => 'M12', 'application' => 'M04', 'event' => 'M06'][$c->outcome] ?? null;
    $pathUrl = match ($c->outcome) {
        'visit' => route('visits.index', ['tab' => 'availability']),
        'application' => route('applications.index'),
        default => null,
    };
@endphp
<section class="sf-card px-5 py-[18px]" aria-labelledby="m07-dest">
    <h2 id="m07-dest" class="text-[15px] font-semibold font-display">{{ __('m07.show.dest_title') }}</h2>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.dest_page') }}</dt>
            <dd class="text-end"><a class="font-semibold text-primary-700 hover:underline" href="{{ route('organization.index', ['tab' => 'publish']) }}">{{ __('m07.show.dest_page_v') }}</a></dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.dest_cta') }}</dt><dd class="font-semibold text-end">{{ $c->cta ? __('messages.campaigns.ctas.' . $c->cta) : '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.dest_path') }}</dt>
            <dd class="text-end">
                @if ($pathModule)
                    @php $moduleLabel = __('messages.module.' . $pathModule); $label = $pathEnabled ? __('m07.show.dest_path_on', ['module' => $moduleLabel]) : __('m07.show.dest_path_off', ['module' => $moduleLabel]); @endphp
                    @if ($pathUrl)
                        <a class="font-semibold {{ $pathEnabled ? 'text-primary-700' : 'text-red-700' }} hover:underline" href="{{ $pathUrl }}">{{ $label }}</a>
                    @else
                        <span class="font-semibold {{ $pathEnabled ? 'text-primary-700' : 'text-red-700' }}">{{ $label }}</span>
                    @endif
                @else
                    —
                @endif
            </dd></div>
    </dl>
</section>
