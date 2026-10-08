{{-- S08 المصادر والإسناد (ص 71). النموذج والنافذة والفوج قرارات معلقة (model_codified=false). --}}
@php
    $badge = '<span class="sf-badge badge-teal">'.e($definitionVersion ? __('m11.rows.attribution.version', ['v' => $definitionVersion]) : __('m11.rows.attribution.version_none')).'</span>';
    $where = [
        [__('m11.attribution.where.0.0'), '<a class="m11-link" href="'.e(route('campaigns.index')).'">'.e(__('m11.attribution.where.0.1')).'</a>'],
        [__('m11.attribution.where.1.0'), '<a class="m11-link" href="'.e(route('leads.index', ['tab' => 'campaigns'])).'">'.e(__('m11.attribution.where.1.1')).'</a>'],
        [__('m11.attribution.where.2.0'), '<a class="m11-link" href="'.e(route('reports.index')).'">'.e(__('m11.attribution.where.2.1')).'</a>'],
    ];
@endphp
<div class="m11-grid">
    <div class="space-y-4 min-w-0">
        @include('settings.pages._rowscard', ['cardTitle' => __('m11.rows.attribution.card'), 'badge' => $badge])
        <section class="sf-card overflow-hidden">
            <div class="p-5">
                <h2 class="font-display font-semibold text-base">{{ __('m11.attribution.impact_title') }}</h2>
                @foreach (__('m11.attribution.impact') as [$k, $v])
                    <div class="m11-row"><div><div class="font-medium text-sm">{{ $k }}</div><div class="text-xs text-muted">{{ $v }}</div></div></div>
                @endforeach
            </div>
            <div class="m11-note"><x-icon name="info" class="w-4 h-4 shrink-0" />{{ __('m11.attribution.impact_note') }}</div>
        </section>
        @include('settings.pages._others')
    </div>
    <aside class="space-y-4">
        @include('settings.pages._aside', ['title' => __('m11.attribution.where_title'), 'kv' => $where])
        @include('settings.pages._aside', ['title' => __('m11.attribution.rule_title'), 'text' => __('m11.attribution.rule_text')])
    </aside>
</div>
