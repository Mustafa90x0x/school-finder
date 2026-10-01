<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <x-stat-card :label="__('messages.reports.kpi_applied')" :value="Number::format($data['total'])" icon="document-text" :hint="__('messages.reports.current_year') . ': ' . Number::format($data['current_year'])" />
    <x-stat-card :label="__('messages.reports.submitted_apps')" :value="Number::format($data['submitted'])" icon="send" :hint="__('messages.reports.kpi_applied_hint')" />
    <x-stat-card :label="__('messages.reports.registered')" :value="Number::format($data['registered'])" icon="check" :hint="__('messages.reports.kpi_enrolled_hint')" />
    <x-stat-card :label="__('messages.reports.decisions')" :value="Number::format($data['decision_total'])" icon="activity" :hint="__('messages.reports.kpi_pipeline_hint')" />
</div>

<x-card :title="__('messages.reports.applications_title')" :padding="false">
    @if (($data['total'] ?? 0) === 0)
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="document-text" />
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

@if ($data['decision_total'] > 0)
    <x-card :title="__('messages.reports.decisions')">
        <div class="flex flex-wrap gap-2">
            @foreach (config('schoolfinder.application.decision_types', []) as $type)
                @php
                    $labels = ['accept' => __('messages.reports.decision_accept'), 'waitlist' => __('messages.reports.decision_waitlist'), 'reject' => __('messages.reports.decision_reject')];
                    $colors = ['accept' => 'green', 'waitlist' => 'amber', 'reject' => 'red'];
                @endphp
                <span class="sf-badge badge-{{ $colors[$type] ?? 'gray' }}">
                    {{ $labels[$type] ?? $type }}
                    <span class="font-semibold bidi-ltr">{{ Number::format($data['decisions'][$type] ?? 0) }}</span>
                </span>
            @endforeach
        </div>
    </x-card>
@endif