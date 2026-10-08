{{-- الباقة والمحتوى والاستهداف (تصميم الصفحة 44). التعديل بعد النشر يحفظ إصداراً جديداً. --}}
@php
    $allPlacements = $pkgCfg['placements'] ?? [];
    $banners = array_values(array_diff($allPlacements, ['search_priority']));
    $priority = in_array('search_priority', $allPlacements, true);
    $editWhy = $why ?? (! $live ? __('m07.show.edit_live_only') : null);
@endphp

<section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-setup-pkg">
    <div class="flex items-center justify-between gap-3">
        <h2 id="m07-setup-pkg" class="text-base font-semibold font-display">{{ __('m07.show.setup_pkg_title') }}</h2>
        @if ($c->status !== 'draft' || $c->paid_at)
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @if ($upgradeBlocker) disabled title="{{ $upgradeBlocker }}" aria-describedby="m07-upgrade-why" @else x-data @click="$dispatch('open-modal', 'campaign-upgrade')" @endif>{{ __('m07.show.upgrade') }}</button>
        @endif
    </div>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.pkg') }}</dt><dd class="font-semibold text-end">{{ $pkgName ? $pkgName . ' · ' . $priceText($c) : '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.setup_placements') }}</dt><dd class="font-semibold text-end">{{ $banners ? collect($banners)->map(fn ($p) => __('m07.placements_short.' . $p))->implode(' · ') : '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.setup_priority') }}</dt><dd class="font-semibold text-end">{{ $pkgCfg ? ($priority ? __('m07.show.priority_on') : __('m07.show.priority_off')) : '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('m07.show.setup_period') }}</dt><dd class="font-semibold text-end">{{ $period() ? $period() . ' · ' . $daysText($perf['schedule']['days']) : __('m07.show.not_scheduled') }}</dd></div>
    </dl>
    <p class="mt-2 text-xs text-muted">{{ __('m07.show.setup_pkg_note') }}</p>
</section>

<section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-setup-target">
    <div class="flex items-center justify-between gap-3">
        <h2 id="m07-setup-target" class="text-base font-semibold font-display">{{ __('m07.show.targeting_title') }}</h2>
        @if ($c->status === 'draft' && ! $why)
            <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.create', ['step' => 1, 'campaign' => $c->id]) }}">{{ __('m07.show.edit') }}</a>
        @elseif ($editWhy)
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ $editWhy }}">{{ __('m07.show.edit') }}</button>
        @else
            <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.edit', ['campaign' => $c, 'section' => 'targeting']) }}">{{ __('m07.show.edit') }}</a>
        @endif
    </div>
    <dl class="mt-2 divide-y divide-line text-[13px]">
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('messages.campaigns.summary.areas') }}</dt><dd class="font-semibold text-end">{{ $geoText }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('messages.campaigns.review.r_stage') }}</dt><dd class="font-semibold text-end">{{ $stagesText ?: '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('messages.campaigns.review.r_curriculum') }}</dt><dd class="font-semibold text-end">{{ collect($c->curricula ?? [])->map(fn ($k) => __('messages.campaigns.curricula.' . $k))->implode('، ') ?: __('messages.campaigns.targeting.all_curricula') }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('messages.campaigns.review.r_branch_year') }}</dt><dd class="font-semibold text-end">{{ trim(($c->branch?->name ?? '') . ' · ' . ($c->academicYear?->name ?? ''), ' ·') ?: '—' }}</dd></div>
        <div class="flex justify-between gap-4 py-2.5"><dt class="text-muted">{{ __('messages.campaigns.review.r_outcome') }}</dt><dd class="font-semibold text-end">{{ $c->outcome ? __('messages.campaigns.outcomes.' . $c->outcome) : '—' }}</dd></div>
    </dl>
</section>

<section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-setup-creative">
    <div class="flex items-center justify-between gap-3">
        <h2 id="m07-setup-creative" class="text-base font-semibold font-display">{{ __('m07.show.creative_title') }}</h2>
        @if ($c->status === 'draft' && ! $why)
            <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.create', ['step' => 2, 'campaign' => $c->id]) }}">{{ __('m07.show.edit') }}</a>
        @elseif ($editWhy)
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ $editWhy }}"><x-icon name="plus" class="w-4 h-4" />{{ __('m07.show.add_creative') }}</button>
        @else
            <a class="sf-btn sf-btn-secondary sf-btn-sm" href="{{ route('campaigns.edit', ['campaign' => $c, 'section' => 'creative']) }}"><x-icon name="plus" class="w-4 h-4" />{{ __('m07.show.add_creative') }}</a>
        @endif
    </div>
    @if ($creatives->isEmpty())
        <p class="mt-3 text-sm text-muted">{{ __('m07.show.no_creative') }}</p>
    @else
        <div class="mt-4 grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach ($creatives as $cr)
                @php
                    $img = $cr->exists && $cr->image_path ? route('campaigns.creatives.image', ['campaign' => $c, 'creative' => $cr->id])
                        : (! $cr->exists && $cr->image_path ? route('campaigns.image', $c) : null);
                    $badge = ['live' => 'green', 'in_review' => 'amber', 'rejected' => 'red', 'retired' => 'gray', 'draft' => 'gray'][$cr->status] ?? 'gray';
                @endphp
                <article class="overflow-hidden rounded-xl border border-line">
                    <div class="flex aspect-[1.91/1] items-center justify-center bg-[#EEEBE4] text-sm text-muted">
                        @if ($img)
                            <img src="{{ $img }}" alt="{{ __('m07.show.creative_image', ['label' => $cr->label]) }}" class="h-full w-full object-cover">
                        @else
                            {{ __('m07.show.creative_image', ['label' => $cr->label]) }}
                        @endif
                    </div>
                    <div class="p-4">
                        <div class="flex items-start justify-between gap-2">
                            <h3 class="font-bold">{{ $cr->headline }}</h3>
                            <span class="sf-badge badge-{{ $badge }} shrink-0">{{ __('m07.show.creative_states.' . $cr->status) }}</span>
                        </div>
                        <p class="mt-1 text-xs text-muted">
                            @if ($cr->status === 'in_review')
                                {{ __('m07.show.creative_review_note', ['v' => $cr->version]) }}
                            @else
                                {{ __('m07.show.creative_meta', ['cta' => __('messages.campaigns.ctas.' . $cr->cta), 'path' => __('messages.campaigns.creative.paths')[$c->outcome] ?? '—']) }}
                            @endif
                        </p>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</section>

<section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-versions">
    <h2 id="m07-versions" class="text-base font-semibold font-display">{{ __('m07.show.versions_title') }}</h2>
    @if ($versions->isEmpty())
        <p class="mt-2 text-sm text-muted">{{ __('m07.show.versions_empty') }}</p>
    @else
        <ul class="mt-2 divide-y divide-line text-[13px]">
            @foreach ($versions as $v)
                <li class="flex justify-between gap-4 py-2.5">
                    <span>{{ __('m07.show.version_row', ['v' => $v->version + 1, 'section' => __('m07.show.sections.' . $v->section), 'when' => $v->created_at->translatedFormat('j F Y H:i')]) }}</span>
                    <span class="text-muted">{{ $v->author?->name ?? '—' }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</section>

@if (blank($c->outcome))
    {{-- حملة من عقد /api/v1 القديم (قنوات وميزانية): إعداداتها كما كانت. --}}
    <section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-legacy">
        <h2 id="m07-legacy" class="text-base font-semibold font-display">{{ __('m07.show.legacy_title') }}</h2>
        @if ($errors->has('settings_form'))
            <div class="mt-3 rounded-lg bg-red-50 border border-red-200 px-3 py-2 text-sm text-red-700">{{ $errors->first('settings_form') }}</div>
        @endif
        <form method="POST" action="{{ route('campaigns.settings.update', $c) }}" class="mt-4 space-y-4">
            @csrf @method('PATCH')
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div><label class="sf-field-label" for="lg-name">{{ __('messages.campaigns.field_name') }}</label><input id="lg-name" name="name" class="sf-input" value="{{ old('name', $c->name) }}" required></div>
                <div><label class="sf-field-label" for="lg-obj">{{ __('messages.campaigns.field_objective') }}</label>
                    <select id="lg-obj" name="objective" class="sf-input">
                        @foreach ($objectives as $key => $cfg)<option value="{{ $key }}" @selected(old('objective', $c->objective) === $key)>{{ __('messages.campaigns.objectives.' . $key) }}</option>@endforeach
                    </select></div>
                <div><label class="sf-field-label" for="lg-budget">{{ __('messages.campaigns.field_budget') }}</label><input id="lg-budget" name="budget" type="number" step="0.01" min="0" class="sf-input bidi-ltr" value="{{ old('budget', $c->budget) }}"></div>
                <div><label class="sf-field-label" for="lg-cur">{{ __('messages.campaigns.field_currency') }}</label>
                    <select id="lg-cur" name="currency" class="sf-input">@foreach ($currencies as $cur)<option value="{{ $cur }}" @selected(old('currency', $c->currency) === $cur)>{{ $cur }}</option>@endforeach</select></div>
                <div><label class="sf-field-label" for="lg-start">{{ __('messages.campaigns.field_start') }}</label><input id="lg-start" name="start_at" type="date" class="sf-input bidi-ltr" value="{{ old('start_at', $c->start_at?->format('Y-m-d')) }}"></div>
                <div><label class="sf-field-label" for="lg-end">{{ __('messages.campaigns.field_end') }}</label><input id="lg-end" name="end_at" type="date" class="sf-input bidi-ltr" value="{{ old('end_at', $c->end_at?->format('Y-m-d')) }}"></div>
                <div><label class="sf-field-label" for="lg-goal">{{ __('messages.campaigns.field_goal') }}</label><input id="lg-goal" name="goal_leads" type="number" min="0" class="sf-input" value="{{ old('goal_leads', $c->goal_leads) }}"></div>
            </div>
            <div><label class="sf-field-label" for="lg-notes">{{ __('messages.campaigns.field_notes') }}</label><textarea id="lg-notes" name="notes" rows="3" class="sf-input">{{ old('notes', $c->notes) }}</textarea></div>
            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('messages.common.save') }}</button>
        </form>
    </section>
@endif
