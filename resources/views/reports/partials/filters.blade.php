@php
/*
 * شريط المرشحات (التصميم: الفرع · الصف · الحملة · المرحلة · العام · المصدر · المسؤول · الفترة).
 * الحقيقية منها (الفرع/الحملة/العام/الفترة) تفتح قائمة وتُرشّح داخل نطاق المستخدم؛
 * غير المبنية أو غير المنطبقة على الشاشة تظهر معطّلة بسبب مكتوب.
 */
$base = ['tab' => $tab] + $currentQuery;
$link = function (array $over) use ($base) {
    $q = array_merge($base, $over);
    if (isset($over['period']) && $over['period'] !== 'custom') {
        unset($q['from'], $q['to']);
    }
    if (($q['period'] ?? null) === 'all') {
        unset($q['period']);
    }

    return route('reports.index', array_filter($q, fn ($v) => $v !== null));
};
$applies = fn (string $dim) => in_array($dim, $dimensions, true);
$naReason = fn (string $dim) => __('m08.filters.not_applicable', ['reason' => __('m08.filters.na.'.$dim)]);

$branchName = $filters['branch'] ? optional($options['branches']->firstWhere('id', $filters['branch']))->name : null;
$campaignName = $filters['campaign'] ? optional($options['campaigns']->firstWhere('id', $filters['campaign']))->name : null;
$yearName = $filters['year'] ? optional($options['years']->firstWhere('id', $filters['year']))->name : null;
$periodLabel = \App\Support\ReportScreen::periodLabel($filters);

$stampKey = match ($tab) {
    'funnel' => 'cohort',
    'capacity' => 'snapshot',
    default => 'events',
};
$computedAt = $data['computed_at'] ?? now();
@endphp

<div class="pt-4 pb-3 flex flex-wrap items-center gap-2" aria-label="{{ __('m08.filters.period') }}">
    {{-- الفرع --}}
    @include('reports.partials.chip-menu', [
        'label' => $branchName ?? __('m08.filters.branch'),
        'active' => $branchName !== null,
        'items' => collect([['label' => __('m08.filters.all_branches'), 'url' => $link(['branch' => null]), 'on' => ! $filters['branch']]])
            ->merge($options['branches']->map(fn ($b) => ['label' => $b->name, 'url' => $link(['branch' => $b->id]), 'on' => $filters['branch'] === $b->id])),
    ])

    <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" aria-describedby="m08-why-notbuilt">{{ __('m08.filters.grade') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>

    {{-- الحملة --}}
    @if ($applies('campaign'))
        @include('reports.partials.chip-menu', [
            'label' => $campaignName ?? __('m08.filters.campaign'),
            'active' => $campaignName !== null,
            'items' => collect([['label' => __('m08.filters.all_campaigns'), 'url' => $link(['campaign' => null]), 'on' => ! $filters['campaign']]])
                ->merge($options['campaigns']->map(fn ($c) => ['label' => $c->name, 'url' => $link(['campaign' => $c->id]), 'on' => $filters['campaign'] === $c->id])),
        ])
    @else
        <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" title="{{ $naReason('campaign') }}">{{ __('m08.filters.campaign') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    @endif

    <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" aria-describedby="m08-why-notbuilt">{{ __('m08.filters.stage') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>

    {{-- العام --}}
    @if ($applies('year'))
        @include('reports.partials.chip-menu', [
            'label' => $yearName ? __('m08.filters.year_value', ['name' => $yearName]) : __('m08.filters.year'),
            'active' => $yearName !== null,
            'items' => collect([['label' => __('m08.filters.all_years'), 'url' => $link(['year' => null]), 'on' => ! $filters['year']]])
                ->merge($options['years']->map(fn ($y) => ['label' => $y->name, 'url' => $link(['year' => $y->id]), 'on' => $filters['year'] === $y->id])),
        ])
    @else
        <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" title="{{ $naReason('year') }}">{{ __('m08.filters.year') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    @endif

    <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" aria-describedby="m08-why-notbuilt">{{ __('m08.filters.source') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" aria-describedby="m08-why-notbuilt">{{ __('m08.filters.assignee') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>

    {{-- الفترة: فترات نسبية جاهزة (تُحفظ نسبية) أو مخصّصة --}}
    @if ($applies('period'))
        <div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
            <button type="button" class="sf-chip {{ $filters['period'] !== 'all' ? 'sf-chip-active' : '' }}" :aria-expanded="open.toString()" aria-haspopup="true" @click="open = ! open">
                {{ __('m08.filters.period_value', ['value' => $periodLabel]) }} <x-icon name="chevron-down" class="w-3.5 h-3.5" />
            </button>
            <div x-show="open" x-cloak class="absolute z-30 mt-1 w-72 sf-card p-2 shadow-pop" style="display:none">
                @foreach (['all', 'this_month', 'last_30', 'last_90', 'this_year'] as $p)
                    <a href="{{ $link(['period' => $p]) }}" class="sf-menu-item {{ $filters['period'] === $p ? 'is-on' : '' }}">{{ __('m08.periods.'.$p) }}</a>
                @endforeach
                <form method="GET" action="{{ route('reports.index') }}" class="mt-2 border-t border-line pt-2 space-y-2">
                    @foreach (array_diff_key($base, array_flip(['period', 'from', 'to'])) as $k => $v)
                        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                    @endforeach
                    <input type="hidden" name="period" value="custom">
                    <p class="text-xs font-semibold">{{ __('m08.periods.custom') }}</p>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label for="m08-from" class="sf-label">{{ __('m08.filters.from') }}</label>
                            <input id="m08-from" type="date" name="from" class="sf-input w-full" value="{{ $filters['from'] }}" required>
                        </div>
                        <div>
                            <label for="m08-to" class="sf-label">{{ __('m08.filters.to') }}</label>
                            <input id="m08-to" type="date" name="to" class="sf-input w-full" value="{{ $filters['to'] }}" required>
                        </div>
                    </div>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm w-full">{{ __('m08.actions.apply') }}</button>
                </form>
            </div>
        </div>
    @else
        <button type="button" class="sf-chip m08-chip-off" aria-disabled="true" title="{{ $naReason('period') }}">{{ __('m08.filters.period') }} <x-icon name="chevron-down" class="w-3.5 h-3.5" /></button>
    @endif

    @if ($currentQuery !== [])
        <a href="{{ route('reports.index', ['tab' => $tab]) }}" class="text-xs text-primary-700 hover:underline px-1">{{ __('m08.actions.clear') }}</a>
    @endif

    <span class="basis-full text-xs text-muted">{{ __('m08.stamp.'.$stampKey) }} · {{ __('m08.stamp.updated', ['time' => __('m08.stamp.today_at', ['time' => $computedAt->format('H:i')])]) }}</span>

    @if ($savedReport)
        <span class="basis-full text-xs font-semibold text-primary-700">{{ __('m08.filters.saved_banner', ['name' => $savedReport->name]) }}</span>
    @endif
    @if ($outOfScope)
        <span class="basis-full text-xs text-amber-700" role="status">{{ __('m08.filters.saved_out_of_scope') }}</span>
    @endif
    <span class="basis-full text-xs text-muted leading-relaxed">{{ __('m08.filters.real') }}</span>
    <span id="m08-why-notbuilt" class="basis-full text-xs text-muted leading-relaxed">{{ __('m08.filters.not_built') }}</span>
</div>
