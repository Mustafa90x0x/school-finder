@php
/*
 * M03 S03 — تفاصيل الزيارة (لوحة التصميم ص 14): رأس بالعنوان والحالة والبيانات الوصفية وأزرار
 * تعديل · إعادة الجدولة · إلغاء الموعد؛ بطاقة الموعد بلوحة الحالة؛ وجانب: العميل والفرصة · التذكيرات · سجل التعديلات.
 */
$moduleName = __('messages.module.M03');
$display = $visit->display_status;
$live = $visit->status === 'scheduled';
$err = $errors->getBag('m03');
$conflict = $err->has('version');
$reasonOf = fn (string $key) => $canWrite ? $actions[$key]['why'] : __('m03.show.no_permission');
$okOf = fn (string $key) => $canWrite && $actions[$key]['ok'];
$badgeText = $live && $ended ? __('m03.show.ended_badge', ['status' => $visit->display_status_label]) : $visit->display_status_label;

$payload = [
    'no' => $visit->reference,
    'when' => $when,
    'date' => $visit->scheduled_at->isPast() ? now()->format('Y-m-d') : $visit->scheduled_at->format('Y-m-d'),
    'slots' => route('visits.slots', $visit),
    'reschedule' => route('visits.reschedule', $visit),
    'cancel' => route('visits.cancel', $visit),
];

$editable = [
    'type' => old('type', $visit->type ?: 'school_visit'),
    'responsible_id' => (string) old('responsible_id', $visit->responsible_id),
    'expected_attendees' => (string) old('expected_attendees', $visit->expected_attendees),
    'location' => (string) old('location', $visit->location),
    'notes' => (string) old('notes', $visit->notes),
];
$original = [
    'type' => $visit->type ?: 'school_visit',
    'responsible_id' => (string) $visit->responsible_id,
    'expected_attendees' => (string) $visit->expected_attendees,
    'location' => (string) $visit->location,
    'notes' => (string) $visit->notes,
];

$eventText = function ($log) {
    $new = (array) $log->new_values;
    $old = (array) $log->old_values;
    $key = \Illuminate\Support\Str::after($log->action, 'visit.');
    return match ($log->action) {
        'visit.completed' => __(($new['result'] ?? '') === 'no_show' ? 'm03.show.events.no_show' : 'm03.show.events.attended'),
        'visit.cancelled' => __('m03.show.events.cancelled', ['reason' => $new['cancel_reason'] ?? '—']),
        'visit.rescheduled' => __('m03.show.events.rescheduled', [
            'from' => isset($old['scheduled_at']) ? \Illuminate\Support\Carbon::parse($old['scheduled_at'])->translatedFormat('j F H:i') : '—',
            'to' => isset($new['scheduled_at']) ? \Illuminate\Support\Carbon::parse($new['scheduled_at'])->translatedFormat('j F H:i') : '—',
        ]),
        default => \Illuminate\Support\Facades\Lang::has('m03.show.events.' . $key) ? __('m03.show.events.' . $key) : $log->action,
    };
};
@endphp

<x-app-layout
    :active="'M03'"
    title="{{ $visit->reference }} — {{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('visits.index')],
        ['label' => __('m03.show.crumb')],
    ]"
>
    <x-slot name="header">
        <div class="border-b border-line bg-surface px-4 lg:px-8 pt-4 pb-5">
            <a href="{{ route('visits.index', ['tab' => 'list']) }}" class="inline-flex min-h-6 items-center text-xs font-semibold text-primary-700 hover:underline">→ {{ __('m03.show.back') }}</a>
            <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-2xl lg:text-[1.625rem] font-semibold font-display">{{ __('m03.show.title', ['type' => $visit->type_label, 'when' => $when]) }}</h1>
                        <span class="sf-badge badge-{{ $visit->display_color }}">{{ $badgeText }}</span>
                    </div>
                    <p class="mt-1.5 text-sm text-muted">
                        {{ __('m03.show.meta', ['no' => $visit->reference, 'duration' => $visit->duration_minutes, 'tz' => $tzLabel]) }}
                        <a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'visits']) }}" class="font-semibold text-primary-700 hover:underline">{{ $opportunity?->contact_name }}</a>
                    </p>
                </div>
                {{-- fx-leads (ص 14): الأزرار الثلاثة ظاهرة دائمًا؛ المعطّل منها بسببه --}}
                @php $headBlocked = collect(['edit' => __('m03.show.edit'), 'reschedule' => __('m03.show.reschedule'), 'cancel' => __('m03.show.cancel')])
                    ->reject(fn ($l, $k) => $okOf($k))->map(fn ($l, $k) => $l.': '.$reasonOf($k)); @endphp
                <div class="flex flex-col items-end gap-1.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('m03-edit')"
                                @disabled(! $okOf('edit')) @if (! $okOf('edit')) title="{{ $reasonOf('edit') }}" @endif>
                            <x-icon name="edit" class="w-4 h-4" /> {{ __('m03.show.edit') }}
                        </button>
                        <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-reschedule', @js($payload))"
                                @disabled(! $okOf('reschedule')) @if (! $okOf('reschedule')) title="{{ $reasonOf('reschedule') }}" @endif>{{ __('m03.show.reschedule') }}</button>
                        <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-cancel-visit', @js($payload))"
                                @disabled(! $okOf('cancel')) @if (! $okOf('cancel')) title="{{ $reasonOf('cancel') }}" @endif>{{ __('m03.show.cancel') }}</button>
                    </div>
                    @if ($headBlocked->isNotEmpty())
                        <p class="max-w-md text-[11px] text-muted text-end">{{ __('messages.ui.blocked_prefix') }} — {{ $headBlocked->implode(' · ') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </x-slot>

    <div class="px-4 lg:px-8 py-5 space-y-4"
         x-data="{
            saving: false,
            editing: @js($err->hasAny(['type', 'responsible_id', 'expected_attendees', 'location', 'notes']) && ! $conflict),
            form: @js($editable),
            original: @js($original),
            get dirty() { return this.editing && JSON.stringify(this.form) !== JSON.stringify(this.original); },
            undo() { this.form = JSON.parse(JSON.stringify(this.original)); this.editing = false; },
         }"
         x-on:m03-edit.window="editing = true"
         x-init="window.addEventListener('beforeunload', (e) => { if ($data.dirty && ! $data.saving) { e.preventDefault(); e.returnValue = ''; } })">

        @if ($conflict)
            <section class="sf-card flex flex-wrap items-center gap-3 p-4" role="alert" x-data="{ diff: false }">
                <span class="sf-badge badge-red">{{ __('m03.show.conflict_badge') }}</span>
                <p class="flex-1 text-sm">{{ __('m03.show.conflict_text') }}</p>
                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="diff = ! diff" :aria-expanded="diff.toString()">{{ __('m03.show.show_diff') }}</button>
                <a href="{{ route('visits.show', $visit) }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.show.reload') }}</a>
                <div x-show="diff" class="w-full overflow-x-auto">
                    <table class="sf-table w-full text-sm">
                        <thead><tr><th class="text-right"></th><th class="text-right">{{ __('m03.show.diff_saved') }}</th><th class="text-right">{{ __('m03.show.diff_yours') }}</th></tr></thead>
                        <tbody>
                            @foreach (['type' => 'type', 'responsible_id' => 'coordinator', 'expected_attendees' => 'expected', 'location' => 'location', 'notes' => 'notes'] as $field => $label)
                                @if ((string) old($field) !== (string) $original[$field])
                                    <tr>
                                        <td class="text-muted">{{ __('m03.show.fields.' . $label) }}</td>
                                        <td>{{ $field === 'type' ? __('messages.visits.types.' . $original[$field]) : ($field === 'responsible_id' ? ($team->firstWhere('id', (int) $original[$field])?->name ?? '—') : ($original[$field] ?: '—')) }}</td>
                                        <td>{{ $field === 'type' ? __('messages.visits.types.' . old($field)) : ($field === 'responsible_id' ? ($team->firstWhere('id', (int) old($field))?->name ?? '—') : (old($field) ?: '—')) }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        <section class="sf-card flex flex-wrap items-center gap-3 p-4" x-show="dirty" x-cloak role="status">
            <span class="sf-badge badge-amber">{{ __('m03.show.dirty_badge') }}</span>
            <p class="flex-1 text-sm">{{ __('m03.show.dirty_text') }}</p>
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="undo()">{{ __('m03.show.undo') }}</button>
            <button type="submit" form="m03-edit-form" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.show.save') }}</button>
        </section>

        @include('visits._session_log', ['sessionLog' => \App\Support\VisitSessionLog::lines()])

        <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22.5rem] gap-4 items-start">
            {{-- بطاقة الموعد --}}
            <section class="sf-card overflow-hidden" aria-label="{{ __('messages.visits.dialog.title') }}">
                <form id="m03-edit-form" method="POST" action="{{ route('visits.update', $visit) }}" class="px-5 pt-3" @submit="$data.saving = true">
                    @csrf @method('PATCH')
                    <input type="hidden" name="version" value="{{ old('version', $visit->updated_at?->toIso8601String()) }}">
                    <dl class="divide-y divide-line text-sm">
                        <div class="flex items-center justify-between gap-3 py-3"><dt class="text-muted">{{ __('m03.show.fields.branch') }}</dt><dd class="font-semibold">{{ $visit->branch?->name }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-muted"><label for="m03-type">{{ __('m03.show.fields.type') }}</label></dt>
                            <dd class="font-semibold">
                                <span x-show="! editing">{{ $visit->type_label }}</span>
                                <select id="m03-type" name="type" class="sf-input !w-56" x-show="editing" x-cloak x-model="form.type" :disabled="! editing">
                                    @foreach (\App\Services\VisitService::types() as $t)
                                        <option value="{{ $t }}">{{ __('messages.visits.types.' . $t) }}</option>
                                    @endforeach
                                </select>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-muted"><label for="m03-coord">{{ __('m03.show.fields.coordinator') }}</label></dt>
                            <dd class="font-semibold">
                                <span x-show="! editing">{{ $visit->responsible?->name ?? __('messages.visits.filters.unassigned') }}</span>
                                <select id="m03-coord" name="responsible_id" class="sf-input !w-56" x-show="editing" x-cloak x-model="form.responsible_id" :disabled="! editing">
                                    <option value="">{{ __('messages.visits.filters.unassigned') }}</option>
                                    @foreach ($team as $member)
                                        <option value="{{ $member->id }}">{{ $member->name }}</option>
                                    @endforeach
                                </select>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-muted"><label for="m03-expected">{{ __('m03.show.fields.expected') }}</label></dt>
                            <dd class="font-semibold">
                                <span x-show="! editing" class="{{ $visit->expected_attendees ? '' : 'text-muted font-normal' }}">{{ $visit->expected_attendees ?? __('m03.show.unset') }}</span>
                                <input id="m03-expected" type="number" min="1" max="20" name="expected_attendees" class="sf-input !w-24" x-show="editing" x-cloak x-model="form.expected_attendees" :disabled="! editing">
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-muted"><label for="m03-location">{{ __('m03.show.fields.location') }}</label></dt>
                            <dd class="font-semibold">
                                <span x-show="! editing" class="{{ $visit->location ? '' : 'text-muted font-normal' }}">{{ $visit->location ?: __('m03.show.unset') }}</span>
                                <input id="m03-location" type="text" maxlength="120" name="location" class="sf-input !w-56" x-show="editing" x-cloak x-model="form.location" :disabled="! editing">
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-3">
                            <dt class="text-muted"><label for="m03-notes">{{ __('m03.show.fields.notes') }}</label></dt>
                            <dd class="font-semibold text-end">
                                <span x-show="! editing" class="{{ $visit->notes ? '' : 'text-muted font-normal' }}">{{ $visit->notes ?: __('m03.show.none') }}</span>
                                <textarea id="m03-notes" name="notes" rows="2" class="sf-input !w-72" x-show="editing" x-cloak x-model="form.notes" :disabled="! editing"></textarea>
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-3">
                            <dt class="text-muted">{{ __('m03.show.fields.attendance') }}</dt>
                            <dd class="font-semibold">
                                @if (in_array($display, ['done', 'no_show'], true) && ! $visit->outcome_recorded_at)
                                    {{ $visit->display_status_label }}
                                @elseif ($display === 'done')
                                    {{ __('m03.show.attended_by', ['time' => $visit->outcome_recorded_at?->format('H:i') ?? '—', 'name' => $visit->outcomeRecorder?->name ?? '—']) }}
                                @elseif ($display === 'no_show')
                                    {{ __('m03.show.no_show_by', ['time' => $visit->outcome_recorded_at?->format('H:i') ?? '—', 'name' => $visit->outcomeRecorder?->name ?? '—']) }}
                                @elseif ($display === 'cancelled')
                                    {{ __('m03.show.na_cancelled') }}
                                @else
                                    {{ __('m03.show.not_recorded') }}
                                @endif
                            </dd>
                        </div>
                        <div class="flex items-start justify-between gap-3 py-3">
                            <dt class="text-muted">{{ __('m03.show.fields.outcome') }}</dt>
                            <dd class="font-semibold text-end">{{ $visit->outcome_notes ?: __('m03.show.outcome_not_recorded') }}</dd>
                        </div>
                    </dl>
                    <div x-show="editing" x-cloak class="flex items-center justify-end gap-2 pb-4">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="undo()">{{ __('m03.show.undo') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.show.save') }}</button>
                    </div>
                    @if ($err->hasAny(['type', 'responsible_id', 'expected_attendees', 'location', 'notes']))
                        <p class="pb-3 text-xs text-red-700" role="alert">{{ collect($err->only(['type', 'responsible_id', 'expected_attendees', 'location', 'notes']))->flatten()->implode(' • ') }}</p>
                    @endif
                </form>

                {{-- لوحة الحالة: ما يُتاح الآن ولماذا --}}
                @php
                    $panelText = match (true) {
                        $display === 'cancelled' => __('m03.show.states.cancelled', [
                            'by' => $visit->cancelled_by_party ? __('m03.cancel.parties.' . $visit->cancelled_by_party) : ($visit->canceller?->name ?? __('m03.show.by_unknown')),
                            'at' => ($visit->cancelled_at ?? $visit->updated_at)?->translatedFormat('j F H:i'),
                            'reason' => $visit->cancel_reason ?: '—',
                        ]),
                        $display === 'no_show' => __('m03.show.states.no_show'),
                        $display === 'done' => $visit->outcome_notes ? __('m03.show.states.done') : __('m03.show.states.done_no_outcome'),
                        $ended => __('m03.show.states.ended'),
                        $started => __('m03.show.states.started'),
                        $display === 'booked' => __('m03.show.states.booked'),
                        default => __('m03.show.states.confirmed'),
                    };
                    $tone = in_array($display, ['cancelled', 'no_show'], true) ? 'bg-background' : 'bg-primary-50';
                @endphp
                <div class="border-t border-line {{ $tone }} px-5 py-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p id="m03-panel" class="flex items-start gap-2 text-sm font-medium text-primary-800 max-w-xl">
                            <x-icon name="check" class="mt-0.5 w-4 h-4 shrink-0" /> {{ $panelText }}
                        </p>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($display === 'booked')
                                <form method="POST" action="{{ route('visits.confirm', $visit) }}">@csrf @method('PATCH')
                                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled(! $okOf('confirm')) @if (! $okOf('confirm')) title="{{ $reasonOf('confirm') }}" @endif>{{ __('m03.show.confirm') }}</button>
                                </form>
                            @endif
                            @if ($live && ! $ended)
                                <form method="POST" action="{{ route('visits.attend', $visit) }}">@csrf
                                    <button type="submit" class="sf-btn {{ $okOf('attend') ? 'sf-btn-primary' : 'sf-btn-secondary' }} sf-btn-sm" @disabled(! $okOf('attend')) aria-describedby="m03-panel" @if (! $okOf('attend')) title="{{ $reasonOf('attend') }}" @endif>{{ __('m03.show.attend') }}</button>
                                </form>
                                @if ($display === 'confirmed' || $started)
                                    <form method="POST" action="{{ route('visits.no_show', $visit) }}">@csrf
                                        <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled(! $okOf('no_show')) aria-describedby="m03-panel" @if (! $okOf('no_show')) title="{{ $reasonOf('no_show') }}" @endif>{{ __('m03.show.no_show') }}</button>
                                    </form>
                                @endif
                            @elseif ($live && $ended)
                                <form method="POST" action="{{ route('visits.no_show', $visit) }}">@csrf
                                    <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled(! $okOf('no_show')) @if (! $okOf('no_show')) title="{{ $reasonOf('no_show') }}" @endif>{{ __('m03.show.no_show') }}</button>
                                </form>
                                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('m03-attend-outcome')" @disabled(! $okOf('attend')) @if (! $okOf('attend')) title="{{ $reasonOf('attend') }}" @endif>{{ __('m03.show.attend_outcome') }}</button>
                            @elseif ($display === 'done')
                                @if (! $visit->outcome_notes)
                                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-data @click="$dispatch('m03-outcome')" @disabled(! $okOf('outcome')) @if (! $okOf('outcome')) title="{{ $reasonOf('outcome') }}" @endif>{{ __('m03.show.record_outcome') }}</button>
                                @endif
                                @include('visits._followup_button')
                                @if ($opportunity && $opportunity->applications->isNotEmpty())
                                    <a href="{{ route('leads.show', ['opportunity' => $opportunity, 'tab' => 'application']) }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.show.open_application') }}</a>
                                @else
                                    <form method="POST" action="{{ route('leads.application.start', $opportunity) }}">@csrf
                                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled($applicationBlocker !== null) @if ($applicationBlocker) title="{{ $applicationBlocker }}" @endif>{{ __('m03.show.start_application') }}</button>
                                    </form>
                                @endif
                            @elseif ($display === 'no_show')
                                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-reschedule', @js($payload))" @disabled(! $okOf('reschedule')) @if (! $okOf('reschedule')) title="{{ $reasonOf('reschedule') }}" @endif>{{ __('m03.show.reschedule') }}</button>
                                @include('visits._followup_button')
                            @elseif ($display === 'cancelled')
                                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-open-book')">{{ __('m03.show.new_booking') }}</button>
                            @endif
                        </div>
                    </div>

                    {{-- نتيجة الزيارة: مع تسجيل الحضور بعد انتهاء الموعد، أو بعده على زيارة «تمت» --}}
                    <div x-data="{ open: @js($err->has('outcome_notes')), mode: @js($live ? 'attend' : 'outcome') }"
                         x-on:m03-attend-outcome.window="mode = 'attend'; open = true" x-on:m03-outcome.window="mode = 'outcome'; open = true" x-show="open" x-cloak class="mt-4">
                        <form method="POST" :action="mode === 'attend' ? @js(route('visits.attend', $visit)) : @js(route('visits.outcome', $visit))">
                            @csrf
                            <template x-if="mode === 'outcome'"><input type="hidden" name="_method" value="PATCH"></template>
                            <label for="m03-outcome" class="sf-field-label">{{ __('m03.show.outcome_label') }}</label>
                            <textarea id="m03-outcome" name="outcome_notes" rows="3" maxlength="2000" class="sf-input" placeholder="{{ __('m03.show.outcome_placeholder') }}" :required="mode === 'outcome'">{{ old('outcome_notes') }}</textarea>
                            @if ($err->has('outcome_notes'))<p class="mt-1 text-xs text-red-700" role="alert">{{ $err->first('outcome_notes') }}</p>@endif
                            <div class="mt-2 flex justify-end gap-2">
                                <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" x-text="mode === 'attend' ? @js(__('m03.show.attend_outcome')) : @js(__('m03.show.outcome_save'))"></button>
                            </div>
                        </form>
                    </div>
                </div>
            </section>

            <aside class="space-y-4">
                {{-- العميل والفرصة --}}
                <section class="sf-card p-5">
                    <h2 class="text-base font-bold font-display">{{ __('m03.show.lead_card') }}</h2>
                    <dl class="mt-2 divide-y divide-line text-sm">
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.lead.guardian') }}</dt><dd><a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'overview']) }}" class="font-semibold text-primary-700 hover:underline">{{ $opportunity?->contact_name }}</a></dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.lead.child') }}</dt><dd class="font-semibold">{{ $opportunity?->first_name ?: __('m03.show.unset') }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.lead.opportunity') }}</dt><dd class="font-semibold bidi-ltr">{{ $opportunity?->reference }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.lead.grade_branch') }}</dt><dd class="font-semibold">{{ ($opportunity?->grade ?: __('m03.show.unset')) . ' · ' . ($opportunity?->branch?->name ?? '—') }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.lead.year') }}</dt><dd class="{{ $opportunity?->academicYear ? 'font-semibold' : 'text-muted' }}">@if ($opportunity?->academicYear)<span class="bidi-ltr">{{ $opportunity->academicYear->name }}</span>@else{{ __('m03.show.unset') }}@endif</dd></div>
                    </dl>
                    <a href="{{ route('leads.show', ['opportunity' => $visit->opportunity_id, 'tab' => 'visits']) }}" class="sf-btn sf-btn-secondary mt-3 w-full">{{ __('m03.show.lead.open') }}</a>
                </section>

                {{-- التذكيرات --}}
                <section class="sf-card p-5">
                    <h2 class="text-base font-bold font-display">{{ __('m03.show.reminders') }}</h2>
                    <dl class="mt-2 divide-y divide-line text-sm">
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.reminder.channel') }}</dt>
                            <dd class="font-semibold">{{ $templates->isEmpty() ? __('m03.show.reminder.no_template') : $templates->map(fn ($t) => \Illuminate\Support\Facades\Lang::has('m03.channels.' . $t->channel) ? __('m03.channels.' . $t->channel) : $t->channel)->unique()->implode(' + ') }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.reminder.lead') }}</dt>
                            <dd class="font-semibold">{{ $reminderMinutes !== null ? ($reminderMinutes % 60 === 0 ? trans_choice('m03.count.hours', intdiv($reminderMinutes, 60), ['n' => intdiv($reminderMinutes, 60)]) : __('m03.availability.minutes', ['n' => $reminderMinutes])) : __('m03.show.reminder.lead_pending') }}</dd></div>
                        <div class="flex items-center justify-between gap-3 py-2.5"><dt class="text-muted">{{ __('m03.show.reminder.status') }}</dt>
                            <dd>
                                @if ($lastDelivery)
                                    <span class="sf-badge {{ $lastDelivery->status === 'failed' ? 'badge-red' : 'badge-green' }}">{{ __('m03.show.reminder.statuses.' . $lastDelivery->status) }}</span>
                                @else
                                    <span class="sf-badge badge-gray">{{ __('m03.show.reminder.not_sent') }}</span>
                                @endif
                            </dd></div>
                    </dl>
                    @if (! $lastDelivery)
                        <p class="mt-2 text-xs text-muted">{{ __('m03.show.reminder.no_sender') }}</p>
                    @endif
                    <p class="mt-2 text-xs text-muted">{{ __('m03.show.reminder.note') }}</p>
                </section>

                {{-- سجل التعديلات --}}
                <section class="sf-card p-5">
                    <h2 class="text-base font-bold font-display">{{ __('m03.show.history') }}</h2>
                    @if ($history->isEmpty())
                        <p class="mt-2 text-sm text-muted">{{ __('m03.show.history_empty') }}</p>
                    @else
                        <ul class="mt-2 divide-y divide-line">
                            @foreach ($history as $log)
                                <li class="py-2.5">
                                    <span class="block text-sm font-semibold">{{ $eventText($log) }}</span>
                                    <span class="block text-xs text-muted">
                                        {{ \App\Support\VisitPresenter::when($log->created_at) }} · {{ $log->user?->name ?? '—' }}
                                        @if ($log->action === 'visit.rescheduled') — {{ __('m03.show.not_new_visit') }} @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </aside>
        </div>
    </div>

    @include('visits._action_dialogs')
    @if ($display === 'cancelled' && $opportunity)
        @include('visits._book', ['bookingLeads' => collect([$opportunity]), 'defaultDuration' => $visit->duration_minutes, 'presetLead' => $opportunity->id, 'view' => 'week'])
    @endif
</x-app-layout>
