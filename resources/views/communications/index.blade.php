@php
$moduleData = \App\Support\ModuleCatalog::find('M12');
$moduleName = __('messages.module.M12');
@endphp

<x-app-layout
    :active="'M12'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.comms.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M12</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.comms.kpi_channels')" :value="Number::format($totals['channels_on'])" icon="chat" :hint="__('messages.comms.channel_hint')" />
            <x-stat-card :label="__('messages.comms.kpi_templates')" :value="Number::format($totals['templates'])" icon="edit" :hint="__('messages.comms.template_usage_hint')" />
            <x-stat-card :label="__('messages.comms.kpi_today')" :value="Number::format($totals['today'])" icon="send" :hint="__('messages.comms.delivery_audit')" />
            <x-stat-card :label="__('messages.comms.kpi_failed')" :value="Number::format($totals['failed'])" icon="alert" :hint="__('messages.comms.retry_manual')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'channels', 'label' => __('messages.comms.tabs.channels'), 'count' => $channels->count(), 'url' => route('communications.index', ['tab' => 'channels'])],
                ['key' => 'templates', 'label' => __('messages.comms.tabs.templates'), 'count' => $templates->count(), 'url' => route('communications.index', ['tab' => 'templates'])],
                ['key' => 'deliveries', 'label' => __('messages.comms.tabs.deliveries'), 'count' => $deliveries->count(), 'url' => route('communications.index', ['tab' => 'deliveries'])],
            ]"
            :active="$tab"
        />

        <x-card :title="__('messages.leads.filters_title')">
            <form method="GET" action="{{ route('communications.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <label class="flex flex-col gap-1 text-[11px] text-muted">
                    {{ __('messages.comms.col_channel') }}
                    <select name="channel" class="sf-input w-40">
                        <option value="">{{ __('messages.leads.filter_all') }}</option>
                        @foreach ($channels as $ch)
                            <option value="{{ $ch['key'] }}" @selected((string) $channelFilter === $ch['key'])>{{ $ch['label'] }}</option>
                        @endforeach
                    </select>
                </label>

                @if ($tab === 'deliveries')
                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                        {{ __('messages.comms.col_status') }}
                        <select name="status" class="sf-input w-40">
                            <option value="">{{ __('messages.leads.filter_all') }}</option>
                            @foreach ($deliveryStatuses as $key => $cfg)
                                <option value="{{ $key }}" @selected((string) $statusFilter === $key)>{{ __('messages.opportunity.inquiry_statuses.' . $key) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif

                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>

                @if ($hasFilters)
                    <a href="{{ route('communications.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                        <x-icon name="x" class="w-4 h-4" />
                        {{ __('messages.common.clear_filters') }}
                    </a>
                @endif
            </form>
        </x-card>

        {{-- Ø§Ù„Ù‚Ù†ÙˆØ§Øª ÙˆØ§Ù„ØªÙØ¶ÙŠÙ„Ø§Øª --}}
        @if ($tab === 'channels')
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @foreach ($channels as $ch)
                    <x-card>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span @class([
                                    'w-2.5 h-2.5 rounded-full mt-1',
                                    'bg-green-500' => $ch['color'] === 'green',
                                    'bg-blue-500' => $ch['color'] === 'blue',
                                    'bg-amber-500' => $ch['color'] === 'amber',
                                    'bg-gray-400' => $ch['color'] === 'gray',
                                ])></span>
                                <div>
                                    <div class="text-sm font-semibold text-ink">{{ $ch['label'] }}</div>
                                    <div class="text-[11px] text-muted bidi-ltr">{{ $ch['key'] }}</div>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('communications.channels.toggle', ['channel' => $ch['key']]) }}">
                                @csrf
                                <input type="hidden" name="enabled" value="{{ $ch['enabled'] ? '0' : '1' }}">
                                @if ($ch['enabled'])
                                    <button type="submit" class="sf-badge badge-green cursor-pointer" title="{{ __('messages.comms.channel_disable') }}">
                                        {{ __('messages.comms.channel_enable') }}
                                    </button>
                                @else
                                    <button type="submit" class="sf-badge badge-gray cursor-pointer" title="{{ __('messages.comms.channel_enable') }}">
                                        {{ __('messages.comms.channel_disable') }}
                                    </button>
                                @endif
                            </form>
                        </div>
                    </x-card>
                @endforeach
            </div>

        {{-- Ø§Ù„Ù‚ÙˆØ§Ù„Ø¨ --}}
        @elseif ($tab === 'templates')
            <x-card>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <x-input-label :value="__('messages.comms.template_usage_hint')" />
                    <button type="button" x-data @click="$dispatch('sf-open-template-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.comms.template_new') }}
                    </button>
                </div>

                @if ($templates->isEmpty())
                    <x-state-empty icon="edit" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.comms.col_template') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.comms.col_scenario') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.comms.col_channel') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.comms.col_approval') }}</th>
                                    <th class="text-right">{{ __('messages.comms.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($templates as $template)
                                    <tr>
                                        <td>
                                            <div class="font-semibold text-ink">{{ $template->name }}</div>
                                            <div class="text-[11px] text-muted max-w-xs truncate">{{ $template->subject }}</div>
                                        </td>
                                        <td class="hidden lg:table-cell text-xs">
                                            <span class="sf-badge badge-gray">{{ $template->scenario_label }}</span>
                                        </td>
                                        <td class="hidden md:table-cell text-xs">
                                            <span class="sf-badge badge-blue">{{ $template->channel_label }}</span>
                                        </td>
                                        <td class="hidden lg:table-cell text-xs">
                                            @if ($template->is_approved)
                                                <span class="sf-badge badge-green">{{ __('messages.comms.template_approved_badge') }}</span>
                                            @else
                                                <span class="sf-badge badge-amber">{{ __('messages.comms.template_pending_badge') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-1">
                                                @if ($template->is_approved)
                                                    <button type="button" x-data @click="$dispatch('sf-open-send', { id: {{ $template->id }}, channel: '{{ $template->channel }}' })"
                                                        class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.comms.send') }}">
                                                        <x-icon name="send" class="w-4 h-4" />
                                                    </button>
                                                @else
                                                    <form method="POST" action="{{ route('communications.templates.approve', ['template' => $template->id]) }}">
                                                        @csrf
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.comms.template_approve') }}">
                                                            <x-icon name="check" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- Ø³Ø¬Ù„ Ø§Ù„ØªØ³Ù„ÙŠÙ… --}}
        @else
            <x-card>
                @if ($deliveries->isEmpty())
                    <x-state-empty icon="activity" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.comms.col_channel') }}</th>
                                    <th class="text-right">{{ __('messages.comms.col_recipient') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.comms.col_linked') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.comms.col_sent_at') }}</th>
                                    <th class="text-right">{{ __('messages.comms.col_status') }}</th>
                                    <th class="text-right">{{ __('messages.comms.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($deliveries as $log)
                                    <tr>
                                        <td>
                                            <span class="sf-badge badge-blue">{{ $log->channel_label }}</span>
                                        </td>
                                        <td class="text-xs bidi-ltr">{{ $log->recipient }}</td>
                                        <td class="hidden md:table-cell text-xs">
                                            @if ($log->opportunity)
                                                <a class="underline decoration-dotted text-link" href="{{ route('leads.show', ['opportunity' => $log->opportunity_id]) }}">
                                                    {{ $log->opportunity->full_name }}
                                                </a>
                                            @else
                                                <span class="text-muted">â€”</span>
                                            @endif
                                            @if ($log->application)
                                                <a class="underline decoration-dotted text-link bidi-ltr ms-1" href="{{ route('applications.show', ['application' => $log->application_id]) }}">
                                                    {{ $log->application->registration_number }}
                                                </a>
                                            @endif
                                        </td>
                                        <td class="hidden lg:table-cell text-xs text-muted bidi-ltr">{{ $log->sent_at?->format('Y-m-d H:i') }}</td>
                                        <td>
                                            <span @class([
                                                'sf-badge',
                                                'badge-blue' => $log->status === 'sent',
                                                'badge-teal' => $log->status === 'delivered',
                                                'badge-green' => $log->status === 'read',
                                                'badge-red' => $log->status === 'failed',
                                            ])>{{ $log->status_label }}</span>
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-1">
                                                @if ($log->status === 'sent' || $log->status === 'delivered')
                                                    <form method="POST" action="{{ route('communications.deliveries.status', ['delivery' => $log->id]) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="{{ $log->status === 'sent' ? 'delivered' : 'read' }}">
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm"
                                                            title="{{ $log->status === 'sent' ? __('messages.comms.mark_delivered') : __('messages.comms.mark_read') }}">
                                                            <x-icon name="{{ $log->status === 'sent' ? 'check' : 'eye' }}" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="{{ route('communications.deliveries.status', ['delivery' => $log->id]) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="failed">
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.comms.mark_failed') }}">
                                                            <x-icon name="x" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                @elseif ($log->status === 'failed')
                                                    <form method="POST" action="{{ route('communications.deliveries.status', ['delivery' => $log->id]) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="sent">
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.comms.retry') }}">
                                                            <x-icon name="refresh" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif
    </div>

    {{-- Ù‚Ø§Ù„Ø¨ Ø¬Ø¯ÙŠØ¯ --}}
    <div x-data="{ open: false }" x-on:sf-open-template-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('communications.templates.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.comms.template_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('template_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('template_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label for="tn">{{ __('messages.comms.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="tn" name="name" class="w-full" value="{{ old('name') }}" required />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label>{{ __('messages.comms.field_scenario') }} <span class="text-red-500">*</span></x-input-label>
                                <select name="scenario" class="sf-input w-full" required>
                                    @foreach ($scenarios as $scenario)
                                        <option value="{{ $scenario }}" @selected(old('scenario') === $scenario)>{{ __('messages.comms.scenarios.' . $scenario) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.comms.col_channel') }} <span class="text-red-500">*</span></x-input-label>
                                <select name="channel" class="sf-input w-full" required>
                                    @foreach ($channels as $ch)
                                        <option value="{{ $ch['key'] }}" @selected(old('channel') === $ch['key'])>{{ $ch['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.comms.field_subject') }}</x-input-label>
                            <x-text-input name="subject" class="w-full" value="{{ old('subject') }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.comms.field_body') }} <span class="text-red-500">*</span></x-input-label>
                            <textarea name="body" rows="4" class="sf-input w-full" required>{{ old('body') }}</textarea>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-4">
                        <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Ø¥Ø±Ø³Ø§Ù„ Ø¹Ø¨Ø± Ø§Ù„Ù‚Ø§Ù„Ø¨ --}}
    <div x-data="{ open: false, id: null, channel: null }"
         x-on:sf-open-send.window="open = true; id = $event.detail.id; channel = $event.detail.channel" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('communications.send') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.comms.send_title') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    <p class="text-xs text-muted mb-4">{{ __('messages.comms.send_hint') }}</p>
                    @if ($errors->has('send_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('send_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.comms.col_template') }}</x-input-label>
                            <select name="template_id" class="sf-input w-full" required>
                                @foreach ($templates->where('is_approved', true) as $template)
                                    <option value="{{ $template->id }}" x-bind:selected="id === {{ $template->id }}">{{ $template->name }} ({{ $template->channel_label }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.comms.col_channel') }}</x-input-label>
                            <select name="channel" class="sf-input w-full" required>
                                @foreach ($channels->where('enabled', true) as $ch)
                                    <option value="{{ $ch['key'] }}" x-bind:selected="channel === '{{ $ch['key'] }}'">{{ $ch['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.comms.select_opportunity') }}</x-input-label>
                            <select name="opportunity_id" class="sf-input w-full">
                                <option value="">{{ __('messages.leads.filter_all') }}</option>
                                @foreach ($opportunities as $opportunity)
                                    <option value="{{ $opportunity->id }}">{{ $opportunity->full_name }} Â· {{ $opportunity->phone }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 mt-4">
                        <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary">
                            <x-icon name="send" class="w-4 h-4" />
                            {{ __('messages.comms.send') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <x-slot name="scripts">
        <script>
            document.addEventListener('alpine:init', () => {});
        </script>
    </x-slot>
</x-app-layout>