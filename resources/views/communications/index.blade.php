@php
/*
 * M12 — التواصل والإشعارات داخل إطار الإعدادات (لوحة التصميم ص 76–78):
 * العنوان «الإعدادات» + شريط تبويبات الإعدادات (التواصل نشط) + ثلاثة عروض فرعية:
 * القنوات والتفضيلات · قوالب الرسائل · سجل التسليم.
 * لا موفر إرسال متصل في هذا الإصدار: كل «إرسال» تسجيل يدوي باسم من نفّذه، ولا يُدّعى وصوله.
 */
$ui = fn (string $key, array $r = []) => __('messages.comms.ui.' . $key, $r);
$t = fn (string $key, array $r = []) => __('m12.' . $key, $r);
$short = fn (string $ch) => __('messages.comms.ui.short')[$ch] ?? $ch;
$chName = fn (string $ch) => __('messages.comms.ui.channel_names')[$ch] ?? $short($ch);

$query = request()->except(['page']);
$filterUrl = fn (string $key, $value) => route('communications.index', array_filter(array_merge($query, [$key => $value]), fn ($v) => $v !== null && $v !== ''));

$subtabs = [
    'channels' => __('messages.comms.tabs.channels'),
    'templates' => __('messages.comms.tabs.templates'),
    'deliveries' => __('messages.comms.tabs.deliveries'),
];
$deliveryNext = ['sent' => 'accepted', 'accepted' => 'delivered', 'delivered' => 'read'];
$recordWhy = $t('templates.no_permission_reason');
$approvalColor = ['not_required' => 'badge-gray', 'provider_not_connected' => 'badge-amber', 'not_submitted' => 'badge-amber'];
$wrapVar = fn ($v) => '{{' . $v . '}}';
$statusBadge = ['sent' => 'badge-blue', 'accepted' => 'badge-blue', 'delivered' => 'badge-green', 'read' => 'badge-green', 'failed' => 'badge-red'];
$when = function ($dt) use ($t) {
    if (! $dt) {
        return '—';
    }
    if ($dt->isToday()) {
        return $t('log.today_at', ['time' => $dt->format('H:i')]);
    }
    if ($dt->isYesterday()) {
        return $t('log.yesterday_at', ['time' => $dt->format('H:i')]);
    }

    return $dt->format('Y-m-d H:i');
};
@endphp

<x-app-layout
    :active="'M12'"
    title="{{ $t('settings_title') }} · {{ $t('comms_crumb') }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $t('settings_title'), 'url' => route('settings.index')],
        ['label' => $t('comms_crumb'), 'url' => route('communications.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$t('settings_title')">
            <x-slot name="actions">
                @if ($tab === 'deliveries')
                    @if ($canExport)
                        <a href="{{ route('communications.deliveries.export', array_filter(['channel' => $channelFilter, 'status' => $statusFilter, 'period' => $periodFilter])) }}" class="sf-btn sf-btn-secondary">{{ $t('log.export') }}</a>
                    @else
                        <button type="button" class="sf-btn sf-btn-secondary" disabled aria-disabled="true" title="{{ $t('log.export_denied') }}">{{ $t('log.export') }}</button>
                    @endif
                @else
                    <a href="{{ route('communications.index', ['tab' => 'deliveries']) }}" class="sf-btn sf-btn-secondary">{{ $ui('delivery_log') }}</a>
                    @if ($tab === 'templates')
                        <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-template-add')"
                                @disabled(! $canRecord) @unless ($canRecord) title="{{ $recordWhy }}" @endunless>
                            <x-icon name="plus" class="w-4 h-4" />{{ $ui('new_template') }}
                        </button>
                    @endif
                @endif
            </x-slot>
            <x-slot name="tabs">
                @include('settings._tabbar', ['active' => 'comms'])
                @php \App\Support\Screen::set($subtabs[$tab], route('communications.index')); @endphp
                <div class="mt-4 flex flex-wrap items-center gap-2" role="group" aria-label="{{ $t('subtabs_label') }}">
                    @foreach ($subtabs as $key => $label)
                        <a href="{{ route('communications.index', ['tab' => $key]) }}"
                           class="sf-chip {{ $tab === $key ? 'sf-chip-active' : '' }}"
                           @if ($tab === $key) aria-current="page" @endif>
                            {{ $label }}
                            @if ($key === 'deliveries')
                                <span class="sf-chip-count">{{ \Illuminate\Support\Number::format($deliveryTotal) }}</span>
                            @endif
                        </a>
                    @endforeach
                    @if ($tab !== 'channels')
                        <span class="mx-1 h-6 w-px bg-line" aria-hidden="true"></span>
                        @include('leads._filter_pill', ['key' => 'channel', 'label' => $ui('f_channel'), 'options' => $allChannels->mapWithKeys(fn ($c) => [$c['key'] => $short($c['key'])])->all(), 'current' => $channelFilter, 'url' => $filterUrl])
                    @endif
                    @if ($tab === 'deliveries')
                        @include('leads._filter_pill', ['key' => 'status', 'label' => $ui('f_status'), 'options' => collect($deliveryStatuses)->keys()->mapWithKeys(fn ($k) => [$k => __('messages.comms.delivery_status.' . $k)])->all(), 'current' => $statusFilter, 'url' => $filterUrl])
                        @include('leads._filter_pill', ['key' => 'period', 'label' => $t('log.f_period'), 'options' => __('m12.log.periods'), 'current' => $periodFilter, 'url' => $filterUrl])
                    @endif
                </div>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8">

        {{-- ============================================================ --}}
        {{-- T1 القنوات والتفضيلات                                         --}}
        {{-- ============================================================ --}}
        @if ($tab === 'channels')
            @if ($channels->where('enabled', true)->isEmpty() && ! $inappEnabled)
                <section class="sf-card mb-5">
                    <x-state-empty icon="send" :title="$t('channels.empty_title')" :hint="$t('channels.empty_body')" />
                </section>
            @endif
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-5 items-start">
                <div class="space-y-5 min-w-0">
                    <section class="sf-card overflow-hidden" aria-labelledby="sf-channels-title">
                        <div class="px-5 pt-4 pb-1">
                            <h2 id="sf-channels-title" class="text-base font-bold font-display">{{ $ui('channels_title') }}</h2>
                            <a href="{{ route('communications.index', ['tab' => 'deliveries']) }}" class="mt-1 inline-flex items-center gap-1 text-sm font-semibold text-primary-700 hover:underline">
                                {{ $ui('delivery_log') }} <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                            </a>
                        </div>
                        <ul class="divide-y divide-line">
                            @foreach ($channels as $ch)
                                @php
                                    $state = match (true) {
                                        $ch['blockedBySettings'] => $ui('state_blocked'),
                                        ! $ch['enabled'] => $ui('state_off'),
                                        $ch['key'] === 'email' => $ui('state_email', ['sender' => $ch['sender'] ?: $ui('sender_pending')]),
                                        $ch['key'] === 'sms' => $ui('state_sms', ['sender' => $ch['sender'] ?: $ui('sms_sender_pending')]),
                                        default => $ui('state_whatsapp'),
                                    };
                                    $prov = $ch['provider'];
                                    $provText = match ($prov['state']) {
                                        'connected' => $t('provider.connected', ['driver' => $prov['driver']]),
                                        'driver_missing' => $t('provider.driver_missing', ['driver' => $prov['driver']]),
                                        default => $t('provider.not_connected'),
                                    };
                                @endphp
                                <li class="flex items-center justify-between gap-4 px-5 py-3">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-ink">{{ $chName($ch['key']) }}</div>
                                        <div class="mt-0.5 text-xs {{ $ch['enabled'] ? 'text-muted' : 'text-amber-700' }}">{{ $state }}</div>
                                        @if ($ch['enabled'])
                                            <div class="mt-0.5 text-xs {{ $prov['connected'] ? 'text-muted' : 'text-amber-700' }}">{{ $provText }}</div>
                                        @endif
                                    </div>
                                    @if (! $canRecord)
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled aria-disabled="true" title="{{ $t('channels.no_permission') }}">{{ $ch['enabled'] ? $ui('edit') : $ui('enable') }}</button>
                                    @elseif (! $ch['enabled'] && ! $ch['blockedBySettings'])
                                        <form method="POST" action="{{ route('communications.channels.toggle', ['channel' => $ch['key']]) }}">
                                            @csrf
                                            <input type="hidden" name="enabled" value="1">
                                            <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" aria-label="{{ $ui('enable') }} {{ $chName($ch['key']) }}">{{ $ui('enable') }}</button>
                                        </form>
                                    @else
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('sf-edit-channel', '{{ $ch['key'] }}')"
                                                aria-label="{{ $ui('edit') }} {{ $chName($ch['key']) }}">{{ $ui('edit') }}</button>
                                    @endif
                                </li>
                            @endforeach
                            <li class="flex items-center justify-between gap-4 px-5 py-3">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-ink">{{ $ui('channel_names')['inapp'] }}</div>
                                    <div class="mt-0.5 text-xs {{ $inappEnabled ? 'text-muted' : 'text-amber-700' }}">{{ $inappEnabled ? $ui('inapp_on') : $ui('inapp_off') }}</div>
                                </div>
                                <a href="{{ route('settings.index', ['tab' => 's02']) }}" class="sf-btn sf-btn-secondary sf-btn-sm"
                                   aria-label="{{ $ui('edit') }} {{ $ui('channel_names')['inapp'] }}">{{ $inappEnabled ? $ui('edit') : $ui('enable') }}</a>
                            </li>
                        </ul>
                    </section>

                    <section class="sf-card overflow-hidden" aria-labelledby="sf-templates-title">
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-1">
                            <h2 id="sf-templates-title" class="text-base font-bold font-display">{{ $ui('templates_title') }}</h2>
                            <div class="flex items-center gap-3">
                                <a href="{{ route('communications.index', ['tab' => 'templates']) }}" class="inline-flex items-center gap-1 text-sm font-semibold text-primary-700 hover:underline">
                                    {{ $ui('manage_templates') }} <x-icon name="arrow-left" class="w-3.5 h-3.5" />
                                </a>
                                <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-open-template-add')"
                                        @disabled(! $canRecord) @unless ($canRecord) title="{{ $recordWhy }}" @endunless>
                                    <x-icon name="plus" class="w-4 h-4" />{{ $ui('new_template') }}
                                </button>
                            </div>
                        </div>
                        @if ($templateGroups->isEmpty())
                            <p class="px-6 py-6 text-sm text-muted">{{ $ui('no_templates') }}</p>
                        @else
                            <ul class="divide-y divide-line">
                                @foreach ($templateGroups->take(6) as $group)
                                    <li class="flex items-center justify-between gap-4 px-5 py-3">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold text-ink">{{ $group['name'] }}</div>
                                            <div class="mt-0.5 text-xs text-muted">
                                                {{ collect($group['channels'])->map($short)->implode(' + ') }}
                                                · {{ ! $group['approved'] ? $ui('pending_approval') : ($group['active'] ? $ui('active') : $ui('inactive')) }}
                                                @if ($group['note']) · @if ($group['note_url'] ?? null)<a href="{{ $group['note_url'] }}" class="text-primary-700 hover:underline">{{ $group['note'] }}</a>@else{{ $group['note'] }}@endif @endif
                                            </div>
                                        </div>
                                        <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('communications.index', ['tab' => 'templates', 'preview' => $group['items'][0]->id]) }}#sf-preview"
                                           aria-label="{{ $ui('open_preview', ['name' => $group['name']]) }}">{{ $ui('preview') }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="flex items-center gap-2.5 border-t border-amber-500/30 bg-amber-100 px-6 py-3.5 text-sm text-amber-700" role="note">
                            <x-icon name="alert" class="w-4 h-4 shrink-0" />
                            {{ $ui('internal_notes_warning') }}
                        </p>
                    </section>
                </div>

                <aside class="space-y-5">
                    <section class="sf-card p-5" aria-labelledby="sf-states-title">
                        <h2 id="sf-states-title" class="text-[15px] font-bold font-display">{{ $ui('statuses_title') }}</h2>
                        <dl class="mt-2 divide-y divide-line">
                            @foreach ($ui('status_meaning') as $key => $meaning)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-[13px] text-muted">{{ __('messages.comms.delivery_status.' . $key) }}</dt>
                                    <dd class="text-[13px] font-medium text-ink text-end">{{ $meaning }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="mt-2 border-t border-line pt-3 text-xs leading-[1.8] text-muted">{{ $ui('statuses_note') }}</p>
                    </section>
                    <section class="sf-card p-5" aria-labelledby="sf-prefs-title">
                        <h2 id="sf-prefs-title" class="text-[15px] font-bold font-display">{{ $ui('prefs_title') }}</h2>
                        <p class="mt-2 text-xs leading-[1.8] text-muted">{{ $ui('prefs_body') }}</p>
                    </section>
                    <section class="sf-card p-5" aria-labelledby="sf-center-title">
                        <h2 id="sf-center-title" class="text-[15px] font-bold font-display">{{ $ui('center_title') }}</h2>
                        <p class="mt-2 text-xs leading-[1.8] text-muted">{{ $ui('center_body') }}</p>
                    </section>
                </aside>
            </div>

            {{-- تعديل القناة --}}
            @if ($canRecord)
                @foreach ($channels as $ch)
                    <div x-data="{ open: @js(old('channel_form') === $ch['key'] || $errors->first('channel_form') === $ch['key']) }" x-on:sf-edit-channel.window="open = ($event.detail === '{{ $ch['key'] }}')" x-cloak>
                        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-ch-{{ $ch['key'] }}-title">
                                <form method="POST" action="{{ route('communications.channels.update', ['channel' => $ch['key']]) }}" class="p-5">
                                    @csrf
                                    @method('PATCH')
                                    <div class="flex items-center justify-between mb-4">
                                        <h2 id="sf-ch-{{ $ch['key'] }}-title" class="text-base font-bold font-display">{{ $ui('edit_title', ['name' => $chName($ch['key'])]) }}</h2>
                                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                                    </div>
                                    @if ($ch['blockedBySettings'])
                                        <div class="mb-4 rounded-xl bg-amber-100 px-3 py-2 text-sm text-amber-700">
                                            {{ $ui('blocked_hint') }}
                                            <a href="{{ route('settings.index', ['tab' => 's02']) }}" class="font-semibold underline">{{ $ui('open_settings') }}</a>
                                        </div>
                                    @endif
                                    @unless ($ch['provider']['connected'])
                                        <div class="mb-4 rounded-xl bg-amber-100 px-3 py-2 text-sm text-amber-700">{{ $t('provider.not_connected') }}</div>
                                    @endunless
                                    <label class="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5">
                                        <span class="text-sm font-semibold">{{ $ui('field_enabled') }}</span>
                                        <input type="hidden" name="enabled" value="0">
                                        <input type="checkbox" name="enabled" value="1" @checked($ch['enabled']) class="rounded border-line text-primary-600">
                                    </label>
                                    <div class="mt-4">
                                        <label for="ch-sender-{{ $ch['key'] }}" class="sf-field-label">{{ $ui('sender_' . $ch['key']) }}</label>
                                        <input id="ch-sender-{{ $ch['key'] }}" name="sender" type="{{ $ch['key'] === 'email' ? 'email' : 'text' }}" maxlength="160" dir="ltr"
                                               class="sf-input text-start" value="{{ old('sender', $ch['sender']) }}">
                                        <x-input-error :messages="$errors->get('sender')" class="mt-1" />
                                    </div>
                                    <div class="mt-4">
                                        <label for="ch-notes-{{ $ch['key'] }}" class="sf-field-label">{{ $ui('notes') }}</label>
                                        <textarea id="ch-notes-{{ $ch['key'] }}" name="notes" rows="2" maxlength="500" class="sf-input">{{ old('notes', $ch['notes']) }}</textarea>
                                    </div>
                                    <div class="mt-5 flex justify-end gap-2">
                                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ $ui('save') }}</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            @endif

        {{-- ============================================================ --}}
        {{-- T2 قوالب الرسائل                                              --}}
        {{-- ============================================================ --}}
        @elseif ($tab === 'templates')
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-5 items-start">
                <div class="space-y-5 min-w-0">
                    <section class="sf-card overflow-hidden">
                        <p class="flex items-start gap-2.5 border-b border-line bg-background/60 px-5 py-3 text-sm text-ink">
                            <x-icon name="info" class="mt-0.5 w-4 h-4 shrink-0 text-muted" />
                            {{ $t('templates.intro') }}
                        </p>
                        @if ($templateGroups->isEmpty())
                            <x-state-empty icon="edit" :title="$t('templates.empty_title')" :hint="$t('templates.empty_body')">
                                @if ($canRecord)
                                    <x-slot name="actions">
                                        <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-template-add')">{{ $ui('new_template') }}</button>
                                    </x-slot>
                                @endif
                            </x-state-empty>
                        @elseif ($filteredGroups->isEmpty())
                            <x-state-filtered-empty :title="$t('templates.no_results_title')" :hint="$t('templates.no_results_body')">
                                <x-slot name="actions">
                                    <a href="{{ route('communications.index', ['tab' => 'templates']) }}" class="sf-btn sf-btn-secondary">{{ $t('templates.clear_filters') }}</a>
                                </x-slot>
                            </x-state-filtered-empty>
                        @else
                            <div class="overflow-x-auto">
                                <table class="sf-table w-full text-[13px]">
                                    <thead>
                                        <tr>
                                            <th class="text-right">{{ $t('templates.col_template') }}</th>
                                            <th class="text-right">{{ $t('templates.col_channels') }}</th>
                                            <th class="text-right">{{ $t('templates.col_approval') }}</th>
                                            <th class="text-right">{{ $t('templates.col_variables') }}</th>
                                            <th class="text-right">{{ $t('templates.col_trigger') }}</th>
                                            <th class="text-right"><span class="sr-only">{{ $ui('actions') }}</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($filteredGroups as $group)
                                            @php
                                                $vars = collect($group['variables']);
                                                $varLabel = fn ($v) => str_replace('_', ' ', $v);
                                            @endphp
                                            <tr>
                                                <td class="font-semibold text-ink min-w-[8.5rem]">{{ $group['name'] }}</td>
                                                <td class="whitespace-nowrap">{{ collect($group['channels'])->map($short)->implode(' · ') }}</td>
                                                <td>
                                                    <span class="sf-badge {{ $approvalColor[$group['provider_approval']] }}" title="{{ $t('templates.provider_badge', ['state' => $t('templates.approval.' . $group['provider_approval'])]) }}">{{ $t('templates.approval.' . $group['provider_approval']) }}</span>
                                                    @unless ($group['approved'])
                                                        <div class="mt-1 text-[11px] text-amber-700 whitespace-nowrap">{{ $t('templates.internal_pending') }}</div>
                                                    @endunless
                                                </td>
                                                <td>
                                                    @if ($vars->isEmpty())
                                                        <span class="text-xs text-muted whitespace-nowrap">{{ $t('templates.no_variables') }}</span>
                                                    @else
                                                        <span class="sf-badge badge-gray whitespace-nowrap" title="{{ $vars->map($varLabel)->implode('، ') }}">{{ trans_choice('m12.templates.vars_count', $vars->count(), ['count' => $vars->count()]) }}</span>
                                                        <span class="sr-only">: {{ $vars->map($varLabel)->implode('، ') }}</span>
                                                    @endif
                                                    @if ($group['unknown'] !== [])
                                                        <div class="mt-1"><span class="sf-badge badge-red">{{ $t('templates.unknown_badge') }}: {{ implode('، ', $group['unknown']) }}</span></div>
                                                    @endif
                                                </td>
                                                <td class="text-xs min-w-[7.5rem]">{{ $group['trigger_label'] }}</td>
                                                <td class="text-end">
                                                    <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('communications.index', array_filter(['tab' => 'templates', 'channel' => $channelFilter, 'preview' => $group['items'][0]->id])) }}#sf-preview"
                                                       aria-label="{{ $ui('open_preview', ['name' => $group['name']]) }}">{{ $ui('preview') }}</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>

                    @if ($preview)
                        @php $pt = $preview['template']; @endphp
                        <section id="sf-preview" class="sf-card p-5" aria-labelledby="sf-preview-title">
                            <h2 id="sf-preview-title" class="text-[15px] font-bold font-display">{{ $t('templates.preview_title', ['name' => $pt->name]) }}</h2>
                            <p class="mt-1 text-xs text-muted">
                                {{ $preview['record'] ? $t('templates.preview_record', ['name' => $preview['record']->contact_name]) : $t('templates.preview_no_record') }}
                            </p>
                            <div class="mt-3 space-y-3">
                                @foreach ($preview['items'] as $item)
                                    @php $tpl = $item['template']; $r = $item['rendered']; @endphp
                                    <article class="rounded-xl border border-line bg-background px-4 py-3">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="text-xs text-muted">{{ $t('templates.preview_meta', ['channel' => $short($tpl->channel)]) }}</span>
                                            <span class="flex flex-wrap items-center gap-1.5">
                                                <span class="sf-badge {{ $approvalColor[$item['provider_approval']] ?? 'badge-gray' }}" title="{{ $t('templates.provider_badge', ['state' => $t('templates.approval.' . $item['provider_approval'])]) }}">{{ $t('templates.approval.' . $item['provider_approval']) }}</span>
                                                <span class="sf-badge {{ $tpl->is_approved ? 'badge-green' : 'badge-amber' }}">{{ $tpl->is_approved ? $t('templates.internal_approved_badge') : $t('templates.internal_pending_badge') }}</span>
                                            </span>
                                        </div>
                                        @if ($r['subject'])
                                            <p class="mt-2 text-sm"><span class="text-muted">{{ $ui('subject') }}:</span> <span class="font-semibold">{{ $r['subject'] }}</span></p>
                                        @endif
                                        <p class="mt-2 whitespace-pre-wrap text-[13px] leading-[1.8] text-ink">{{ $r['body'] }}</p>
                                        @unless ($r['sendable'])
                                            <p class="mt-2 text-xs text-red-700">{{ $t('templates.preview_blocked', ['vars' => implode('، ', array_merge($r['unknown'], $r['missing']))]) }}</p>
                                        @endunless
                                        @if ($canRecord)
                                            <div class="mt-3 flex flex-wrap justify-end gap-2">
                                                @if (! $tpl->is_approved)
                                                    <form method="POST" action="{{ route('communications.templates.approve', ['template' => $tpl->id]) }}">
                                                        @csrf
                                                        <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ $ui('approve') }}</button>
                                                    </form>
                                                @else
                                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data
                                                            @click="$dispatch('sf-open-send', { id: {{ $tpl->id }}, channel: '{{ $tpl->channel }}' })">{{ $t('templates.record_send') }}</button>
                                                @endif
                                            </div>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                            <p class="mt-3 text-xs text-muted">{{ $t('templates.preview_note') }}</p>
                        </section>
                    @endif
                </div>

                <aside class="space-y-5">
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('templates.not_in_template') }}</h2>
                        <p class="mt-2 text-xs leading-[1.8] text-muted">{{ $t('templates.not_in_template_body') }}</p>
                    </section>
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('templates.enabled_channels') }}</h2>
                        <dl class="mt-2 divide-y divide-line">
                            @foreach ($channels as $ch)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-[13px] text-muted">{{ $chName($ch['key']) }}</dt>
                                    <dd><span class="sf-badge {{ $ch['enabled'] ? 'badge-green' : 'badge-gray' }}">{{ $ch['enabled'] ? $t('templates.enabled') : $t('templates.disabled') }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                        @unless ($anyProvider)
                            <p class="mt-2 text-xs text-amber-700">{{ $t('provider.not_connected') }}</p>
                        @endunless
                        <a href="{{ route('settings.index', ['tab' => 'integrations']) }}" class="sf-btn sf-btn-secondary mt-3 w-full justify-center">{{ $t('templates.manage_integrations') }}</a>
                    </section>
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('templates.usage') }}</h2>
                        <dl class="mt-2 divide-y divide-line">
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-[13px] text-muted">{{ $t('templates.usage_auto') }}</dt>
                                <dd class="text-[13px] font-semibold tabular-nums">{{ $templateGroups->where('trigger.auto', true)->count() }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-[13px] text-muted">{{ $t('templates.usage_manual') }}</dt>
                                <dd class="text-[13px] font-semibold tabular-nums">{{ $templateGroups->where('trigger.auto', false)->count() }}</dd>
                            </div>
                        </dl>
                        <p class="mt-2 border-t border-line pt-3 text-xs leading-[1.8] text-muted">{{ $t('templates.usage_note') }}</p>
                    </section>
                </aside>
            </div>

        {{-- ============================================================ --}}
        {{-- T3 سجل التسليم                                                --}}
        {{-- ============================================================ --}}
        @else
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-5 items-start">
                <section class="sf-card overflow-hidden min-w-0">
                    <p class="flex items-start gap-2.5 border-b border-line bg-background/60 px-5 py-3 text-sm text-ink">
                        <x-icon name="info" class="mt-0.5 w-4 h-4 shrink-0 text-muted" />
                        {{ $t('log.intro') }}
                    </p>
                    @if ($deliveryTotal === 0)
                        <x-state-empty icon="activity" :title="$t('log.empty_title')" :hint="$t('log.empty_body')" />
                    @else
                        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3 p-5">
                            @foreach (['sent', 'delivered', 'read', 'awaiting', 'failed'] as $k)
                                <div class="rounded-2xl bg-background px-4 py-3">
                                    <div class="text-xs text-muted">{{ $k === 'sent' && $periodFilter === 'today' ? $t('log.kpi.sent_today') : $t('log.kpi.' . $k) }}</div>
                                    <div class="mt-1 text-2xl font-bold font-display tabular-nums {{ $k === 'failed' && $summary['failed'] > 0 ? 'text-red-700' : 'text-ink' }}">{{ \Illuminate\Support\Number::format($summary[$k]) }}</div>
                                </div>
                            @endforeach
                        </div>
                        @if ($deliveries->isEmpty())
                            <x-state-filtered-empty :title="$t('log.no_results_title')" :hint="$t('log.no_results_body')">
                                <x-slot name="actions">
                                    <a href="{{ route('communications.index', ['tab' => 'deliveries']) }}" class="sf-btn sf-btn-secondary">{{ $t('templates.clear_filters') }}</a>
                                </x-slot>
                            </x-state-filtered-empty>
                        @else
                            <div class="overflow-x-auto">
                                <table class="sf-table w-full text-[13px]">
                                    <thead>
                                        <tr>
                                            <th class="text-right">{{ $t('log.col_time') }}</th>
                                            <th class="text-right">{{ $t('log.col_recipient') }}</th>
                                            <th class="text-right">{{ $t('log.col_channel') }}</th>
                                            <th class="text-right">{{ $t('log.col_template') }}</th>
                                            <th class="text-right">{{ $t('log.col_status') }}</th>
                                            <th class="text-right">{{ $t('log.col_executor') }}</th>
                                            <th class="text-right">{{ $t('log.col_detail') }}</th>
                                            @if ($canRecord)
                                                <th class="text-right"><span class="sr-only">{{ $ui('actions') }}</span></th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($deliveries as $log)
                                            <tr>
                                                <td class="text-muted whitespace-nowrap">{{ $when($log->sent_at ?? $log->created_at) }}</td>
                                                <td>
                                                    @if ($log->opportunity)
                                                        <a class="font-semibold text-primary-700 hover:underline whitespace-nowrap" href="{{ route('leads.show', ['opportunity' => $log->opportunity_id]) }}">{{ $log->opportunity->contact_name }}</a>
                                                        @if ($log->application)
                                                            <div class="text-[11px]"><a class="text-primary-700 hover:underline bidi-ltr" href="{{ route('applications.show', ['application' => $log->application_id]) }}">{{ $log->application->reference }}</a></div>
                                                        @endif
                                                    @else
                                                        <span class="bidi-ltr text-xs">{{ $log->recipient }}</span>
                                                    @endif
                                                </td>
                                                <td class="whitespace-nowrap">{{ $short($log->channel) }}</td>
                                                <td class="text-xs">{{ $log->template?->name ?? $t('log.no_template') }}</td>
                                                <td><span class="sf-badge {{ $statusBadge[$log->status] ?? 'badge-gray' }}">{{ $log->status_label }}</span></td>
                                                <td class="text-xs whitespace-nowrap">
                                                    {{ $log->sender?->name ?? $t('log.executor_unknown') }}
                                                    @if ($log->transport)
                                                        <div class="text-[11px] text-muted">{{ $t('log.transport.' . $log->transport) }}</div>
                                                    @endif
                                                </td>
                                                <td class="text-xs text-muted min-w-[8rem]">
                                                    @if ($log->status === 'failed')
                                                        <div class="text-red-700">{{ $log->failure_reason ? $t('log.reasons.' . $log->failure_reason) : ($log->error ?? '—') }}</div>
                                                    @elseif (in_array($log->status, ['sent', 'accepted'], true))
                                                        <div>{{ $t('log.detail_awaiting') }}</div>
                                                    @elseif ($log->status === 'read' && $log->delivered_at && $log->read_at)
                                                        <div>{{ $t('log.detail_delivered_read', ['d' => $log->delivered_at->format('H:i'), 'r' => $log->read_at->format('H:i')]) }}</div>
                                                    @else
                                                        <div>—</div>
                                                    @endif
                                                    @if ((int) $log->attempts > 1)
                                                        <div>{{ $t('log.detail_attempts', ['n' => $log->attempts]) }}</div>
                                                    @endif
                                                </td>
                                                @if ($canRecord)
                                                    <td class="text-end whitespace-nowrap ps-0 w-10">
                                                        @if ($log->transport !== 'provider' && $log->direction === 'out' && (isset($deliveryNext[$log->status]) || $log->status === 'failed'))
                                                            @php
                                                                $dsNext = $deliveryNext[$log->status] ?? null;
                                                                $dsPayload = [
                                                                    'url' => route('communications.deliveries.status', ['delivery' => $log->id]),
                                                                    'next' => $dsNext,
                                                                    'nextLabel' => $dsNext ? $t('log.record_status', ['status' => __('messages.comms.delivery_status.' . $dsNext)]) : null,
                                                                    'failed' => $log->status === 'failed',
                                                                    'who' => $log->opportunity?->contact_name ?? $log->recipient,
                                                                ];
                                                            @endphp
                                                            <button type="button" class="sf-icon-btn w-8 h-8" x-data title="{{ $t('log.update_status') }}"
                                                                    @click="$dispatch('sf-delivery-status', @js($dsPayload))"
                                                                    aria-label="{{ $t('log.update_status') }} — {{ $log->opportunity?->contact_name ?? $log->recipient }}"><x-icon name="more" class="w-4 h-4" /></button>
                                                        @endif
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <x-pagination :paginator="$deliveries" :always="true" />
                        @endif
                        @if ($summary['failed'] > 0)
                            @php
                                $reasonText = collect($summary['reasons'])->filter()->map(fn ($n, $k) => $t('log.reasons.' . $k) . ' ' . $n)->implode('، ');
                            @endphp
                            <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-3 border-t border-amber-500/30 bg-amber-100 px-5 py-3.5">
                                <p class="flex flex-1 min-w-0 items-start gap-2 text-xs leading-[1.8] text-amber-700" role="note">
                                    <x-icon name="alert" class="mt-0.5 w-4 h-4 shrink-0" />
                                    {{ trans_choice('m12.log.failed_banner', $summary['failed'], ['count' => $summary['failed'], 'reasons' => $reasonText]) }}
                                </p>
                                <button type="button" class="sf-btn sf-btn-secondary shrink-0" disabled aria-disabled="true" aria-describedby="sf-bulk-retry-why" title="{{ $t('log.bulk_retry_disabled') }}">{{ $t('log.bulk_retry') }}</button>
                                <span id="sf-bulk-retry-why" class="sr-only">{{ $t('log.bulk_retry_disabled') }}</span>
                            </div>
                        @endif
                    @endif
                </section>

                <aside class="space-y-5">
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('log.meaning_title') }}</h2>
                        <dl class="mt-2 divide-y divide-line">
                            @foreach (__('m12.log.meaning') as $key => $meaning)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-[13px] text-muted">{{ __('messages.comms.delivery_status.' . $key) }}</dt>
                                    <dd class="text-[13px] font-medium text-ink text-end">{{ $meaning }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="mt-2 border-t border-line pt-3 text-xs leading-[1.8] text-muted">{{ $t('log.meaning_note') }}</p>
                    </section>
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('log.reasons_title') }}</h2>
                        <dl class="mt-2 divide-y divide-line">
                            @foreach (['channel_disabled', 'outside_window', 'invalid_recipient', 'recipient_opted_out'] as $rk)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-[13px] text-muted">{{ $t('log.reasons.' . $rk) }}</dt>
                                    <dd class="text-[13px] font-semibold tabular-nums">{{ $summary['reasons'][$rk] ?? 0 }}</dd>
                                </div>
                            @endforeach
                            {{-- كل فشل يُحتسب في سبب: ما لا ينتمي للأسباب الأربعة (أو بلا سبب مسجل) يظهر في «أخرى»، فيساوي المجموع مؤشر «فشلت». --}}
                            @if (($summary['reasons']['other'] ?? 0) > 0)
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-[13px] text-muted">{{ $t('log.reasons_other_row') }}</dt>
                                    <dd class="text-[13px] font-semibold tabular-nums">{{ $summary['reasons']['other'] }}</dd>
                                </div>
                            @endif
                        </dl>
                        <p class="mt-2 border-t border-line pt-3 text-xs leading-[1.8] text-muted">{{ $t('log.reasons_note') }}</p>
                    </section>
                    <section class="sf-card p-5">
                        <h2 class="text-[15px] font-bold font-display">{{ $t('log.limits_title') }}</h2>
                        <p class="mt-2 text-xs leading-[1.8] text-muted">{{ $t('log.limits_body') }}</p>
                    </section>
                </aside>
            </div>
        @endif
    </div>

    @if ($canRecord)
        {{-- تسجيل حالة رسالة يدويًا (لا موفر متصل يرسل إشعار التسليم) --}}
        <div x-data="{ open: false, d: {} }" x-on:sf-delivery-status.window="d = $event.detail; open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="sf-ds-title">
                    <div class="p-5">
                        <div class="flex items-center justify-between mb-2">
                            <h2 id="sf-ds-title" class="text-base font-bold font-display">{{ $t('log.update_status_title') }}</h2>
                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                        </div>
                        <p class="text-xs text-muted mb-4"><span x-text="d.who"></span> — {{ $t('log.update_status_hint') }}</p>
                        <div class="space-y-3">
                            <template x-if="d.next">
                                <form method="POST" :action="d.url">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" :value="d.next">
                                    <button type="submit" class="sf-btn sf-btn-primary w-full justify-center" x-text="d.nextLabel"></button>
                                </form>
                            </template>
                            <template x-if="d.next">
                                <form method="POST" :action="d.url" class="flex items-end gap-2 rounded-xl border border-line p-3">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="failed">
                                    <div class="flex-1">
                                        <label class="sf-field-label" for="sf-ds-reason">{{ $t('log.failure_reason_label') }}</label>
                                        <select id="sf-ds-reason" name="failure_reason" class="sf-input w-full">
                                            @foreach (__('m12.log.reasons') as $rk => $rl)
                                                <option value="{{ $rk }}">{{ $rl }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button type="submit" class="sf-btn sf-btn-danger">{{ $t('log.record_failed') }}</button>
                                </form>
                            </template>
                            <template x-if="d.failed">
                                <form method="POST" :action="d.url">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="status" value="sent">
                                    <button type="submit" class="sf-btn sf-btn-primary w-full justify-center">{{ $t('log.retry_manual') }}</button>
                                </form>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- قالب جديد --}}
        <div x-data="{ open: @js($errors->has('template_form')) }" x-on:sf-open-template-add.window="open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.comms.template_new') }}">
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
                                    <x-input-label for="ts">{{ __('messages.comms.field_scenario') }} <span class="text-red-500">*</span></x-input-label>
                                    <select id="ts" name="scenario" class="sf-input w-full" required>
                                        @foreach ($scenarios as $scenario)
                                            <option value="{{ $scenario }}" @selected(old('scenario') === $scenario)>{{ __('messages.comms.scenarios.' . $scenario) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="tc">{{ __('messages.comms.col_channel') }} <span class="text-red-500">*</span></x-input-label>
                                    <select id="tc" name="channel" class="sf-input w-full" required>
                                        @foreach ($allChannels as $ch)
                                            <option value="{{ $ch['key'] }}" @selected(old('channel') === $ch['key'])>{{ $ch['label'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <x-input-label for="tsub">{{ __('messages.comms.field_subject') }}</x-input-label>
                                <x-text-input id="tsub" name="subject" class="w-full" value="{{ old('subject') }}" />
                            </div>
                            <div>
                                <x-input-label for="tb">{{ __('messages.comms.field_body') }} <span class="text-red-500">*</span></x-input-label>
                                <textarea id="tb" name="body" rows="4" class="sf-input w-full" required aria-describedby="tb-vars">{{ old('body') }}</textarea>
                                <p id="tb-vars" class="sf-hint mt-1">{{ $t('templates.variables_hint', ['vars' => collect(\App\Services\Comms\TemplateRenderer::KNOWN)->map($wrapVar)->implode(' · ')]) }}</p>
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

        {{-- تسجيل إرسال يدوي (لا موفر متصل) --}}
        <div x-data="{ open: @js($errors->has('send_form')), id: null, channel: null }"
             x-on:sf-open-send.window="open = true; id = $event.detail.id; channel = $event.detail.channel" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ $t('log.send_title') }}">
                    <form method="POST" action="{{ route('communications.send') }}" class="p-5">
                        @csrf
                        <div class="flex items-center justify-between mb-4">
                            <h2 class="text-sm font-semibold font-display">{{ $t('log.send_title') }}</h2>
                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                <x-icon name="x" class="w-4 h-4" />
                            </button>
                        </div>
                        <p class="text-xs text-amber-700 mb-4">{{ $t('log.send_hint') }}</p>
                        @if ($errors->has('send_form'))
                            <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('send_form') }}</div>
                        @endif
                        <div class="space-y-3">
                            <div>
                                <x-input-label for="sd-t">{{ __('messages.comms.col_template') }}</x-input-label>
                                <select id="sd-t" name="template_id" class="sf-input w-full" required>
                                    @foreach ($templates->where('is_approved', true) as $template)
                                        <option value="{{ $template->id }}" x-bind:selected="id === {{ $template->id }}">{{ $template->name }} ({{ $template->channel_label }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="sd-c">{{ __('messages.comms.col_channel') }}</x-input-label>
                                <select id="sd-c" name="channel" class="sf-input w-full" required>
                                    @foreach ($allChannels->where('enabled', true) as $ch)
                                        <option value="{{ $ch['key'] }}" x-bind:selected="channel === '{{ $ch['key'] }}'">{{ $ch['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label for="sd-o">{{ __('messages.comms.select_opportunity') }}</x-input-label>
                                <select id="sd-o" name="opportunity_id" class="sf-input w-full">
                                    <option value="">{{ __('messages.leads.filter_all') }}</option>
                                    @foreach ($opportunities as $opportunity)
                                        <option value="{{ $opportunity->id }}">{{ $opportunity->contact_name }} · {{ $opportunity->phone }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="flex justify-end gap-2 mt-4">
                            <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary">{{ $t('log.send_submit') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</x-app-layout>
