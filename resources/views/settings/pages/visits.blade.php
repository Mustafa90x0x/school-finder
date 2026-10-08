{{-- S05 قواعد الزيارة (ص 66) --}}
<div class="space-y-4">
    <div class="m11-grid">
        <div class="space-y-4 min-w-0">
            <div class="m11-banner">
                <x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="text-xs flex-1">{{ __('m11.rows.visits.banner') }}</span>
                <a class="sf-btn sf-btn-secondary" href="{{ route('visits.index', ['tab' => 'availability']) }}">{{ __('m11.rows.visits.banner_cta') }}</a>
            </div>
            @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.visits.card')])
            @include('settings.pages._others')
        </div>
        <aside class="space-y-4">
            @php $avail = '<a class="m11-link" href="'.e(route('visits.index', ['tab' => 'availability'])).'">'.e(__('m11.visits.not_here_link')).'</a>'; @endphp
            @include('settings.pages._aside', ['title' => __('m11.visits.not_here_title'), 'kv' => collect(__('m11.visits.not_here'))->map(fn ($k) => [$k, $avail])->all()])
            @include('settings.pages._aside', ['title' => __('m11.visits.fixed_title'), 'text' => __('m11.visits.fixed_text')])
            @include('settings.pages._aside', ['title' => __('m11.visits.reminders_title'), 'text' => __('m11.visits.reminders_text')])
        </aside>
    </div>
</div>
