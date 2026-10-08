{{-- S06 التسجيل والمقاعد (ص 67) --}}
<div class="space-y-4">
    <div class="m11-grid">
        <div class="space-y-4 min-w-0">
            <div class="m11-banner">
                <x-icon name="info" class="w-4 h-4 shrink-0" />
                <span class="text-xs flex-1">{{ __('m11.rows.enrollment.banner') }}</span>
                <a class="sf-btn sf-btn-secondary" href="{{ route('seats.index') }}">{{ __('m11.rows.enrollment.banner_cta') }}</a>
            </div>
            @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.enrollment.card')])
            @include('settings.pages._others')
        </div>
        <aside class="space-y-4">
            @include('settings.pages._aside', ['title' => __('m11.enrollment.conflict_title'), 'text' => __('m11.enrollment.conflict_text')])
            @include('settings.pages._aside', ['title' => __('m11.enrollment.automation_title'), 'text' => __('m11.enrollment.automation_text')])
            @include('settings.pages._aside', ['title' => __('m11.enrollment.finance_title'), 'text' => __('m11.enrollment.finance_text')])
        </aside>
    </div>
</div>
