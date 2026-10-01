@php
$moduleData = \App\Support\ModuleCatalog::find('M06');
$moduleName = __('messages.module.M06');
@endphp

<x-app-layout
    :active="'M06'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header
            :title="$moduleName"
            :subtitle="__('messages.org.subtitle')"
        >
            <x-slot name="actions">
                <span class="sf-badge badge-gray hidden sm:inline-flex"><span class="bidi-ltr">M06</span></span>
                <span class="hidden md:inline text-[11px] text-muted">{{ $moduleData['screens'] }} {{ __('messages.module.code') }}</span>
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="p-4 lg:p-8 space-y-6">

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-stat-card :label="__('messages.org.kpi_branches')" :value="Number::format($totals['branches_active']) . '/' . Number::format($totals['branches'])" icon="building" :hint="__('messages.org.kpi_branch_hint')" />
            <x-stat-card :label="__('messages.org.kpi_programs')" :value="Number::format($totals['programs'])" icon="cap" :hint="__('messages.org.kpi_program_hint')" />
            <x-stat-card :label="__('messages.org.kpi_facilities')" :value="Number::format($totals['facilities'])" icon="grid" :hint="__('messages.org.kpi_facility_hint')" />
            <x-stat-card :label="__('messages.org.kpi_rating')" :value="$totals['avg_rating'] ? Number::format($totals['avg_rating'], 1) . ' / 5' : '—'" icon="spark" :hint="__('messages.org.kpi_rating_hint')" />
        </div>

        <x-tabs
            :items="[
                ['key' => 'overview', 'label' => __('messages.org.tabs.overview'), 'url' => route('organization.index', ['tab' => 'overview'])],
                ['key' => 'basic', 'label' => __('messages.org.tabs.basic'), 'url' => route('organization.index', ['tab' => 'basic'])],
                ['key' => 'branches', 'label' => __('messages.org.tabs.branches'), 'count' => $branches->count(), 'url' => route('organization.index', ['tab' => 'branches'])],
                ['key' => 'programs', 'label' => __('messages.org.tabs.programs'), 'count' => $programs->where('is_active', true)->count(), 'url' => route('organization.index', ['tab' => 'programs'])],
                ['key' => 'facilities', 'label' => __('messages.org.tabs.facilities'), 'count' => $facilities->where('status', 'active')->count(), 'url' => route('organization.index', ['tab' => 'facilities'])],
                ['key' => 'media', 'label' => __('messages.org.tabs.media'), 'count' => $media->count(), 'url' => route('organization.index', ['tab' => 'media'])],
                ['key' => 'publish', 'label' => __('messages.org.tabs.publish'), 'url' => route('organization.index', ['tab' => 'publish'])],
                ['key' => 'reviews', 'label' => __('messages.org.tabs.reviews'), 'count' => $distribution['pending'] ?? 0, 'url' => route('organization.index', ['tab' => 'reviews'])],
                ['key' => 'followers', 'label' => __('messages.org.tabs.followers'), 'count' => $totals['followers'], 'url' => route('organization.index', ['tab' => 'followers'])],
                ['key' => 'publishlog', 'label' => __('messages.org.tabs.publishlog'), 'url' => route('organization.index', ['tab' => 'publishlog'])],
            ]"
            :active="$tab"
        />

        {{-- نظرة عامة --}}
        @if ($tab === 'overview')
            <x-card :title="__('messages.org.overview_title')">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="md:col-span-1 space-y-3">
                        <div class="flex items-center gap-3">
                            <span class="w-12 h-12 rounded-xl bg-[#0F5E5A]/10 text-[#0F5E5A] flex items-center justify-center">
                                <x-icon name="building" class="w-6 h-6" />
                            </span>
                            <div>
                                <div class="font-semibold font-display text-ink">{{ $org->name }}</div>
                                <div class="text-[11px] text-muted">{{ $org->tagline ?? __('messages.org.no_tagline') }}</div>
                            </div>
                        </div>
                        @if ($org->is_published)
                            <span class="sf-badge badge-green"><x-icon name="check" class="w-3 h-3 inline-block" /> {{ __('messages.org.published_badge') }} · {{ __('messages.org.rev_badge') }} {{ Number::format($org->published_rev) }}</span>
                        @else
                            <span class="sf-badge badge-gray">{{ __('messages.org.not_published_badge') }}</span>
                        @endif
                        <div class="text-xs text-muted">
                            <div class="flex items-center gap-1"><x-icon name="mail" class="w-3.5 h-3.5" /> <span class="bidi-ltr">{{ $org->email ?? '—' }}</span></div>
                            <div class="flex items-center gap-1 mt-1"><x-icon name="phone" class="w-3.5 h-3.5" /> <span class="bidi-ltr">{{ $org->phone ?? '—' }}</span></div>
                            <div class="flex items-center gap-1 mt-1"><x-icon name="visit" class="w-3.5 h-3.5" /> <span class="bidi-ltr">{{ $org->address ?? '—' }}</span></div>
                        </div>
                    </div>
                    <div class="md:col-span-2 space-y-4">
                        <div class="flex items-center gap-3">
                            <div class="flex-1 h-2 rounded-full bg-[#E3DFD6] overflow-hidden">
                                <div class="h-full bg-[#0F5E5A] transition-all" style="width: {{ $totals['completeness'] }}%"></div>
                            </div>
                            <span class="text-sm font-semibold text-ink">{{ Number::format($totals['completeness']) }}%</span>
                        </div>
                        <p class="text-xs text-muted">{{ __('messages.org.complete_hint') }}</p>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                            <div class="rounded-xl border border-[#E3DFD6] p-3">
                                <div class="text-lg font-bold font-display text-ink">{{ Number::format($totals['branches_active']) }}</div>
                                <div class="text-[11px] text-muted">{{ __('messages.org.kpi_branches') }}</div>
                            </div>
                            <div class="rounded-xl border border-[#E3DFD6] p-3">
                                <div class="text-lg font-bold font-display text-ink">{{ Number::format($totals['programs']) }}</div>
                                <div class="text-[11px] text-muted">{{ __('messages.org.kpi_programs') }}</div>
                            </div>
                            <div class="rounded-xl border border-[#E3DFD6] p-3">
                                <div class="text-lg font-bold font-display text-ink">{{ Number::format($totals['facilities']) }}</div>
                                <div class="text-[11px] text-muted">{{ __('messages.org.kpi_facilities') }}</div>
                            </div>
                        </div>
                        <div>
                            <a href="{{ route('organization.index', ['tab' => 'publish']) }}" class="sf-btn sf-btn-primary sf-btn-sm">
                                <x-icon name="external" class="w-4 h-4" />
                                {{ $org->is_published ? __('messages.org.goto_republish') : __('messages.org.goto_publish') }}
                            </a>
                        </div>
                    </div>
                </div>
            </x-card>

        {{-- البيانات الأساسية --}}
        @elseif ($tab === 'basic')
            <x-card :title="__('messages.org.basic_title')">
                @if ($errors->has('profile_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('profile_form') }}</div>
                @endif
                <form method="POST" action="{{ route('organization.profile.update') }}" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <x-input-label>{{ __('messages.org.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name', $org->name) }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_tagline') }}</x-input-label>
                            <x-text-input name="tagline" class="w-full" value="{{ old('tagline', $org->tagline) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_license_no') }}</x-input-label>
                            <x-text-input name="license_no" class="w-full" value="{{ old('license_no', $org->license_no) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_founded_year') }}</x-input-label>
                            <x-text-input name="founded_year" type="number" class="w-full" value="{{ old('founded_year', $org->founded_year) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_accreditation') }}</x-input-label>
                            <x-text-input name="accreditation" class="w-full" value="{{ old('accreditation', $org->accreditation) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_phone') }}</x-input-label>
                            <x-text-input name="phone" class="w-full" value="{{ old('phone', $org->phone) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_email') }}</x-input-label>
                            <x-text-input name="email" type="email" class="w-full" value="{{ old('email', $org->email) }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_website') }}</x-input-label>
                            <x-text-input name="website" class="w-full" value="{{ old('website', $org->website) }}" />
                        </div>
                        <div class="md:col-span-2">
                            <x-input-label>{{ __('messages.org.field_address') }}</x-input-label>
                            <x-text-input name="address" class="w-full" value="{{ old('address', $org->address) }}" />
                        </div>
                    </div>
                    <div>
                        <x-input-label>{{ __('messages.org.field_about') }}</x-input-label>
                        <textarea name="about" rows="5" class="sf-input w-full">{{ old('about', $org->about) }}</textarea>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="sf-btn sf-btn-primary">
                            <x-icon name="check" class="w-4 h-4" />
                            {{ __('messages.common.save') }}
                        </button>
                    </div>
                </form>
            </x-card>

        {{-- الفروع --}}
        @elseif ($tab === 'branches')
            <x-card :title="__('messages.org.tabs.branches')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">{{ __('messages.org.branch_hint') }}</p>
                    <button type="button" x-data @click="$dispatch('sf-open-branch-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.branch_new') }}
                    </button>
                </div>
                @if ($errors->has('branch_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('branch_form') }}</div>
                @endif
                @if ($branches->isEmpty())
                    <x-state-empty icon="building" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_name') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_code') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_phone') }}</th>
                                    <th class="text-right hidden xl:table-cell">{{ __('messages.org.col_address') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_status') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($branches as $branch)
                                    <tr>
                                        <td class="font-semibold text-ink">{{ $branch->name }}</td>
                                        <td class="hidden md:table-cell text-xs bidi-ltr">{{ $branch->code }}</td>
                                        <td class="hidden lg:table-cell text-xs bidi-ltr">{{ $branch->phone ?? '—' }}</td>
                                        <td class="hidden xl:table-cell text-xs text-muted max-w-xs truncate">{{ $branch->address ?? '—' }}</td>
                                        <td>
                                            <span @class(['sf-badge', 'badge-green' => $branch->is_active, 'badge-gray' => ! $branch->is_active])>
                                                {{ $branch->is_active ? __('messages.common.active') : __('messages.common.inactive') }}
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('organization.branches.toggle', $branch) }}">
                                                @csrf
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ $branch->is_active ? __('messages.org.branch_disable') : __('messages.org.branch_enable') }}">
                                                    <x-icon name="{{ $branch->is_active ? 'x' : 'check' }}" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- البرامج --}}
        @elseif ($tab === 'programs')
            <x-card :title="__('messages.org.tabs.programs')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">{{ __('messages.org.program_hint') }}</p>
                    <button type="button" x-data @click="$dispatch('sf-open-program-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.program_new') }}
                    </button>
                </div>
                @if ($errors->has('program_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('program_form') }}</div>
                @endif
                @if ($programs->isEmpty())
                    <x-state-empty icon="cap" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_program') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_stage') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_description') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_status') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($programs as $program)
                                    <tr>
                                        <td class="font-semibold text-ink">{{ $program->name }}</td>
                                        <td class="hidden md:table-cell text-xs"><span class="sf-badge badge-blue">{{ $program->stage_label }}</span></td>
                                        <td class="hidden lg:table-cell text-xs text-muted max-w-xs truncate">{{ $program->description ?? '—' }}</td>
                                        <td>
                                            <span @class(['sf-badge', 'badge-green' => $program->is_active, 'badge-gray' => ! $program->is_active])>
                                                {{ $program->is_active ? __('messages.common.active') : __('messages.common.inactive') }}
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('organization.programs.toggle', $program) }}">
                                                @csrf
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ $program->is_active ? __('messages.common.inactive') : __('messages.common.active') }}">
                                                    <x-icon name="{{ $program->is_active ? 'x' : 'check' }}" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- المرافق --}}
        @elseif ($tab === 'facilities')
            <x-card :title="__('messages.org.tabs.facilities')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">{{ __('messages.org.facility_hint') }}</p>
                    <button type="button" x-data @click="$dispatch('sf-open-facility-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.facility_new') }}
                    </button>
                </div>
                @if ($errors->has('facility_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('facility_form') }}</div>
                @endif
                @if ($facilities->isEmpty())
                    <x-state-empty icon="grid" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_facility') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_type') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_capacity') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_status') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($facilities as $facility)
                                    <tr>
                                        <td>
                                            <div class="font-semibold text-ink">{{ $facility->name }}</div>
                                            <div class="text-[11px] text-muted max-w-xs truncate">{{ $facility->notes ?? '' }}</div>
                                        </td>
                                        <td class="hidden md:table-cell text-xs"><span class="sf-badge badge-gray">{{ $facility->type_label }}</span></td>
                                        <td class="hidden lg:table-cell text-xs">{{ $facility->capacity ? Number::format($facility->capacity) : '—' }}</td>
                                        <td>
                                            <span @class([
                                                'sf-badge',
                                                'badge-green' => $facility->status === 'active',
                                                'badge-amber' => $facility->status === 'maintenance',
                                            ])>{{ $facility->status_label }}</span>
                                        </td>
                                        <td>
                                            <form method="POST" action="{{ route('organization.facilities.toggle', $facility) }}">
                                                @csrf
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.org.facility_toggle') }}">
                                                    <x-icon name="refresh" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- الوسائط --}}
        @elseif ($tab === 'media')
            <x-card :title="__('messages.org.tabs.media')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">{{ __('messages.org.media_hint') }}</p>
                    <button type="button" x-data @click="$dispatch('sf-open-media-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.media_new') }}
                    </button>
                </div>
                @if ($errors->has('media_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('media_form') }}</div>
                @endif
                @if ($media->isEmpty())
                    <x-state-empty icon="document-text" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                        @foreach ($media as $item)
                            <div class="rounded-xl border border-[#E3DFD6] p-4 space-y-2">
                                @if ($item->type === 'logo' || $item->type === 'photo')
                                    <img src="{{ $item->url }}" alt="{{ $item->title }}" loading="lazy" class="h-32 w-full object-cover rounded-lg bg-[#F5F3EE]" />
                                @else
                                    <div class="h-32 w-full rounded-lg bg-[#F5F3EE] flex items-center justify-center text-muted">
                                        <x-icon name="document-text" class="w-8 h-8" />
                                    </div>
                                @endif
                                <div class="flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-sm font-semibold text-ink truncate">{{ $item->title ?: __('messages.org.untitled') }}</div>
                                        <div class="flex items-center gap-2">
                                            <span @class(['sf-badge', 'badge-blue' => $item->type === 'photo', 'badge-gray' => $item->type === 'logo', 'badge-teal' => $item->type === 'video', 'badge-purple' => $item->type === 'brochure'])>{{ $item->type_label }}</span>
                                            @if ($item->is_featured)
                                                <span class="sf-badge badge-amber">{{ __('messages.org.featured') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <form method="POST" action="{{ route('organization.media.destroy', $item) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.org.media_remove') }}">
                                            <x-icon name="x" class="w-4 h-4" />
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-card>

        {{-- المعاينة والنشر --}}
        @elseif ($tab === 'publish')
            <x-card :title="__('messages.org.publish_title')">
                <p class="text-xs text-muted mb-4">{{ __('messages.org.publish_hint') }}</p>

                @if ($errors->has('publish_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('publish_form') }}</div>
                @endif

                <div class="space-y-2 mb-4">
                    @foreach (config('schoolfinder.org.publish.required_fields', []) as $field)
                        <div class="flex items-center gap-2 text-sm">
                            @if (! blank($org->{$field}))
                                <x-icon name="check" class="w-4 h-4 text-green-600" />
                                <span class="text-ink">{{ __("messages.org.field_{$field}") }}</span>
                            @else
                                <x-icon name="x" class="w-4 h-4 text-red-500" />
                                <span class="text-muted">{{ __("messages.org.field_{$field}") }}</span>
                            @endif
                        </div>
                    @endforeach
                    <div class="flex items-center gap-2 text-sm">
                        @if ($org->branches()->where('is_active', true)->count() > 0)
                            <x-icon name="check" class="w-4 h-4 text-green-600" />
                        @else
                            <x-icon name="x" class="w-4 h-4 text-red-500" />
                        @endif
                        <span class="{{ $org->branches()->where('is_active', true)->count() > 0 ? 'text-ink' : 'text-muted' }}">{{ __('messages.org.required_active_branch') }}</span>
                    </div>
                    <div class="flex items-center gap-2 text-sm">
                        @if ($org->programs()->where('is_active', true)->count() > 0)
                            <x-icon name="check" class="w-4 h-4 text-green-600" />
                        @else
                            <x-icon name="x" class="w-4 h-4 text-red-500" />
                        @endif
                        <span class="{{ $org->programs()->where('is_active', true)->count() > 0 ? 'text-ink' : 'text-muted' }}">{{ __('messages.org.required_active_program') }}</span>
                    </div>
                </div>

                <div class="rounded-xl border border-[#E3DFD6] divide-y divide-[#E3DFD6] mb-4">
                    @foreach ($branches as $branch)
                        <div class="flex items-center justify-between px-4 py-2">
                            <span class="text-sm text-ink">{{ $branch->name }}</span>
                            <span class="text-xs text-muted bidi-ltr">{{ $branch->code }}</span>
                        </div>
                    @endforeach
                    @foreach ($programs->where('is_active', true) as $program)
                        <div class="flex items-center justify-between px-4 py-2">
                            <span class="text-sm text-ink">{{ $program->name }}</span>
                            <span class="sf-badge badge-blue">{{ $program->stage_label }}</span>
                        </div>
                    @endforeach
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($org->is_published)
                        <span class="sf-badge badge-green"><x-icon name="check" class="w-3 h-3 inline-block" /> {{ __('messages.org.published_badge') }}</span>
                        <span class="text-xs text-muted">{{ __('messages.org.rev_badge') }} {{ Number::format($org->published_rev) }} · {{ __('messages.org.last_published_at') }} {{ $org->published_at?->format('Y-m-d H:i') }}</span>
                    @else
                        <span class="sf-badge badge-gray">{{ __('messages.org.not_published_badge') }}</span>
                    @endif
                </div>

                <form method="POST" action="{{ $org->is_published ? route('organization.unpublish') : route('organization.publish') }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <x-input-label>{{ __('messages.org.field_publish_note') }}</x-input-label>
                        <textarea name="note" rows="2" class="sf-input w-full" placeholder="{{ __('messages.org.publish_note_placeholder') }}"></textarea>
                    </div>
                    <div class="flex justify-end gap-2">
                        @if ($org->is_published)
                            <button type="submit" class="sf-btn sf-btn-ghost">
                                <x-icon name="x" class="w-4 h-4" />
                                {{ __('messages.org.unpublish_action') }}
                            </button>
                        @else
                            <button type="submit" class="sf-btn sf-btn-primary" {{ $missing !== [] ? 'disabled' : '' }}>
                                <x-icon name="external" class="w-4 h-4" />
                                {{ __('messages.org.publish_action') }}
                            </button>
                        @endif
                    </div>
                </form>
            </x-card>

        {{-- المراجعات --}}
        @elseif ($tab === 'reviews')
            <x-card :title="__('messages.org.tabs.reviews')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <form method="GET" action="{{ route('organization.index') }}" class="flex flex-wrap items-end gap-3">
                        <input type="hidden" name="tab" value="reviews">
                        <label class="flex flex-col gap-1 text-[11px] text-muted">
                            {{ __('messages.comms.col_status') }}
                            <select name="status" class="sf-input w-40">
                                <option value="">{{ __('messages.leads.filter_all') }}</option>
                                @foreach ($reviewStatuses as $key => $cfg)
                                    <option value="{{ $key }}" @selected((string) $statusFilter === $key)>{{ __('messages.org.review_statuses.' . $key . '.label') }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.filter') }}</button>
                        @if ($hasFilters)
                            <a href="{{ route('organization.index', ['tab' => 'reviews']) }}" class="sf-btn sf-btn-ghost sf-btn-sm">
                                <x-icon name="x" class="w-4 h-4" />
                                {{ __('messages.common.clear_filters') }}
                            </a>
                        @endif
                    </form>
                    <button type="button" x-data @click="$dispatch('sf-open-review-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.review_new') }}
                    </button>
                </div>
                @if ($errors->has('review_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('review_form') }}</div>
                @endif
                @if ($reviews->isEmpty())
                    <x-state-empty icon="spark" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_reviewer') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_rating') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_comment') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_status') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($reviews as $review)
                                    <tr>
                                        <td>
                                            <div class="font-semibold text-ink">{{ $review->reviewer_name }}</div>
                                            <div class="text-[11px] text-muted">{{ $review->created_at?->format('Y-m-d') }}</div>
                                        </td>
                                        <td class="hidden md:table-cell text-sm">
                                            <span class="text-amber-500" aria-label="{{ Number::format($review->rating) }} / 5">★★★★★</span>
                                        </td>
                                        <td class="hidden lg:table-cell text-xs text-muted max-w-xs truncate">{{ $review->comment ?? '—' }}</td>
                                        <td>
                                            <span @class(['sf-badge', 'badge-amber' => $review->status === 'pending', 'badge-green' => $review->status === 'approved', 'badge-gray' => $review->status === 'hidden'])>{{ $review->status_label }}</span>
                                        </td>
                                        <td>
                                            <div class="flex items-center gap-1">
                                                @if ($review->status !== 'approved')
                                                    <form method="POST" action="{{ route('organization.reviews.status', $review) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="approved">
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.org.review_approve') }}">
                                                            <x-icon name="check" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                @endif
                                                @if ($review->status !== 'hidden')
                                                    <form method="POST" action="{{ route('organization.reviews.status', $review) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="status" value="hidden">
                                                        <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.org.review_hide') }}">
                                                            <x-icon name="lock" class="w-4 h-4" />
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- المتابعون --}}
        @elseif ($tab === 'followers')
            <x-card :title="__('messages.org.tabs.followers')">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-muted">{{ __('messages.org.follower_hint') }}</p>
                    <button type="button" x-data @click="$dispatch('sf-open-follower-add')" class="sf-btn sf-btn-primary sf-btn-sm">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ __('messages.org.follower_new') }}
                    </button>
                </div>
                @if ($errors->has('follower_form'))
                    <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('follower_form') }}</div>
                @endif
                @if ($followers->isEmpty())
                    <x-state-empty icon="users" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_follower') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_contact') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_source') }}</th>
                                    <th class="text-right hidden xl:table-cell">{{ __('messages.org.col_since') }}</th>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($followers as $follower)
                                    <tr>
                                        <td class="font-semibold text-ink">{{ $follower->name }}</td>
                                        <td class="hidden md:table-cell text-xs bidi-ltr">{{ $follower->contact }}</td>
                                        <td class="hidden lg:table-cell text-xs"><span class="sf-badge badge-gray">{{ $follower->source_label }}</span></td>
                                        <td class="hidden xl:table-cell text-xs text-muted bidi-ltr">{{ $follower->followed_at?->format('Y-m-d') }}</td>
                                        <td>
                                            <form method="POST" action="{{ route('organization.followers.destroy', $follower) }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm" title="{{ __('messages.org.follower_remove') }}">
                                                    <x-icon name="x" class="w-4 h-4" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>

        {{-- سجل النشر --}}
        @else
            <x-card :title="__('messages.org.tabs.publishlog')">
                <p class="text-xs text-muted mb-4">{{ __('messages.org.publishlog_hint') }}</p>
                @if ($publishLogs->isEmpty())
                    <x-state-empty icon="database" :hint="__('messages.applications.empty_hint')" />
                @else
                    <div class="overflow-x-auto">
                        <table class="sf-table w-full text-sm">
                            <thead>
                                <tr>
                                    <th class="text-right">{{ __('messages.org.col_action') }}</th>
                                    <th class="text-right hidden md:table-cell">{{ __('messages.org.col_rev') }}</th>
                                    <th class="text-right hidden lg:table-cell">{{ __('messages.org.col_note') }}</th>
                                    <th class="text-right hidden xl:table-cell">{{ __('messages.org.col_by') }}</th>
                                    <th class="text-right hidden xl:table-cell">{{ __('messages.org.col_at') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($publishLogs as $log)
                                    <tr>
                                        <td>
                                            <span @class(['sf-badge', 'badge-green' => $log->action === 'published', 'badge-amber' => $log->action === 'unpublished'])>{{ $log->action_label }}</span>
                                        </td>
                                        <td class="hidden md:table-cell text-xs bidi-ltr">#{{ Number::format($log->rev) }}</td>
                                        <td class="hidden lg:table-cell text-xs text-muted max-w-xs truncate">{{ $log->note ?? '—' }}</td>
                                        <td class="hidden xl:table-cell text-xs">{{ $log->author->name ?? '—' }}</td>
                                        <td class="hidden xl:table-cell text-xs text-muted bidi-ltr">{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif
    </div>

    {{-- فرع جديد --}}
    <div x-data="{ open: false }" x-on:sf-open-branch-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.branches.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.branch_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('branch_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('branch_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_code') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="code" class="w-full" value="{{ old('code') }}" required />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label>{{ __('messages.org.col_phone') }}</x-input-label>
                                <x-text-input name="phone" class="w-full" value="{{ old('phone') }}" />
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.org.col_email') }}</x-input-label>
                                <x-text-input name="email" type="email" class="w-full" value="{{ old('email') }}" />
                            </div>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_address') }}</x-input-label>
                            <x-text-input name="address" class="w-full" value="{{ old('address') }}" />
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

    {{-- برنامج جديد --}}
    <div x-data="{ open: false }" x-on:sf-open-program-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.programs.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.program_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('program_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('program_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_stage') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="stage" class="sf-input w-full" required>
                                @foreach ($stages as $stage)
                                    <option value="{{ $stage }}" @selected(old('stage') === $stage)>{{ __('messages.org.stages.' . $stage) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_description') }}</x-input-label>
                            <textarea name="description" rows="3" class="sf-input w-full">{{ old('description') }}</textarea>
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

    {{-- مرفق جديد --}}
    <div x-data="{ open: false }" x-on:sf-open-facility-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.facilities.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.facility_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('facility_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('facility_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required />
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <x-input-label>{{ __('messages.org.col_type') }} <span class="text-red-500">*</span></x-input-label>
                                <select name="type" class="sf-input w-full" required>
                                    @foreach ($facilityTypes as $key => $label)
                                        <option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.org.col_capacity') }}</x-input-label>
                                <x-text-input name="capacity" type="number" class="w-full" value="{{ old('capacity') }}" />
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.org.col_status') }} <span class="text-red-500">*</span></x-input-label>
                                <select name="status" class="sf-input w-full" required>
                                    @foreach ($facilityStatuses as $key => $cfg)
                                        <option value="{{ $key }}" @selected(old('status') === $key)>{{ __('messages.org.facility_statuses.' . $key . '.label') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <x-input-label>{{ __('messages.org.col_notes') }}</x-input-label>
                                <x-text-input name="notes" class="w-full" value="{{ old('notes') }}" />
                            </div>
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

    {{-- وسيط جديد --}}
    <div x-data="{ open: false }" x-on:sf-open-media-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.media.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.media_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('media_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('media_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.field_title') }}</x-input-label>
                            <x-text-input name="title" class="w-full" value="{{ old('title') }}" />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_type') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="type" class="sf-input w-full" required>
                                @foreach ($mediaTypes as $key => $cfg)
                                    <option value="{{ $key }}" @selected(old('type') === $key)>{{ __('messages.org.media_types.' . $key . '.label') }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.field_url') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="url" class="w-full bidi-ltr" value="{{ old('url') }}" placeholder="https://…" required />
                        </div>
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" name="is_featured" value="1" @checked(old('is_featured')) class="w-4 h-4 accent-[#0F5E5A]" />
                            <span class="text-ink">{{ __('messages.org.featured') }}</span>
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

    {{-- مراجعة جديدة --}}
    <div x-data="{ open: false }" x-on:sf-open-review-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.reviews.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.review_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('review_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('review_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.col_reviewer') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="reviewer_name" class="w-full" value="{{ old('reviewer_name') }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_rating') }} <span class="text-red-500">*</span></x-input-label>
                            <select name="rating" class="sf-input w-full" required>
                                @for ($i = 5; $i >= 1; $i--)
                                    <option value="{{ $i }}" @selected((int) old('rating') === $i)>{{ $i }} / 5</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_comment') }}</x-input-label>
                            <textarea name="comment" rows="3" class="sf-input w-full">{{ old('comment') }}</textarea>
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

    {{-- متابع جديد --}}
    <div x-data="{ open: false }" x-on:sf-open-follower-add.window="open = true" x-cloak>
        <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
            <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true">
                <form method="POST" action="{{ route('organization.followers.store') }}" class="p-5">
                    @csrf
                    <div class="flex items-center justify-between mb-4">
                        <h2 class="text-sm font-semibold font-display">{{ __('messages.org.follower_new') }}</h2>
                        <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                    @if ($errors->has('follower_form'))
                        <div class="rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700 mb-4">{{ $errors->first('follower_form') }}</div>
                    @endif
                    <div class="space-y-3">
                        <div>
                            <x-input-label>{{ __('messages.org.field_name') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="name" class="w-full" value="{{ old('name') }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_contact') }} <span class="text-red-500">*</span></x-input-label>
                            <x-text-input name="contact" class="w-full bidi-ltr" value="{{ old('contact') }}" required />
                        </div>
                        <div>
                            <x-input-label>{{ __('messages.org.col_source') }}</x-input-label>
                            <select name="source" class="sf-input w-full">
                                @foreach ($followerSources as $source)
                                    <option value="{{ $source }}" @selected(old('source') === $source)>{{ __('messages.org.follower_sources.' . $source) }}</option>
                                @endforeach
                            </select>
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
</x-app-layout>