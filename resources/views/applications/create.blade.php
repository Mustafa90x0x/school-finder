@php
/*
 * M04 — طلب تقديم جديد (يُفتح من زر «طلب جديد» في «كل الطلبات»).
 * النموذج الأساسي من المنصة (11 حقلًا) + حقول المؤسسة (سياسة القبول) + البحث عن تكرار قبل الإنشاء.
 * العام الدراسي يفتح «حفظ مسودة»؛ «مراجعة» و«إرسال» تُتاح في ملف الطلب بعد أول حفظ.
 */
$moduleName = __('messages.module.M04');
$t = fn (string $k, array $r = []) => __('m04.create.'.$k, $r);
$f = fn (string $k) => __('messages.applications.form.'.$k);
$o = $opportunity;
$val = function (string $key) use ($o) {
    $v = $o?->{$key};
    if ($v instanceof \Carbon\CarbonInterface) {
        $v = $v->format('Y-m-d');
    }
    return (string) old($key, $v ?? '');
};
$form = [
    'branch_id' => (string) old('branch_id', $o?->branch_id ?? ''),
    'grade' => $val('grade'),
    'academic_year_id' => (string) old('academic_year_id', $o?->academic_year_id ?? ''),
    'first_name' => $val('first_name'),
    'last_name' => $val('last_name'),
    'birth_date' => $val('birth_date'),
    'english_name' => $val('english_name'),
    'guardian_name' => $val('guardian_name'),
    'guardian_relation' => $val('guardian_relation'),
    'phone' => $val('phone'),
    'email' => $val('email'),
];
$fromLead = $o ? [
    'branch_id' => (string) ($o->branch_id ?? ''),
    'grade' => (string) ($o->grade ?? ''),
    'first_name' => (string) ($o->first_name ?? ''),
    'last_name' => (string) ($o->last_name ?? ''),
    'birth_date' => (string) ($o->birth_date?->format('Y-m-d') ?? ''),
    'english_name' => (string) ($o->english_name ?? ''),
    'guardian_name' => (string) ($o->guardian_name ?? ''),
    'guardian_relation' => (string) ($o->guardian_relation ?? ''),
    'phone' => (string) ($o->phone ?? ''),
    'email' => (string) ($o->email ?? ''),
] : [];
$extraState = $extraFields->mapWithKeys(fn ($x) => [(string) $x->id => (string) old('extra.'.$x->id, '')])->all();
$extraMeta = $extraFields->map(fn ($x) => ['id' => (string) $x->id, 'name' => $x->name, 'required' => (bool) $x->is_required, 'branch' => $x->branch_id ? (string) $x->branch_id : null, 'kind' => $x->kind])->values()->all();
$required = [
    'branch_id' => $f('branch'), 'grade' => $f('grade'), 'academic_year_id' => $f('year'),
    'first_name' => $f('first_name'), 'last_name' => $f('last_name'), 'birth_date' => $f('birth_date'),
    'guardian_name' => __('m04.create.g_guardian').' — '.$f('guardian_name'), 'guardian_relation' => $f('relation'), 'phone' => $f('phone'),
];
$kindTag = ['text' => 't_text', 'long_text' => 't_long', 'number' => 't_number', 'date' => 't_date', 'list' => 't_list', 'yes_no' => 't_yes_no', 'phone' => 't_phone', 'email' => 't_email', 'attachment' => 't_file'];
$yearNames = $years->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n])->all();
@endphp

<x-app-layout
    :active="'M04'"
    title="{{ $t('title') }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('applications.index')],
        ['label' => $t('crumb')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$t('title')" :subtitle="$t('subtitle')">
            <x-slot name="actions">
                <a href="{{ route('applications.index') }}" class="sf-btn sf-btn-secondary">{{ $t('cancel') }}</a>
            </x-slot>
        </x-page-header>
    </x-slot>

    <form method="POST" action="{{ route('applications.store_new') }}" novalidate
          x-data="sfNewApplication(@js($form), @js($fromLead), @js($extraState), @js($extraMeta), @js($required), @js($yearNames))"
          class="px-4 lg:px-8 pb-8 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_minmax(0,28rem)] gap-5 items-start">
        @csrf
        <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true" :disabled="!academic_year_id"></button>
        @if ($o)
            <input type="hidden" name="opportunity_id" value="{{ $o->id }}">
        @endif

        <div class="space-y-5 min-w-0">
            @if ($errors->any())
                <div class="rounded-xl bg-red-100 border border-red-500/30 px-4 py-3 text-sm text-red-700" role="alert">
                    <ul class="list-disc ps-4 space-y-0.5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- 1 · النموذج الأساسي من المنصة --}}
            <section class="sf-card" aria-labelledby="na-base">
                <div class="px-5 pt-5 pb-4 border-b border-line">
                    <h2 id="na-base" class="text-lg font-bold font-display">{{ $t('base_title') }}</h2>
                    <p class="mt-0.5 text-xs text-muted">{{ $t('base_sub') }}</p>
                </div>
                <div class="px-5 py-5 space-y-5">
                    <p class="text-xs text-muted">{{ $t('base_note') }}</p>

                    @if ($o)
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-line bg-background px-3 py-2 text-xs">
                            <span>{{ $t('linked_to', ['name' => $o->guardian_name ?: $o->full_name]) }}</span>
                            <a href="{{ route('applications.create') }}" class="font-semibold text-primary-700 hover:underline">{{ $t('unlink') }}</a>
                        </div>
                    @endif

                    {{-- إعداد الطلب --}}
                    <div>
                        <p class="text-xs font-semibold text-muted mb-3">{{ $t('g_setup') }}</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-4">
                            <div>
                                <label for="na-branch" class="sf-field-label">{{ $f('branch') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <select id="na-branch" name="branch_id" x-model="branch_id" class="sf-input pe-16" @error('branch_id') aria-invalid="true" @enderror>
                                        <option value="">{{ $f('choose') }}</option>
                                        @foreach ($branches as $b)
                                            <option value="{{ $b->id }}" @selected($form['branch_id'] === (string) $b->id)>{{ $b->name }}</option>
                                        @endforeach
                                    </select>
                                    <span class="na-tag">{{ $t('t_list') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'branch_id', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-grade" class="sf-field-label">{{ $f('grade') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-grade" name="grade" list="na-grades" maxlength="40" x-model="grade" value="{{ $form['grade'] }}" class="sf-input pe-16" @error('grade') aria-invalid="true" @enderror>
                                    <datalist id="na-grades">
                                        @foreach ($gradeOptions as $g)<option value="{{ $g }}"></option>@endforeach
                                    </datalist>
                                    <span class="na-tag">{{ $t('t_list') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'grade', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-year" class="sf-field-label">{{ $f('year') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <select id="na-year" name="academic_year_id" x-model="academic_year_id" class="sf-input bidi-ltr pe-16" :class="!academic_year_id && 'is-attention'" @error('academic_year_id') aria-invalid="true" @enderror>
                                        <option value="">{{ $t('choose_year') }}</option>
                                        @foreach ($years as $y)
                                            <option value="{{ $y->id }}" @selected($form['academic_year_id'] === (string) $y->id)>{{ $y->name }}</option>
                                        @endforeach
                                    </select>
                                    <span class="na-tag">{{ $t('t_list') }}</span>
                                </div>
                                <p class="sf-req-note is-first-save" x-show="!academic_year_id">{{ $t('before_first_save') }}</p>
                            </div>
                        </div>
                    </div>

                    {{-- بيانات الطالب --}}
                    <div>
                        <p class="text-xs font-semibold text-muted mb-3">{{ $t('g_student') }}</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-4">
                            <div>
                                <label for="na-first" class="sf-field-label">{{ $f('first_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-first" name="first_name" maxlength="60" x-model="first_name" value="{{ $form['first_name'] }}" class="sf-input pe-16" @error('first_name') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_text') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'first_name', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-last" class="sf-field-label">{{ $f('last_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-last" name="last_name" maxlength="60" x-model="last_name" value="{{ $form['last_name'] }}" placeholder="—" class="sf-input pe-16" @error('last_name') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_text') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'last_name', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-birth" class="sf-field-label">{{ $f('birth_date') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-birth" name="birth_date" type="date" x-model="birth_date" value="{{ $form['birth_date'] }}" max="{{ now()->subDay()->format('Y-m-d') }}" class="sf-input bidi-ltr pe-16" @error('birth_date') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_date') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'birth_date', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-en" class="sf-field-label">{{ $f('english_name') }}</label>
                                <div class="relative">
                                    <input id="na-en" name="english_name" maxlength="80" x-model="english_name" value="{{ $form['english_name'] }}" placeholder="—" dir="ltr" class="sf-input text-start pe-16">
                                    <span class="na-tag">{{ $t('t_text') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'english_name', 'req' => 'optional'])
                            </div>
                        </div>
                    </div>

                    {{-- ولي الأمر --}}
                    <div>
                        <p class="text-xs font-semibold text-muted mb-3">{{ $t('g_guardian') }}</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-4">
                            <div>
                                <label for="na-gname" class="sf-field-label">{{ $f('guardian_name') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-gname" name="guardian_name" maxlength="80" x-model="guardian_name" value="{{ $form['guardian_name'] }}" class="sf-input pe-16" @error('guardian_name') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_text') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'guardian_name', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-rel" class="sf-field-label">{{ $f('relation') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <select id="na-rel" name="guardian_relation" x-model="guardian_relation" class="sf-input pe-16" @error('guardian_relation') aria-invalid="true" @enderror>
                                        <option value="">—</option>
                                        @foreach ($relations as $rel)
                                            <option value="{{ $rel }}" @selected($form['guardian_relation'] === $rel)>{{ $rel }}</option>
                                        @endforeach
                                    </select>
                                    <span class="na-tag">{{ $t('t_list') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'guardian_relation', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-phone" class="sf-field-label">{{ $f('phone') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                                <div class="relative">
                                    <input id="na-phone" name="phone" type="tel" maxlength="20" x-model="phone" value="{{ $form['phone'] }}" dir="ltr" class="sf-input text-start pe-16" @error('phone') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_phone') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'phone', 'req' => 'submit'])
                            </div>
                            <div>
                                <label for="na-email" class="sf-field-label">{{ $f('email') }}</label>
                                <div class="relative">
                                    <input id="na-email" name="email" type="email" maxlength="120" x-model="email" value="{{ $form['email'] }}" placeholder="—" dir="ltr" class="sf-input text-start pe-16" @error('email') aria-invalid="true" @enderror>
                                    <span class="na-tag">{{ $t('t_email') }}</span>
                                </div>
                                @include('applications.create._note', ['key' => 'email', 'req' => 'optional'])
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 2 · حقول أضافتها المؤسسة (سياسة القبول) --}}
            <section class="sf-card" aria-labelledby="na-extra">
                <div class="px-5 pt-5 pb-4 border-b border-line">
                    <h2 id="na-extra" class="text-lg font-bold font-display">{{ $t('extra_title') }}</h2>
                    <p class="mt-0.5 text-xs text-muted">{{ $t('extra_sub') }}</p>
                </div>
                <div class="px-5 py-5 space-y-4">
                    @if ($extraFields->isEmpty())
                        <p class="text-sm text-muted">{{ $t('extra_none') }}</p>
                    @else
                        <p class="text-xs text-muted">{{ $t('extra_note', ['n' => $extraFields->count()]) }}</p>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-4 gap-y-4">
                            @foreach ($extraFields as $x)
                                @php $xid = 'na-x-'.$x->id; @endphp
                                <div x-show="extraVisible(@js((string) $x->id))">
                                    <label for="{{ $xid }}" class="sf-field-label">{{ $x->name }} @if ($x->is_required)<span class="text-red-600" aria-hidden="true">*</span>@endif</label>
                                    <div class="relative">
                                        @if ($x->kind === 'long_text')
                                            <textarea id="{{ $xid }}" name="extra[{{ $x->id }}]" rows="1" x-model="extra[@js((string) $x->id)]" placeholder="—" class="sf-input pe-20"></textarea>
                                        @elseif ($x->kind === 'yes_no')
                                            <select id="{{ $xid }}" name="extra[{{ $x->id }}]" x-model="extra[@js((string) $x->id)]" class="sf-input pe-16">
                                                <option value="">—</option>
                                                <option value="{{ $t('yes') }}">{{ $t('yes') }}</option>
                                                <option value="{{ $t('no') }}">{{ $t('no') }}</option>
                                            </select>
                                        @elseif ($x->kind === 'attachment')
                                            <input id="{{ $xid }}" type="text" class="sf-input pe-16" disabled placeholder="—">
                                        @else
                                            <input id="{{ $xid }}" name="extra[{{ $x->id }}]" x-model="extra[@js((string) $x->id)]" placeholder="—"
                                                   type="{{ ['number' => 'number', 'date' => 'date', 'phone' => 'tel', 'email' => 'email'][$x->kind] ?? 'text' }}"
                                                   @if (in_array($x->kind, ['phone', 'email', 'number'], true)) dir="ltr" @endif
                                                   class="sf-input text-start pe-16">
                                        @endif
                                        <span class="na-tag">{{ $t($kindTag[$x->kind] ?? 't_text') }}</span>
                                    </div>
                                    @if ($x->kind === 'attachment')
                                        <p class="sf-req-note">{{ $t('file_after_save') }}</p>
                                    @elseif ($x->is_required)
                                        <p class="sf-req-note na-warn" x-show="!filled(extra[@js((string) $x->id)])">{{ $t('before_submit') }}</p>
                                    @endif
                                    @if ($x->note)
                                        <p class="sf-req-note">{{ $x->note }}</p>
                                    @endif
                                    <p class="text-[11px] text-muted">{{ $t('scope', ['scope' => $x->branch?->name ?? $t('all_branches')]) }}</p>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="flex justify-start">
                        <a href="{{ route('settings.index', ['tab' => 'admissions']) }}#extra-fields" class="sf-btn sf-btn-secondary">{{ $t('manage_fields') }}</a>
                    </div>
                </div>
            </section>

            {{-- 3 · البحث عن تكرار قبل الإنشاء --}}
            <section class="sf-card p-5" aria-labelledby="na-dup" x-data="{ mode: @js($lookup) }">
                <h2 id="na-dup" class="flex items-center gap-2 font-bold font-display">
                    <x-icon name="info" class="w-4 h-4 text-primary-700" />{{ $t('dup_title') }}
                </h2>
                <p class="mt-2 text-xs text-muted leading-relaxed">{{ $t('dup_body') }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary" :class="mode === 'guardian' && 'is-on'" @click="mode = 'guardian'; $nextTick(() => $refs.q.focus())">{{ $t('find_guardian') }}</button>
                    <button type="button" class="sf-btn sf-btn-secondary" :class="mode === 'child' && 'is-on'" @click="mode = 'child'; $nextTick(() => $refs.q.focus())">{{ $t('find_child') }}</button>
                </div>
                <div class="mt-3 flex flex-wrap gap-2" x-show="mode" @if (! $lookup) x-cloak @endif>
                    <input type="search" x-ref="q" value="{{ $lookupQ }}" class="sf-input flex-1 min-w-48"
                           :placeholder="mode === 'guardian' ? @js($t('search_guardian_ph')) : @js($t('search_child_ph'))"
                           @keydown.enter.prevent="window.location = @js(route('applications.create')) + '?lookup=' + mode + '&q=' + encodeURIComponent($refs.q.value)">
                    <button type="button" class="sf-btn sf-btn-primary"
                            @click="window.location = @js(route('applications.create')) + '?lookup=' + mode + '&q=' + encodeURIComponent($refs.q.value)">{{ $t('search') }}</button>
                </div>
                @if ($lookup && $lookupQ !== '')
                    @if ($matches->isEmpty())
                        <p class="mt-3 text-sm text-muted">{{ $t('no_matches') }}</p>
                    @else
                        <ul class="mt-3 space-y-2">
                            @foreach ($matches as $m)
                                <li class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-background px-3 py-2">
                                    <div class="text-sm">
                                        <span class="font-semibold">{{ $m->full_name ?: '—' }}</span>
                                        <span class="text-muted"> · {{ $m->guardian_name ?: '—' }}</span>
                                        <span class="text-xs text-muted bidi-ltr"> · {{ $m->phone }}</span>
                                        <div class="text-xs text-muted">{{ collect([$m->branch?->name, $m->grade, $m->academicYear?->name])->filter()->implode(' · ') }}</div>
                                    </div>
                                    <a href="{{ route('applications.create', ['opportunity' => $m->id]) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ $t('use') }}</a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </section>

            {{-- الأزرار --}}
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap gap-2">
                        @if ($canWrite)
                            <button type="submit" class="sf-btn sf-btn-primary" :disabled="!academic_year_id" @if ($form['academic_year_id'] === '') disabled @endif>{{ $t('save_draft') }}</button>
                        @else
                            <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ $t('why_save_perm') }}">{{ $t('save_draft') }}</button>
                        @endif
                        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $t('why_review') }}">{{ $t('review') }}</button>
                        <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $t('why_submit') }}">{{ $t('submit') }}</button>
                    </div>
                    <ul class="mt-3 space-y-1 text-xs text-muted">
                        @if (! $canWrite)
                            <li>{{ $t('why_save_perm') }}</li>
                        @else
                            <li x-show="!academic_year_id" @if ($form['academic_year_id'] !== '') x-cloak @endif>{{ $t('why_save') }}</li>
                        @endif
                        <li>{{ $t('why_review') }}</li>
                        <li>{{ $t('why_submit') }}</li>
                    </ul>
                </div>
                <p class="text-xs text-muted max-w-md">{{ $t('submit_note') }}</p>
            </div>
        </div>

        {{-- الجانب: حالة الطلب + ما تفعله المؤسسة هنا --}}
        <aside class="space-y-5 lg:sticky lg:top-4">
            <section class="sf-card" aria-labelledby="na-status">
                <h2 id="na-status" class="px-5 py-4 border-b border-line text-lg font-bold font-display">{{ $t('status_title') }}</h2>
                <dl class="px-5 py-2 text-sm divide-y divide-line">
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-muted">{{ $t('ref') }}</dt>
                        <dd class="font-semibold">{{ $t('ref_value') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-muted">{{ $t('year') }}</dt>
                        <dd class="font-semibold bidi-ltr" x-text="yearNames[academic_year_id] || @js($t('year_none'))">{{ $yearNames[$form['academic_year_id']] ?? $t('year_none') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-muted">{{ $t('status') }}</dt>
                        <dd><span class="sf-badge badge-gray">{{ $t('not_saved') }}</span></dd>
                    </div>
                    <div class="flex items-center justify-between gap-3 py-3">
                        <dt class="text-muted">{{ $t('required') }}</dt>
                        <dd class="font-semibold" x-text="missing.length ? @js($t('missing_count', ['n' => '__N__'])).replace('__N__', missing.length) : @js($t('complete'))"></dd>
                    </div>
                </dl>
                <div class="px-5 pb-5">
                    <div x-show="missing.length">
                        <p class="text-xs text-muted mb-1.5">{{ $t('missing') }}</p>
                        <ul class="text-xs space-y-1">
                            <template x-for="label in missing" :key="label">
                                <li x-text="'· ' + label"></li>
                            </template>
                        </ul>
                    </div>
                    <p class="mt-3 text-xs text-muted leading-relaxed">{{ $t('ref_note') }}</p>
                </div>
            </section>

            <section class="sf-card" aria-labelledby="na-here">
                <h2 id="na-here" class="px-5 py-4 border-b border-line text-lg font-bold font-display">{{ $t('here_title') }}</h2>
                <ul class="px-5 py-4 space-y-3 text-sm">
                    @foreach (__('m04.create.here') as $line)
                        <li class="flex items-start gap-2">
                            <x-icon name="chevron-left" class="w-4 h-4 mt-0.5 shrink-0 text-primary-700" />{{ $line }}
                        </li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </form>

    @push('scripts')
        <style>
            .na-tag { position: absolute; inset-block: 0; inset-inline-end: 0.875rem; display: flex; align-items: center; font-size: 0.75rem; color: var(--color-muted); pointer-events: none; }
            .na-warn { color: var(--color-amber-700); font-weight: 600; }
            select.sf-input ~ .na-tag { inset-inline-end: 2rem; }
        </style>
        <script>
            function sfNewApplication(state, fromLead, extra, extraMeta, required, yearNames) {
                return {
                    ...state,
                    fromLead, extra, extraMeta, required, yearNames,
                    filled(v) { return v !== null && v !== undefined && String(v).trim() !== ''; },
                    isFromLead(key) { return this.filled(this[key]) && this[key] === this.fromLead[key]; },
                    extraVisible(id) {
                        const m = this.extraMeta.find(x => x.id === id);
                        return !m || !m.branch || !this.branch_id || m.branch === String(this.branch_id);
                    },
                    get missing() {
                        const out = Object.keys(this.required).filter(k => !this.filled(this[k])).map(k => this.required[k]);
                        this.extraMeta.forEach(m => {
                            if (m.required && m.kind !== 'attachment' && this.extraVisible(m.id) && !this.filled(this.extra[m.id])) out.push(m.name);
                        });
                        return out;
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
