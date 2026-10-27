{{--
    M05 S01 مصفوفة المقاعد (لوحة التصميم ص 24).
    المتاح مُشتق لا مُدخل: المتاح = السعة − المسجلون (قائمون + جديد من القبول) − الحجوزات الفعالة.
    وضع التحرير: + / − لكل صف، والخفض يتوقف عند الحدّ الأدنى (المسجلون + الحجوزات)؛ الحفظ دفعة واحدة مع تدقيق.
--}}
@php
    $rows = $matrix['rows'];
    $scopeName = $selectedBranch?->name ?? __('m05.all_branches');
    $countText = __('m05.matrix.count', ['count' => $rows->count(), 'scope' => $scopeName]);
    $yearName = fn ($c) => $c->academicYear?->name;
    $jsRows = $rows->map(fn ($r) => [
        'id' => $r['capacity']->id,
        'grade' => $r['capacity']->grade,
        'group' => $r['capacity']->stage ?? 'none',
        'cap' => (int) $r['capacity']->approved,
        'cap0' => (int) $r['capacity']->approved,
        'reg' => $r['registered'],
        'holds' => $r['holds'],
        'min' => $r['min'],
    ])->values();
    $threshold = $matrix['threshold'];
@endphp

@include('seats.m05._filters', ['show' => ['branch', 'year', 'stage'], 'countText' => $countText])

@if ($rows->isEmpty())
    <section class="sf-card">
        @if ($matrix['hasAny'] && $hasFilters)
            <x-state-filtered-empty icon="filter" :title="__('m05.state.nores_title')" :hint="__('m05.state.nores_hint')">
                <x-slot name="actions">
                    <a href="{{ route('seats.index', ['tab' => 'capacity']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
                </x-slot>
            </x-state-filtered-empty>
        @else
            <x-state-empty icon="grid" :title="__('m05.matrix.empty_title')" :hint="__('m05.matrix.empty_hint')">
                <x-slot name="actions">
                    @if (\Illuminate\Support\Facades\Route::has('settings.index'))
                        <a href="{{ route('settings.index', ['tab' => 'structure']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m05.matrix.open_structure') }}</a>
                    @endif
                    @if ($canRecord)
                        <button type="button" x-data @click="$dispatch('sf-open-capacity-add')" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.seats.capacity_add') }}</button>
                    @endif
                </x-slot>
            </x-state-empty>
        @endif
    </section>
@else
<div x-data="m05Matrix(@js($jsRows))" x-on:sf-m05-edit-toggle.window="toggle()" class="space-y-4">

    {{-- سعة غير محفوظة --}}
    <form x-cloak x-show="dirty" method="POST" action="{{ route('seats.matrix.update') }}"
          class="sf-card border-amber-300 bg-[#FFF8EB] px-4 py-3 flex flex-wrap items-center gap-3" role="region" aria-label="{{ __('m05.matrix.unsaved_title') }}">
        @csrf
        @method('PATCH')
        <template x-for="r in changedRows" :key="r.id">
            <input type="hidden" :name="'capacities[' + r.id + ']'" :value="r.cap">
        </template>
        <x-icon name="flag" class="w-5 h-5 text-amber-700" />
        <div class="flex-1 min-w-0">
            <div class="text-sm font-semibold">{{ __('m05.matrix.unsaved_title') }}</div>
            <div class="text-xs text-muted">{{ __('m05.matrix.unsaved_hint') }}</div>
        </div>
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="reset()">{{ __('m05.matrix.undo') }}</button>
        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m05.matrix.save') }}</button>
    </form>

    @if (session('m05_matrix_saved'))
        <div x-show="!dirty" class="sf-card border-green-200 bg-[#EDF7F1] px-4 py-3 flex items-center gap-3" role="status">
            <x-icon name="check" class="w-5 h-5 text-green-700" />
            <div>
                <div class="text-sm font-semibold">{{ __('m05.matrix.saved_title') }}</div>
                <div class="text-xs text-muted">{{ __('m05.matrix.saved_hint') }}</div>
            </div>
        </div>
    @endif

    <div x-cloak x-show="log.length" class="sf-card bg-[#FAF8F4] px-4 py-2.5">
        <div class="text-xs font-semibold mb-1">{{ __('m05.session_log') }}</div>
        <template x-for="(e, i) in log" :key="i"><div class="text-xs text-muted leading-relaxed" x-text="e"></div></template>
    </div>

    {{-- المعادلة --}}
    <div class="sf-card bg-[#F4F1EA] px-5 py-3 flex flex-wrap items-center gap-3">
        <x-icon name="info" class="w-4 h-4 text-muted" />
        <span class="text-xs font-semibold flex-1" x-text="equation">{{ __('m05.matrix.equation', ['free' => $matrix['totals']['available'], 'cap' => $matrix['totals']['approved'], 'reg' => $matrix['totals']['registered'], 'holds' => $matrix['totals']['holds']]) }}</span>
        <span class="text-xs text-muted">{{ __('m05.matrix.derived') }}</span>
    </div>

    <section class="sf-card overflow-hidden !p-0">
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm m05-matrix">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('m05.matrix.col_grade') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_cap') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_registered') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_holds') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_available') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_occupancy') }}</th>
                        <th class="text-right">{{ __('m05.matrix.col_availability') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($matrix['groups'] as $group)
                        <tr class="bg-[#FAF8F4]">
                            <td colspan="7" class="!py-3 font-semibold text-[13px]" x-text="groupHead(@js($group['stage']), @js($group['label']))">
                                {{ __('m05.matrix.group_head', ['stage' => $group['label'], 'cap' => $group['approved'], 'reg' => $group['registered'], 'holds' => $group['holds'], 'free' => $group['available']]) }}
                            </td>
                        </tr>
                        @foreach ($group['rows'] as $r)
                            @php $c = $r['capacity']; @endphp
                            <tr>
                                <td class="min-w-[10rem]">
                                    <div class="font-medium text-ink">{{ $c->grade }}</div>
                                    <div class="text-xs text-muted">{{ $c->branch?->name }} · <span class="bidi-ltr">{{ $yearName($c) }}</span></div>
                                </td>
                                <td class="min-w-[11rem]">
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="sf-btn sf-btn-secondary !w-8 !h-8 !min-h-0 !p-0" aria-label="{{ __('m05.matrix.down') }}"
                                                :disabled="!canDown({{ $c->id }})" :title="downWhy({{ $c->id }})" @click="bump({{ $c->id }}, -1)" disabled title="{{ __('m05.matrix.why_edit_mode') }}">−</button>
                                        <span class="font-display font-semibold min-w-[2rem] text-center bidi-ltr" x-text="row({{ $c->id }}).cap">{{ $c->approved }}</span>
                                        <button type="button" class="sf-btn sf-btn-secondary !w-8 !h-8 !min-h-0 !p-0" aria-label="{{ __('m05.matrix.up') }}"
                                                :disabled="!edit" :title="edit ? '' : @js(__('m05.matrix.why_edit_mode'))" @click="bump({{ $c->id }}, 1)" disabled title="{{ __('m05.matrix.why_edit_mode') }}">+</button>
                                        @if ($canRecord)
                                            <button type="button" x-cloak x-show="edit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('m05.matrix.row_details') }}"
                                                    @click="$dispatch('sf-open-capacity-edit', { id: {{ $c->id }}, approved: {{ $c->approved }}, stage: @js($c->stage), continuing: {{ (int) $c->continuing }} })">
                                                <x-icon name="edit" class="w-4 h-4" /><span class="sr-only">{{ __('m05.matrix.row_details') }}</span>
                                            </button>
                                        @endif
                                    </div>
                                    <div x-cloak x-show="row({{ $c->id }}).cap !== row({{ $c->id }}).cap0" class="text-xs text-amber-800 mt-1"
                                         x-text="@js(__('m05.matrix.changed', ['was' => '__W__'])).replace('__W__', row({{ $c->id }}).cap0)"></div>
                                    @if ($r['low'])
                                        <div class="text-xs text-muted mt-1">{{ __('m05.matrix.min_text', ['min' => $r['min'], 'reg' => $r['registered'], 'holds' => $r['holds']]) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="font-medium"><span class="bidi-ltr">{{ $r['registered'] }}</span></div>
                                    <div class="text-xs text-muted">{{ __('m05.matrix.enr_line', ['cont' => $r['continuing'], 'new' => $r['new']]) }}</div>
                                </td>
                                <td><span class="bidi-ltr">{{ $r['holds'] }}</span></td>
                                <td>
                                    <span class="font-semibold bidi-ltr" x-text="free({{ $c->id }})">{{ $r['available'] }}</span>
                                    <span class="sf-badge badge-amber ms-1" x-show="free({{ $c->id }}) <= {{ $threshold }}" @if (! $r['low']) style="display:none" @endif>{{ __('m05.matrix.low') }}</span>
                                </td>
                                <td class="min-w-[11rem]">
                                    <div class="h-2 rounded-full bg-[#EEEBE4] overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" :aria-valuenow="pct({{ $c->id }})" aria-valuenow="{{ $r['pct'] }}">
                                        <div class="h-full rounded-full {{ $r['pct'] >= 90 ? 'bg-[#C9922B]' : 'bg-primary-600' }}"
                                             :class="pct({{ $c->id }}) >= 90 ? 'bg-[#C9922B]' : 'bg-primary-600'"
                                             :style="'width:' + Math.min(100, pct({{ $c->id }})) + '%'" style="width: {{ min(100, $r['pct']) }}%"></div>
                                    </div>
                                    <div class="text-xs text-muted mt-1" x-text="@js(__('m05.matrix.pct', ['pct' => '__P__'])).replace('__P__', pct({{ $c->id }}))">{{ __('m05.matrix.pct', ['pct' => $r['pct']]) }}</div>
                                </td>
                                <td>
                                    {{-- حالة التوفّر المنشورة — حقل منفصل عن رقم المقاعد، يقرؤه المحرك العام لحظة العرض (§6.2). --}}
                                    @if ($canRecord)
                                        <form method="POST" action="{{ route('seats.matrix.availability', $c->id) }}"
                                              class="flex items-center gap-1" onchange="this.submit()">
                                            @csrf
                                            @method('PATCH')
                                            <select name="availability" class="sf-input !py-1 text-xs" :disabled="edit" title="{{ __('m05.availability.hint') }}"
                                                    aria-label="{{ __('m05.matrix.col_availability') }} — {{ $c->grade }}">
                                                <option value="" @selected(!$c->availability)>{{ __('m05.availability.none') }}</option>
                                                @foreach (\App\Models\Capacity::AVAILABILITIES as $value)
                                                    <option value="{{ $value }}" @selected($c->availability === $value)>{{ __('messages.finder.availability.' . $value) }}</option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @else
                                        <span class="text-xs text-muted">{{ $c->availability ? $c->availability_label : __('m05.availability.none') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="bg-[#F4F1EA] font-semibold">
                        <td>{{ __('m05.matrix.total', ['scope' => $scopeName]) }}</td>
                        <td><span class="bidi-ltr inline-block min-w-[2rem] text-center ms-[2.375rem]" x-text="totals().cap">{{ $matrix['totals']['approved'] }}</span></td>
                        <td><span class="bidi-ltr">{{ $matrix['totals']['registered'] }}</span></td>
                        <td><span class="bidi-ltr">{{ $matrix['totals']['holds'] }}</span></td>
                        <td><span class="bidi-ltr" x-text="totals().free">{{ $matrix['totals']['available'] }}</span></td>
                        <td></td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.matrix.rules_title') }}</h2>
        <p class="text-xs text-muted leading-7">{{ __('m05.matrix.rules_text') }}</p>
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.matrix.min_title') }}</h2>
        <p class="text-xs text-muted leading-7">{{ __('m05.matrix.min_rule') }}</p>
        <a href="{{ route('seats.index', array_filter(['tab' => 'reservations', 'year' => request('year')])) }}" class="sf-btn sf-btn-secondary mt-2">{{ __('m05.matrix.open_holds') }}</a>
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.matrix.alerts_title') }}</h2>
        <p class="text-xs text-muted leading-7">
            @if ($matrix['low']->isEmpty())
                {{ __('m05.matrix.no_low', ['n' => $threshold]) }}
            @else
                {{ $matrix['low']->map(fn ($r) => __('m05.matrix.low_item', ['grade' => $r['capacity']->grade, 'free' => $r['available']]))->implode(' · ') }}
            @endif
        </p>
        <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]">
            <span class="text-muted flex-1">{{ __('m05.matrix.last_update') }}</span>
            <span class="font-medium text-left">
                @if ($matrix['lastUpdate'])
                    {{ \App\Support\M05Date::format($matrix['lastUpdate']->created_at) }} · {{ $matrix['lastUpdate']->user?->name ?? __('m05.system') }}
                @else
                    {{ __('m05.matrix.never_updated') }}
                @endif
            </span>
        </div>
    </section>
</div>
@endif

@if ($canRecord)
    @include('seats.m05._capacity_dialogs')
@endif

<script>
    function m05Matrix(rows) {
        const L = @js([
            'equation' => __('m05.matrix.equation', ['free' => '__F__', 'cap' => '__C__', 'reg' => '__R__', 'holds' => '__H__']),
            'group' => __('m05.matrix.group_head', ['stage' => '__S__', 'cap' => '__C__', 'reg' => '__R__', 'holds' => '__H__', 'free' => '__F__']),
            'bumped' => __('m05.matrix.log_bumped', ['grade' => '__G__', 'from' => '__A__', 'to' => '__B__', 'free0' => '__X__', 'free1' => '__Y__']),
            'blocked' => __('m05.matrix.log_blocked', ['grade' => '__G__', 'min' => '__M__']),
            'atMin' => __('m05.matrix.why_at_min', ['min' => '__M__']),
            'editMode' => __('m05.matrix.why_edit_mode'),
            'reset' => __('m05.matrix.log_reset'),
        ]);
        return {
            rows: rows, edit: false, log: [],
            row(id) { return this.rows.find(r => r.id === id); },
            free(id) { const r = this.row(id); return r.cap - r.reg - r.holds; },
            pct(id) { const r = this.row(id); return r.cap > 0 ? Math.round(100 * (r.reg + r.holds) / r.cap) : ((r.reg + r.holds) > 0 ? 100 : 0); },
            canDown(id) { return this.edit && this.row(id).cap > this.row(id).min; },
            downWhy(id) { if (!this.edit) return L.editMode; return this.canDown(id) ? '' : L.atMin.replace('__M__', this.row(id).min); },
            get dirty() { return this.rows.some(r => r.cap !== r.cap0); },
            get changedRows() { return this.rows.filter(r => r.cap !== r.cap0); },
            toggle() { this.edit = !this.edit; window.dispatchEvent(new CustomEvent('sf-m05-edit', { detail: { edit: this.edit } })); },
            bump(id, d) {
                const r = this.row(id);
                const want = r.cap + d;
                if (want < r.min) { this.push(L.blocked.replace('__G__', r.grade).replace('__M__', r.min)); return; }
                const f0 = this.free(id);
                r.cap = want;
                this.push(L.bumped.replace('__G__', r.grade).replace('__A__', want - d).replace('__B__', want).replace('__X__', f0).replace('__Y__', this.free(id)));
            },
            reset() { this.rows.forEach(r => r.cap = r.cap0); this.push(L.reset); },
            push(m) { this.log = [m].concat(this.log).slice(0, 3); },
            sum(rs, f) { return rs.reduce((a, r) => a + f(r), 0); },
            totals() { return { cap: this.sum(this.rows, r => r.cap), free: this.sum(this.rows, r => r.cap - r.reg - r.holds) }; },
            get equation() {
                return L.equation.replace('__F__', this.totals().free).replace('__C__', this.totals().cap)
                    .replace('__R__', this.sum(this.rows, r => r.reg)).replace('__H__', this.sum(this.rows, r => r.holds));
            },
            groupHead(stage, label) {
                const rs = this.rows.filter(r => r.group === stage);
                return L.group.replace('__S__', label).replace('__C__', this.sum(rs, r => r.cap)).replace('__R__', this.sum(rs, r => r.reg))
                    .replace('__H__', this.sum(rs, r => r.holds)).replace('__F__', this.sum(rs, r => r.cap - r.reg - r.holds));
            },
        };
    }
</script>
