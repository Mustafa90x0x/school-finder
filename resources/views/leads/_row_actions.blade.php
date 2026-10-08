{{--
    إجراءات صف الفرصة (PDF ص 4): «إسناد لي» و«بدء طلب تقديم» — والمعطّل يُكتب سببه في سطر واحد:
    «ممنوع الآن — إسناد لي: مُسندة إلى … · بدء طلب تقديم: المرحلة «…»».
    الأسباب من LeadListService (القاعدة نفسها التي يطبقها الخادم في LeadActionController).

    @param \App\Models\Opportunity $lead
    @param bool $canRecord
    @param bool $canApply
--}}
@php
    $assignWhy = \App\Services\LeadListService::assignToMeBlocker($lead, auth()->user(), $canRecord);
    $applyWhy = \App\Services\LeadListService::startApplicationBlocker($lead, $canApply);
    $denied = collect([
        __('m02.list.assign_me') => $assignWhy,
        __('m02.list.start_application') => $applyWhy,
    ])->filter()->map(fn ($why, $label) => $label.': '.$why);
@endphp

<div class="flex flex-wrap items-center gap-1.5">
    @if ($assignWhy === null)
        <form method="POST" action="{{ route('leads.assign_me', $lead) }}">
            @csrf
            <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m02.list.assign_me') }}</button>
        </form>
    @else
        <x-action-button variant="secondary" size="sm" :disabled="true" :reason="$assignWhy" reason-display="hidden">{{ __('m02.list.assign_me') }}</x-action-button>
    @endif

    @if ($applyWhy === null)
        <form method="POST" action="{{ route('leads.application.start', $lead) }}">
            @csrf
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m02.list.start_application') }}</button>
        </form>
    @else
        <x-action-button size="sm" :disabled="true" :reason="$applyWhy" reason-display="hidden">{{ __('m02.list.start_application') }}</x-action-button>
    @endif
</div>
@if ($denied->isNotEmpty())
    <p class="mt-1 text-[11px] text-muted leading-snug">{{ __('messages.ui.blocked_prefix') }} — {{ $denied->implode(' · ') }}</p>
@endif
