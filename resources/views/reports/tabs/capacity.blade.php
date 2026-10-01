<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <x-stat-card :label="__('messages.reports.capacity_title')" :value="Number::format($data['total_approved'])" icon="database" :hint="__('messages.reports.approved')" />
    <x-stat-card :label="__('messages.reports.available')" :value="Number::format($data['total_available'])" icon="grid" :hint="__('messages.reports.kpi_pipeline_hint')" :badge="($data['total_available'] < 0 ? ['label' => __('messages.reports.over_capacity'), 'color' => 'red'] : ['label' => __('messages.reports.available'), 'color' => 'green'])" />
</div>

<x-card :title="__('messages.reports.capacity_title')" :padding="false">
    @if ($data['rows']->isEmpty())
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="database" />
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-start">{{ __('messages.reports.grade') }}</th>
                        <th class="text-start">{{ __('messages.reports.branch') }}</th>
                        <th class="text-center">{{ __('messages.reports.approved') }}</th>
                        <th class="text-center">{{ __('messages.reports.kpi_enrolled') }}</th>
                        <th class="text-center">{{ __('messages.reports.holds') }}</th>
                        <th class="text-center">{{ __('messages.reports.available') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['rows'] as $group)
                        @foreach ($group['rows'] as $row)
                            <tr>
                                <td class="font-medium text-ink">{{ $group['grade'] }}</td>
                                <td>{{ $row['branch'] }}</td>
                                <td class="text-center bidi-ltr">{{ Number::format($row['approved']) }}</td>
                                <td class="text-center bidi-ltr">{{ Number::format($row['enrolled']) }}</td>
                                <td class="text-center bidi-ltr">{{ Number::format($row['holds']) }}</td>
                                <td class="text-center">
                                    <span class="sf-badge {{ $row['available'] < 0 ? 'badge-red' : 'badge-green' }}">
                                        <span class="sf-dot"></span>
                                        {{ Number::format($row['available']) }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>