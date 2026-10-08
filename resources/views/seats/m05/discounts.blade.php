{{--
    M05 S04 الخصومات والمنح (لوحة التصميم ص 27).
    القيم والشروط غير المضبوطة تبقى بين قوسين؛ القاعدة تُعتمد قبل أن تُربط، والمعتمدة تُستبدل بإصدار جديد.
--}}
@php
    use App\Services\DiscountService as DS;
    $rules = $discounts['rules'];
    $entitlements = $discounts['entitlements'];
    $countText = __('m05.discounts.count', ['rules' => $rules->count(), 'ents' => $entitlements->count()]);
    $ruleBadge = ['draft' => 'gray', 'approved' => 'green', 'superseded' => 'gray'];
    $entBadge = ['pending_proof' => 'amber', 'applied' => 'green', 'not_eligible' => 'red'];
    $read = $discounts['readSchedule'];
@endphp

@include('seats.m05._filters', ['show' => ['branch', 'year', 'stage', 'status'], 'countText' => $countText])

@if ($rules->isEmpty())
    <section class="sf-card">
        @if ($hasFilters || request('status'))
            <x-state-filtered-empty icon="filter" :title="__('m05.state.nores_title')" :hint="__('m05.state.nores_hint')">
                <x-slot name="actions">
                    <a href="{{ route('seats.index', ['tab' => 'discounts']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
                </x-slot>
            </x-state-filtered-empty>
        @else
            <x-state-empty icon="ticket" :title="__('m05.discounts.empty_title')" :hint="__('m05.discounts.empty_hint')">
                <x-slot name="actions">
                    <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" x-data @click="$dispatch('sf-m05-rule', { id: null })"
                            @if (! $canRecord) disabled title="{{ __('m05.why.no_record') }}" @endif>
                        <x-icon name="plus" class="w-4 h-4" />{{ __('m05.discounts.add') }}
                    </button>
                </x-slot>
            </x-state-empty>
        @endif
    </section>
@else
    <section class="sf-card overflow-hidden !p-0" x-data>
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('m05.discounts.col_rule') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_kind') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_value') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_eligibility') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_limit') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_approval') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_entitlements') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_edit') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rules as $rule)
                        @php
                            $isDraft = $rule->status === 'draft';
                            $editWhy = ! $isDraft ? __('m05.discounts.why.approved_locked') : (! $canRecord ? __('m05.why.no_record') : null);
                            $gaps = $isDraft ? DS::approvalGaps($rule) : [];
                            $approveWhy = ! $canFinance ? __('m05.why.no_finance') : ($gaps ? implode(' · ', $gaps) : null);
                        @endphp
                        <tr>
                            <td class="font-medium min-w-[11rem]">
                                {{ $rule->name }}
                                @if ($rule->version > 1)<span class="text-xs text-muted">· {{ __('m05.discounts.version_n', ['n' => $rule->version]) }}</span>@endif
                                @if ($rule->branch || $rule->stage)
                                    <div class="text-xs text-muted">{{ collect([$rule->branch?->name, $rule->stage ? __('m05.stages.'.$rule->stage) : null])->filter()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap">{{ __('m05.discounts.kind.'.$rule->kind) }}</td>
                            <td class="min-w-[9.5rem] {{ $rule->value === null ? 'text-muted' : '' }}">{{ DS::valueLabel($rule, $currencySymbol) }}</td>
                            <td class="max-w-[14rem]">{{ DS::eligibilityLabel($rule) }}</td>
                            <td class="max-w-[12rem]">{{ DS::limitLabel($rule) }}</td>
                            <td><x-badge :color="$ruleBadge[$rule->status] ?? 'gray'">{{ __('m05.discounts.status.'.$rule->status) }}</x-badge></td>
                            <td>
                                <span class="font-medium bidi-ltr">{{ $rule->entitlements_count }}</span>
                                @if ($isDraft)
                                    <div class="text-xs text-muted">{{ __('m05.discounts.draft_no_link') }}</div>
                                @elseif ($rule->entitlements_count === 0)
                                    <div class="text-xs text-muted">{{ __('m05.discounts.no_entitlements') }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-1.5">
                                    <button type="button" class="sf-btn sf-btn-secondary"
                                            @if ($editWhy) disabled title="{{ $editWhy }}" aria-describedby="m05-why-rule-{{ $rule->id }}" @endif
                                            @click="$dispatch('sf-m05-rule', @js([
                                                'id' => $rule->id, 'academic_year_id' => $rule->academic_year_id, 'branch_id' => $rule->branch_id, 'stage' => $rule->stage,
                                                'name' => $rule->name, 'kind' => $rule->kind, 'value' => $rule->value, 'eligibility' => $rule->eligibility,
                                                'eligibility_text' => $rule->eligibility_text, 'eligibility_deadline' => $rule->eligibility_deadline?->format('Y-m-d'),
                                                'eligibility_min_children' => $rule->eligibility_min_children, 'usage_limit' => $rule->usage_limit,
                                                'usage_limit_count' => $rule->usage_limit_count, 'lock_version' => $rule->lock_version,
                                            ]))">{{ __('m05.discounts.edit') }}</button>
                                    @if ($editWhy)<span id="m05-why-rule-{{ $rule->id }}" class="sr-only">{{ $editWhy }}</span>@endif
                                    @if ($isDraft)
                                        @if ($approveWhy)
                                            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $approveWhy }}">{{ __('m05.discounts.approve') }}</button>
                                        @else
                                            <form method="POST" action="{{ route('seats.discounts.approve', $rule) }}">
                                                @csrf
                                                <input type="hidden" name="lock_version" value="{{ $rule->lock_version }}">
                                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.discounts.approve') }}</button>
                                            </form>
                                        @endif
                                    @elseif ($rule->status === 'approved' && $canRecord)
                                        <form method="POST" action="{{ route('seats.discounts.version', $rule) }}">
                                            @csrf
                                            <button type="submit" class="sf-btn sf-btn-ghost" title="{{ __('m05.discounts.new_version_hint') }}">{{ __('m05.discounts.new_version') }}</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

<div class="sf-card bg-[#F4F1EA] px-5 py-3 flex items-center gap-3">
    <x-icon name="info" class="w-4 h-4 text-muted" />
    <span class="text-xs">{{ __('m05.discounts.bracket_note') }}</span>
</div>

<section class="sf-card overflow-hidden !p-0" x-data>
    <div class="px-5 py-3.5 border-b border-[#EEEBE4] flex flex-wrap items-center gap-2">
        <span class="font-display font-semibold text-[15px]">{{ __('m05.discounts.ents_title') }}</span>
        <span class="flex-1"></span>
        <span class="text-xs text-muted">{{ __('m05.discounts.read_schedule', ['label' => $read ? \App\Services\FeeScheduleService::label($read) : __('m05.fees.none_approved')]) }}</span>
    </div>
    @if ($entitlements->isEmpty())
        <x-state-empty icon="ticket" :title="__('m05.discounts.ents_empty_title')" :hint="__('m05.discounts.ents_empty_hint')" class="!py-8" />
    @else
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('m05.holds.col_app') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_student') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_rule') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_result') }}</th>
                        <th class="text-right">{{ __('m05.discounts.col_status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entitlements as $e)
                        <tr>
                            <td class="whitespace-nowrap">@if ($e->application)<a href="{{ route('applications.show', $e->application) }}" class="bidi-ltr text-primary-700 underline">{{ $e->application->reference }}</a>@endif</td>
                            <td class="font-medium">{{ $e->application?->full_name }}</td>
                            <td>{{ $e->rule?->name }}</td>
                            <td class="text-xs text-muted max-w-[18rem]">
                                {{ $e->result_note }}
                                @if ($e->feeSchedule)<div>{{ __('m05.discounts.ent_schedule', ['label' => \App\Services\FeeScheduleService::label($e->feeSchedule)]) }}</div>@endif
                            </td>
                            <td>
                                <x-badge :color="$entBadge[$e->status] ?? 'gray'">{{ __('m05.discounts.ent_status.'.$e->status) }}</x-badge>
                                @if ($e->status === 'pending_proof')
                                    <div class="mt-1.5">
                                        <button type="button" class="sf-btn sf-btn-secondary"
                                                @if (! $canFinance) disabled title="{{ __('m05.why.no_finance') }}" @endif
                                                @click="$dispatch('sf-m05-resolve', { url: @js(route('seats.discounts.resolve', $e)), name: @js($e->application?->full_name) })">{{ __('m05.discounts.resolve') }}</button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4" id="m05-impact">
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.discounts.verify_title') }}</h2>
        @forelse ($discounts['approvedRules']->merge($rules->where('status', 'draft'))->unique('id') as $rule)
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ $rule->name }}</span><span class="font-medium text-left">{{ DS::verificationLabel($rule) }}</span></div>
        @empty
            <p class="text-xs text-muted">{{ __('m05.discounts.verify_none') }}</p>
        @endforelse
        <p class="text-xs text-muted mt-2 leading-7">{{ __('m05.discounts.verify_note') }}</p>
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.discounts.impact_title') }}</h2>
        @foreach ([
            __('m05.discounts.impact_offers') => $discounts['offers'],
            __('m05.discounts.impact_applied') => $discounts['applied'],
            __('m05.discounts.impact_pending') => $discounts['pending'],
            __('m05.discounts.impact_value') => __('m05.discounts.bracket.impact_value'),
        ] as $k => $v)
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ $k }}</span><span class="font-medium text-left">{{ $v }}</span></div>
        @endforeach
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.discounts.approval_title') }}</h2>
        <p class="text-xs text-muted leading-7">{{ __('m05.discounts.approval_text') }}</p>
        @if (\Illuminate\Support\Facades\Route::has('team.index') && \App\Services\PermissionScopeService::canKey(auth()->user(), 'm09.audit.view'))
            <a href="{{ route('team.index', ['tab' => 'audit']) }}" class="sf-btn sf-btn-secondary mt-2">{{ __('m05.discounts.open_audit') }}</a>
        @else
            <button type="button" class="sf-btn sf-btn-secondary mt-2" disabled title="{{ __('m05.why.no_audit') }}">{{ __('m05.discounts.open_audit') }}</button>
        @endif
    </section>
</div>

{{-- حوار القاعدة (إضافة / تعديل مسودة) --}}
@if ($canRecord)
<div x-data="{ open: false, f: {}, blank: { id: null, academic_year_id: @js($filterYear), branch_id: '', stage: '', name: '', kind: 'percentage', value: '', eligibility: 'siblings', eligibility_text: '', eligibility_deadline: '', eligibility_min_children: '', usage_limit: '', usage_limit_count: '', lock_version: '' } }" x-cloak
     x-on:sf-m05-rule.window="f = Object.assign({}, blank, $event.detail && $event.detail.id ? $event.detail : {}); for (const k in f) { if (f[k] === null) f[k] = ''; } open = true">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel !max-w-2xl" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-dr-title">
            <form method="POST" :action="f.id ? @js(route('seats.discounts.update', 987654321)).replace('987654321', f.id) : @js(route('seats.discounts.store'))" class="p-5">
                @csrf
                <template x-if="f.id"><input type="hidden" name="_method" value="PATCH"></template>
                <input type="hidden" name="lock_version" :value="f.lock_version">
                <h2 id="m05-dr-title" class="text-sm font-semibold font-display mb-1" x-text="f.id ? @js(__('m05.discounts.edit_rule')) : @js(__('m05.discounts.add'))"></h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.discounts.form_hint') }}</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="sm:col-span-2">
                        <label for="m05-dr-name" class="sf-label">{{ __('m05.discounts.col_rule') }} *</label>
                        <input id="m05-dr-name" name="name" class="sf-input w-full" x-model="f.name" required maxlength="120">
                    </div>
                    <div>
                        <label for="m05-dr-year" class="sf-label">{{ __('m05.f.year') }} *</label>
                        <select id="m05-dr-year" name="academic_year_id" class="sf-input w-full" x-model="f.academic_year_id" required>
                            @foreach ($years as $y)<option value="{{ $y->id }}">{{ $y->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-dr-branch" class="sf-label">{{ __('m05.f.branch') }}</label>
                        <select id="m05-dr-branch" name="branch_id" class="sf-input w-full" x-model="f.branch_id">
                            <option value="">{{ __('m05.all_branches') }}</option>
                            @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-dr-stage" class="sf-label">{{ __('m05.f.stage') }}</label>
                        <select id="m05-dr-stage" name="stage" class="sf-input w-full" x-model="f.stage">
                            <option value="">{{ __('m05.discounts.all_stages') }}</option>
                            @foreach ($stages as $s)<option value="{{ $s }}">{{ __('m05.stages.'.$s) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-dr-kind" class="sf-label">{{ __('m05.discounts.col_kind') }} *</label>
                        <select id="m05-dr-kind" name="kind" class="sf-input w-full" x-model="f.kind">
                            @foreach (config('schoolfinder.seats.discount_kinds') as $k)<option value="{{ $k }}">{{ __('m05.discounts.kind.'.$k) }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="m05-dr-value" class="sf-label">{{ __('m05.discounts.col_value') }}</label>
                        <input id="m05-dr-value" type="number" step="0.01" min="0" name="value" class="sf-input w-full bidi-ltr" x-model="f.value">
                        <p class="sf-hint">{{ __('m05.discounts.value_hint') }}</p>
                    </div>
                    <div>
                        <label for="m05-dr-elig" class="sf-label">{{ __('m05.discounts.col_eligibility') }} *</label>
                        <select id="m05-dr-elig" name="eligibility" class="sf-input w-full" x-model="f.eligibility">
                            @foreach (config('schoolfinder.seats.discount_eligibility') as $k)<option value="{{ $k }}">{{ __('m05.discounts.elig_type.'.$k) }}</option>@endforeach
                        </select>
                    </div>
                    <div x-show="f.eligibility === 'siblings'">
                        <label for="m05-dr-min" class="sf-label">{{ __('m05.discounts.min_children') }}</label>
                        <input id="m05-dr-min" type="number" min="2" name="eligibility_min_children" class="sf-input w-full bidi-ltr" x-model="f.eligibility_min_children">
                    </div>
                    <div x-show="f.eligibility === 'early_payment'">
                        <label for="m05-dr-deadline" class="sf-label">{{ __('m05.discounts.deadline') }}</label>
                        <input id="m05-dr-deadline" type="date" name="eligibility_deadline" class="sf-input w-full bidi-ltr" x-model="f.eligibility_deadline">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="m05-dr-etext" class="sf-label">{{ __('m05.discounts.elig_text') }}</label>
                        <input id="m05-dr-etext" name="eligibility_text" class="sf-input w-full" x-model="f.eligibility_text" maxlength="255">
                    </div>
                    <div>
                        <label for="m05-dr-limit" class="sf-label">{{ __('m05.discounts.col_limit') }}</label>
                        <select id="m05-dr-limit" name="usage_limit" class="sf-input w-full" x-model="f.usage_limit">
                            <option value="">{{ __('m05.discounts.limit_unset') }}</option>
                            @foreach (config('schoolfinder.seats.discount_limits') as $k)<option value="{{ $k }}">{{ __('m05.discounts.limit_type.'.$k) }}</option>@endforeach
                        </select>
                    </div>
                    <div x-show="f.usage_limit === 'per_family' || f.usage_limit === 'per_year'">
                        <label for="m05-dr-count" class="sf-label">{{ __('m05.discounts.limit_count') }}</label>
                        <input id="m05-dr-count" type="number" min="1" name="usage_limit_count" class="sf-input w-full bidi-ltr" x-model="f.usage_limit_count">
                    </div>
                </div>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.discounts.save_draft') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- حوار ربط استحقاق بطلب --}}
@if ($canFinance && $discounts['approvedRules']->isNotEmpty())
<div x-data="{ open: false }" x-cloak x-on:sf-m05-link.window="open = true">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-dl-title">
            <form method="POST" action="{{ route('seats.discounts.link') }}" class="p-5">
                @csrf
                <h2 id="m05-dl-title" class="text-sm font-semibold font-display mb-1">{{ __('m05.discounts.link') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.discounts.link_hint') }}</p>
                <label for="m05-dl-rule" class="sf-label">{{ __('m05.discounts.col_rule') }} *</label>
                <select id="m05-dl-rule" name="discount_rule_id" class="sf-input w-full mb-3" required>
                    @foreach ($discounts['approvedRules'] as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                </select>
                <label for="m05-dl-app" class="sf-label">{{ __('m05.holds.col_app') }} *</label>
                <select id="m05-dl-app" name="application_id" class="sf-input w-full" required>
                    @foreach ($discounts['linkable'] as $a)<option value="{{ $a->id }}">{{ $a->reference }} · {{ $a->full_name }}</option>@endforeach
                </select>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.discounts.link_submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

{{-- حوار إثبات استحقاق «بانتظار إثبات» --}}
@if ($canFinance)
<div x-data="{ open: false, url: '', name: '' }" x-cloak x-on:sf-m05-resolve.window="open = true; url = $event.detail.url; name = $event.detail.name">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-rs-title">
            <form method="POST" :action="url" class="p-5">
                @csrf
                <h2 id="m05-rs-title" class="text-sm font-semibold font-display mb-1" x-text="@js(__('m05.discounts.resolve')) + ' · ' + name"></h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.discounts.resolve_hint') }}</p>
                <fieldset class="flex gap-4 mb-3 text-sm">
                    <legend class="sf-label">{{ __('m05.discounts.col_status') }} *</legend>
                    <label class="flex items-center gap-1.5"><input type="radio" name="status" value="applied" required> {{ __('m05.discounts.ent_status.applied') }}</label>
                    <label class="flex items-center gap-1.5"><input type="radio" name="status" value="not_eligible"> {{ __('m05.discounts.ent_status.not_eligible') }}</label>
                </fieldset>
                <label for="m05-rs-note" class="sf-label">{{ __('m05.discounts.proof_note') }} *</label>
                <textarea id="m05-rs-note" name="note" rows="3" class="sf-input w-full" required minlength="3" maxlength="500"></textarea>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
