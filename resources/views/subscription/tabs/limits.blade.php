<x-card :title="__('messages.subscription.tabs.limits')">
    <div class="mb-4">
        <p class="text-xs text-muted">{{ __('messages.subscription.limits_hint') }}</p>
    </div>

    @if ($usageData['plan'] === null)
        <x-state-empty icon="grid" :hint="__('messages.subscription.subscribe_hint')" />
    @else
        <div class="rounded-xl border border-[#E3DFD6] overflow-hidden">
            <div class="overflow-x-auto">
                <table class="sf-table w-full">
                    <thead>
                        <tr>
                            <th>{{ __('messages.subscription.col_limits') }}</th>
                            <th class="text-end">{{ __('messages.subscription.col_usage') }}</th>
                            <th class="text-end">{{ __('messages.subscription.col_limits') }}</th>
                            <th style="width: 220px">{{ __('messages.subscription.col_status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($usageData['limits'] as $key => $limit)
                            @php
                                $used = (int) ($usageData['usage'][$key] ?? 0);
                                $percent = $limit === null ? null : ($limit > 0 ? round(($used / $limit) * 100) : 0);
                            @endphp
                            <tr>
                                <td class="font-medium text-ink">{{ __('messages.subscription.usage_labels.' . $key) }}</td>
                                <td class="text-end bidi-ltr tabular-nums">{{ Number::format($used) }}</td>
                                <td class="text-end bidi-ltr tabular-nums">{{ $limit === null ? __('messages.subscription.unlimited') : Number::format((int) $limit) }}</td>
                                <td>
                                    @if ($limit === null)
                                        <span class="sf-badge badge-gray">{{ __('messages.subscription.unlimited') }}</span>
                                    @else
                                        <div class="flex items-center gap-2">
                                            <div class="flex-1 h-2 rounded-full bg-[#E3DFD6] overflow-hidden">
                                                <div class="h-full rounded-full {{ $percent >= 100 ? 'bg-red-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-teal-500') }}" style="width: {{ min(100, max(0, $percent)) }}%"></div>
                                            </div>
                                            <span class="text-[11px] tabular-nums bidi-ltr {{ $percent >= 100 ? 'text-red-600 font-semibold' : 'text-muted' }}">
                                                {{ $percent }}%{{ $percent >= 100 ? ' · ' . __('messages.subscription.limit_reached') : '' }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</x-card>