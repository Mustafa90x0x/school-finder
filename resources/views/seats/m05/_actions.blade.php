{{-- أزرار رأس الشاشة لكل تبويب (لوحة التصميم M05). كل زر يعمل فعلاً أو معطّل بسبب ظاهر. --}}
@php
    $exportWhy = $canExport ? null : __('m05.why.no_export');
    $recordWhy = $canRecord ? null : __('m05.why.no_record');
    $financeWhy = $canFinance ? null : __('m05.why.no_finance');
    $exportUrl = route('seats.export', array_filter([
        'tab' => $tab, 'year' => $filterYear, 'branch' => $filterBranch, 'stage' => $filterStage, 'view' => request('view'),
    ]));
@endphp

@if ($tab === 'capacity')
    @if ($canExport)
        <a href="{{ $exportUrl }}" class="sf-btn sf-btn-secondary">{{ __('m05.export_btn') }}</a>
    @else
        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $exportWhy }}" aria-describedby="m05-why-export">{{ __('m05.export_btn') }}</button>
        <span id="m05-why-export" class="sr-only">{{ $exportWhy }}</span>
    @endif
    <div x-data="{ edit: false }" x-on:sf-m05-edit.window="edit = $event.detail.edit">
        <button type="button" class="sf-btn sf-btn-secondary"
                @if (! $canRecord || $matrix['rows']->isEmpty()) disabled title="{{ $recordWhy ?? __('m05.matrix.why_empty') }}" @endif
                @click="$dispatch('sf-m05-edit-toggle')"
                x-text="edit ? @js(__('m05.matrix.edit_done')) : @js(__('m05.matrix.edit'))">{{ __('m05.matrix.edit') }}</button>
    </div>
@elseif ($tab === 'reservations')
    @if ($canExport)
        <a href="{{ $exportUrl }}" class="sf-btn sf-btn-secondary">{{ __('m05.export_btn') }}</a>
    @else
        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $exportWhy }}">{{ __('m05.export_btn') }}</button>
    @endif
    @php $holdWhy = $recordWhy ?? ($holds['holdable']->isEmpty() ? __('m05.holds.why.none_holdable') : null); @endphp
    <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-m05-hold-new')"
            @if ($holdWhy) disabled title="{{ $holdWhy }}" aria-describedby="m05-why-hold" @endif>
        <x-icon name="plus" class="w-4 h-4" />{{ __('m05.holds.new') }}
    </button>
    @if ($holdWhy)<span id="m05-why-hold" class="sr-only">{{ $holdWhy }}</span>@endif
@elseif ($tab === 'fees')
    @php
        $sel = $fees['selected'];
        $approveWhy = $financeWhy
            ?? (! $sel ? __('m05.fees.why.no_version')
            : (! $sel->isDraft() ? __('m05.fees.why.already_approved')
            : ($fees['gaps'] ? __('m05.fees.why.gaps', ['gaps' => implode(' · ', $fees['gaps'])]) : null)));
        $publishWhy = $financeWhy
            ?? (! $sel ? __('m05.fees.why.no_version')
            : ($sel->isDraft() ? __('m05.fees.why.publish_needs_approved')
            : ($sel->status === 'superseded' ? __('m05.fees.why.superseded')
            : ($sel->isPublished() ? __('m05.fees.why.already_published') : null))));
    @endphp
    <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-m05-fee-new')"
            @if ($recordWhy) disabled title="{{ $recordWhy }}" @endif>
        <x-icon name="plus" class="w-4 h-4" />{{ __('m05.fees.new_version') }}
    </button>
    @if ($approveWhy)
        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $approveWhy }}" aria-describedby="m05-why-approve">{{ __('m05.fees.approve') }}</button>
        <span id="m05-why-approve" class="sr-only">{{ $approveWhy }}</span>
    @else
        <form method="POST" action="{{ route('seats.fee_schedules.approve', $sel) }}">
            @csrf
            <input type="hidden" name="lock_version" value="{{ $sel->lock_version }}">
            <button type="submit" class="sf-btn sf-btn-secondary">{{ __('m05.fees.approve') }}</button>
        </form>
    @endif
    @if ($publishWhy)
        <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ $publishWhy }}" aria-describedby="m05-why-publish">{{ __('m05.fees.publish') }}</button>
        <span id="m05-why-publish" class="sr-only">{{ $publishWhy }}</span>
    @else
        <form method="POST" action="{{ route('seats.fee_schedules.publish', $sel) }}">
            @csrf
            <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.fees.publish') }}</button>
        </form>
    @endif
@else
    <a href="#m05-impact" class="sf-btn sf-btn-secondary">{{ __('m05.discounts.review_impact') }}</a>
    @php $linkWhy = $financeWhy ?? ($discounts['approvedRules']->isEmpty() ? __('m05.discounts.why.no_approved') : null); @endphp
    <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-m05-link')"
            @if ($linkWhy) disabled title="{{ $linkWhy }}" aria-describedby="m05-why-link" @endif>{{ __('m05.discounts.link') }}</button>
    @if ($linkWhy)<span id="m05-why-link" class="sr-only">{{ $linkWhy }}</span>@endif
    <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-m05-rule', { id: null })"
            @if ($recordWhy) disabled title="{{ $recordWhy }}" @endif>
        <x-icon name="plus" class="w-4 h-4" />{{ __('m05.discounts.add') }}
    </button>
@endif
