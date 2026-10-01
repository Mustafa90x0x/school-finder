<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('messages.reports.visits_title')" :value="Number::format($data['total'])" icon="calendar" :hint="__('messages.reports.count')" />
    <x-stat-card :label="__('messages.reports.upcoming')" :value="Number::format($data['upcoming'])" icon="clock" :hint="__('messages.reports.kpi_visits_hint')" />
    <x-stat-card :label="__('messages.reports.attended')" :value="Number::format($data['attended'])" icon="check" :hint="__('messages.reports.visits_title')" />
    <x-stat-card :label="__('messages.reports.avg_duration')" :value="Number::format($data['avg_minutes'] ?? 0)" icon="activity" :hint="__('messages.reports.no_show') . ': ' . Number::format($data['no_show'])" />
</div>

<x-card :title="__('messages.reports.visits_title')" :padding="false">
    @if (($data['total'] ?? 0) === 0)
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="calendar" />
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-start">{{ __('messages.reports.status') }}</th>
                        <th class="text-center">{{ __('messages.reports.count') }}</th>
                        <th class="w-1/2 hidden sm:table-cell">{{ __('messages.reports.share') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['statuses'] as $row)
                        @php $pct = $data['total'] ? (int) round(($row['count'] / $data['total']) * 100) : 0; @endphp
                        <tr>
                            <td>
                                <span class="sf-badge badge-{{ $row['color'] }}">
                                    <span class="sf-dot"></span>
                                    {{ $row['label'] }}
                                </span>
                            </td>
                            <td class="text-center font-semibold bidi-ltr">{{ Number::format($row['count']) }}</td>
                            <td class="hidden sm:table-cell">
                                <div class="h-2.5 rounded-full bg-gray-100 overflow-hidden">
                                    <div class="h-full rounded-full bg-primary-500" style="width: {{ $pct }}%"></div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>