@php
/*
 * M02 — العملاء المحتملون (PDF ص 2–7). شريط الموديول: نظرة عامة · العملاء المحتملون · الاستفسارات ·
 * المتابعة والمهام · المصادر والحملات. كل تبويب جزء مستقل في leads/tabs/، والبيانات من LeadController@index
 * (LeadListService · InquiryService · TaskService · ReportService) — لا رقم مكتوب.
 */
$moduleName = __('messages.module.M02');
$crumbTab = $tab === 'all' && ($cols ?? null) === 'all' ? __('m02.list.all_columns_title') : null;
@endphp

<x-app-layout
    :active="'M02'"
    title="{{ $moduleName }}"
    :crumbs="array_values(array_filter([
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('leads.index')],
    ]))"
>
    <x-slot name="header">
        @php
            $hdrTitle = $tab === 'overview' ? __('m01m02.header.overview_title') : $moduleName;
            $recordWhy = __('m01m02.header.record_denied');
            $exportWhy = __('m01m02.header.export_denied');
            $exportKind = ['inquiries' => 'inquiries', 'followups' => 'tasks', 'campaigns' => 'campaigns'][$tab] ?? null;
        @endphp
        <x-page-header :title="$hdrTitle">
            <x-slot name="actions">
                @switch($tab)
                    @case('overview')
                        @if ($canRecord)
                            <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-open-add-lead')">{{ __('m01m02.header.add_prospect') }}</button>
                        @else
                            <x-action-button variant="secondary" :disabled="true" :reason="$recordWhy" reason-display="hidden">{{ __('m01m02.header.add_prospect') }}</x-action-button>
                        @endif
                        @if ($canApply)
                            <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-start-app')"><x-icon name="plus" class="w-4 h-4" /> {{ __('m01m02.header.start_application') }}</button>
                        @else
                            <x-action-button :disabled="true" :reason="__('messages.ui.permission_required', ['permission' => 'm04.record'])" reason-display="hidden">{{ __('m01m02.header.start_application') }}</x-action-button>
                        @endif
                        @break
                    @case('inquiries')
                    @case('followups')
                    @case('campaigns')
                        @if ($canExport)
                            <a href="{{ route('leads.export', array_merge(request()->except(['page', 'tab', 'inquiry']), ['kind' => $exportKind])) }}" class="sf-btn sf-btn-secondary">{{ __('m01m02.header.export') }}</a>
                        @else
                            <x-action-button variant="secondary" :disabled="true" :reason="$exportWhy" reason-display="hidden">{{ __('m01m02.header.export') }}</x-action-button>
                        @endif
                        @if ($tab === 'inquiries')
                            @if ($canRecord)
                                <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-new-inquiry')"><x-icon name="plus" class="w-4 h-4" /> {{ __('m01m02.header.new_inquiry') }}</button>
                            @else
                                <x-action-button :disabled="true" :reason="$recordWhy" reason-display="hidden">{{ __('m01m02.header.new_inquiry') }}</x-action-button>
                            @endif
                        @elseif ($tab === 'followups')
                            @if ($canRecord)
                                <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-new-task')"><x-icon name="plus" class="w-4 h-4" /> {{ __('m02.tasks.create') }}</button>
                            @else
                                <x-action-button :disabled="true" :reason="$recordWhy" reason-display="hidden">{{ __('m02.tasks.create') }}</x-action-button>
                            @endif
                        @else
                            @if (\App\Services\PermissionScopeService::can(auth()->user(), 'M07', 'screen'))
                                <a href="{{ route('campaigns.index') }}" class="sf-btn sf-btn-secondary">{{ __('m01m02.header.open_ads') }}</a>
                            @else
                                <x-action-button variant="secondary" :disabled="true" :reason="__('messages.ui.permission_required', ['permission' => 'm07.screen'])" reason-display="hidden">{{ __('m01m02.header.open_ads') }}</x-action-button>
                            @endif
                        @endif
                        @break
                    @default
                        @if (($cols ?? null) === 'all')
                            <a href="{{ route('leads.index', request()->except(['cols', 'page'])) }}" class="sf-btn sf-btn-secondary">{{ __('m01m02.header.back_to_list') }}</a>
                        @else
                            <a href="{{ route('leads.index', array_merge(request()->except(['page', 'preview']), ['tab' => 'all', 'cols' => 'all'])) }}" class="sf-btn sf-btn-secondary">{{ __('m01m02.header.all_columns') }}</a>
                        @endif
                        @if ($canRecord)
                            <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('sf-open-add-lead')"><x-icon name="plus" class="w-4 h-4" /> {{ __('messages.leads.list.add') }}</button>
                        @else
                            <x-action-button :disabled="true" :reason="$recordWhy" reason-display="hidden">{{ __('messages.leads.list.add') }}</x-action-button>
                        @endif
                @endswitch
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :items="[
                        ['key' => 'overview',   'label' => __('messages.leads.tabs.overview'), 'url' => route('leads.index', ['tab' => 'overview'])],
                        ['key' => 'all',        'label' => __('messages.leads.tabs.all'), 'url' => route('leads.index', ['tab' => 'all'])],
                        ['key' => 'inquiries',  'label' => __('messages.leads.tabs.inquiries'), 'count' => $counts['inquiries'], 'url' => route('leads.index', ['tab' => 'inquiries'])],
                        ['key' => 'followups',  'label' => __('messages.leads.tabs.followups'), 'count' => $counts['followups'], 'url' => route('leads.index', ['tab' => 'followups'])],
                        ['key' => 'campaigns',  'label' => __('messages.leads.tabs.campaigns'), 'url' => route('leads.index', ['tab' => 'campaigns'])],
                    ]"
                    :active="$tab"
                />
                @php
                    // مسار التنقل (ص 3–4): «كل العملاء» أو «كل الأعمدة» بدل تكرار اسم الموديول.
                    if ($tab === 'all') {
                        \App\Support\Screen::set($crumbTab ?? __('m02.views.all'), route('leads.index'));
                    } elseif ($tab === 'campaigns') {
                        \App\Support\Screen::set(__('m01m02.campaigns.crumb'), route('leads.index'));
                    }
                @endphp
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        {{-- S-3/S-4: مرشح مرفوض لم يُطبَّق — App\Http\Requests\Filters --}}
        <x-error-summary bag="filters" :title="__('messages.filters.summary_title')" :hint="__('messages.filters.summary_hint')" />
        {{-- Phase 2: قاعدة عمل رُفضت (تعارض/تحقق) — تبقى ظاهرة في الشاشة نفسها --}}
        <x-error-summary bag="m02" :title="__('m02.errors.title')" :hint="__('m02.errors.hint')" />

        @switch ($tab)
            @case('overview')
                @include('leads.tabs.overview')
                @break
            @case('inquiries')
                @include('leads.tabs.inquiries')
                @break
            @case('followups')
                @include('leads.tabs.followups')
                @break
            @case('campaigns')
                @include('leads.tabs.campaigns')
                @break
            @case('stages')
                @include('leads.tabs.stages')
                @break
            @default
                @include('leads.tabs.list')
        @endswitch
    </div>

    {{-- إضافة عميل — حوار --}}
    <div x-data="{ open: new URLSearchParams(location.search).get('new') === '1' }" x-on:sf-open-add-lead.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-label="{{ __('messages.leads.new_lead_modal') }}">
                <form method="POST" action="{{ route('leads.store') }}" class="p-5">
                    @csrf

                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h2 class="text-sm font-semibold font-display">{{ __('messages.leads.new_lead_modal') }}</h2>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('messages.leads.new_lead_hint') }}</p>
                            <p class="mt-0.5 text-[11px] text-muted">{{ __('m02.list.incomplete_allowed') }}</p>
                        </div>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label for="lf">{{ __('messages.leads.field_first_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="lf" name="first_name" class="mt-1 w-full" value="{{ old('first_name') }}" required />
                            <x-input-error :messages="$errors->get('first_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ll">{{ __('messages.leads.field_last_name') }}</x-input-label>
                            <x-text-input id="ll" name="last_name" class="mt-1 w-full" value="{{ old('last_name') }}" />
                            <x-input-error :messages="$errors->get('last_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lp">{{ __('messages.leads.field_phone') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input id="lp" name="phone" class="mt-1 w-full bidi-ltr text-right" value="{{ old('phone') }}" required placeholder="05xxxxxxxx" />
                            <x-input-error :messages="$errors->get('phone')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lg">{{ __('messages.leads.field_guardian') }}</x-input-label>
                            <x-text-input id="lg" name="guardian_name" class="mt-1 w-full" value="{{ old('guardian_name') }}" />
                            <x-input-error :messages="$errors->get('guardian_name')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lgr">{{ __('messages.leads.field_guardian_relation') }}</x-input-label>
                            <x-text-input id="lgr" name="guardian_relation" class="mt-1 w-full" value="{{ old('guardian_relation') }}" />
                            <x-input-error :messages="$errors->get('guardian_relation')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lb">{{ __('messages.leads.filter_branch') }} <span class="text-red-500">*</span></x-input-label>
                            <select id="lb" name="branch_id" class="sf-input mt-1 w-full" required>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected((string) old('branch_id') === (string) $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('branch_id')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ly">{{ __('messages.leads.filter_year') }}</x-input-label>
                            <select id="ly" name="academic_year_id" class="sf-input mt-1 w-full">
                                <option value="">{{ __('m02.list.not_set') }}</option>
                                @foreach ($years as $year)
                                    <option value="{{ $year->id }}" @selected($year->is_current)>{{ $year->name }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('academic_year_id')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="ls">{{ __('messages.leads.field_stage') }}</x-input-label>
                            <x-text-input id="ls" name="grade" class="mt-1 w-full" value="{{ old('grade') }}" />
                            <x-input-error :messages="$errors->get('grade')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lc">{{ __('messages.leads.field_channel') }}</x-input-label>
                            <select id="lc" name="source" class="sf-input mt-1 w-full">
                                @foreach (config('schoolfinder.opportunity.channels') as $channel)
                                    <option value="{{ $channel }}" @selected(old('source', 'other') === $channel)>{{ __('messages.leads.channels.' . $channel) }}</option>
                                @endforeach
                            </select>
                            <x-input-error :messages="$errors->get('source')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="le">{{ __('messages.leads.field_email') }}</x-input-label>
                            <x-text-input id="le" name="email" type="email" class="mt-1 w-full" value="{{ old('email') }}" />
                            <x-input-error :messages="$errors->get('email')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label for="lbd">{{ __('messages.leads.field_birth_date') }}</x-input-label>
                            <x-text-input id="lbd" name="birth_date" type="date" class="mt-1 w-full" value="{{ old('birth_date') }}" />
                            <x-input-error :messages="$errors->get('birth_date')" class="mt-1" />
                        </div>

                        <div class="col-span-1 sm:col-span-2">
                            <x-input-label for="ln">{{ __('messages.leads.field_notes') }}</x-input-label>
                            <textarea id="ln" name="notes" rows="3" class="sf-input mt-1 w-full">{{ old('notes') }}</textarea>
                            <x-input-error :messages="$errors->get('notes')" class="mt-1" />
                        </div>
                    </div>

                    <div class="mt-5 flex items-center justify-end gap-2">
                        <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.leads.add') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- m01m02: «بدء طلب تقديم» من الرأس — يُختار عميل جاهز ثم يُستدعى leads.application.start الحقيقي --}}
    @if (isset($startCandidates) && $canApply)
        <div x-data="{ open: new URLSearchParams(location.search).get('start') === '1', lead: '' }" x-on:sf-open-start-app.window="open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="start-app-title">
                    <form method="POST" :action="@js(url('/leads')) + '/' + lead + '/application/start'" class="p-5 space-y-4">
                        @csrf
                        <div>
                            <h2 id="start-app-title" class="text-sm font-semibold font-display">{{ __('m01m02.header.start_application') }}</h2>
                            <p class="mt-1 text-xs text-muted">{{ __('m01m02.dash.start_pick_hint') }}</p>
                        </div>
                        @if ($startCandidates->isEmpty())
                            <p class="text-sm text-muted">{{ __('m01m02.dash.start_none') }}</p>
                        @else
                            <div>
                                <label for="start-app-lead" class="sf-label">{{ __('m01m02.dash.start_pick') }} <span class="text-red-500">*</span></label>
                                <select id="start-app-lead" x-model="lead" class="sf-input w-full mt-1" required>
                                    <option value="">—</option>
                                    @foreach ($startCandidates as $l)
                                        <option value="{{ $l->id }}">{{ $l->contact_name }} · {{ $l->first_name }} · {{ $l->grade ?: __('m02.list.not_set') }} · {{ $l->branch?->name }} ({{ $l->reference }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="flex justify-end gap-2">
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" :disabled="lead === ''">{{ __('m01m02.header.start_application') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- m01m02: «استفسار جديد» — يُسجَّل واردًا على فرصة مفتوحة عبر المسار القائم leads.inquiries.store --}}
    @if (isset($inquiryLeads) && $canRecord)
        <div x-data="{ open: false, lead: '' }" x-on:sf-open-new-inquiry.window="open = true" x-cloak>
            <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
                <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="new-inq-title">
                    <form method="POST" :action="@js(url('/leads')) + '/' + lead + '/inquiries'" class="p-5 space-y-4">
                        @csrf
                        <input type="hidden" name="direction" value="in">
                        <h2 id="new-inq-title" class="text-sm font-semibold font-display">{{ __('m01m02.header.new_inquiry') }}</h2>
                        <div>
                            <label for="new-inq-lead" class="sf-label">{{ __('m01m02.inbox.cols.client') }} <span class="text-red-500">*</span></label>
                            <select id="new-inq-lead" x-model="lead" class="sf-input w-full mt-1" required>
                                <option value="">—</option>
                                @foreach ($inquiryLeads as $l)
                                    <option value="{{ $l->id }}">{{ $l->contact_name }} · {{ $l->first_name }} ({{ $l->reference }})</option>
                                @endforeach
                            </select>
                            <p class="mt-1 text-xs text-muted">{{ __('m01m02.inbox.new_hint') }}</p>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label for="new-inq-channel" class="sf-label">{{ __('messages.leads.field_channel') }}</label>
                                <select id="new-inq-channel" name="channel" class="sf-input w-full mt-1" required>
                                    @foreach (config('schoolfinder.opportunity.channels') as $c)
                                        <option value="{{ $c }}">{{ __('messages.leads.channels.'.$c) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="new-inq-topic" class="sf-label">{{ __('m01m02.inbox.cols.topic') }}</label>
                                <input id="new-inq-topic" name="topic" maxlength="160" class="sf-input w-full mt-1">
                            </div>
                        </div>
                        <div>
                            <label for="new-inq-content" class="sf-label">{{ __('m01m02.inbox.message') }} <span class="text-red-500">*</span></label>
                            <textarea id="new-inq-content" name="content" rows="3" maxlength="2000" class="sf-input w-full mt-1" required></textarea>
                        </div>
                        <div class="flex justify-end gap-2">
                            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" :disabled="lead === ''">{{ __('m01m02.header.new_inquiry') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</x-app-layout>
