{{-- الملخص والأداء (تصميم الصفحة 43): الباقة والمدة · من المشاهدة إلى التسجيل · تكلفة النتيجة · الإسناد اليدوي. --}}
@php
    $s = $perf['schedule'];
    $f = $perf['funnel'];
    $cost = $perf['cost'];
    $max = max(1, $f['inquiries'], $f['leads'], $f['submitted'], $f['enrolled']);
    $remainingText = match (true) {
        $s['remaining'] === null => $c->status === 'draft' ? __('m07.show.not_started') : '—',
        default => $daysText($s['remaining']),
    };
@endphp

<section class="sf-card overflow-hidden" aria-labelledby="m07-pkg-title">
    <div class="p-5 lg:p-6">
        <h2 id="m07-pkg-title" class="text-base font-semibold font-display">{{ __('m07.show.pkg_title') }}</h2>
        <dl class="mt-4 grid grid-cols-2 xl:grid-cols-4 gap-3">
            <div class="rounded-xl bg-[#FAF8F4] px-4 py-3">
                <dt class="text-xs text-muted">{{ __('m07.show.pkg') }}</dt>
                <dd class="mt-1 text-2xl font-bold font-display" dir="ltr">{{ $pkgName ?? '—' }}</dd>
            </div>
            <div class="rounded-xl bg-[#FAF8F4] px-4 py-3">
                <dt class="text-xs text-muted">{{ __('m07.show.pkg_cost') }}</dt>
                <dd class="mt-1 text-2xl font-bold font-display">
                    @if ($c->paid_amount !== null)
                        {{ $money($c->paid_amount) }}
                    @elseif ($pkgCfg && $pkgCfg['price'] !== null && $cost['price'] !== null)
                        {{ $money($cost['price']) }}
                    @elseif ($pkgCfg)
                        {{ __('messages.campaigns.package.price_placeholder') }}
                    @else
                        —
                    @endif
                </dd>
                @if ($s['weeks'])<dd class="text-xs text-muted">{{ trans_choice('m07.show.weeks', $s['weeks'], ['count' => $s['weeks']]) }}</dd>@endif
            </div>
            <div class="rounded-xl bg-[#FAF8F4] px-4 py-3">
                <dt class="text-xs text-muted">{{ __('m07.show.days_shown') }}</dt>
                <dd class="mt-1 text-2xl font-bold font-display">{{ $s['days'] === null ? __('m07.show.not_scheduled') : ($s['shown'] === null ? __('m07.show.not_started') : __('m07.show.days_shown_value', ['shown' => $s['shown'], 'days' => $s['days']])) }}</dd>
            </div>
            <div class="rounded-xl bg-[#FAF8F4] px-4 py-3">
                <dt class="text-xs text-muted">{{ __('m07.show.remaining') }}</dt>
                <dd class="mt-1 text-2xl font-bold font-display">{{ $remainingText }}</dd>
            </div>
        </dl>
    </div>
    <p class="flex items-center gap-2 border-t border-line bg-[#FAF8F4] px-5 py-3 text-sm"><x-icon name="info" class="w-4 h-4 shrink-0" />{{ __('m07.show.pkg_note') }}</p>
</section>

@if ($c->status === 'draft')
    <section class="sf-card p-6 text-center">
        <h2 class="text-base font-semibold font-display">{{ __('m07.show.empty_title') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ __('m07.show.empty_body') }}</p>
    </section>
@endif

<section class="sf-card px-5 lg:px-6 py-5" aria-labelledby="m07-funnel-title">
    <h2 id="m07-funnel-title" class="text-base font-semibold font-display">{{ __('m07.show.funnel_title') }}</h2>
    <p class="mt-1 text-sm text-muted">{{ __('m07.show.funnel_sub', ['n' => $f['leads']]) }}</p>
    <ul class="mt-5 space-y-4">
        @foreach (['views', 'clicks', 'profile_visits', 'inquiries', 'leads', 'submitted', 'enrolled'] as $k)
            @php $v = $f[$k]; @endphp
            <li class="grid grid-cols-[7rem_minmax(0,1fr)_auto] items-center gap-4">
                <span class="text-sm">{{ __('m07.show.funnel.' . $k) }}</span>
                <span class="h-2 rounded-full bg-[#EEEBE4] overflow-hidden" aria-hidden="true">
                    @if ($v !== null)
                        <span class="block h-full rounded-full {{ $k === 'enrolled' || $k === 'submitted' ? 'bg-green-700' : 'bg-primary-600' }}" style="width: {{ (int) round($v / $max * 100) }}%"></span>
                    @endif
                </span>
                <span class="min-w-8 text-sm font-bold font-display {{ $v === null ? 'text-muted' : '' }}">{{ $v === null ? __('m07.show.platform_measure') : Number::format($v) }}</span>
            </li>
        @endforeach
    </ul>
    <p class="mt-4 text-xs text-muted">{{ __('m07.show.funnel_note') }}</p>
</section>

<section class="sf-card overflow-hidden" aria-labelledby="m07-cost-title">
    <div class="p-5 lg:p-6">
        <h2 id="m07-cost-title" class="text-base font-semibold font-display">{{ __('m07.show.cost_title') }}</h2>
        <dl class="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3">
            @foreach (['lead' => ['per_lead', 'leads'], 'application' => ['per_application', 'submitted'], 'enrollment' => ['per_enrollment', 'enrolled']] as $k => [$costKey, $countKey])
                @php $val = $cost[$costKey]; $n = $f[$countKey]; @endphp
                <div class="rounded-xl bg-[#FAF8F4] px-4 py-3">
                    <dt class="text-xs text-muted">{{ __('m07.show.cost_' . $k) }}</dt>
                    <dd class="mt-1 text-xl font-bold font-display">
                        {{ $val === null ? __('m07.show.cost_na') : ($val === 'pending' ? __('m07.show.cost_pending') : $money($val)) }}
                    </dd>
                    <dd class="text-xs text-muted">{{ $n === 0 ? __('m07.show.cost_den_zero') : __('m07.show.cost_den_' . $k, ['n' => $n]) }}</dd>
                </div>
            @endforeach
        </dl>
    </div>
    <p class="flex items-center gap-2 border-t border-line bg-[#FAF8F4] px-5 py-3 text-sm"><x-icon name="info" class="w-4 h-4 shrink-0" />{{ __('m07.show.cost_note') }}</p>
</section>

{{-- الإسناد اليدوي: ربط فرص قائمة بالحملة أو فصلها (لا إسناد تلقائي). --}}
<details class="sf-card px-5 lg:px-6 py-5 group" @if ($errors->has('attribution_form')) open @endif>
    <summary class="cursor-pointer list-none flex items-center justify-between gap-3">
        <span>
            <span class="text-base font-semibold font-display">{{ __('m07.show.manual_title') }} · {{ __('messages.campaigns.attribution_title') }}</span>
            <span class="block text-xs text-muted mt-0.5">{{ __('m07.show.manual_hint') }}</span>
        </span>
        <x-icon name="chevron-down" class="w-4 h-4 transition group-open:rotate-180" />
    </summary>

    <div class="mt-5 grid grid-cols-1 xl:grid-cols-2 gap-5">
        <div>
            <h3 class="text-sm font-semibold mb-2">{{ __('messages.campaigns.attribution_unattributed') }}</h3>
            @if ($unattributed->isEmpty())
                <p class="text-sm text-muted rounded-lg bg-[#F5F3EE] px-3 py-2.5">{{ __('messages.campaigns.attribution_empty') }}</p>
            @else
                <form method="POST" action="{{ route('campaigns.attribute', $c) }}" class="space-y-3">
                    @csrf
                    <div class="rounded-xl border border-line divide-y divide-line max-h-72 overflow-auto">
                        @foreach ($unattributed as $opportunity)
                            <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-[#F5F3EE]/50">
                                <input type="checkbox" name="opportunity_ids[]" value="{{ $opportunity->id }}" class="accent-primary">
                                <span class="flex-1 text-sm">{{ $opportunity->full_name }}</span>
                                <span class="text-[11px] text-muted bidi-ltr">{{ $opportunity->phone }}</span>
                            </label>
                        @endforeach
                    </div>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" @disabled($why || in_array($c->status, ['ended', 'archived'], true)) @if ($why) title="{{ $why }}" @elseif (in_array($c->status, ['ended', 'archived'], true)) title="{{ __('messages.campaigns.attribute_terminal') }}" @endif>{{ __('messages.campaigns.attribution_attach') }}</button>
                </form>
            @endif
        </div>
        <div>
            <h3 class="text-sm font-semibold mb-2">{{ __('messages.campaigns.attributed_by') }} · {{ Number::format($attributed->count()) }}</h3>
            @if ($attributed->isEmpty())
                <p class="text-sm text-muted rounded-lg bg-[#F5F3EE] px-3 py-2.5">{{ __('messages.campaigns.perf_no_leads') }}</p>
            @else
                <form method="POST" action="{{ route('campaigns.unattribute', $c) }}" class="space-y-3">
                    @csrf
                    <div class="rounded-xl border border-line divide-y divide-line max-h-72 overflow-auto">
                        @foreach ($attributed as $opportunity)
                            <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-[#F5F3EE]/50">
                                <input type="checkbox" name="opportunity_ids[]" value="{{ $opportunity->id }}" class="accent-primary">
                                <span class="flex-1 text-sm">{{ $opportunity->full_name }}</span>
                                <span class="text-[11px] text-muted bidi-ltr">{{ $opportunity->phone }}</span>
                            </label>
                        @endforeach
                    </div>
                    <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm" @disabled($why) @if ($why) title="{{ $why }}" @endif>{{ __('messages.campaigns.attribution_detach') }}</button>
                </form>
            @endif
        </div>
    </div>
</details>
