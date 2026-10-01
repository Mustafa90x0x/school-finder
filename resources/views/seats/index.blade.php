@php
$moduleData = \App\Support\ModuleCatalog::find('M05');
$moduleName = __('messages.module.M05');
@endphp

<x-app-layout
    :active="'M05'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.seats.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M05</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.seats.kpi_approved')" :value="Number::format($totals['approved'])" icon="grid" :hint="__('messages.seats.formula_hint')" />
            <x-stat-card :label="__('messages.seats.kpi_registered')" :value="Number::format($totals['registered'])" icon="check" :hint="__('messages.seats.formula_hint')" />
            <x-stat-card :label="__('messages.seats.kpi_holds')" :value="Number::format($totals['holds'])" icon="lock" :hint="__('messages.seats.formula_hint')" />
            <x-stat-card :label="__('messages.seats.kpi_available')" :value="Number::format($totals['available'])" icon="spark" :hint="__('messages.seats.formula_hint')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'capacity', 'label' => __('messages.seats.tabs.capacity'), 'count' => $capacities->count(), 'url' => route('seats.index', ['tab' => 'capacity'])],
                ['key' => 'fees',     'label' => __('messages.seats.tabs.fees'), 'count' => $fees->count(), 'url' => route('seats.index', ['tab' => 'fees'])],
                ['key' => 'ledger',   'label' => __('messages.seats.tabs.ledger'), 'count' => $ledger->count(), 'url' => route('seats.index', ['tab' => 'ledger'])],
            ]"
            :active="$tab"
        />

        <x-card :title="__('messages.leads.filters_title')">
            <form method="GET" action="{{ route('seats.index') }}" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">

                <label class="flex flex-col gap-1 text-[11px] text-muted">
                    {{ __('messages.seats.col_year') }}
                    <select name="year" class="sf-input w-40">
                        <option value="">{{ __('messages.leads.filter_all') }}</option>
                        @foreach ($years as $year)
                            <option value="{{ $year->id }}" @selected((string) $filterYear === (string) $year->id)>{{ $year->name }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="flex flex-col gap-1 text-[11px] text-muted">
                    {{ __('messages.seats.col_branch') }}
                    <select name="branch" class="sf-input w-40">
                        <option value="">{{ __('messages.leads.filter_all') }}</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}" @selected((string) $filterBranch === (string) $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </label>

                <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>

                @if ($hasFilters)
                    <a href="{{ route('seats.index', ['tab' => $tab]) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                        <x-icon name="x" class="w-4 h-4" />
                        {{ __('messages.common.clear_filters') }}
                    </a>
                @endif
            </form>
        </x-card>

        @if ($tab === 'capacity')
            <x-card>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <x-input-label :value="__('messages.seats.formula_hint')" />
                    <button type="button" x-data @click="$dispatch('sf-open-capacity-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.seats.capacity_add') }}
                    </button>
                </div>

                @if ($capacities->isEmpty())
                    <x-state-empty icon="grid" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.seats.col_branch') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.seats.col_year') }}</th>
                                    <th class="text-right">{{ __('messages.seats.col_grade') }}</th>
                                    <th class="text-right">{{ __('messages.seats.col_approved') }}</th>
                                    <th class="text-right hidden sm:table-cell">{{ __('messages.seats.col_registered') }}</th>
                                    <th class="text-right hidden sm:table-cell">{{ __('messages.seats.col_holds') }}</th>
                                    <th class="text-right">{{ __('messages.seats.col_available') }}</th>
                                    <th class="text-right">{{ __('messages.seats.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($capacities as $row)
                                    @php $capacity = $row['capacity']; @endphp
                                    <tr>
                                        <td class="font-semibold text-ink">{{ $capacity->branch?->name }}</td>
                                        <td class="hidden lg:table-cell text-xs text-muted">{{ $capacity->academicYear?->name }}</td>
                                        <td class="text-xs">{{ $capacity->grade }}</td>
                                        <td class="text-xs bidi-ltr">{{ Number::format($capacity->approved) }}</td>
                                        <td class="hidden sm:table-cell text-xs text-muted bidi-ltr">{{ Number::format($row['registered']) }}</td>
                                        <td class="hidden sm:table-cell text-xs text-muted bidi-ltr">{{ Number::format($row['holds']) }}</td>
                                        <td>
                                            @if ($row['available'] < 0)
                                                <span class="sf-badge badge-red">{{ Number::format($row['available']) }}</span>
                                            @elseif ($row['available'] === 0)
                                                <span class="sf-badge badge-amber">{{ Number::format($row['available']) }}</span>
                                            @else
                                                <span class="sf-badge badge-green">{{ Number::format($row['available']) }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            <button type="button" x-data @click="$dispatch('sf-open-capacity-edit', { id: {{ $capacity->id }}, approved: {{ $capacity->approved }} })"
                                                class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.seats.capacity_edit') }}">
                                                <x-icon name="edit" class="w-4 h-4" />
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            {{-- إضافة سطر سعة --}}
            <div x-data="{ open: false }" x-on:sf-open-capacity-add.window="open = true" x-cloak>
                <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                    <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                        <form method="POST" action="{{ route('seats.capacities.store') }}" class="p-5">
                            @csrf
                            <div class="flex items-center justify-between mb-4">
                                <h2 class="text-sm font-semibold font-display">{{ __('messages.seats.capacity_add') }}</h2>
                                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </div>
                            @if ($errors->has('capacity_form'))
                                <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('capacity_form') }}</div>
                            @endif
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <x-input-label for="cb">{{ __('messages.seats.col_branch') }} <span class="text-red-500">*</span></x-input-label>
                                    <select id="cb" name="branch_id" class="sf-input w-full" required>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="cy">{{ __('messages.seats.col_year') }} <span class="text-red-500">*</span></x-input-label>
                                    <select id="cy" name="academic_year_id" class="sf-input w-full" required>
                                        @foreach ($years as $year)
                                            <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id || $year->is_current)>{{ $year->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="cg">{{ __('messages.seats.col_grade') }} <span class="text-red-500">*</span></x-input-label>
                                    <select id="cg" name="grade" class="sf-input w-full" required>
                                        @foreach ($grades as $grade)
                                            <option value="{{ $grade }}">{{ $grade }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label for="ca">{{ __('messages.seats.field_approved') }} <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input id="ca" type="number" min="0" name="approved" class="w-full" value="{{ old('approved') }}" required />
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

            {{-- تعديل سعة --}}
            <div x-data="{ open: false, id: null, approved: 0 }"
                 x-on:sf-open-capacity-edit.window="open = true; id = $event.detail.id; approved = $event.detail.approved" x-cloak>
                <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                    <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                        <form method="POST" :action="`{{ route('seats.capacities.update', ['capacity' => '__ID__']) }}`.replace('__ID__', id)" class="p-5">
                            @csrf
                            @method('PATCH')
                            <div class="flex items-center justify-between mb-4">
                                <h2 class="text-sm font-semibold font-display">{{ __('messages.seats.capacity_edit') }}</h2>
                                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </div>
                            @if ($errors->has('capacity_form'))
                                <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('capacity_form') }}</div>
                            @endif
                            <div>
                                <x-input-label :value="__('messages.seats.field_approved')" />
                                <x-text-input type="number" min="0" name="approved" class="w-full" x-bind:value="approved" required />
                            </div>
                            <div class="mt-3">
                                <x-input-label :value="__('messages.seats.exception_note_label')" />
                                <textarea name="exception_note" rows="2" class="sf-input w-full"></textarea>
                            </div>
                            <div class="flex justify-end gap-2 mt-4">
                                <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        @elseif ($tab === 'fees')
            <x-card>
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <x-input-label :value="__('messages.seats.subtitle')" />
                    <button type="button" x-data @click="$dispatch('sf-open-fee-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.seats.fee_add') }}
                    </button>
                </div>

                @if ($fees->isEmpty())
                    <x-state-empty icon="card" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.seats.col_fee') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.seats.col_kind') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.seats.col_branch') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.seats.col_grade') }}</th>
                                    <th class="text-right">{{ __('messages.seats.col_amount') }}</th>
                                    <th class="text-right hidden sm:table-cell">{{ __('messages.seats.col_notes') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($fees as $fee)
                                    <tr>
                                        <td class="font-semibold text-ink">{{ $fee->name }}</td>
                                        <td class="hidden lg:table-cell text-xs">
                                            <span class="sf-badge badge-gray">{{ $fee->kind_label }}</span>
                                        </td>
                                        <td class="hidden md:table-cell text-xs text-muted">{{ $fee->branch?->name }}</td>
                                        <td class="hidden md:table-cell text-xs text-muted">{{ $fee->grade ?: '—' }}</td>
                                        <td class="text-xs bidi-ltr font-semibold">{{ Number::format((float) $fee->amount) }} {{ $currencySymbol }}</td>
                                        <td class="hidden sm:table-cell text-xs text-muted">{{ $fee->notes }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

            {{-- إضافة بند رسم --}}
            <div x-data="{ open: false }" x-on:sf-open-fee-add.window="open = true" x-cloak>
                <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                    <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                        <form method="POST" action="{{ route('seats.fees.store') }}" class="p-5">
                            @csrf
                            <div class="flex items-center justify-between mb-4">
                                <h2 class="text-sm font-semibold font-display">{{ __('messages.seats.fee_add') }}</h2>
                                <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </div>
                            @if ($errors->has('fee_form'))
                                <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('fee_form') }}</div>
                            @endif
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="sm:col-span-2">
                                    <x-input-label for="fn">{{ __('messages.seats.fee_name') }} <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input id="fn" name="name" class="w-full" value="{{ old('name') }}" placeholder="{{ __('messages.seats.fee_placeholder') }}" required />
                                </div>
                                <div>
                                    <x-input-label>{{ __('messages.seats.col_kind') }} <span class="text-red-500">*</span></x-input-label>
                                    <select name="kind" class="sf-input w-full" required>
                                        @foreach ($feeKinds as $k => $label)
                                            <option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label>{{ __('messages.seats.col_amount') }} <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input type="number" step="0.01" min="0" name="amount" class="w-full" value="{{ old('amount') }}" required />
                                </div>
                                <div>
                                    <x-input-label>{{ __('messages.seats.col_branch') }} <span class="text-red-500">*</span></x-input-label>
                                    <select name="branch_id" class="sf-input w-full" required>
                                        @foreach ($branches as $branch)
                                            <option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <x-input-label>{{ __('messages.seats.col_year') }} <span class="text-red-500">*</span></x-input-label>
                                    <select name="academic_year_id" class="sf-input w-full" required>
                                        @foreach ($years as $year)
                                            <option value="{{ $year->id }}" @selected(old('academic_year_id') == $year->id || $year->is_current)>{{ $year->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3">
                                <x-input-label>{{ __('messages.seats.col_notes') }}</x-input-label>
                                <x-text-input name="notes" class="w-full" value="{{ old('notes') }}" />
                            </div>
                            <div class="flex justify-end gap-2 mt-4">
                                <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                                <button type="submit" class="sf-btn sf-btn-primary">{{ __('messages.common.save') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

        @else
            <x-card :title="__('messages.seats.ledger_hint')">
                @if ($ledger->isEmpty())
                    <x-state-empty icon="activity" :hint="__('messages.leads.activity_empty_hint')" />
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($ledger as $log)
                            <li class="flex items-start gap-3 py-3">
                                <span class="mt-0.5 text-primary-700"><x-icon name="activity" class="w-4 h-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-semibold text-ink">
                                        {{ match ($log->action) {
                                            'capacity.changed' => __('messages.seats.capacity_changed_audit'),
                                            'capacity.changed_exception' => __('messages.seats.capacity_changed_exception_audit'),
                                            'seat.registered' => __('messages.seats.seat_registered_audit'),
                                            'seat.hold_expired' => __('messages.seats.hold_expired_audit'),
                                            'fee.created' => __('messages.seats.fee_created_audit'),
                                            default => $log->action,
                                        } }}
                                        <span class="bidi-ltr text-[11px] text-muted">#{{ $log->entity_id }}</span>
                                    </div>
                                    <div class="text-[11px] text-muted">
                                        {{ $log->user?->name ?: '—' }} · {{ $log->created_at?->format('Y-m-d H:i') }}
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endif
    </div>

    <x-slot name="scripts">
        <script>
            document.addEventListener('alpine:init', () => {});
        </script>
    </x-slot>
</x-app-layout>