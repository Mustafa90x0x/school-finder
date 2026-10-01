<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <x-card :title="__('messages.reports.sources_leads')">
        @if (empty($data['leads_by_source']))
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="users" />
        @else
            @php $max = max(array_column($data['leads_by_source'], 'count') ?: [1]); @endphp
            <div class="space-y-3">
                @foreach ($data['leads_by_source'] as $source)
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

    <x-card :title="__('messages.reports.sources_inquiries')">
        @if (empty($data['inquiries_by_channel']))
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="database" />
        @else
            @php $max = max(array_column($data['inquiries_by_channel'], 'count') ?: [1]); @endphp
            <div class="space-y-3">
                @foreach ($data['inquiries_by_channel'] as $channel)
                    <div class="flex items-center gap-3">
                        <span class="w-32 shrink-0 text-xs font-medium text-ink">{{ $channel['label'] }}</span>
                        <div class="h-4 flex-1 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full bg-teal-500" style="width: {{ $max ? (int) round(($channel['count'] / $max) * 100) : 0 }}%"></div>
                        </div>
                        <span class="w-10 shrink-0 text-right text-sm font-semibold bidi-ltr">{{ Number::format($channel['count']) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </x-card>
</div>

<x-card :title="__('messages.reports.attribution_summary')">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div class="flex items-center justify-between gap-3 rounded-xl border border-line bg-primary-50/60 p-4">
            <div>
                <div class="sf-section-label mb-1">{{ __('messages.reports.kpi_attributed') }}</div>
                <div class="text-2xl font-display font-semibold bidi-ltr">{{ Number::format($data['attributed']) }}</div>
            </div>
            <x-icon name="target" class="w-6 h-6 text-primary-700" />
        </div>
        <div class="flex items-center justify-between gap-3 rounded-xl border border-line bg-gray-50 p-4">
            <div>
                <div class="sf-section-label mb-1">{{ __('messages.reports.kpi_unattributed') }}</div>
                <div class="text-2xl font-display font-semibold bidi-ltr">{{ Number::format($data['unattributed']) }}</div>
            </div>
            <x-icon name="grid" class="w-6 h-6 text-muted" />
        </div>
    </div>
    <p class="mt-4 text-xs text-muted">{{ __('messages.reports.attribution_summary_hint') }}</p>
</x-card>