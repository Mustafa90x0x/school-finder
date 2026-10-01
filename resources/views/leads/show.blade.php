@php
$moduleName = __('messages.module.M02');
@endphp

<x-app-layout
    :active="'M02'"
    title="{{ $lead->full_name }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('leads.index')],
        ['label' => $lead->full_name],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$lead->full_name"
            :subtitle="$lead->grade . ' · ' . ($lead->academicYear?->name) . ' · ' . ($lead->branch?->name)"
        >
            <x-slot name="actions">
                <a href="{{ route('leads.index') }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                    <x-icon name="arrow-left" class="w-4 h-4 rtl:rotate-180" />
                    <span class="hidden md:inline">{{ __('messages.leads.title') }}</span>
                </a>

                <span class="sf-badge badge-{{ $lead->stage_color }}">
                    <span class="sf-dot"></span>
                    {{ $lead->stage_label }}
                </span>

                {{-- تغيير المرحلة وفق التدفق (M02 S03) --}}
                <form method="POST" action="{{ route('leads.status', $lead) }}" class="inline-flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <select name="status" class="sf-input w-44" onchange="this.form.submit()" aria-label="{{ __('messages.leads.change_status') }}">
                        @foreach ($statuses as $s)
                            <option value="{{ $s['key'] }}" @selected($lead->status === $s['key'])>
                                {{ $s['label'] }}
                            </option>
                        @endforeach
                    </select>
                </form>

                <button
                    type="button"
                    class="sf-btn sf-btn-primary sf-btn-sm"
                    x-data
                    @click="$dispatch('sf-open-edit')"
                >
                    <x-icon name="edit" class="w-4 h-4" />
                    {{ __('messages.leads.edit') }}
                </button>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <p class="text-[11px] text-muted -mb-2">{{ __('messages.leads.status_hint') }}</p>

        {{-- شريط التبويبات الستة (M02 S06) --}}
        <x-tabs
            :items="[
                ['key' => 'overview',    'label' => __('messages.leads.tabs_profile.overview'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'overview'])],
                ['key' => 'activity',    'label' => __('messages.leads.tabs_profile.activity'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'activity'])],
                ['key' => 'inquiries',   'label' => __('messages.leads.tabs_profile.inquiries'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'inquiries'])],
                ['key' => 'visits',      'label' => __('messages.leads.tabs_profile.visits'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'visits'])],
                ['key' => 'tasks',       'label' => __('messages.leads.tabs_profile.tasks'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'tasks'])],
                ['key' => 'application', 'label' => __('messages.leads.tabs_profile.application'), 'url' => route('leads.show', ['opportunity' => $lead, 'tab' => 'application'])],
            ]"
            :active="$tab"
        />

        @php
            $rows = [
                __('messages.leads.field_phone') => $lead->phone,
                __('messages.leads.field_email') => $lead->email,
                __('messages.leads.field_birth_date') => $lead->birth_date?->format('Y-m-d'),
                __('messages.leads.field_stage') => $lead->grade,
                __('messages.leads.filter_branch') => $lead->branch?->name,
                __('messages.leads.filter_year') => $lead->academicYear?->name,
                __('messages.leads.profile.source') => __('messages.leads.channels.' . $lead->source),
                __('messages.leads.field_guardian') => $lead->guardian_name,
                __('messages.leads.field_guardian_relation') => $lead->guardian_relation,
                __('messages.leads.next_follow_up') => $lead->next_follow_up_at?->format('Y-m-d'),
                __('messages.leads.assigned_to') => $lead->assignee?->name,
            ];
        @endphp

        @if ($tab === 'overview')
            {{-- T1: عامة — ملخص البيانات الأساسية --}}
            <x-card :title="__('messages.leads.basic')">
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-5">
                    @foreach ($rows as $key => $value)
                        <div>
                            <dt class="text-[11px] text-muted">{{ $key }}</dt>
                            <dd class="mt-1 text-sm text-ink {{ is_numeric($value) ? 'bidi-ltr text-right' : '' }}">
                                {{ $value ?: __('messages.leads.none') }}
                            </dd>
                        </div>
                    @endforeach
                </dl>

                @if ($lead->notes)
                    <div class="mt-6 border-t border-line pt-4">
                        <h4 class="text-[11px] text-muted">{{ __('messages.leads.field_notes') }}</h4>
                        <p class="mt-1.5 text-sm text-ink whitespace-pre-wrap">{{ $lead->notes }}</p>
                    </div>
                @endif

                <div class="mt-6 border-t border-line pt-4 flex flex-wrap gap-x-8 gap-y-2 text-[11px] text-muted">
                    <span>{{ __('messages.leads.created_at_label') }}: <span class="bidi-ltr font-semibold text-ink">{{ $lead->created_at->translatedFormat('Y-m-d') }}</span></span>
                    @if ($lead->last_activity_at)
                        <span>{{ __('messages.leads.col_last') }}: <span class="bidi-ltr font-semibold text-ink">{{ $lead->last_activity_at->diffForHumans() }}</span></span>
                    @endif
                    <span>{{ __('messages.leads.profile_created_by') }}: <span class="font-semibold text-ink">{{ $lead->creator?->name ?? __('messages.leads.none') }}</span></span>
                </div>
            </x-card>

        @elseif ($tab === 'activity')
            {{-- T2: النشاط — سجل الأحداث والاستفسارات --}}
            <x-card :title="__('messages.leads.tabs_profile.activity')">
                @if ($events)
                    <ol class="relative border-s border-line ms-3 space-y-6">
                        @foreach ($events as $event)
                            <li class="ms-6">
                                <span class="absolute -start-[0.9rem] flex h-5 w-5 items-center justify-center rounded-full bg-primary-50 ring-4 ring-background">
                                    <span class="sf-dot h-2 w-2"></span>
                                </span>
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-xs font-semibold text-ink">{{ $event['title'] }}</span>
                                    @if ($event['at'])
                                        <time class="text-[10px] text-muted bidi-ltr">{{ $event['at']->diffForHumans() }}</time>
                                    @endif
                                </div>
                                @if (! empty($event['by']))
                                    <div class="text-[11px] text-muted mt-0.5">— {{ $event['by'] }}</div>
                                @endif
                                @if (! empty($event['preview']))
                                    <p class="mt-1 text-xs text-muted line-clamp-2 max-w-xl">{{ $event['preview'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-state-empty icon="activity" :hint="__('messages.leads.activity_empty_hint')" />
                @endif
            </x-card>

        @elseif ($tab === 'inquiries')
            {{-- T3: الاستفسارات — محادثة مسجلة واحدة (M02 S20) --}}
            <x-card>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold font-display">{{ __('messages.leads.inquiries_title') }}</h3>
                        <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.leads.inquiries_hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-compose')">
                        <x-icon name="send" class="w-4 h-4" />
                        {{ __('messages.leads.compose') }}
                    </button>
                </div>

                <div class="mt-5 space-y-4">
                    @forelse ($lead->inquiries as $inquiry)
                        <div class="flex gap-3 {{ $inquiry->direction === 'out' ? 'justify-start' : 'justify-end' }}">
                            <div class="{{ $inquiry->direction === 'out' ? 'bg-background border border-line' : 'bg-primary-50 border border-primary-200' }} rounded-lg px-4 py-3 max-w-md w-auto rtl:text-right">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-[10px] font-semibold text-muted">{{ $inquiry->channel_label }}</span>
                                    <span class="sf-badge {{ $inquiry->status === 'failed' ? 'badge-red' : ($inquiry->status === 'read' ? 'badge-green' : 'badge-blue') }}">
                                        {{ $inquiry->status_label }}
                                    </span>
                                    <time class="text-[10px] text-muted bidi-ltr">{{ $inquiry->sent_at?->diffForHumans() }}</time>
                                </div>
                                <p class="mt-1.5 text-sm text-ink whitespace-pre-wrap">{{ $inquiry->content }}</p>
                            </div>
                        </div>
                    @empty
                        <x-state-empty icon="inbox" :hint="__('messages.leads.no_data_hint')" />
                    @endforelse
                </div>
            </x-card>

        @elseif ($tab === 'visits')
            {{-- T4: الزيارات (M03) — زيارة اختيارية بوقت ومكان ومسؤول --}}
            <x-card>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <x-input-label :value="__('messages.leads.tabs_profile.visits')" />
                    <button type="button" x-data @click="$dispatch('sf-open-visit')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.visits.schedule') }}
                    </button>
                </div>
                @forelse ($lead->visits as $visit)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-background px-4 py-3">
                        <div class="flex items-center gap-3">
                            <x-icon name="calendar" class="w-4 h-4 text-primary-700" />
                            <div>
                                <div class="text-sm font-semibold text-ink bidi-ltr">{{ $visit->scheduled_at?->format('Y-m-d H:i') }}</div>
                                <div class="text-[11px] text-muted">
                                    {{ $visit->location ?: __('messages.visits.col_location') . ': —' }}
                                    @if ($visit->responsible)
                                        · {{ $visit->responsible->name }}
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="sf-badge badge-{{ $visit->status_color }}">
                                <span class="sf-dot"></span>
                                {{ $visit->status_label }}
                            </span>
                            @if ($visit->status === 'completed')
                                <span class="sf-badge badge-teal">
                                    {{ $visit->result ? __('messages.visits.results.' . $visit->result) : __('messages.visits.results.pending') }}
                                </span>
                            @endif
                        </div>
                    </div>
                @empty
                    <x-state-empty icon="visit" :hint="__('messages.leads.visits_empty_hint')" />
                @endforelse

                {{-- جدولة زيارة (M03) --}}
                <div x-data="{ open: false }" x-on:sf-open-visit.window="open = true" x-cloak>
                    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.visits.schedule') }}">
                            <form method="POST" action="{{ route('visits.store') }}" class="p-5">
                                @csrf
                                <input type="hidden" name="opportunity_id" value="{{ $lead->id }}">
                                <div class="flex items-center justify-between mb-4">
                                    <div>
                                        <h2 class="text-sm font-semibold font-display">{{ __('messages.visits.schedule') }}</h2>
                                        <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.visits.schedule_hint') }}</p>
                                    </div>
                                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                        <x-icon name="x" class="w-5 h-5" />
                                    </button>
                                </div>
                                @if ($errors->has('visit_form'))
                                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('visit_form') }}</div>
                                @endif
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_time')" />
                                        <x-text-input type="datetime-local" name="scheduled_at" required value="{{ old('scheduled_at') }}" />
                                        <x-input-error :messages="$errors->get('scheduled_at')" class="mt-1" />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_duration')" />
                                        <x-text-input type="number" name="duration_minutes" min="5" max="480"
                                            value="{{ old('duration_minutes', config('schoolfinder.admissions.visit_duration_minutes', 45)) }}" />
                                        <x-input-error :messages="$errors->get('duration_minutes')" class="mt-1" />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_location')" />
                                        <x-text-input type="text" name="location" value="{{ old('location') }}" placeholder="المبنى/القاعة" />
                                    </div>
                                    <div>
                                        <x-input-label :value="__('messages.visits.field_responsible')" />
                                        <select name="responsible_id" class="sf-input">
                                            <option value="">—</option>
                                            @foreach ($team as $member)
                                                <option value="{{ $member->id }}" @selected(old('responsible_id') == $member->id)>{{ $member->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <x-input-label :value="__('messages.visits.field_notes')" />
                                    <x-text-input type="text" name="notes" value="{{ old('notes') }}" />
                                </div>
                                <div class="flex justify-end gap-2 mt-4">
                                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.visits.schedule') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </x-card>

        @elseif ($tab === 'tasks')
            {{-- T5: المهام — تُبنى مع M02 (مهام المتابعة) --}}
            <x-card>
                <x-state-empty icon="list-check" :hint="__('messages.leads.tasks_empty_hint')" />
            </x-card>

        @elseif ($tab === 'application')
            {{-- T6: التقديم — يبدأ من هنا (M04): اختيار العام أولاً ثم بدء الطلب --}}
            <x-card>
                @forelse ($lead->applications as $app)
                    @php
                        $appStatuses = \App\Services\ApplicationService::statuses();
                        $appColor = $appStatuses[$app->status]['color'] ?? 'gray';
                        $appLabel = __('messages.applications.statuses.' . $app->status);
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-background px-4 py-3">
                        <div class="flex items-center gap-3">
                            <x-icon name="document" class="w-4 h-4 text-primary-700" />
                            <div>
                                <div class="bidi-ltr text-sm font-semibold text-ink">#{{ $app->id }}</div>
                                <div class="text-[11px] text-muted">{{ $app->academicYear?->name }}</div>
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="sf-badge badge-{{ $appColor }}">
                                <span class="sf-dot"></span>
                                {{ $appLabel }}
                            </span>
                            <a href="{{ route('applications.show', $app) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                                <x-icon name="eye" class="w-4 h-4" />
                                {{ __('messages.applications.open_profile') }}
                            </a>
                        </div>
                    </div>
                @empty
                    <x-state-empty icon="document" :hint="__('messages.leads.application_empty_hint')" />
                @endforelse

                <div class="mt-5 border-t border-line pt-5">
                    <h4 class="text-[11px] text-muted">{{ __('messages.applications.choose_year_first') }}</h4>
                    <form method="POST" action="{{ route('applications.store') }}" class="mt-3 flex flex-wrap items-end gap-3 max-w-xl">
                        @csrf
                        <input type="hidden" name="opportunity_id" value="{{ $lead->id }}">

                        <label class="flex flex-col gap-1 text-[11px] text-muted">
                            {{ __('messages.applications.filter_year') }} <span class="text-red-500">*</span>
                            <select name="academic_year_id" class="sf-input w-48" required>
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected($year->is_current)>{{ $year->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <x-input-error :messages="$errors->get('academic_year_id')" class="w-full" />
                        <x-input-error :messages="$errors->get('opportunity_id')" class="w-full" />

                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="document" class="w-4 h-4" />
                            {{ __('messages.applications.start_application') }}
                        </button>
                    </form>
                </div>
            </x-card>
        @endif

    </div>

    {{-- تعديل البيانات — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-edit.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.edit') }}">
                <form method="POST" action="{{ route('leads.update', $lead) }}" class="p-5">
                    @csrf
                    @method('PATCH')

                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.edit') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.leads.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="first_name" class="mt-1 w-full" value="{{ old('first_name', $lead->first_name) }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_last_name') }}</x-input-label>
                            <x-text-input name="last_name" class="mt-1 w-full" value="{{ old('last_name', $lead->last_name) }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_english_name') }}</x-input-label>
                            <x-text-input name="english_name" class="mt-1 w-full" value="{{ old('english_name', $lead->english_name) }}" />
                            <x-input-error :messages="$errors->get('english_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone', $lead->phone) }}" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_email') }}</x-input-label>
                            <x-text-input name="email" type="email" class="mt-1 w-full" value="{{ old('email', $lead->email) }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_birth_date') }}</x-input-label>
                            <x-text-input name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date', $lead->birth_date?->format('Y-m-d')) }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_guardian') }}</x-input-label>
                            <x-text-input name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name', $lead->guardian_name) }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_guardian_relation') }}</x-input-label>
                            <x-text-input name="guardian_relation" class="mt-1 w-full" value="{{ old('guardian_relation', $lead->guardian_relation) }}" />
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.assigned_to') }}</x-input-label>
                            <select name="assigned_to" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}" @selected($lead->assigned_to === $assignee->id)>{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assigned_to')" class="mt-1" />
                        </div>
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label>{{ __('messages.leads.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes', $lead->notes) }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.leads.save_changes') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- استفسار / رد — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-compose.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.compose_title') }}">
                <form method="POST" action="{{ route('leads.inquiries.store', $lead) }}" class="p-5">
                    @csrf

                    @if ($errors->has('inquiry_form'))
                        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                            {{ $errors->first('inquiry_form') }}
                        </div>
                    @endif

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.compose_title') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.leads.compose_hint') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.leads.field_channel') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="channel" class="sf-input mt-1 w-full">
                                @foreach ($channels as $channel)
                                    <option value="{{ $channel }}">{{ __('messages.leads.channels.' . $channel) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.leads.field_direction') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="direction" class="sf-input mt-1 w-full">
                                <option value="out">{{ __('messages.leads.direction_out') }}</option>
                                <option value="in">{{ __('messages.leads.direction_in') }}</option>
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.common.status') }}</x-input-label>
                            <select name="status" class="sf-input mt-1 w-full">
                                @foreach ($inquiryStatuses as $inquiryStatus)
                                    <option value="{{ $inquiryStatus }}">{{ __('messages.leads.inquiry_statuses.' . $inquiryStatus) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-1 sm:col-span-3">
                            <x-input-label>{{ __('messages.leads.compose') }} <span class="text-red-500">*</span></x-input-label>
                            <textarea name="content" rows="4" class="sf-input mt-1 w-full" required placeholder="{{ __('messages.leads.compose_placeholder') }}">{{ old('content') }}</textarea>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="send" class="w-4 h-4" />
                            {{ __('messages.leads.respond') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>