<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('messages.reports.kpi_leads')" :value="Number::format($data['leads'])" icon="users" :hint="__('messages.reports.kpi_leads_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_pipeline')" :value="Number::format($data['pipeline'])" icon="activity" :hint="__('messages.reports.kpi_pipeline_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_applied')" :value="Number::format($data['applied'])" icon="document-text" :hint="__('messages.reports.kpi_applied_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_enrolled')" :value="Number::format($data['enrolled'])" icon="check" :hint="__('messages.reports.kpi_enrolled_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_visits')" :value="Number::format($data['visits_scheduled'])" icon="calendar" :hint="__('messages.reports.kpi_visits_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_attributed')" :value="Number::format($data['attributed'])" icon="target" :hint="__('messages.reports.kpi_attributed_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_unattributed')" :value="Number::format($data['unattributed'])" icon="grid" :hint="__('messages.reports.kpi_unattributed_hint')" />
    <x-stat-card :label="__('messages.reports.kpi_campaigns')" :value="Number::format($data['active_campaigns'])" icon="megaphone" :hint="__('messages.reports.kpi_campaigns_hint')" />
</div>

<div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
    <x-card :title="__('messages.reports.pipeline_title')">
        @if ($data['stages'] === [])
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="activity" />
        @else
            <div class="space-y-3">
                @foreach ($data['stages'] as $key => $total)
                    @php
                        $max = max(array_values($data['stages']) ?: [1]);
                        $pct = $max ? (int) round(($total / $max) * 100) : 0;
                        $cfg = \App\Services\OpportunityService::stages()[$key] ?? [];
                        $terminal = (bool) ($cfg['terminal'] ?? false);
                    @endphp
                    <div class="flex items-center gap-3">
                        <span class="w-32 shrink-0 text-xs font-medium text-ink">
                            {{ \App\Services\OpportunityService::stageLabel($key) }}
                            @if ($terminal)
                                <span class="text-[10px] text-muted">({{ __('messages.reports.terminal_note') }})</span>
                            @endif
                        </span>
                        <div class="h-5 flex-1 rounded-md bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-md transition-all" style="width: {{ $pct }}%; background-color: var(--color-{{ $cfg['color'] ?? 'gray' }}-500);"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right text-sm font-semibold bidi-ltr">{{ Number::format($total) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>

    <x-card :title="__('messages.reports.sources_leads')">
        @if (empty($data['sources']))
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="users" />
        @else
            <div class="space-y-3">
                @foreach ($data['sources'] as $source)
                    @php $max = max(array_column($data['sources'], 'count') ?: [1]); @endphp
                    <div class="flex items-center gap-3">
                        <span class="w-32 shrink-0 text-xs font-medium text-ink">{{ $source['label'] }}</span>
                        <div class="h-4 flex-1 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full bg-primary-500" style="width: {{ $max ? (int) round(($source['count'] / $max) * 100) : 0 }}%"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right text-sm font-semibold bidi-ltr">{{ Number::format($source['count']) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>
</div>