<x-card :padding="false">
    @if (($data['matrix'][0]['count'] ?? 0) === 0 && (($data['matrix'][0]['grades'] ?? []) === []))
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="users" />
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="sf-table">
                <thead>
                    <tr>
                        <th class="text-start">{{ __('messages.reports.stage') }}</th>
                        @foreach ($data['grades'] as $grade)
                            <th class="text-center">{{ $grade }}</th>
                        @endforeach
                        <th class="text-center">{{ __('messages.reports.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['matrix'] as $row)
                        <tr>
                            <td>
                                <span class="flex items-center gap-2 text-sm font-medium text-ink">
                                    <span class="sf-dot" style="color: var(--color-{{ $row['color'] }}-500);"></span>
                                    {{ $row['label'] }}
                                </span>
                            </td>
                            @foreach ($data['grades'] as $grade)
                                <td class="text-center bidi-ltr text-sm">{{ Number::format($row['grades'][$grade] ?? 0) }}</td>
                            @endforeach
                            <td class="text-center font-semibold bidi-ltr text-sm">{{ Number::format($row['count']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

@if (($data['by_branch'] ?? []) !== [])
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach ($data['by_branch'] as $branchId => $total)
            @php $branch = $data['branches'][$branchId] ?? null; @endphp
            <div class="sf-card p-4">
                <div class="sf-section-label mb-1">{{ __('messages.reports.branch') }}</div>
                <div class="text-lg font-display font-semibold text-ink">{{ $branch->name ?? '#' . $branchId }}</div>
                <div class="mt-1 text-sm bidi-ltr text-muted">{{ Number::format($total) }} {{ __('messages.reports.count') }}</div>
            </div>
        @endforeach
    </div>
@endif