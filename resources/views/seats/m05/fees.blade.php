{{--
    M05 S03 دليل الرسوم (لوحة التصميم ص 26).
    إصدار: مسودة ← معتمد (لا يُعدَّل في مكانه) ← متاح للنشر. الطلب يحفظ الإصدار المعتمد الساري عند الإرسال.
--}}
@php
    $sel = $fees['selected'];
    $fmt = fn ($n) => \Illuminate\Support\Number::format((float) $n).' '.$currencySymbol;
    $generalCount = $fees['items']->count();
    $countText = __('m05.fees.count', ['items' => $generalCount, 'cells' => $fees['cells']]);
    $chipUrl = fn ($s) => route('seats.index', array_filter(['tab' => 'fees', 'fee_version' => $s->id, 'year' => $s->academic_year_id, 'branch' => request('branch'), 'history' => request('history')]));
    $showHistory = request()->boolean('history');
    $editable = $sel && $sel->isDraft() && $canRecord;
    $lockedWhy = ! $sel ? null : (! $sel->isDraft() ? __('m05.fees.why.approved_locked') : (! $canRecord ? __('m05.why.no_record') : null));
    $statusBadge = ['draft' => 'gray', 'approved' => 'green', 'superseded' => 'gray'];
@endphp

<nav class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('m05.fees.versions_label') }}">
    @foreach ($fees['schedules'] as $s)
        <a href="{{ $chipUrl($s) }}" class="sf-status-chip {{ $sel && $sel->id === $s->id ? 'is-on' : '' }}" aria-pressed="{{ $sel && $sel->id === $s->id ? 'true' : 'false' }}">
            {{ \App\Services\FeeScheduleService::label($s) }}
        </a>
    @endforeach
    @if ($fees['previous']->isNotEmpty())
        <a href="{{ route('seats.index', array_filter(['tab' => 'fees', 'history' => $showHistory ? null : 1, 'fee_version' => $sel?->id, 'year' => request('year')])) }}"
           class="sf-status-chip" aria-expanded="{{ $showHistory ? 'true' : 'false' }}">
            {{ __('m05.fees.previous') }} <span class="sf-status-count">{{ $fees['previous']->count() }}</span>
        </a>
        @if ($showHistory)
            @foreach ($fees['previous'] as $s)
                <a href="{{ $chipUrl($s) }}" class="sf-status-chip {{ $sel && $sel->id === $s->id ? 'is-on' : '' }}">{{ \App\Services\FeeScheduleService::label($s) }} · {{ __('m05.fees.status.superseded') }}</a>
            @endforeach
        @endif
    @endif
</nav>

@include('seats.m05._filters', ['show' => ['branch', 'year'], 'countText' => $countText])

@if (! $sel)
    <section class="sf-card">
        <x-state-empty icon="card" :title="__('m05.fees.empty_title')" :hint="__('m05.fees.empty_hint')">
            <x-slot name="actions">
                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-m05-fee-new')"
                        @if (! $canRecord) disabled title="{{ __('m05.why.no_record') }}" @endif>
                    <x-icon name="plus" class="w-4 h-4" />{{ __('m05.fees.create') }}
                </button>
            </x-slot>
        </x-state-empty>
    </section>
@else
    <section class="sf-card overflow-hidden !p-0" x-data>
        <div class="px-5 py-3.5 border-b border-[#EEEBE4] flex flex-wrap items-center gap-2.5">
            <span class="font-display font-semibold text-[15px]">{{ \App\Services\FeeScheduleService::label($sel) }}</span>
            <x-badge :color="$statusBadge[$sel->status] ?? 'gray'">{{ __('m05.fees.status.'.$sel->status) }}</x-badge>
            @if ($sel->isPublished())
                <x-badge color="teal">{{ __('m05.fees.published') }}</x-badge>
            @endif
            <span class="flex-1"></span>
            @if ($sel->isDraft())
                <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" @if (! $editable) disabled title="{{ $lockedWhy }}" @endif
                        @click="$dispatch('sf-m05-fee-item', { id: null })">
                    <x-icon name="plus" class="w-4 h-4" />{{ __('m05.fees.add_item') }}
                </button>
            @else
                @php $copyWhy = ! $canRecord ? __('m05.why.no_record') : ($fees['draftForYear'] ? __('m05.fees.why.draft_open') : null); @endphp
                @if ($copyWhy)
                    <button type="button" class="sf-btn sf-btn-primary" disabled title="{{ $copyWhy }}" aria-describedby="m05-why-copy">{{ __('m05.fees.copy') }}</button>
                    <span id="m05-why-copy" class="sr-only">{{ $copyWhy }}</span>
                @else
                    <form method="POST" action="{{ route('seats.fee_schedules.copy', $sel) }}">
                        @csrf
                        <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.fees.copy') }}</button>
                    </form>
                @endif
            @endif
        </div>
        @php
            // سبب ظاهر لزرّي الرأس المعطّلين (اعتماد · إتاحة للنشر) — نفس قواعد seats.m05._actions.
            $hdrFinanceWhy = $canFinance ? null : __('m05.why.no_finance');
            $hdrBlocked = array_filter([
                __('m05.fees.approve') => $hdrFinanceWhy ?? (! $sel->isDraft() ? __('m05.fees.why.already_approved')
                    : ($fees['gaps'] ? __('m05.fees.why.gaps', ['gaps' => implode(' · ', $fees['gaps'])]) : null)),
                __('m05.fees.publish') => $hdrFinanceWhy ?? ($sel->isDraft() ? __('m05.fees.why.publish_needs_approved')
                    : ($sel->status === 'superseded' ? __('m05.fees.why.superseded')
                    : ($sel->isPublished() ? __('m05.fees.why.already_published') : null))),
            ]);
        @endphp
        @if ($hdrBlocked)
            <p class="text-xs text-muted px-5 pt-2.5" id="m05-fees-blocked">{{ __('m05.blocked_prefix') }} {{ collect($hdrBlocked)->map(fn ($why, $name) => $name.': '.$why)->implode(' · ') }}</p>
        @endif
        <p class="text-xs text-muted px-5 py-2.5 border-b border-[#EEEBE4] leading-relaxed">
            @if ($sel->isDraft())
                {{ __('m05.fees.draft_line') }}
                @if ($fees['gaps'])
                    <span class="block text-amber-800 mt-1">{{ __('m05.fees.gaps_line', ['gaps' => implode(' · ', $fees['gaps'])]) }}</span>
                @endif
            @else
                {{ __('m05.fees.approved_line', [
                    'by' => $sel->approver?->name ?? __('m05.system'),
                    'at' => \App\Support\M05Date::format($sel->approved_at),
                    'from' => \App\Support\M05Date::format($sel->effective_from),
                ]) }}
            @endif
        </p>

        @if ($fees['items']->isEmpty())
            <x-state-empty icon="card" :title="__('m05.fees.no_items_title')" :hint="__('m05.fees.no_items_hint')" class="!py-8" />
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm">
                    <thead>
                        <tr>
                            <th class="text-right">{{ __('m05.fees.col_item') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_amount') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_periodicity') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_mandatory') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_effective') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_scope') }}</th>
                            <th class="text-right">{{ __('m05.fees.col_edit') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($fees['items'] as $item)
                            <tr>
                                <td class="font-medium">{{ $item->name }}</td>
                                <td>
                                    @if ($item->variesByGrade())
                                        <span class="text-muted">{{ __('m05.fees.varies') }}</span>
                                        <div class="text-xs text-muted">{{ __('m05.fees.see_table') }}</div>
                                    @else
                                        <span dir="rtl" class="font-medium [unicode-bidi:isolate]">{{ $fmt($item->amount) }}</span>
                                    @endif
                                </td>
                                <td>{{ __('m05.fees.periodicity.'.$item->periodicity) }}</td>
                                <td><x-badge :color="$item->mandatory ? 'teal' : 'gray'">{{ $item->mandatory ? __('m05.fees.mandatory') : __('m05.fees.optional') }}</x-badge></td>
                                <td class="whitespace-nowrap">{{ \App\Support\M05Date::format($item->effective_from ?? $sel->effective_from) }}</td>
                                <td>
                                    {{ $item->scope_note ?: __('m05.fees.scope.'.$item->scope) }}
                                    @if ($item->collect_online)
                                        <div class="text-xs text-muted">{{ __('m05.fees.online_bracket') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex gap-1.5">
                                        <button type="button" class="sf-btn sf-btn-secondary"
                                                @if (! $editable) disabled title="{{ $lockedWhy }}" aria-describedby="m05-why-item" @endif
                                                @click="$dispatch('sf-m05-fee-item', @js(['id' => $item->id, 'name' => $item->name, 'amount' => $item->amount, 'periodicity' => $item->periodicity, 'mandatory' => $item->mandatory ? '1' : '0', 'effective_from' => $item->effective_from?->format('Y-m-d'), 'scope' => $item->scope, 'scope_note' => $item->scope_note, 'collect_online' => (bool) $item->collect_online]))">{{ __('m05.fees.edit') }}</button>
                                        @if ($editable)
                                            <form method="POST" action="{{ route('seats.fee_schedules.items.destroy', [$sel, $item]) }}" onsubmit="return confirm(@js(__('m05.fees.delete_confirm')))">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="lock_version" value="{{ $sel->lock_version }}">
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('m05.fees.delete') }}"><x-icon name="x" class="w-4 h-4" /><span class="sr-only">{{ __('m05.fees.delete') }}</span></button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($lockedWhy)<span id="m05-why-item" class="sr-only">{{ $lockedWhy }}</span>@endif
            </div>
        @endif
    </section>

    @foreach ($fees['items']->filter(fn ($i) => $i->variesByGrade()) as $item)
        @php $matrixRows = $fees['matrices'][$item->id] ?? []; @endphp
        <section class="sf-card overflow-hidden !p-0">
            <form method="POST" action="{{ route('seats.fee_schedules.items.amounts', [$sel, $item]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="lock_version" value="{{ $sel->lock_version }}">
                <div class="px-5 py-3.5 border-b border-[#EEEBE4] flex flex-wrap items-start gap-3">
                    <div class="flex-1 min-w-0">
                        <div class="font-display font-semibold text-[15px]">{{ __('m05.fees.grade_table_title', ['item' => $item->name]) }}</div>
                        <p class="text-xs text-muted mt-1">{{ __('m05.fees.grade_table_hint') }}</p>
                    </div>
                    @if ($editable && $matrixRows)
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m05.fees.save_amounts') }}</button>
                    @endif
                </div>
                @if (! $matrixRows)
                    <x-state-empty icon="grid" :title="__('m05.fees.no_grades_title')" :hint="__('m05.fees.no_grades_hint')" class="!py-8" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('m05.fees.col_grade') }}</th>
                                    @foreach ($fees['branches'] as $b)<th class="text-right">{{ $b->name }}</th>@endforeach
                                    <th class="text-right">{{ __('m05.f.stage') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($matrixRows as $mr)
                                    <tr>
                                        <td class="font-medium">{{ $mr['grade'] }}</td>
                                        @foreach ($fees['branches'] as $b)
                                            @php $cell = $mr['cells'][$b->id] ?? 'na'; @endphp
                                            <td>
                                                @if ($editable && $cell !== 'na')
                                                    <label class="sr-only" for="m05-amt-{{ $item->id }}-{{ $b->id }}-{{ $loop->parent->index }}">{{ $mr['grade'] }} · {{ $b->name }}</label>
                                                    <input id="m05-amt-{{ $item->id }}-{{ $b->id }}-{{ $loop->parent->index }}" type="number" step="0.01" min="0"
                                                           name="amounts[{{ $b->id }}][{{ $mr['grade'] }}]" value="{{ is_float($cell) ? $cell : '' }}"
                                                           class="sf-input w-32 bidi-ltr {{ $cell === 'missing' ? 'is-attention' : '' }}">
                                                @elseif (is_float($cell))
                                                    <span dir="rtl" class="font-medium [unicode-bidi:isolate]">{{ $fmt($cell) }}</span>
                                                @elseif ($cell === 'missing')
                                                    <span class="sf-badge badge-red">{{ __('m05.fees.cell_missing') }}</span>
                                                @else
                                                    <span class="text-muted">{{ __('m05.fees.cell_na') }}</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td>{{ \App\Services\SeatScreenService::stageLabel($mr['stage']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </form>
        </section>
    @endforeach

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        @php $current = \App\Services\FeeScheduleService::currentApproved((int) $sel->organization_id, (int) $sel->academic_year_id); @endphp
        <section class="sf-card px-5 py-4">
            <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.fees.impact_title') }}</h2>
            <p class="text-xs text-muted leading-7">{{ __('m05.fees.impact_text') }}</p>
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.impact_bound') }}</span><span class="font-medium bidi-ltr">{{ $fees['boundApplications'] }}</span></div>
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.impact_stored') }}</span><span class="font-medium text-left">{{ $current ? \App\Services\FeeScheduleService::label($current) : __('m05.fees.none_approved') }}</span></div>
        </section>
        <section class="sf-card px-5 py-4">
            <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.fees.limits_title') }}</h2>
            @foreach (['school' => 'school_v', 'sf' => 'sf_v', 'online' => 'online_v'] as $k => $v)
                <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.limits.'.$k) }}</span><span class="font-medium text-left">{{ __('m05.fees.limits.'.$v) }}</span></div>
            @endforeach
            <p class="text-xs text-muted mt-2 leading-7">{{ __('m05.fees.limits_note') }}</p>
        </section>
        <section class="sf-card px-5 py-4">
            <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.fees.log_title') }}</h2>
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.log_published') }}</span>
                <span class="font-medium text-left">{{ $sel->published_at ? \App\Support\M05Date::format($sel->published_at).' · '.($sel->publisher?->name ?? __('m05.system')) : __('m05.fees.log_not_yet') }}</span></div>
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.log_approved') }}</span>
                <span class="font-medium text-left">{{ $sel->approved_at ? \App\Support\M05Date::format($sel->approved_at).' · '.($sel->approver?->name ?? __('m05.system')) : __('m05.fees.log_not_yet') }}</span></div>
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.fees.log_policy') }}</span>
                <span class="font-medium text-left">{{ __('m05.fees.policy_bracket') }}</span></div>
        </section>
    </div>
@endif

@if ($fees['legacyFees']->isNotEmpty())
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-1">{{ __('m05.fees.legacy_title') }}</h2>
        <p class="text-xs text-muted mb-2">{{ __('m05.fees.legacy_hint') }}</p>
        <ul class="divide-y divide-[#F0EDE6] text-[13px]">
            @foreach ($fees['legacyFees'] as $fee)
                <li class="py-1.5 flex gap-2"><span class="flex-1">{{ $fee->name }} · <span class="text-muted">{{ $fee->kind_label }} · {{ $fee->branch?->name }} · <span class="bidi-ltr">{{ $fee->academicYear?->name }}</span></span></span><span dir="rtl" class="font-medium [unicode-bidi:isolate]">{{ $fmt($fee->amount) }}</span></li>
            @endforeach
        </ul>
    </section>
@endif

{{-- حوار: إنشاء إصدار جديد (مسودة فارغة لعام) --}}
@if ($canRecord)
<div x-data="{ open: false }" x-cloak x-on:sf-m05-fee-new.window="open = true">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-fn-title">
            <form method="POST" action="{{ route('seats.fee_schedules.store') }}" class="p-5">
                @csrf
                <h2 id="m05-fn-title" class="text-sm font-semibold font-display mb-1">{{ __('m05.fees.new_version') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.fees.new_hint') }}</p>
                <label for="m05-fn-year" class="sf-label">{{ __('m05.f.year') }} *</label>
                <select id="m05-fn-year" name="academic_year_id" class="sf-input w-full" required>
                    @foreach ($years as $y)<option value="{{ $y->id }}" @selected((int) $filterYear === (int) $y->id)>{{ $y->name }}</option>@endforeach
                </select>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.fees.create') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- حوار: بند (إضافة / تعديل) على المسودة --}}
@if ($editable)
<div x-data="{ open: false, f: {} , blank: { id: null, name: '', amount: '', periodicity: 'once', mandatory: '1', effective_from: '', scope: 'all_grades', scope_note: '', collect_online: false } }" x-cloak
     x-on:sf-m05-fee-item.window="f = Object.assign({}, blank, $event.detail || {}); open = true">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-fi-title">
            <form method="POST" :action="f.id ? @js(route('seats.fee_schedules.items.update', [$sel, 987654321])).replace('987654321', f.id) : @js(route('seats.fee_schedules.items.store', $sel))" class="p-5">
                @csrf
                <template x-if="f.id"><input type="hidden" name="_method" value="PATCH"></template>
                <input type="hidden" name="lock_version" value="{{ $sel->lock_version }}">
                <h2 id="m05-fi-title" class="text-sm font-semibold font-display mb-3" x-text="f.id ? @js(__('m05.fees.edit_item')) : @js(__('m05.fees.add_item'))"></h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="m05-fi-name" class="sf-label">{{ __('m05.fees.col_item') }} *</label>
                        <input id="m05-fi-name" name="name" class="sf-input w-full" x-model="f.name" required maxlength="120">
                    </div>
                    <div>
                        <label for="m05-fi-scope" class="sf-label">{{ __('m05.fees.col_scope') }} *</label>
                        <select id="m05-fi-scope" name="scope" class="sf-input w-full" x-model="f.scope">
                            @foreach (config('schoolfinder.seats.fee_scopes') as $sc)<option value="{{ $sc }}">{{ __('m05.fees.scope.'.$sc) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-fi-amount" class="sf-label">{{ __('m05.fees.col_amount') }}</label>
                        <input id="m05-fi-amount" type="number" step="0.01" min="0" name="amount" class="sf-input w-full bidi-ltr" x-model="f.amount"
                               :disabled="f.scope === 'per_branch_grade'" :required="f.scope !== 'per_branch_grade'">
                        <p class="sf-hint" x-show="f.scope === 'per_branch_grade'">{{ __('m05.fees.amount_per_grade_hint') }}</p>
                    </div>
                    <div>
                        <label for="m05-fi-per" class="sf-label">{{ __('m05.fees.col_periodicity') }} *</label>
                        <select id="m05-fi-per" name="periodicity" class="sf-input w-full" x-model="f.periodicity">
                            @foreach (config('schoolfinder.seats.fee_periodicities') as $p)<option value="{{ $p }}">{{ __('m05.fees.periodicity.'.$p) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-fi-man" class="sf-label">{{ __('m05.fees.col_mandatory') }} *</label>
                        <select id="m05-fi-man" name="mandatory" class="sf-input w-full" x-model="f.mandatory">
                            <option value="1">{{ __('m05.fees.mandatory') }}</option>
                            <option value="0">{{ __('m05.fees.optional') }}</option>
                        </select>
                    </div>
                    <div>
                        <label for="m05-fi-eff" class="sf-label">{{ __('m05.fees.col_effective') }}</label>
                        <input id="m05-fi-eff" type="date" name="effective_from" class="sf-input w-full bidi-ltr" x-model="f.effective_from">
                    </div>
                    <div>
                        <label for="m05-fi-note" class="sf-label">{{ __('m05.fees.scope_note') }}</label>
                        <input id="m05-fi-note" name="scope_note" class="sf-input w-full" x-model="f.scope_note" maxlength="160">
                    </div>
                    <label class="sm:col-span-2 flex items-center gap-2 text-sm">
                        <input type="hidden" name="collect_online" value="0">
                        <input type="checkbox" name="collect_online" value="1" x-model="f.collect_online" class="rounded border-line">
                        {{ __('m05.fees.collect_online') }}
                    </label>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
