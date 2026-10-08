{{-- فريق القبول: الفرص المسندة لكل عضو ومآلها. وحدة القياس الفرصة؛ الزيارات المكتملة عمود منفصل. --}}
<x-card :title="__('messages.reports.team.title')" :padding="false">
    @if (! $hasData)
        <div class="p-5">
            <x-state-empty :title="__('messages.reports.no_data')" :hint="__('messages.reports.no_data_hint')" icon="users" />
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-start">{{ __('messages.reports.team.member') }}</th>
                        <th class="text-center">{{ __('messages.reports.team.leads') }}</th>
                        <th class="text-center">{{ __('messages.reports.team.applied') }}</th>
                        <th class="text-center">{{ __('messages.reports.team.enrolled') }}</th>
                        <th class="text-center">{{ __('messages.reports.team.conversion') }}</th>
                        <th class="text-center">{{ __('messages.reports.team.visits_completed') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['rows'] as $row)
                        <tr>
                            <td class="font-medium text-ink">{{ $row['name'] }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['leads']) }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['applied']) }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['enrolled']) }}</td>
                            <td class="text-center bidi-ltr">{{ $row['conversion'] === null ? '—' : $row['conversion'] . '%' }}</td>
                            <td class="text-center bidi-ltr">{{ Number::format($row['visits_completed']) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <td class="text-muted">{{ __('messages.reports.team.unassigned') }}</td>
                        <td class="text-center bidi-ltr">{{ Number::format($data['unassigned']['leads']) }}</td>
                        <td class="text-center bidi-ltr">{{ Number::format($data['unassigned']['applied']) }}</td>
                        <td class="text-center bidi-ltr">{{ Number::format($data['unassigned']['enrolled']) }}</td>
                        <td class="text-center bidi-ltr">{{ $data['unassigned']['conversion'] === null ? '—' : $data['unassigned']['conversion'] . '%' }}</td>
                        <td class="text-center text-muted">—</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="px-5 py-3 border-t border-line text-xs text-muted">{{ __('messages.reports.team.hint') }}</p>
    @endif
</x-card>
