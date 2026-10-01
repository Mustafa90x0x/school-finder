<x-card :title="__('messages.team.tabs.audit')">
    <form method="GET" action="{{ route('team.index') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="tab" value="audit">
        <div>
            <x-input-label>{{ __('messages.team.audit_filter_module') }}</x-input-label>
            <select name="module" class="sf-input w-44" x-on:change="$el.form.submit()">
                <option value="">{{ __('messages.team.audit_filter_all') }}</option>
                @foreach ($modules as $code => $m)
                    <option value="{{ $code }}" @selected($moduleFilter === $code)>{{ $m['name'] }} ({{ $code }})</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-center gap-2">
            <x-input-label class="sr-only">{{ __('messages.team.audit_search') }}</x-input-label>
            <x-text-input name="search" class="w-56" :value="$auditSearch" placeholder="{{ __('messages.team.audit_search') }}" />
            <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">
                <x-icon name="search" class="w-4 h-4" />
                {{ __('messages.common.search') }}
            </button>
            @if ($moduleFilter || $auditSearch)
                <a href="{{ route('team.index', ['tab' => 'audit']) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                    <x-icon name="x" class="w-4 h-4" />
                </a>
            @endif
        </div>
    </form>

    @php
        $actionLabel = fn ($action) => \Illuminate\Support\Facades\Lang::has('messages.team.audit_action_' . $action)
            ? __('messages.team.audit_action_' . $action)
            : $action;
        $formatVal = fn ($v) => is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $v;
    @endphp

    @if ($auditLogs->isEmpty())
        <x-state-empty icon="activity" :hint="$moduleFilter || $auditSearch ? __('messages.team.audit_empty') : __('messages.team.audit_empty_default')" />
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('messages.team.col_action_log') }}</th>
                        <th class="text-right hidden md:table-cell">{{ __('messages.team.col_module') }}</th>
                        <th class="text-right hidden lg:table-cell">{{ __('messages.team.col_entity') }}</th>
                        <th class="text-right hidden lg:table-cell">{{ __('messages.team.col_actor') }}</th>
                        <th class="text-right">{{ __('messages.team.col_time') }}</th>
                        <th class="text-right">{{ __('messages.team.col_changes') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($auditLogs as $log)
                        <tr>
                            <td>
                                <div>
                                    @if (\Illuminate\Support\Str::startsWith($log->action, 'team.'))
                                        <span class="sf-badge badge-teal">{{ $actionLabel($log->action) }}</span>
                                    @else
                                        <span class="text-xs font-mono bidi-ltr">{{ $actionLabel($log->action) }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="hidden md:table-cell">
                                @if ($log->module)
                                    <span class="sf-badge badge-gray">{{ $log->module }} · {{ __('messages.team.module_names.' . $log->module) }}</span>
                                @else
                                    <span class="text-xs text-muted">—</span>
                                @endif
                            </td>
                            <td class="hidden lg:table-cell text-xs">
                                @if ($log->entity_type || $log->entity_id)
                                    <span class="font-mono bidi-ltr">{{ class_basename($log->entity_type ?? '') }}#{{ $log->entity_id }}</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="hidden lg:table-cell text-xs">{{ $log->user?->name ?? '—' }}</td>
                            <td class="text-xs whitespace-nowrap">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                            <td>
                                @if ($log->old_values === null && $log->new_values === null)
                                    <span class="text-xs text-muted">—</span>
                                @else
                                    <details class="w-56">
                                        <summary class="cursor-pointer text-xs text-teal-700 hover:underline">{{ __('messages.team.changes_view') }}</summary>
                                        <pre class="mt-1 text-[10px] leading-relaxed text-muted font-mono max-w-full overflow-x-auto bg-[#F6F4EE] rounded-lg p-2">@if ($log->old_values !== null) – {{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }} @endif
@if ($log->new_values !== null) + {{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }} @endif</pre>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-card>