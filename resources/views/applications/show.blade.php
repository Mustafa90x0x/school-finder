@php
$moduleName = __('messages.module.M04');
$isPrefill = fn ($field) => $application->opportunity !== null
    && filled($application->{$field})
    && filled($application->opportunity->{$field})
    && (string) $application->{$field} === (string) $application->opportunity->{$field};
@endphp

<x-app-layout
    :active="'M04'"
    title="{{ $application->full_name }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('applications.index')],
        ['label' => $application->full_name],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$application->full_name"
            :subtitle="$application->grade . ' · ' . ($application->academicYear?->name) . ' · ' . ($application->branch?->name)"
        >
            <x-slot name="actions">
                <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                    <x-icon name="arrow-left" class="w-4 h-4 rtl:rotate-180" />
                    <span class="hidden md:inline">{{ __('messages.applications.title') }}</span>
                </a>

                <span class="sf-badge badge-{{ $application->status_color }}">
                    <span class="sf-dot"></span>
                    {{ $application->status_label }}
                </span>

                @if ($application->decision_type)
                    <span class="sf-badge {{ $application->decision_type === 'reject' ? 'badge-red' : ($application->decision_type === 'waitlist' ? 'badge-amber' : 'badge-green') }}">
                        {{ \App\Services\ApplicationService::decisionLabel($application->decision_type) }}
                    </span>
                @endif

                @if ($application->registration_number)
                    <span class="sf-badge badge-purple bidi-ltr">
                        <x-icon name="check-badge" class="w-3.5 h-3.5" />
                        {{ $application->registration_number }}
                    </span>
                @endif

                {{-- تغيير الحالة وفق مسار الطلب (M04) --}}
                <form method="POST" action="{{ route('applications.status', $application) }}" class="inline-flex items-center gap-2">
                    @csrf
                    @method('PATCH')
                    <select name="status" class="sf-input w-44" onchange="this.form.submit()" aria-label="{{ __('messages.applications.change_status') }}">
                        @foreach ($statuses as $s)
                            <option value="{{ $s['key'] }}" @selected($application->status === $s['key'])>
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

        <p class="text-[11px] text-muted -mb-2">{{ __('messages.applications.status_hint') }}</p>

        {{-- شريط التبويبات الخمسة لملف الطلب (M04 S30) --}}
        <x-tabs
            :items="[
                ['key' => 'overview',    'label' => __('messages.applications.tabs_profile.overview'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'overview'])],
                ['key' => 'documents',   'label' => __('messages.applications.tabs_profile.documents'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'documents'])],
                ['key' => 'evaluation',  'label' => __('messages.applications.tabs_profile.evaluation'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'evaluation'])],
                ['key' => 'interviews',  'label' => __('messages.applications.tabs_profile.interviews'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'interviews'])],
                ['key' => 'decision',    'label' => __('messages.applications.tabs_profile.decision'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'decision'])],
            ]"
            :active="$tab"
        />

        @if ($tab === 'overview')
            {{-- T1: البيانات — تُجلب المعروفة من ملف العميل مع مصدرها --}}
            <x-card :title="__('messages.applications.tabs_profile.overview')">
                @php
                $studentRows = [
                    __('messages.applications.field_first_name') => ['value' => $application->first_name, 'field' => 'first_name'],
                    __('messages.applications.field_last_name') => ['value' => $application->last_name, 'field' => 'last_name'],
                    __('messages.applications.field_english_name') => ['value' => $application->english_name, 'field' => 'english_name'],
                    __('messages.applications.field_birth_date') => ['value' => $application->birth_date?->format('Y-m-d'), 'field' => 'birth_date'],
                    __('messages.applications.field_grade') => ['value' => $application->grade, 'field' => 'grade'],
                    __('messages.applications.field_phone') => ['value' => $application->phone, 'field' => 'phone'],
                    __('messages.applications.field_email') => ['value' => $application->email, 'field' => 'email'],
                ];
                $guardianRows = [
                    __('messages.applications.field_guardian') => ['value' => $application->guardian_name, 'field' => 'guardian_name'],
                    __('messages.applications.field_guardian_relation') => ['value' => $application->guardian_relation, 'field' => 'guardian_relation'],
                ];
                @endphp
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-5">
                    @foreach ($studentRows as $key => $row)
                        <div>
                            <dt class="text-[11px] text-muted flex items-center gap-2">
                                {{ $key }}
                                @if ($isPrefill($row['field']) && filled($row['value']))
                                    <span class="sf-badge badge-gray text-[9px]">{{ __('messages.applications.badge_from_client') }}</span>
                                @endif
                            </dt>
                            <dd class="mt-1 text-sm text-ink {{ is_numeric($row['value']) ? 'bidi-ltr text-right' : '' }}">
                                {{ $row['value'] ?: __('messages.leads.none') }}
                            </dd>
                        </div>
                    @endforeach
                </dl>

                <div class="mt-6 border-t border-line pt-4">
                    <h4 class="text-[11px] text-muted">{{ __('messages.leads.guardian') }}</h4>
                    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-5">
                        @foreach ($guardianRows as $key => $row)
                            <div>
                                <dt class="text-[11px] text-muted">{{ $key }}</dt>
                                <dd class="mt-1 text-sm text-ink">{{ $row['value'] ?: __('messages.leads.none') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <div class="mt-6 border-t border-line pt-4 grid grid-cols-1 sm:grid-cols-3 gap-y-3 text-[11px] text-muted">
                    <div>
                        {{ __('messages.applications.opportunity') }}:
                        @if ($application->opportunity)
                            <a href="{{ route('leads.show', ['opportunity' => $application->opportunity, 'tab' => 'application']) }}" class="font-semibold text-primary-700 hover:text-primary-600">
                                {{ $application->opportunity->full_name ?? __('messages.leads.none') }}
                            </a>
                        @else
                            <span class="font-semibold text-ink">{{ __('messages.leads.none') }}</span>
                        @endif
                    </div>
                    <div>{{ __('messages.applications.filter_branch') }}: <span class="bidi-ltr font-semibold text-ink">{{ $application->branch?->name }}</span></div>
                    <div>{{ __('messages.applications.filter_year') }}: <span class="font-semibold text-ink">{{ $application->academicYear?->name }}</span></div>
                    <div>{{ __('messages.applications.field_assigned') }}: <span class="font-semibold text-ink">{{ $application->assignee?->name ?? __('messages.leads.none') }}</span></div>
                    <div>{{ __('messages.leads.created_at_label') }}: <span class="bidi-ltr font-semibold text-ink">{{ $application->created_at->translatedFormat('Y-m-d') }}</span></div>
                    @if ($application->last_activity_at)
                        <div>{{ __('messages.applications.col_last') }}: <span class="bidi-ltr font-semibold text-ink">{{ $application->last_activity_at->diffForHumans() }}</span></div>
                    @endif
                </div>
            </x-card>

            @if ($application->notes)
                <x-card :title="__('messages.applications.field_notes')">
                    <p class="text-sm text-ink whitespace-pre-wrap">{{ $application->notes }}</p>
                </x-card>
            @endif

            {{-- شريط النشاط: يعرض الأحداث في مسار الطلب أعلى التبويبات كما في المرجع --}}
            <x-card :title="__('messages.leads.tabs_profile.activity')">
                @if ($events)
                    <ol class="relative border-s border-line ms-3 space-y-6">
                        @foreach ($events as $event)
                            <li class="ms-6">
                                <span class="absolute -start-[0.9rem] flex h-5 w-5 items-center justify-center rounded-full bg-primary-50 ring-4 ring-background">
                                    <x-icon :name="$event['icon']" class="w-3 h-3 text-primary-700" />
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
                            </li>
                        @endforeach
                    </ol>
                @else
                    <x-state-empty icon="activity" :hint="__('messages.leads.activity_empty_hint')" />
                @endif
            </x-card>

        @elseif ($tab === 'documents')
            {{-- T2: المستندات — قائمة تشتقي من سياسة القبول (المستند تابع للطلب) --}}
            <x-card :title="__('messages.applications.documents_title')" :hint="__('messages.applications.documents_hint')">
                @if ($application->documents->isNotEmpty())
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.applications.col_docs') }}</th>
                                    <th class="text-right">{{ __('messages.common.required') }}</th>
                                    <th class="text-right w-44">{{ __('messages.applications.col_status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($application->documents as $document)
                                    <tr>
                                        <td class="font-medium text-ink">{{ $document->name }}</td>
                                        <td>
                                            @if ($document->required)
                                                <span class="sf-badge badge-red">{{ __('messages.applications.document_required') }}</span>
                                            @else
                                                <span class="sf-badge badge-gray">{{ __('messages.applications.document_optional') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('applications.documents.update', ['application' => $application, 'document' => $document]) }}" class="inline-flex items-center gap-2">
                                                @csrf
                                                @method('PATCH')
                                                <select name="status" class="sf-input w-auto" onchange="this.form.submit()">
                                                    @foreach (['missing', 'submitted', 'approved'] as $docStatus)
                                                        <option value="{{ $docStatus }}" @selected($document->status === $docStatus)>
                                                            {{ __('messages.applications.document_statuses.' . $docStatus) }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-state-empty icon="file" :hint="__('messages.leads.no_data_hint')" />
                @endif
            </x-card>

        @elseif ($tab === 'evaluation')
            {{-- T3: التقييم — ملاحظات اللجنة (لا يُشتق منها القرار) --}}
            <x-card :title="__('messages.applications.tabs_profile.evaluation')">
                <p class="mt-1 text-[11px] text-muted">{{ __('messages.applications.decision_hint') }}</p>

                @if ($application->notes)
                    <p class="mt-4 text-sm text-ink whitespace-pre-wrap">{{ $application->notes }}</p>
                @else
                    <div class="mt-4">
                        <x-state-empty icon="edit" :hint="__('messages.leads.no_data_hint')" />
                    </div>
                @endif

                @if ($application->interviews->isNotEmpty())
                    <div class="mt-6 border-t border-line pt-5">
                        <h4 class="text-[11px] text-muted">{{ __('messages.applications.interview_title') }}</h4>
                        <ul class="mt-3 space-y-2">
                            @foreach ($application->interviews as $interview)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                    <x-icon name="visit" class="w-4 h-4 text-muted" />
                                    <span class="bidi-ltr text-ink">{{ $interview->scheduled_at?->format('Y-m-d H:i') }}</span>
                                    <span class="text-xs text-muted">{{ $interview->interviewer?->name }}</span>
                                    <span class="sf-badge {{ $interview->result === 'completed' ? 'badge-green' : ($interview->result === 'cancelled' || $interview->result === 'no_show' ? 'badge-red' : 'badge-blue') }}">
                                        {{ __('messages.applications.interview_' . $interview->result) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-card>

        @elseif ($tab === 'interviews')
            {{-- T4: المقابلة — جدولة وتاريخ المقابلات --}}
            <x-card>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold font-display">{{ __('messages.applications.interview_title') }}</h3>
                        <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.applications.interview_hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-interview')">
                        <x-icon name="calendar" class="w-4 h-4" />
                        {{ __('messages.applications.schedule_interview') }}
                    </button>
                </div>

                <div class="mt-5 space-y-3">
                    @forelse ($application->interviews as $interview)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-background px-4 py-3">
                            <div class="flex items-center gap-3">
                                <x-icon name="visit" class="w-4 h-4 text-primary-700" />
                                <div>
                                    <div class="bidi-ltr text-sm font-semibold text-ink">{{ $interview->scheduled_at?->format('Y-m-d H:i') }}</div>
                                    <div class="text-[11px] text-muted">
                                        {{ $interview->location }}
                                        {{ $interview->interviewer?->name ? ' · ' . $interview->interviewer->name : '' }}
                                    </div>
                                </div>
                            </div>
                            <span class="sf-badge {{ $interview->result === 'completed' ? 'badge-green' : ($interview->result === 'cancelled' || $interview->result === 'no_show' ? 'badge-red' : 'badge-blue') }}">
                                {{ __('messages.applications.interview_' . $interview->result) }}
                            </span>
                        </div>
                    @empty
                        <x-state-empty icon="calendar" :hint="__('messages.applications.interview_hint')" />
                    @endforelse
                </div>
            </x-card>

        @elseif ($tab === 'decision')
            {{-- T5: القرار والتسجيل — القرار مشروع لا يُشتق من المستندات ولا التقييم --}}
            <x-card>
                <div>
                    <h3 class="text-sm font-semibold font-display">{{ __('messages.applications.decision_title') }}</h3>
                    <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.applications.decision_hint') }}</p>
                </div>

                @if ($application->decision_type)
                    <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="rounded-lg border border-line p-4">
                            <div class="text-[11px] text-muted">{{ __('messages.applications.field_decision') }}</div>
                            <div class="mt-1">
                                <span class="sf-badge {{ $application->decision_type === 'reject' ? 'badge-red' : ($application->decision_type === 'waitlist' ? 'badge-amber' : 'badge-green') }}">
                                    {{ \App\Services\ApplicationService::decisionLabel($application->decision_type) }}
                                </span>
                            </div>
                        </div>
                        <div class="rounded-lg border border-line p-4">
                            <div class="text-[11px] text-muted">{{ __('messages.applications.decision_by') }}</div>
                            <div class="mt-1 text-sm font-semibold text-ink">{{ $application->decisionMaker?->name ?? __('messages.leads.none') }}</div>
                        </div>
                        <div class="rounded-lg border border-line p-4">
                            <div class="text-[11px] text-muted">{{ __('messages.applications.decision_at') }}</div>
                            <div class="mt-1 text-sm font-semibold text-ink bidi-ltr">{{ $application->decided_at?->format('Y-m-d H:i') }}</div>
                        </div>
                        <div class="rounded-lg border border-line p-4">
                            <div class="text-[11px] text-muted">{{ __('messages.applications.seat_hold') }}</div>
                            <div class="mt-1 text-sm font-semibold text-ink bidi-ltr">
                                @if ($application->seat_hold_until)
                                    @if ($application->seat_hold_until->isPast())
                                        <span class="text-red-600">{{ __('messages.applications.seat_hold_ended') }}</span>
                                    @else
                                        {{ $application->seat_hold_until->format('Y-m-d') }}
                                    @endif
                                @else
                                    {{ __('messages.leads.none') }}
                                @endif
                            </div>
                        </div>
                    </div>

                    @if ($application->status === 'decision')
                        <div class="mt-6 flex flex-wrap items-center gap-3 border-t border-line pt-5">
                            @if ($application->decision_type === 'accept')
                                <form method="POST" action="{{ route('seats.register', $application) }}"
                                    onsubmit="return confirm('{{ __('messages.applications.enroll_action') }}؟')"
                                    class="flex flex-wrap items-end gap-3">
                                    @csrf
                                    <label class="flex flex-col gap-1 text-[11px] text-muted">
                                        {{ __('messages.seats.field_registration_number') }}
                                        <input type="text" name="registration_number" class="sf-input w-52 bidi-ltr"
                                            placeholder="{{ __('messages.applications.auto_generate') }}" />
                                    </label>
                                    @if ($errors->has('registration_form') || $errors->has('registration'))
                                        <span class="text-xs text-red-600">{{ $errors->first('registration_form') ?: $errors->first('registration') }}</span>
                                    @endif
                                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                                        <x-icon name="check-badge" class="w-4 h-4" />
                                        {{ __('messages.seats.register_now') }}
                                    </button>
                                </form>
                                <span class="text-[11px] text-muted">{{ __('messages.seats.register_hint') }}</span>
                            @endif
                        </div>
                    @endif
                @else
                    <form method="POST" action="{{ route('applications.decision', $application) }}" class="mt-5 max-w-md">
                        @csrf
                        @if ($errors->has('decision_form'))
                            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                                {{ $errors->first('decision_form') }}
                            </div>
                        @endif

                        <x-input-label>{{ __('messages.applications.field_decision') }} <span class="text-red-500">*</span></x-input-label>
                        <select name="decision_type" class="sf-input mt-1 w-full" required>
                            @foreach ($decisionTypes as $decisionType)
                                <option value="{{ $decisionType }}">{{ \App\Services\ApplicationService::decisionLabel($decisionType) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('decision_type')" class="mt-1" />

                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm mt-4">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.applications.record_decision') }}
                        </button>
                    </form>
                @endif
            </x-card>
        @endif

    </div>

    {{-- تعديل بيانات الطلب — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-edit.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.edit') }}">
                <form method="POST" action="{{ route('applications.update', $application) }}" class="p-5">
                    @csrf
                    @method('PATCH')

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.edit') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.applications.from_client_profile') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.applications.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="first_name" class="mt-1 w-full" value="{{ old('first_name', $application->first_name) }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_last_name') }}</x-input-label>
                            <x-text-input name="last_name" class="mt-1 w-full" value="{{ old('last_name', $application->last_name) }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_english_name') }}</x-input-label>
                            <x-text-input name="english_name" class="mt-1 w-full" value="{{ old('english_name', $application->english_name) }}" />
                            <x-input-error :messages="$errors->get('english_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone', $application->phone) }}" required />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_email') }}</x-input-label>
                            <x-text-input name="email" type="email" class="mt-1 w-full" value="{{ old('email', $application->email) }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_birth_date') }}</x-input-label>
                            <x-text-input name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date', $application->birth_date?->format('Y-m-d')) }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_grade') }}</x-input-label>
                            <x-text-input name="grade" class="mt-1 w-full" value="{{ old('grade', $application->grade) }}" />
                            <x-input-error :messages="$errors->get('grade')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_guardian') }}</x-input-label>
                            <x-text-input name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name', $application->guardian_name) }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_guardian_relation') }}</x-input-label>
                            <x-text-input name="guardian_relation" class="mt-1 w-full" value="{{ old('guardian_relation', $application->guardian_relation) }}" />
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_assigned') }}</x-input-label>
                            <select name="assigned_to" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach ($assignees as $assignee)
                                    <option value="{{ $assignee->id }}" @selected($application->assigned_to === $assignee->id)>{{ $assignee->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('assigned_to')" class="mt-1" />
                        </div>
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label>{{ __('messages.applications.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes', $application->notes) }}</textarea>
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

    {{-- جدولة مقابلة — حوار --}}
    <div x-data="{ open: false }" x-on:sf-open-interview.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.applications.schedule_interview') }}">
                <form method="POST" action="{{ route('applications.interviews.store', $application) }}" class="p-5">
                    @csrf

                    @if ($errors->has('interview_form'))
                        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700">
                            {{ $errors->first('interview_form') }}
                        </div>
                    @endif

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.applications.schedule_interview') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.applications.interview_hint') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.applications.field_scheduled_at') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="scheduled_at" type="datetime-local" class="mt-1 w-full" value="{{ old('scheduled_at') }}" required />
                            <x-input-error :messages="$errors->get('scheduled_at')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_duration') }}</x-input-label>
                            <x-text-input name="duration_minutes" type="number" class="mt-1 w-full" value="{{ old('duration_minutes', 30) }}" />
                            <x-input-error :messages="$errors->get('duration_minutes')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_location') }}</x-input-label>
                            <x-text-input name="location" class="mt-1 w-full" value="{{ old('location') }}" />
                            <x-input-error :messages="$errors->get('location')" class="mt-1" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.applications.field_interviewer') }}</x-input-label>
                            <select name="interviewer_id" class="sf-input mt-1 w-full">
                                <option value="">{{ __('messages.leads.none') }}</option>
                                @foreach ($interviewers as $interviewer)
                                    <option value="{{ $interviewer->id }}" @selected((string) old('interviewer_id') === (string) $interviewer->id)>{{ $interviewer->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('interviewer_id')" class="mt-1" />
                        </div>
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label>{{ __('messages.applications.field_notes') }}</x-input-label>
                            <textarea name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes') }}</textarea>
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="calendar" class="w-4 h-4" />
                            {{ __('messages.applications.schedule_interview') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>