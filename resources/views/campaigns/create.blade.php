@php
/*
 * معالج إنشاء الحملة — تصميم M07 S02…S05 (الخطوة n من 4).
 * الإطار: عنوان الموديول + تبويبات الموديول، ثم شريط الخطوات، ثم عمودان
 * (النموذج يميناً والملخص يساراً)، وشريط إجراءات ثابت أسفل الشاشة.
 */
$moduleName = __('messages.module.M07');
// نمط «تعديل» (CampaignOpsController::edit): الخطوة 1 = تعديل الاستهداف، 2 = إضافة نسخة محتوى لحملة منشورة.
$mode = $mode ?? 'create';
$editing = $mode === 'edit';
$stepTitles = __('messages.campaigns.steps');
$campaignId = $campaign?->id;
$c = $campaign;

// القيم الحالية (old() أولاً بعد خطأ تحقق) — مشتركة بين الخطوات والمعاينة والملخص.
$val = fn (string $key, $default = null) => old($key, $c?->{$key} ?? $default);
$currentYear = $years->firstWhere('is_current', true);

$wizardState = [
    'name' => $val('name', ''),
    'outcome' => $val('outcome', ''),
    'branch' => (string) $val('branch_id', ''),
    'year' => (string) $val('academic_year_id', $currentYear?->id ?? ''),
    'governorate' => $val('governorate', ''),
    'area' => $val('area', ''),
    'neighborhoods' => array_values((array) $val('neighborhoods', [])),
    'stages' => array_values((array) $val('stages', [])),
    'curricula' => array_values((array) $val('curricula', [])),
    'headline' => $val('headline', ''),
    'body' => $val('body', ''),
    'cta' => $val('cta', ''),
    'channels' => array_values((array) $val('channels', [])),
    'landing_url' => $val('landing_url', $defaultLanding ?? ''),
    'package' => (string) $val('package', $step === 3 ? (array_key_first($packages) ?? '') : ''),
    'start' => (string) old('start_at', $c?->start_at?->format('Y-m-d') ?? ''),
    'end' => (string) old('end_at', $c?->end_at?->format('Y-m-d') ?? ''),
    'imageUrl' => ! $editing && $c?->image_path ? route('campaigns.image', $c) . '?v=' . $c->updated_at?->timestamp : null,
    'paid' => $c?->paid_at !== null,
];

$labels = [
    'branches' => $branches->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n]),
    'years' => $years->pluck('name', 'id')->mapWithKeys(fn ($n, $id) => [(string) $id => $n]),
    'outcomes' => collect($outcomes)->keys()->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.outcomes.' . $k)]),
    'stages' => collect($stages)->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.stages.' . $k)]),
    'curricula' => collect($curricula)->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.curricula.' . $k)]),
    'ctas' => collect($ctas)->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.ctas.' . $k)]),
    'outcomeCta' => collect($outcomes)->map(fn ($o) => $o['cta']),
    'channels' => collect($channels)->keys()->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.channels.' . $k)]),
    'packages' => collect($packages)->map(fn ($p, $k) => [
        'name' => __('messages.campaigns.packages.' . $k . '.name'),
        'price' => $p['price'],
        'placements' => $p['placements'],
        'placementsLabel' => \App\Services\Ads\CampaignOpsService::placementsSummary($p['placements']),
        'inquiries' => __('m07.inquiries_cap'),
        'leads' => __('messages.campaigns.package.leads.' . $p['leads']),
    ]),
    'placements' => collect(config('schoolfinder.campaigns.placements'))->mapWithKeys(fn ($k) => [$k => __('messages.campaigns.placements.' . $k)]),
    'templates' => collect($templates)->map(fn ($t) => ['headline' => $t['headline'], 'body' => $t['body']]),
    'maxDays' => $maxDays,
    'booked' => $bookedDays,
    'today' => now()->format('Y-m-d'),
    'months' => collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => \Illuminate\Support\Carbon::create(2026, $m, 1)->translatedFormat('F')]),
    'perWeek' => __('messages.campaigns.package.per_week', ['price' => '__P__']),
    'pricePlaceholder' => __('messages.campaigns.package.price_placeholder'),
    'daysLabel' => [__('messages.campaigns.package.day_1'), __('messages.campaigns.package.day_2'), __('messages.campaigns.package.days', ['count' => '__N__'])],
    'notChosen' => __('messages.campaigns.adpreview.not_chosen'),
];
@endphp

@php
$editTitle = $editing ? __('m07.edit.' . ($step === 1 ? 'targeting' : 'creative') . '_title') : null;
$crumbs = $editing
    ? [
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => $campaign->name, 'url' => route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])],
        ['label' => $editTitle],
    ]
    : [
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('campaigns.index')],
        ['label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', array_filter(['step' => 1, 'campaign' => $campaignId]))],
        ['label' => $stepTitles[$step]],
    ];
$formAction = match (true) {
    $editing && $step === 1 => route('campaigns.targeting.update', $campaign),
    $editing => route('campaigns.creatives.store', $campaign),
    default => route('campaigns.step.store', ['step' => $step]),
};
@endphp
<x-app-layout
    :active="'M07'"
    title="{{ $editing ? $editTitle . ' — ' . $campaign->name : $stepTitles[$step] . ' — ' . $moduleName }}"
    :crumbs="$crumbs"
>
    <x-slot name="header">
        @if ($editing)
        <x-page-header :title="$editTitle" :subtitle="$campaign->name . ' · ' . __('m07.show.meta_version', ['n' => $campaign->version])" />
        @else
        <x-page-header :title="$moduleName">
            <x-slot name="tabs">
                <x-tabs
                    :crumb="false"
                    :items="[
                        ['key' => 'campaigns', 'label' => __('messages.campaigns.tabs.campaigns'), 'url' => route('campaigns.index')],
                        ['key' => 'create', 'label' => __('messages.campaigns.tabs.create'), 'url' => route('campaigns.create', ['step' => 1])],
                    ]"
                    :active="'create'"
                />
            </x-slot>
        </x-page-header>
        @endif
    </x-slot>

    <form
        method="POST"
        action="{{ $formAction }}"
        x-data="sfCampaignWizard(@js($wizardState), @js($geo), @js($labels))"
        class="m07-wz px-4 lg:px-8 pb-28"
        enctype="multipart/form-data"
        novalidate
    >
        @csrf
        @if ($editing && $step === 1) @method('PUT') @endif
        @if ($campaign?->updated_at)
            {{-- كشف تعارض التعديل: الخادم يرفض الحفظ إن عُدّلت الحملة بعد فتح الصفحة. --}}
            <input type="hidden" name="loaded_at" value="{{ $campaign->updated_at->timestamp }}">
        @endif
        {{-- زر افتراضي: Enter في أي حقل = «التالي» (وفي المراجعة = حفظ لا نشر)، لا «حفظ كمسودة». --}}
        @if ($step < 4)
            <button type="submit" name="intent" value="next" class="sr-only" tabindex="-1" aria-hidden="true"></button>
        @else
            <button type="submit" name="commit" value="save" class="sr-only" tabindex="-1" aria-hidden="true"></button>
        @endif
        @if ($campaignId)
            <input type="hidden" name="campaign_id" value="{{ $campaignId }}">
        @endif

        @unless ($editing)
            @include('campaigns.wizard._stepper')
        @endunless

        @if ($errors->has('conflict'))
            <section class="sf-card mt-5 flex flex-wrap items-center gap-3 p-4" role="alert">
                <span class="sf-badge badge-red">{{ __('m07.wizard.conflict_title') }}</span>
                <p class="flex-1 text-sm">{{ __('m07.wizard.conflict_body') }}</p>
                <a class="sf-btn sf-btn-primary sf-btn-sm" href="{{ url()->current() . (request()->getQueryString() ? '?' . request()->getQueryString() : '') }}">{{ __('m07.wizard.reload') }}</a>
            </section>
        @endif

        @if ($step === 1 && ! $editing && $branches->isEmpty())
            <section class="sf-card mt-5 flex flex-col items-center p-8 text-center">
                <h3 class="text-lg font-bold font-display">{{ __('m07.wizard.empty_title') }}</h3>
                <p class="mt-1 text-sm text-muted">{{ __('m07.wizard.empty_body') }}</p>
            </section>
        @endif

        @if ($errors->has('step_form'))
            <div class="mt-5 rounded-xl bg-red-100 border border-red-500/30 px-4 py-3 text-sm text-red-700" role="alert">
                {{ $errors->first('step_form') }}
            </div>
        @endif

        @php
            $banner = '<div class="flex items-start gap-2.5 rounded-[10px] border border-primary-200 bg-primary-50 px-5 py-3 text-[13px] text-primary-800" role="note">'
                . view('components.icon', ['name' => 'info', 'class' => 'w-4 h-4 shrink-0 mt-0.5'])->render()
                . '<p>' . e(__('messages.campaigns.banner')) . '</p></div>';
        @endphp
        @if ($step === 3)
            <div class="mt-5 space-y-5">
                {!! $banner !!}
                @include('campaigns.wizard.step3')
            </div>
        @else
            <div class="mt-5 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22.5rem] gap-5 items-start">
                <div class="space-y-4 min-w-0">
                    {!! $banner !!}
                    @include('campaigns.wizard.step' . $step)
                </div>
                <aside class="space-y-4" aria-label="{{ __('messages.campaigns.wizard.summary_label') }}">
                    @include('campaigns.wizard._aside')
                </aside>
            </div>
        @endif

        @if ($editing)
            @include('campaigns.wizard._edit_footer')
        @else
            @include('campaigns.wizard._footer')
        @endif
        @include('campaigns.wizard._preview')
    </form>

    @push('scripts')
        <script>
            function sfCampaignWizard(state, geo, labels) {
                return {
                    ...state,
                    geo,
                    labels,
                    preview: false,
                    neighborhoodsOpen: false,
                    get areas() { return this.governorate && this.geo[this.governorate] ? Object.keys(this.geo[this.governorate]) : []; },
                    get neighborhoodOptions() { return (this.geo[this.governorate] || {})[this.area] || []; },
                    onGovernorate() { this.area = ''; this.neighborhoods = []; },
                    onArea() { this.neighborhoods = []; },
                    onOutcome() { if (this.labels.outcomeCta[this.outcome]) { this.cta = this.labels.outcomeCta[this.outcome]; } },
                    toggle(list, key) {
                        const i = this[list].indexOf(key);
                        i === -1 ? this[list].push(key) : this[list].splice(i, 1);
                    },
                    has(list, key) { return this[list].includes(key); },
                    get neighborhoodsLabel() {
                        if (!this.area) { return @js(__('messages.campaigns.targeting.neighborhoods_pick_area')); }
                        if (this.neighborhoodOptions.length === 0) { return @js(__('messages.campaigns.targeting.neighborhoods_whole_area')); }
                        const n = this.neighborhoods.length;
                        return n === 0 ? @js(__('messages.campaigns.targeting.neighborhoods_whole_area'))
                            : (n === 1 ? this.neighborhoods[0] : @js(__('messages.campaigns.targeting.neighborhoods_count', ['count' => '__N__'])).replace('__N__', n));
                    },
                    get summaryAreas() {
                        if (!this.governorate) { return '—'; }
                        let s = this.governorate;
                        if (this.area) { s += ' · ' + this.area; }
                        if (this.neighborhoods.length) {
                            s += ' · ' + (this.neighborhoods.length === 1 ? this.neighborhoods[0]
                                : @js(__('messages.campaigns.targeting.neighborhoods_count', ['count' => '__N__'])).replace('__N__', this.neighborhoods.length));
                        }
                        return s;
                    },
                    get summaryStages() {
                        return this.stages.length ? Object.keys(this.labels.stages).filter(k => this.stages.includes(k)).map(k => this.labels.stages[k]).join('، ') : '—';
                    },
                    get summaryCurricula() {
                        return this.curricula.length ? Object.keys(this.labels.curricula).filter(k => this.curricula.includes(k)).map(k => this.labels.curricula[k]).join('، ')
                            : @js(__('messages.campaigns.targeting.all_curricula'));
                    },
                    get summaryBranchYear() {
                        const b = this.labels.branches[this.branch] || '';
                        const y = this.labels.years[this.year] || '';
                        return (b || y) ? [b, y].filter(Boolean).join(' · ') : '—';
                    },
                    get summaryOutcome() { return this.labels.outcomes[this.outcome] || '—'; },
                    get ctaLabel() { return this.labels.ctas[this.cta] || @js(__('messages.campaigns.creative.cta_placeholder')); },

                    // الخطوة 2 — القوالب والصورة وموضع المعاينة
                    imageName: '',
                    placementIndex: 0,
                    useTemplate(key) { const t = this.labels.templates[key]; if (t) { this.headline = t.headline; this.body = t.body; } },
                    pickImage(e) {
                        const f = e.target.files[0];
                        if (!f) { return; }
                        this.imageName = f.name;
                        this.imageUrl = URL.createObjectURL(f);
                    },
                    get previewPlacements() {
                        const p = this.labels.packages[this.package];
                        return p ? p.placements : ['side_banner', 'under_filter'];
                    },
                    get placementLabel() { return this.labels.placements[this.previewPlacements[this.placementIndex % this.previewPlacements.length]]; },
                    nextPlacement() { this.placementIndex = (this.placementIndex + 1) % this.previewPlacements.length; },

                    // الخطوة 3 — الباقة والتقويم
                    calMonth: null,
                    initCal() {
                        const base = this.start || this.labels.today;
                        const [y, m] = base.split('-').map(Number);
                        this.calMonth = { y, m };
                    },
                    choosePackage(key) { if (!this.paid) { this.package = key; if (this.rangeHasBooked(this.start, this.end)) { this.start = ''; this.end = ''; } } },
                    get pkg() { return this.labels.packages[this.package] || null; },
                    iso(d) { return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); },
                    parse(s) { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); },
                    get calDays() {
                        if (!this.calMonth) { this.initCal(); }
                        const first = new Date(this.calMonth.y, this.calMonth.m - 1, 1);
                        const offset = (first.getDay() + 1) % 7; // الأسبوع يبدأ السبت
                        const start = new Date(first); start.setDate(first.getDate() - offset);
                        return Array.from({ length: 42 }, (_, i) => { const d = new Date(start); d.setDate(start.getDate() + i); return d; })
                            .map(d => ({ iso: this.iso(d), day: d.getDate(), inMonth: d.getMonth() === this.calMonth.m - 1 }));
                    },
                    get calTitle() { return this.labels.months[this.calMonth?.m || 1] + ' ' + (this.calMonth?.y || ''); },
                    shiftMonth(n) { let m = this.calMonth.m + n, y = this.calMonth.y; if (m < 1) { m = 12; y--; } if (m > 12) { m = 1; y++; } this.calMonth = { y, m }; },
                    isBooked(iso) { return (this.labels.booked[this.package] || []).includes(iso); },
                    isPast(iso) { return iso < this.labels.today; },
                    rangeHasBooked(a, b) { if (!a || !b) { return false; } for (let d = this.parse(a); this.iso(d) <= b; d.setDate(d.getDate() + 1)) { if (this.isBooked(this.iso(d))) { return true; } } return false; },
                    get days() { return this.start && this.end ? Math.round((this.parse(this.end) - this.parse(this.start)) / 86400000) + 1 : 0; },
                    pickDay(cell) {
                        if (this.paid || this.isPast(cell.iso) || this.isBooked(cell.iso)) { return; }
                        if (!this.start || this.end || cell.iso < this.start) { this.start = cell.iso; this.end = ''; return; }
                        const len = Math.round((this.parse(cell.iso) - this.parse(this.start)) / 86400000) + 1;
                        if (len > this.labels.maxDays || this.rangeHasBooked(this.start, cell.iso)) { this.start = cell.iso; this.end = ''; return; }
                        this.end = cell.iso;
                    },
                    dayState(cell) {
                        if (this.start && (cell.iso === this.start || cell.iso === this.end)) { return 'edge'; }
                        if (this.start && this.end && cell.iso > this.start && cell.iso < this.end) { return 'in'; }
                        return '';
                    },
                    fmt(iso) { if (!iso) { return '—'; } const d = this.parse(iso); return d.getDate() + ' ' + this.labels.months[d.getMonth() + 1] + ' ' + d.getFullYear(); },
                    get daysText() { const n = this.days; if (!n) { return '—'; } return n === 1 ? this.labels.daysLabel[0] : (n === 2 ? this.labels.daysLabel[1] : this.labels.daysLabel[2].replace('__N__', n)); },
                    get amountText() {
                        if (!this.pkg) { return '—'; }
                        if (this.pkg.price === null) { return this.labels.pricePlaceholder; }
                        const weeks = Math.max(1, Math.ceil((this.days || 1) / 7));
                        return (this.pkg.price * weeks).toLocaleString('en-US') + ' ج.م';
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
