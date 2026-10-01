<x-card :title="__('messages.reports.campaigns_title')" :padding="false">
    @if ($data['total'] === 0)
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.list_empty')" :hint="__('messages.reports.no_data_hint')" icon="megaphone" />
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-start">{{ __('messages.reports.campaign') }}</th>
                        <th class="text-center">{{ __('messages.reports.status') }}</th>
                        <th class="text-center">{{ __('messages.reports.leads_col') }}</th>
                        <th class="text-center">{{ __('messages.reports.applied_col') }}</th>
                        <th class="text-center">{{ __('messages.reports.enrolled_col') }}</th>
                        <th class="text-center">{{ __('messages.reports.conversion') }}</th>
                        <th class="w-1/4 hidden lg:table-cell">{{ __('messages.reports.achievement') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['rows'] as $row)
                        <tr>
                            <td>
                                <div class="text-sm font-medium text-ink">{{ $row['name'] }}</div>
                                <div class="sf-badge badge-{{ $row['objective_color'] }} mt-1">{{ $row['objective_label'] }}</div>
                            </td>
                            <td class="text-center">
                                <span class="sf-badge badge-{{ $row['status_color'] }}">
                                    <span class="sf-dot"></span>
                                    {{ $row['status_label'] }}
                                </span>
                            </td>
                            <td class="text-center font-semibold bidi-ltr">{{ Number::format($row['leads']) }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['applied']) }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['enrolled']) }}</td>
                            <td class="text-center bidi-ltr">{{ $row['conversion'] === null ? '—' : Number::format($row['conversion']) . '%' }}</td>
                            <td class="hidden lg:table-cell">
                                <div class="flex items-center gap-2">
                                    <div class="h-2.5 flex-1 rounded-full bg-gray-100 overflow-hidden">
                                        <div class="h-full rounded-full bg-primary-500" style="width: {{ max(0, min(100, $row['fill'])) }}%"></div>
                                    </div>
                                    <span class="text-xs font-semibold bidi-ltr w-12 text-end">{{ Number::format($row['leads']) }} / {{ $row['goal'] ? Number::format($row['goal']) : '—' }}</span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>

<div class="rounded-xl border border-line bg-gray-50 p-4 flex items-start gap-3">
    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white border border-line">
        <span class="sf-dot" style="color: var(--color-gray-500);"></span>
    </div>
    <div>
        <div class="text-sm font-semibold text-ink">{{ $data['unattributed_label'] }} — <span class="bidi-ltr">{{ Number::format($data['unattributed']) }}</span></div>
        <p class="mt-1 text-xs text-muted">{{ __('messages.reports.unattributed_note') }}</p>
    </div>
</div>

<p class="text-xs text-muted">{{ __('messages.reports.campaigns_hint') }}</p>