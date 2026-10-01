@php
$moduleData = \App\Support\ModuleCatalog::find('M07');
$moduleName = __('messages.module.M07');
$stepMeta = __('messages.campaigns.steps');
$campaignId = $campaign?->id;
@endphp

<x-app-layout
    :active="'M07'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => __('messages.campaigns.tabs.create')],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="__('messages.campaigns.tabs.create')"
            :subtitle="__('messages.campaigns.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M07</span></span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <x-tabs
            :items="[
                ['key' => 'campaigns', 'label' => __('messages.campaigns.tabs.campaigns'), 'url' => route('campaigns.index')],
                ['key' => 'create', 'label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', ['step' => 1, 'campaign' => $campaignId])],
            ]"
            :active="'create'"
        />

        <x-card>
            <div class="mb-6">
                <div class="flex items-center justify-between gap-4">
                    <h2 class="text-sm font-semibold font-display text-ink">{{ $stepMeta[$step] }}</h2>
                    <span class="text-[11px] text-muted">{{ str(__('messages.campaigns.step_indicator'))->replace(['{n}', '{title}'], [$step, $stepMeta[$step]]) }}</span>
                </div>
                <div class="mt-3 flex items-center gap-2" role="progressbar" aria-valuenow="{{ $step }}" aria-valuemin="1" aria-valuemax="4">
                    @foreach (range(1, 4) as $s)
                        <div class="h-1.5 flex-1 rounded-full {{ $s <= $step ? 'bg-[#0F5E5A]' : 'bg-[#E3DFD6]' }}"></div>
                    @endforeach
                </div>
            </div>

            @if ($errors->has('step_form'))
                <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('step_form') }}</div>
            @endif

            <form method="POST" action="{{ route('campaigns.step.store', ['step' => $step]) }}" class="space-y-5">
                @csrf
                @if ($campaignId)
                    <input type="hidden" name="campaign_id" value="{{ $campaignId }}">
                @endif

                {{-- الخطوة 1 — الأساسيات --}}
                @if ($step === 1)
                    <div class="space-y-4">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name', $campaign?->name) }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_objective') }} <span class="text-red-500">*</span></x-input-label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach ($objectives as $key => $cfg)
                                    <label class="flex items-center gap-3 p-3 rounded-xl border border-[#E3DFD6] cursor-pointer has-[:checked]:border-[#0F5E5A] has-[:checked]:bg-[#0F5E5A]/5">
                                        <input type="radio" name="objective" value="{{ $key }}" class="accent-[#0F5E5A]" required
                                               {{ old('objective', $campaign?->objective ?? 'leads') === $key ? 'checked' : '' }}>
                                        <span class="flex-1">
                                            <span class="block text-sm font-medium text-ink">{{ __('messages.campaigns.objectives.' . $key) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="w-full rounded-xl border-[#E3DFD6] text-sm">{{ old('notes', $campaign?->notes) }}</textarea>
                        </div>
                    </div>

                {{-- الخطوة 2 — الجمهور --}}
                @elseif ($step === 2)
                    <div class="space-y-4">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_grade') }} <span class="text-red-500">*</span></x-input-label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                @foreach ($grades as $grade)
                                    <label class="flex items-center gap-2 p-3 rounded-xl border border-[#E3DFD6] cursor-pointer has-[:checked]:border-[#0F5E5A] has-[:checked]:bg-[#0F5E5A]/5">
                                        <input type="checkbox" name="target_grades[]" value="{{ $grade }}" class="accent-[#0F5E5A]"
                                               {{ in_array($grade, (array) (old('target_grades', $campaign?->target_grades ?? [])), true) ? 'checked' : '' }}>
                                        <span class="text-sm text-ink">{{ __('messages.campaigns.target_grades.' . $grade) }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_branch') }} <span class="text-red-500">*</span></x-input-label>
                            @if ($branches->isEmpty())
                                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-sm text-amber-800">{{ __('messages.campaigns.no_branches') }}</div>
                            @else
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    @foreach ($branches as $branch)
                                        <label class="flex items-center gap-2 p-3 rounded-xl border border-[#E3DFD6] cursor-pointer has-[:checked]:border-[#0F5E5A] has-[:checked]:bg-[#0F5E5A]/5">
                                            <input type="checkbox" name="target_branches[]" value="{{ $branch->id }}" class="accent-[#0F5E5A]"
                                                   {{ in_array($branch->id, (array) (old('target_branches', $campaign?->target_branches ?? [])), true) ? 'checked' : '' }}>
                                            <span class="text-sm text-ink">{{ $branch->name }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                {{-- الخطوة 3 — القنوات والميزانية --}}
                @elseif ($step === 3)
                    <div class="space-y-5">
                        <div>
                            <x-input-label>{{ __('messages.campaigns.field_channels') }} <span class="text-red-500">*</span></x-input-label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach ($channels as $key => $cfg)
                                    <label class="flex items-center gap-3 p-3 rounded-xl border border-[#E3DFD6] cursor-pointer has-[:checked]:border-[#0F5E5A] has-[:checked]:bg-[#0F5E5A]/5">
                                        <input type="checkbox" name="channels[]" value="{{ $key }}" class="accent-[#0F5E5A]"
                                               {{ in_array($key, (array) (old('channels', $campaign?->channels ?? [])), true) ? 'checked' : '' }}>
                                        <span class="flex-1">
                                            <span class="block text-sm font-medium text-ink">{{ __('messages.campaigns.channels.' . $key) }}</span>
                                        </span>
                                        <span class="w-2 h-2 rounded-full" style="background-color: var(--color-{{ $cfg['color'] }}-500);"></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <x-input-label>{{ __('messages.campaigns.field_budget') }}</x-input-label>
                                <x-text-input name="budget" type="number" step="0.01" min="0" class="w-full bidi-ltr" value="{{ old('budget', $campaign?->budget) }}" />
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.campaigns.field_currency') }}</x-input-label>
                                <select name="currency" class="w-full rounded-xl border-[#E3DFD6] text-sm">
                                    @foreach ($currencies as $currency)
                                        <option value="{{ $currency }}" {{ old('currency', $campaign?->currency ?? 'SAR') === $currency ? 'selected' : '' }}>{{ $currency }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.campaigns.field_goal') }}</x-input-label>
                                <x-text-input name="goal_leads" type="number" min="0" class="w-full" value="{{ old('goal_leads', $campaign?->goal_leads) }}" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <x-input-label>{{ __('messages.campaigns.field_start') }}</x-input-label>
                                <x-text-input name="start_at" type="date" class="w-full bidi-ltr" value="{{ old('start_at', $campaign?->start_at?->format('Y-m-d')) }}" />
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.campaigns.field_end') }}</x-input-label>
                                <x-text-input name="end_at" type="date" class="w-full bidi-ltr" value="{{ old('end_at', $campaign?->end_at?->format('Y-m-d')) }}" />
                            </div>
                        </div>
                    </div>

                {{-- الخطوة 4 — المراجعة والإطلاق --}}
                @else
                    <div class="space-y-4">
                        <div class="rounded-xl border border-[#E3DFD6] divide-y divide-[#E3DFD6]">
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_name') }}</span>
                                <span class="text-sm font-medium text-ink">{{ $campaign?->name ?? '—' }}</span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_objective') }}</span>
                                <span class="sf-badge badge-teal">{{ $campaign ? __('messages.campaigns.objectives.' . $campaign->objective) : '—' }}</span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_grades') }}</span>
                                <span class="text-sm text-ink text-left">
                                    {{ collect($campaign?->target_grades ?? [])->map(fn ($g) => __('messages.campaigns.target_grades.' . $g))->implode('، ') ?: '—' }}
                                </span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_branches') }}</span>
                                <span class="text-sm text-ink text-left">
                                    {{ collect($campaign?->target_branches ?? [])->map(fn ($id) => $branches->firstWhere('id', $id)?->name ?? '—')->implode('، ') ?: '—' }}
                                </span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_channels') }}</span>
                                <span class="text-sm text-ink text-left">
                                    {{ collect($campaign?->channels ?? [])->map(fn ($ch) => __('messages.campaigns.channels.' . $ch))->implode('، ') ?: '—' }}
                                </span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_budget') }}</span>
                                <span class="text-sm text-ink bidi-ltr">{{ $campaign?->budget ? Number::format($campaign->budget, 2) . ' ' . $campaign->currency : '—' }}</span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_dates') }}</span>
                                <span class="text-sm text-ink bidi-ltr">
                                    {{ $campaign?->start_at ? $campaign->start_at->format('Y-m-d') . ' → ' . ($campaign->end_at?->format('Y-m-d') ?? '…') : '—' }}
                                </span>
                            </div>
                            <div class="px-4 py-3 flex items-center justify-between gap-4">
                                <span class="text-xs text-muted">{{ __('messages.campaigns.preview_goal') }}</span>
                                <span class="text-sm text-ink bidi-ltr">{{ $campaign?->goal_leads ? Number::format($campaign->goal_leads) : '—' }}</span>
                            </div>
                        </div>

                        {{-- الإطلاق يتطلب اكتمال الخطوات — مؤشر —— --}}
                        @if ($campaign)
                            @php $missing = app(\App\Services\CampaignService::class)->missingForLaunch($campaign); @endphp
                            @if ($missing)
                                <div class="rounded-lg bg-amber-50 border border-amber-200 px-3 py-2 text-sm text-amber-800">
                                    {{ __('messages.campaigns.launch_incomplete') }} — <span class="font-medium">{{ implode('، ', array_values($missing)) }}</span>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif

                <div class="pt-4 border-t border-[#E3DFD6] flex items-center justify-between gap-3">
                    @if ($step > 1)
                        <a class="sf-btn sf-btn-secondary sf-btn-sm"
                           href="{{ route('campaigns.create', ['step' => $step - 1, 'campaign' => $campaignId]) }}">
                            <x-icon name="arrow-right" class="w-4 h-4" />
                            {{ __('messages.campaigns.back_step') }}
                        </a>
                    @else
                        <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.index') }}">{{ __('messages.common.cancel') }}</a>
                    @endif

                    @if ($step === 4)
                        <div class="flex items-center gap-2">
                            <button type="submit" name="commit" value="save" class="sf-btn sf-btn-secondary sf-btn-sm">
                                {{ __('messages.campaigns.save_draft_btn') }}
                            </button>
                            <button type="submit" name="commit" value="launch" class="sf-btn sf-btn-primary sf-btn-sm">
                                <x-icon name="activity" class="w-4 h-4" />
                                {{ __('messages.campaigns.launch_btn') }}
                            </button>
                        </div>
                    @else
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            {{ __('messages.campaigns.next_step') }}
                            <x-icon name="arrow-left" class="w-4 h-4" />
                        </button>
                    @endif
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>