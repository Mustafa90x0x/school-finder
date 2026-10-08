{{-- S03 قواعد العملاء (ص 64) --}}
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.leads.card')])

        <section class="sf-card overflow-hidden" aria-labelledby="m11-automation">
            <div class="p-5 pb-2">
                <div class="flex items-center justify-between gap-3">
                    <h2 id="m11-automation" class="font-display font-semibold text-base">{{ __('m11.rows.leads.automation_title') }}</h2>
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.rows.leads.automation_add_reason') }}" aria-describedby="m11-automation-why">{{ __('m11.rows.leads.automation_add') }}</button>
                </div>
                <p class="text-xs text-muted mt-1 mb-0">{{ __('m11.rows.leads.automation_hint') }}</p>
                <div class="m11-empty py-6!">
                    <h3>{{ __('m11.rows.leads.automation_empty') }}</h3>
                    <p id="m11-automation-why">{{ __('m11.rows.leads.automation_empty_hint') }}</p>
                </div>
            </div>
            <div class="m11-warn"><x-icon name="alert" class="w-4 h-4 shrink-0" />{{ __('m11.rows.leads.automation_warning') }}</div>
        </section>

        @include('settings.pages._others')
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.aside.leads.limits_title'), 'kv' => collect(__('m11.aside.leads.limits'))->map(fn ($r) => [$r[0], e($r[1])])->all(), 'text' => __('m11.aside.leads.limits_note')])
        @include('settings.pages._aside', ['title' => __('m11.aside.leads.source_title'), 'text' => __('m11.aside.leads.source_text')])
        @include('settings.pages._aside', ['title' => __('m11.aside.leads.assign_title'), 'text' => __('m11.aside.leads.assign_text')])
    </aside>
</div>
