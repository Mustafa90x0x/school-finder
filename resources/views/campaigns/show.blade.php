@php
$moduleData = \App\Support\ModuleCatalog::find('M07');
$moduleName = __('messages.module.M07');
$recordTabs = [
    ['key' => 'settings', 'label' => __('messages.campaigns.record_tabs.settings'), 'url' => route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])],
    ['key' => 'performance', 'label' => __('messages.campaigns.record_tabs.performance'), 'url' => route('campaigns.show', ['campaign' => $campaign, 'tab' => 'performance'])],
];
$statusActions = [
    'draft' => [['action' => 'launch', 'label' => __('messages.campaigns.launch_btn'), 'style' => 'sf-btn-primary']],
    'active' => [['action' => 'pause', 'label' => __('messages.campaigns.pause_btn'), 'style' => 'sf-btn-secondary']],
    'paused' => [
        ['action' => 'resume', 'label' => __('messages.campaigns.resume_btn'), 'style' => 'sf-btn-primary'],
        ['action' => 'end', 'label' => __('messages.campaigns.end_btn'), 'style' => 'sf-btn-secondary'],
    ],
    'ended' => [['action' => 'archive', 'label' => __('messages.campaigns.archive_btn'), 'style' => 'sf-btn-secondary']],
    'archived' => [],
];
@endphp

<x-app-layout
    :active="'M07'"
    title="{{ $campaign->name }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => $campaign->name],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$campaign->name"
            :subtitle="__('messages.campaigns.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-{{ $campaign->status_color }}">{{ $campaign->status_label }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <x-tabs
            :items="[
                ['key' => 'campaigns', 'label' => __('messages.campaigns.tabs.campaigns'), 'url' => route('campaigns.index')],
                ['key' => 'create', 'label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', ['step' => 1])],
            ]"
            :active="'campaigns'"
        />

        <x-card>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="w-11 h-11 rounded-xl bg-[#0F5E5A]/10 text-[#0F5E5A] flex items-center justify-center shrink-0">
                        <x-icon name="megaphone" class="w-6 h-6" />
                    </span>
                    <div class="min-w-0">
                        <div class="font-semibold font-display text-ink">{{ $campaign->name }}</div>
                        <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                            <span class="sf-badge badge-teal">{{ $campaign->objective_label }}</span>
                            @foreach ($campaign->channels_labels as $channel)
                                <span class="text-[10px] px-2 py-0.5 rounded-md bg-[#F5F3EE] text-muted">{{ $channel }}</span>
                            @endforeach
                        </div>
                        <div class="mt-2 text-[11px] text-muted space-y-0.5">
                            <div class="flex items-center gap-1">
                                <x-icon name="card" class="w-3.5 h-3.5" />
                                @if ($campaign->budget)
                                    <span class="bidi-ltr">{{ Number::format($campaign->budget, 2) }} {{ $campaign->currency }} · {{ __('messages.campaigns.field_goal') }}: {{ Number::format($campaign->goal_leads ?? 0) }}</span>
                                @else
                                    <span>{{ __('messages.campaigns.field_goal') }}: {{ Number::format($campaign->goal_leads ?? 0) }}</span>
                                @endif
                            </div>
                            @if ($campaign->start_at)
                                <div class="flex items-center gap-1">
                                    <x-icon name="visit" class="w-3.5 h-3.5" />
                                    <span class="bidi-ltr">{{ $campaign->start_at->format('Y-m-d') }} → {{ $campaign->end_at?->format('Y-m-d') ?? '…' }}</span>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                @if ($campaign->status === 'draft')
                    <div class="flex items-center gap-2 shrink-0">
                        <a class="sf-btn sf-btn-secondary sf-btn-sm"
                           href="{{ route('campaigns.create', ['step' => 1, 'campaign' => $campaign->id]) }}">
                            {{ __('messages.campaigns.list_empty_cta') }}
                        </a>
                    </div>
                @endif

                @if (isset($statusActions[$campaign->status]) && $statusActions[$campaign->status])
                    <div class="flex items-center gap-2 shrink-0">
                        @foreach ($statusActions[$campaign->status] as $action)
                            <form method="POST" action="{{ route('campaigns.status', ['campaign' => $campaign, 'action' => $action['action']]) }}">
                                @csrf
                                <button type="submit" class="sf-btn sf-btn-sm {{ $action['style'] }}">
                                    {{ $action['label'] }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                @endif
            </div>

            @if ($errors->has('status_form'))
                <div class="mt-4 rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('status_form') }}</div>
            @endif
        </x-card>

        <x-tabs :items="$recordTabs" :active="$tab" />

        @if ($tab === 'settings')
            <x-card :title="__('messages.campaigns.record_tabs.settings')">
                @if ($errors->has('settings_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('settings_form') }}</div>
                @endif
                <form method="POST" action="{{ route('campaigns.settings.update', $campaign) }}" class="space-y-5">
                    @csrf
                    @method('PATCH')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name', $campaign->name) }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_objective') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="objective" class="w-full rounded-xl border-[#E3DFD6] text-sm">
                                @foreach ($objectives as $key => $cfg)
                                    <option value="{{ $key }}" {{ old('objective', $campaign->objective) === $key ? 'selected' : '' }}>{{ __('messages.campaigns.objectives.' . $key) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_budget') }}</x-input-label>
                            <x-text-input name="budget" type="number" step="0.01" min="0" class="w-full bidi-ltr" value="{{ old('budget', $campaign->budget) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_currency') }}</x-input-label>
                            <select name="currency" class="w-full rounded-xl border-[#E3DFD6] text-sm">
                                @foreach ($currencies as $currency)
                                    <option value="{{ $currency }}" {{ old('currency', $campaign->currency) === $currency ? 'selected' : '' }}>{{ $currency }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_goal') }}</x-input-label>
                            <x-text-input name="goal_leads" type="number" min="0" class="w-full" value="{{ old('goal_leads', $campaign->goal_leads) }}" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_start') }}</x-input-label>
                            <x-text-input name="start_at" type="date" class="w-full bidi-ltr" value="{{ old('start_at', $campaign->start_at?->format('Y-m-d')) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_end') }}</x-input-label>
                            <x-text-input name="end_at" type="date" class="w-full bidi-ltr" value="{{ old('end_at', $campaign->end_at?->format('Y-m-d')) }}" />
                        </div>
                    </div>

                    <div>
                        <x-input-label>{{ __('messages.campaigns.field_notes') }}</x-input-label>
                        <textarea name="notes" rows="3" class="w-full rounded-xl border-[#E3DFD6] text-sm">{{ old('notes', $campaign->notes) }}</textarea>
                    </div>

                    <div class="pt-2 border-t border-[#E3DFD6] flex justify-end">
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            {{ __('messages.common.save') }}
                        </button>
                    </div>
                </form>
            </x-card>

        @else
            {{-- الأداء — أرقام الإسناد فقط (لا تُعرض أرقام حملة بلا إسناد) --}}
            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-4">
                <x-stat-card :label="__('messages.campaigns.perf_leads')" :value="Number::format($kpis['leads'])" icon="users" />
                <x-stat-card :label="__('messages.campaigns.perf_applied')" :value="Number::format($kpis['applied'])" icon="document-text" />
                <x-stat-card :label="__('messages.campaigns.perf_enrolled')" :value="Number::format($kpis['enrolled'])" icon="check" />
                <x-stat-card :label="__('messages.campaigns.perf_rejected')" :value="Number::format($kpis['rejected'])" icon="x" />
                <x-stat-card :label="__('messages.campaigns.perf_conversion')" :value="$kpis['conversion_rate'] !== null ? Number::format($kpis['conversion_rate']) . '%' : '—'" icon="activity" />
            </div>

            <x-card :title="__('messages.campaigns.perf_stages_title')">
                @if ($kpis['leads'] === 0)
                    <p class="text-sm text-muted">{{ __('messages.campaigns.perf_no_leads') }}</p>
                @else
                    <div class="space-y-3">
                        @foreach ($stages as $stage)
                            <div class="flex items-center gap-3">
                                <span class="w-24 shrink-0 text-xs text-muted">{{ $stage['label'] }}</span>
                                <div class="flex-1 h-2 rounded-full bg-[#E3DFD6] overflow-hidden">
                                    @php $pct = $kpis['leads'] ? (int) round(($kpis['stages'][$stage['key']] ?? 0) / $kpis['leads'] * 100) : 0; @endphp
                                    <div class="h-full transition-all" style="width: {{ $pct }}%; background-color: var(--color-{{ $stage['color'] }}-500);"></div>
                                </div>
                                <span class="w-10 shrink-0 text-right text-sm font-semibold bidi-ltr text-ink">{{ Number::format($kpis['stages'][$stage['key']] ?? 0) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-card>

            <x-card :title="__('messages.campaigns.attribution_title')">
                @if ($errors->has('attribution_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('attribution_form') }}</div>
                @endif

                <div class="mb-6">
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h3 class="text-sm font-semibold font-display text-ink">{{ __('messages.campaigns.attribution_unattributed') }}</h3>
                        <span class="text-[11px] text-muted">{{ __('messages.campaigns.attribution_unattributed_hint') }}</span>
                    </div>

                    @if ($unattributed->isEmpty())
                        <p class="text-sm text-muted rounded-lg bg-[#F5F3EE] px-3 py-2.5">{{ __('messages.campaigns.attribution_empty') }}</p>
                    @else
                        <form method="POST" action="{{ route('campaigns.attribute', $campaign) }}" class="space-y-3">
                            @csrf
                            <div class="rounded-xl border border-[#E3DFD6] divide-y divide-[#E3DFD6] max-h-72 overflow-auto">
                                @foreach ($unattributed as $opportunity)
                                    <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-[#F5F3EE]/50">
                                        <input type="checkbox" name="opportunity_ids[]" value="{{ $opportunity->id }}" class="accent-[#0F5E5A]">
                                        <span class="flex-1 text-sm text-ink">{{ $opportunity->full_name }}</span>
                                        <span class="text-[11px] text-muted bidi-ltr">{{ $opportunity->phone }}</span>
                                        <span class="text-[11px] text-muted">{{ $opportunity->stage_label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                                    {{ __('messages.campaigns.attribution_attach') }}
                                </button>
                            </div>
                        </form>
                    @endif
                </div>

                <div>
                    <div class="flex items-center justify-between gap-3 mb-3">
                        <h3 class="text-sm font-semibold font-display text-ink">{{ __('messages.campaigns.attributed_by') }} · {{ Number::format($kpis['leads']) }}</h3>
                    </div>

                    @if ($attributed->isEmpty())
                        <p class="text-sm text-muted rounded-lg bg-[#F5F3EE] px-3 py-2.5">{{ __('messages.campaigns.perf_no_leads') }}</p>
                    @else
                        <form method="POST" action="{{ route('campaigns.unattribute', $campaign) }}" class="space-y-3">
                            @csrf
                            <div class="rounded-xl border border-[#E3DFD6] divide-y divide-[#E3DFD6] max-h-72 overflow-auto">
                                @foreach ($attributed as $opportunity)
                                    <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-[#F5F3EE]/50">
                                        <input type="checkbox" name="opportunity_ids[]" value="{{ $opportunity->id }}" class="accent-[#0F5E5A]">
                                        <span class="flex-1 text-sm text-ink">{{ $opportunity->full_name }}</span>
                                        <span class="text-[11px] text-muted bidi-ltr">{{ $opportunity->phone }}</span>
                                        <span class="text-[11px] text-muted">{{ $opportunity->stage_label }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="flex justify-end">
                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">
                                    {{ __('messages.campaigns.attribution_detach') }}
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </x-card>
        @endif
    </div>
</x-app-layout>