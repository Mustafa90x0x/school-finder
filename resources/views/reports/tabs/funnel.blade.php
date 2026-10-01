<x-card :title="__('messages.reports.pipeline_title')">
    @if ($data['rows'] === [])
        <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="activity" />
    @else
        <div class="space-y-4">
            @foreach ($data['rows'] as $row)
                <div>
                    <div class="flex items-center justify-between text-xs mb-1.5">
                        <span class="flex items-center gap-2 font-medium text-ink">
                            <span class="sf-dot" style="color: var(--color-{{ $row['color'] }}-500);"></span>
                            {{ $row['label'] }}
                            @if ($row['terminal'])
                                <span class="text-[10px] text-muted">({{ __('messages.reports.terminal_note') }})</span>
                            @endif
                        </span>
                        <span class="font-semibold bidi-ltr">{{ Number::format($row['count']) }}</span>
                    </div>
                    <div class="h-4 flex-1 rounded-full bg-gray-100 overflow-hidden">
                        <div class="h-full rounded-full transition-all" style="width: {{ max(0, min(100, $row['pct'])) }}%; background-color: var(--color-{{ $row['color'] }}-500);"></div>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-4 pt-4 border-t border-line text-xs text-muted">{{ __('messages.reports.pipeline_max') }}</p>
    @endif
</x-card>