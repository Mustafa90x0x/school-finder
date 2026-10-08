@php
/*
 * جاهزية التشغيل (لوحة التصميم ص 79–81) داخل إطار الإعدادات — ثلاثة عروض:
 * الجاهزية (checklist) · فحص ما قبل التشغيل (preflight) · خريطة الاعتماديات (map).
 * كل حالة هنا مقروءة لحظيًا من الموديولات (ReadinessService)، ولا تُحرَّر قاعدة في هذه الصفحة.
 */
$r = fn (string $key, array $rep = []) => __('m12.readiness.' . $key, $rep);
$p = fn (string $key, array $rep = []) => __('m12.preflight.' . $key, $rep);
$m = fn (string $key, array $rep = []) => __('m12.map.' . $key, $rep);

$titles = ['checklist' => $r('title'), 'preflight' => $p('title'), 'map' => $m('title')];
$subtitles = ['checklist' => $r('subtitle'), 'preflight' => $p('subtitle'), 'map' => $m('subtitle')];
$statusBadge = ['done' => 'badge-green', 'followup' => 'badge-amber', 'not_started' => 'badge-gray', 'locked' => 'badge-gray'];
$statusIcon = ['done' => 'check', 'followup' => 'alert', 'not_started' => 'clock', 'locked' => 'lock'];
@endphp

<x-app-layout
    :active="'M11'"
    title="{{ $titles[$tab] }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => __('m12.settings_title'), 'url' => route('settings.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$titles[$tab]" :subtitle="$subtitles[$tab]">
            @unless ($denied)
                <x-slot name="actions">
                    @if ($tab === 'checklist')
                        <a href="{{ route('settings.readiness.index') }}" class="sf-btn sf-btn-secondary" title="{{ $r('refresh_hint') }}">{{ $r('refresh') }}</a>
                        <a href="{{ route('settings.readiness.index', ['tab' => 'preflight']) }}" class="sf-btn sf-btn-primary">{{ $p('title') }}</a>
                    @elseif ($tab === 'preflight')
                        <a href="{{ route('settings.readiness.index') }}" class="sf-btn sf-btn-secondary">{{ $p('back') }}</a>
                        <form method="POST" action="{{ route('settings.readiness.preflight.run') }}">
                            @csrf
                            <button type="submit" class="sf-btn sf-btn-primary">{{ $run ? $p('rerun') : $p('run') }}</button>
                        </form>
                    @else
                        <a href="{{ route('settings.readiness.index') }}" class="sf-btn sf-btn-secondary">{{ $p('back') }}</a>
                        <a href="{{ route('settings.readiness.index', ['tab' => 'preflight']) }}" class="sf-btn sf-btn-secondary">{{ $p('title') }}</a>
                    @endif
                </x-slot>
            @endunless
            <x-slot name="tabs">
                @include('settings._tabbar', ['active' => 'readiness'])
                @if ($tab !== 'checklist')
                    @php \App\Support\Screen::set($titles[$tab], route('settings.readiness.index')); @endphp
                @endif
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-10">
        @if ($denied)
            <section class="sf-card">
                @php
                    [$pt, $pb] = match ($tab) {
                        'preflight' => [$p('perm_title'), $p('perm_body')],
                        'map' => [$m('perm_title'), $m('perm_body')],
                        default => [$r('perm_title'), $r('perm_body')],
                    };
                @endphp
                <x-state-permission :title="$pt" :hint="$pb" required-permission="m11.settings.manage" />
            </section>

        {{-- ============================================================ --}}
        {{-- الجاهزية                                                      --}}
        {{-- ============================================================ --}}
        @elseif ($tab === 'checklist')
            <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-5 items-start">
                <div class="space-y-5 min-w-0">
                    @unless ($summary['complete'])
                        <section class="sf-card flex flex-wrap items-center gap-3 px-5 py-4">
                            <span class="sf-badge badge-teal">{{ $r('fresh_badge') }}</span>
                            <p class="text-sm text-ink">{{ $r('fresh_body') }}</p>
                        </section>
                    @endunless

                    @foreach (['refs', 'rules', 'presence', 'optional'] as $section)
                        <section class="sf-card overflow-hidden" aria-labelledby="sec-{{ $section }}">
                            <div class="border-b border-line bg-background/60 px-6 py-4">
                                <h2 id="sec-{{ $section }}" class="text-lg font-bold font-display">{{ $r('sections.' . $section . '.title') }}</h2>
                                <p class="mt-1 text-sm text-muted leading-relaxed">{{ $r('sections.' . $section . '.body') }}</p>
                            </div>
                            <ul class="divide-y divide-line">
                                @foreach ($steps->where('section', $section) as $step)
                                    @php
                                        $label = $r('steps.' . $step['key'] . '.title');
                                        $noteKey = $step['status'] === 'done' ? 'done' : $step['status'];
                                        $noteColor = ['done' => 'badge-green', 'followup' => 'badge-amber', 'locked' => 'badge-gray', 'not_started' => 'badge-gray'][$step['status']];
                                    @endphp
                                    <li class="grid grid-cols-[1.5rem_minmax(0,1fr)] sm:grid-cols-[1.5rem_minmax(0,1fr)_auto_auto] items-start gap-x-4 gap-y-2 px-6 py-5">
                                        <x-icon :name="$statusIcon[$step['status']]" class="mt-1 w-4 h-4 {{ $step['status'] === 'done' ? 'text-green-700' : ($step['status'] === 'followup' ? 'text-amber-700' : 'text-muted') }}" />
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <span class="text-xs text-muted bidi-ltr" @if (! str_contains($step['code'], ' ')) aria-hidden="true" @endif>{{ $step['code'] }}</span>
                                                <h3 class="font-bold text-ink">{{ $label }}</h3>
                                                @unless ($step['required'])
                                                    <span class="sf-badge badge-blue">{{ $r('optional') }}</span>
                                                @endunless
                                            </div>
                                            <p class="mt-1 text-sm text-muted leading-relaxed">{{ $r('steps.' . $step['key'] . '.desc') }}</p>
                                            <p class="mt-2 text-sm"><span class="text-muted">{{ $r('opens') }}</span> {{ $r('steps.' . $step['key'] . '.opens') }}</p>
                                            @if ($step['note'])
                                                <p class="mt-2 text-sm"><span class="sf-badge {{ $noteColor }}">{{ $r('note_label.' . $noteKey) }}</span> <span class="text-muted">{{ $step['note'] }}</span></p>
                                            @endif
                                            <p class="mt-2 text-xs text-muted">{{ $r('owner', ['role' => $r('roles.' . $step['owner'])]) }}</p>
                                        </div>
                                        <div class="col-start-2 sm:col-start-auto"><span class="sf-badge {{ $statusBadge[$step['status']] }}">{{ $r('status.' . $step['status']) }}</span></div>
                                        <div class="col-start-2 sm:col-start-auto">
                                            @if ($step['status'] === 'locked')
                                                <button type="button" class="sf-btn sf-btn-secondary" disabled aria-disabled="true" aria-describedby="why-{{ $step['key'] }}">{{ $r('locked_button') }}</button>
                                                <span id="why-{{ $step['key'] }}" class="sr-only">{{ $step['note'] }}</span>
                                            @else
                                                <a href="{{ $step['url'] }}" class="sf-btn {{ $step['status'] === 'done' ? 'sf-btn-secondary' : 'sf-btn-primary' }} whitespace-nowrap">{{ $r('steps.' . $step['key'] . '.open') }}</a>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach

                    <details class="sf-card overflow-hidden" @if ($errors->has('readiness_form')) open @endif>
                        <summary class="cursor-pointer px-6 py-4">
                            <span class="font-bold font-display">{{ $r('legacy.title') }}</span>
                            <span class="ms-2 text-xs text-muted bidi-ltr">{{ $legacy['done'] }}/{{ $legacy['total'] }}</span>
                            <p class="mt-1 text-sm text-muted">{{ $r('legacy.body') }}</p>
                        </summary>
                        <div class="border-t border-line p-4">
                            @include('settings.tabs.readiness', ['readiness' => $legacy, 'canManage' => true])
                        </div>
                    </details>
                </div>

                <aside class="space-y-5">
                    <section class="sf-card px-6 py-5">
                        <h2 class="text-lg font-bold font-display">{{ $r('aside.now_title') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ $summary['complete'] ? $r('aside.now_complete') : $r('aside.now_incomplete') }}</p>
                        @php $pct = $summary['required_total'] ? (int) round($summary['required_done'] / $summary['required_total'] * 100) : 0; @endphp
                        <div class="mt-4">
                            <div class="flex items-center justify-between text-sm">
                                <span>{{ $r('aside.required_done') }}</span>
                                <span class="font-bold font-display">{{ $r('aside.of', ['done' => $summary['required_done'], 'total' => $summary['required_total']]) }}</span>
                            </div>
                            <div class="mt-2 h-2 rounded-full bg-line overflow-hidden" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $r('aside.required_done') }}">
                                <div class="h-full rounded-full bg-primary-600" style="width: {{ $pct }}%"></div>
                            </div>
                            @if ($summary['followup'] > 0)
                                <p class="mt-2 text-xs text-muted">{{ trans_choice('m12.readiness.aside.followup_note', $summary['followup'], ['count' => $summary['followup']]) }}</p>
                            @endif
                        </div>
                        <dl class="mt-3 divide-y divide-line border-t border-line">
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sm text-muted">{{ $r('aside.optional_done') }}</dt>
                                <dd class="font-semibold">{{ $r('aside.of', ['done' => $summary['optional_done'], 'total' => $summary['optional_total']]) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3 py-2.5">
                                <dt class="text-sm text-muted">{{ $r('aside.last_change') }}</dt>
                                <dd class="font-semibold text-end">
                                    @if ($facts['last_change'])
                                        {{ $facts['last_change']->created_at?->isToday() ? __('m12.log.today_at', ['time' => $facts['last_change']->created_at->format('H:i')]) : $facts['last_change']->created_at?->format('Y-m-d') }}
                                        · {{ $facts['last_change']->user?->name ?? '—' }}
                                    @else
                                        {{ $r('aside.last_change_none') }}
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </section>

                    @if ($summary['blocked']->isNotEmpty())
                        <section class="sf-card border-red-200 bg-red-50/40 px-6 py-5">
                            <span class="sf-badge badge-red">{{ $r('aside.blocked_badge') }}</span>
                            <ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm">
                                @foreach ($summary['blocked'] as $step)
                                    <li>{{ $r('steps.' . $step['key'] . '.title') }} — {{ $step['note'] ?: __('m12.readiness.notes.not_set') }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-3 text-xs text-muted">{{ $r('aside.blocked_foot') }}</p>
                        </section>
                    @endif

                    @if ($summary['followups']->isNotEmpty())
                        <section class="sf-card border-amber-500/40 bg-amber-100/40 px-6 py-5">
                            <span class="sf-badge badge-amber">{{ $r('aside.followup_badge') }}</span>
                            <ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm">
                                @foreach ($summary['followups'] as $step)
                                    <li>{{ $r('steps.' . $step['key'] . '.title') }} — {{ $step['note'] }}</li>
                                @endforeach
                            </ul>
                            <p class="mt-3 text-xs text-muted">{{ $r('aside.followup_foot') }}</p>
                        </section>
                    @endif

                    <section class="sf-card px-6 py-5">
                        <h2 class="text-lg font-bold font-display">{{ $r('aside.before_open_title') }}</h2>
                        <p class="mt-1 text-sm text-muted">{{ $r('aside.before_open_body') }}</p>
                        <div class="mt-3 space-y-2">
                            <a href="{{ route('settings.readiness.index', ['tab' => 'preflight']) }}" class="sf-btn sf-btn-secondary w-full justify-center">{{ $p('title') }}</a>
                            <a href="{{ route('settings.readiness.index', ['tab' => 'map']) }}" class="sf-btn sf-btn-secondary w-full justify-center">{{ $m('title') }}</a>
                        </div>
                    </section>

                    <section class="sf-card px-6 py-5">
                        <h2 class="text-lg font-bold font-display">{{ $r('aside.why_title') }}</h2>
                        <p class="mt-1 text-sm text-muted leading-relaxed">{{ $r('aside.why_body') }}</p>
                    </section>
                </aside>
            </div>

        {{-- ============================================================ --}}
        {{-- فحص ما قبل التشغيل                                            --}}
        {{-- ============================================================ --}}
        @elseif ($tab === 'preflight')
            @if ($errors->has('preflight'))
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700" role="alert">{{ $errors->first('preflight') }}</div>
            @endif
            @php
                // قبل أول تشغيل محفوظ تُعرض النتيجة محسوبة لحظيًا من الإعدادات الحية (غير محفوظة ولا تُقَرّ).
                $findings = collect($run ? $run->findings : $liveFindings);
                $blockers = $run ? $run->blockers : $findings->where('level', 'blocker')->count();
                $warnings = $run ? $run->warnings : $findings->where('level', 'warning')->count();
                $passes = $run ? $run->passes : $findings->where('level', 'pass')->count();
                $whenRun = $run ? ($run->ran_at->isToday() ? __('m12.log.today_at', ['time' => $run->ran_at->format('H:i')]) : $run->ran_at->format('Y-m-d H:i')) : null;
                $levelBadge = ['blocker' => 'badge-red', 'warning' => 'badge-amber', 'pass' => 'badge-green'];
                $levelIcon = ['blocker' => 'x', 'warning' => 'alert', 'pass' => 'check'];
                $groupFrame = ['blocker' => 'border-red-200', 'warning' => 'border-amber-500/40', 'pass' => ''];
                $sc = $run ? ($run->scope ?? []) : $scopeNow;
            @endphp
                <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-5 items-start">
                    <div class="space-y-5 min-w-0">
                        @if (! $run)
                            <section class="sf-card flex flex-wrap sm:flex-nowrap items-center gap-3 px-5 py-4" role="status">
                                <span class="sf-badge badge-gray shrink-0">{{ $p('empty_title') }}</span>
                                <p class="flex-1 min-w-0 text-xs leading-[1.8] text-ink">{{ $p('live_preview_body') }}</p>
                                <form method="POST" action="{{ route('settings.readiness.preflight.run') }}" class="shrink-0">
                                    @csrf
                                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ $p('run') }}</button>
                                </form>
                            </section>
                        @endif
                        @if ($stale)
                            <div class="rounded-xl border border-amber-500/40 bg-amber-100 px-4 py-3 text-sm text-amber-700" role="status">{{ $p('stale') }}</div>
                        @endif
                        @if ($blockers === 0)
                            <section class="sf-card flex items-start gap-3 border-green-700/30 bg-green-100/40 px-6 py-5">
                                <x-icon name="check" class="mt-1 w-4 h-4 text-green-700" />
                                <div>
                                    <h2 class="text-lg font-bold font-display">{{ $p('clear_title') }}</h2>
                                    <p class="mt-1 text-sm text-muted">{{ $p('clear_body') }}</p>
                                </div>
                            </section>
                        @endif
                        @foreach (['blocker', 'warning', 'pass'] as $level)
                            @php $items = $findings->where('level', $level); @endphp
                            @if ($items->isNotEmpty())
                                <section class="sf-card overflow-hidden {{ $groupFrame[$level] }}" aria-labelledby="pf-{{ $level }}">
                                    <div class="border-b border-line bg-background/60 px-6 py-4">
                                        <h2 id="pf-{{ $level }}" class="text-lg font-bold font-display">{{ $p('groups.' . $level . '.title') }}</h2>
                                        <p class="mt-1 text-sm text-muted">{{ $p('groups.' . $level . '.body') }}</p>
                                    </div>
                                    <ul class="divide-y divide-line">
                                        @foreach ($items as $item)
                                            <li class="grid grid-cols-[1.5rem_minmax(0,1fr)] sm:grid-cols-[1.5rem_minmax(0,1fr)_auto_auto] items-start gap-x-4 gap-y-2 px-6 py-5">
                                                <x-icon :name="$levelIcon[$level]" class="mt-1 w-4 h-4 {{ $level === 'blocker' ? 'text-red-700' : ($level === 'warning' ? 'text-amber-700' : 'text-green-700') }}" />
                                                <div class="min-w-0">
                                                    <h3 class="font-bold text-ink">{{ $item['title'] }}</h3>
                                                    <p class="mt-1 text-sm text-muted leading-relaxed">{{ $item['body'] }}</p>
                                                    <p class="mt-2 text-xs text-muted">{{ $p('reads_from', ['source' => $item['source']]) }}</p>
                                                </div>
                                                <div class="col-start-2 sm:col-start-auto"><span class="sf-badge {{ $levelBadge[$level] }}">{{ $p('level.' . $level) }}</span></div>
                                                <div class="col-start-2 sm:col-start-auto">
                                                    @if ($item['url'])
                                                        <a href="{{ $item['url'] }}" class="sf-btn sf-btn-secondary whitespace-nowrap">{{ $item['cta'] }}</a>
                                                    @endif
                                                </div>
                                            </li>
                                        @endforeach
                                    </ul>
                                </section>
                            @endif
                        @endforeach
                    </div>

                    <aside class="space-y-5">
                        <section class="sf-card px-6 py-5">
                            <h2 class="text-lg font-bold font-display">{{ $p('result_title') }}</h2>
                            <p class="mt-1 text-xs text-muted">{{ $run ? $p('last_run', ['when' => $whenRun, 'who' => $run->runner?->name ?? '—']) : $p('not_saved') }}</p>
                            <dl class="mt-3 divide-y divide-line">
                                @foreach (['blocker' => $blockers, 'warning' => $warnings, 'pass' => $passes] as $level => $count)
                                    <div class="flex items-center justify-between gap-3 py-2.5">
                                        <dt class="text-sm text-muted">{{ $p('level.' . $level) }}</dt>
                                        <dd><span class="sf-badge {{ $level === 'blocker' ? ($count > 0 ? 'badge-red' : 'badge-green') : $levelBadge[$level] }}">{{ $count }}</span></dd>
                                    </div>
                                @endforeach
                            </dl>
                            <p class="mt-2 border-t border-line pt-3 text-xs text-muted">{{ $p('result_note') }}</p>
                        </section>

                        <section class="sf-card px-6 py-5">
                            <h2 class="text-lg font-bold font-display">{{ $p('scope_title') }}</h2>
                            <dl class="mt-2 divide-y divide-line">
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sm text-muted">{{ $p('scope_branches') }}</dt>
                                    <dd class="font-semibold text-end">{{ ($sc['branch_names'] ?? []) === [] ? $p('scope_none') : (($sc['branches'] ?? null) === null ? $p('scope_all') : implode('، ', $sc['branch_names'])) }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sm text-muted">{{ $p('scope_year') }}</dt>
                                    <dd class="font-semibold bidi-ltr">{{ $sc['year'] ?? $p('scope_no_year') }}</dd>
                                </div>
                                <div class="flex items-center justify-between gap-3 py-2.5">
                                    <dt class="text-sm text-muted">{{ $p('scope_source') }}</dt>
                                    <dd class="font-semibold">{{ $p('scope_live') }}</dd>
                                </div>
                            </dl>
                            <p class="mt-2 border-t border-line pt-3 text-xs text-muted">{{ $p('scope_note') }}</p>
                        </section>

                        <section class="sf-card px-6 py-5 {{ $blockers === 0 ? 'border-green-700/30 bg-green-100/30' : '' }}">
                            @if (! $run)
                                <h2 class="text-lg font-bold font-display">{{ $blockers === 0 ? $p('ack_clear_title') : $p('ack_blocked_title') }}</h2>
                                <p class="mt-2 text-sm">{{ $blockers === 0 ? trans_choice('m12.preflight.ack_clear_body', $warnings, ['count' => $warnings]) : trans_choice('m12.preflight.ack_blocked_open_body', $blockers, ['count' => $blockers]) }}</p>
                                <button type="button" class="sf-btn sf-btn-secondary mt-4 w-full justify-center" disabled aria-disabled="true" aria-describedby="ack-why">{{ $p('ack') }}</button>
                                <p id="ack-why" class="mt-2 text-xs text-muted">{{ $p('ack_needs_run') }}</p>
                            @elseif ($run->acknowledged_at)
                                <h2 class="text-lg font-bold font-display">{{ $p('ack_clear_title') }}</h2>
                                <p class="mt-2 text-sm"><span class="sf-badge badge-green">{{ $p('ack') }}</span></p>
                                <p class="mt-2 text-sm text-muted">{{ $p('ack_done', ['when' => $run->acknowledged_at->format('Y-m-d H:i'), 'who' => $run->acknowledger?->name ?? '—']) }}</p>
                            @elseif ($blockers === 0)
                                <h2 class="text-lg font-bold font-display">{{ $p('ack_clear_title') }}</h2>
                                <p class="mt-2 text-sm">{{ trans_choice('m12.preflight.ack_clear_body', $warnings, ['count' => $warnings]) }}</p>
                                @if ($stale)
                                    <button type="button" class="sf-btn sf-btn-primary mt-4 w-full justify-center" disabled aria-disabled="true" aria-describedby="ack-why">{{ $p('ack') }}</button>
                                    <p id="ack-why" class="mt-2 text-xs text-muted">{{ $p('ack_stale') }}</p>
                                @else
                                    <form method="POST" action="{{ route('settings.readiness.preflight.acknowledge', $run) }}" class="mt-4">
                                        @csrf
                                        <button type="submit" class="sf-btn sf-btn-primary w-full justify-center">{{ $p('ack') }}</button>
                                    </form>
                                @endif
                            @else
                                <h2 class="text-lg font-bold font-display">{{ $p('ack_blocked_title') }}</h2>
                                {{-- حاجب مفتوح: نص حالة المنع بدل «مسموح» (التصميم يعرض نص التنبيهات نفسه هنا فيتناقض مع الزر المعطّل). --}}
                                <p class="mt-2 text-sm">{{ trans_choice('m12.preflight.ack_blocked_open_body', $blockers, ['count' => $blockers]) }}</p>
                                <button type="button" class="sf-btn sf-btn-secondary mt-4 w-full justify-center" disabled aria-disabled="true" aria-describedby="ack-why">{{ $p('ack') }}</button>
                                <p id="ack-why" class="mt-2 text-xs text-muted">{{ trans_choice('m12.preflight.ack_disabled', $blockers, ['count' => $blockers]) }}</p>
                            @endif
                        </section>

                        <section class="sf-card space-y-2 px-6 py-5">
                            <a href="{{ route('settings.readiness.index') }}" class="sf-btn sf-btn-secondary w-full justify-center">{{ $p('back_to_readiness') }}</a>
                            <a href="{{ route('settings.readiness.index', ['tab' => 'map']) }}" class="sf-btn sf-btn-secondary w-full justify-center">{{ $m('title') }}</a>
                        </section>
                    </aside>
                </div>

        {{-- ============================================================ --}}
        {{-- خريطة الاعتماديات                                             --}}
        {{-- ============================================================ --}}
        @else
            @php
                $x = fn (int $col) => 24 + $col * 220;   // right edge offset of a node
                $y = fn (int $row) => 16 + $row * 92;    // top of a node
                $mid = fn (int $row) => 16 + $row * 92 + 27;
                $sameRow = [['s03', 'leads'], ['s04', 'applications'], ['capacity', 's06'], ['s05', 'visits'], ['applications', 'decision'], ['s06', 'seat'], ['decision', 'enrollment']];
                $nodeLabel = fn ($n) => $m('nodes.' . $n['key']);
                $nodeState = fn ($n) => $m('legend.' . ($n['status'] === 'followup' ? 'done' : ($n['status'] === 'locked' ? 'locked' : ($n['status'] === 'done' ? 'done' : 'not_started'))));
            @endphp
            @unless ($summary['complete'])
                <section class="sf-card mb-5 flex flex-wrap items-center gap-3 px-5 py-4">
                    <span class="sf-badge badge-teal">{{ $m('fresh_badge') }}</span>
                    <p class="text-sm text-ink">{{ $m('fresh_body') }}</p>
                </section>
            @endunless
            <section class="sf-card overflow-hidden" aria-labelledby="map-title">
                <div class="border-b border-line bg-background/60 px-6 py-4">
                    <h2 id="map-title" class="text-base font-bold font-display">{{ $m('card_title') }}</h2>
                    <p class="mt-1 text-xs text-muted leading-[1.8]">{{ $m('card_body') }}</p>
                </div>
                {{-- الرسم بعرض ثابت 1100px يُصغَّر ليلائم الحاوية (لا قصّ ولا تمرير أفقي). --}}
                <div class="p-4 lg:p-5">
                    <div x-data="{ s: 1 }" x-init="const fit = () => { s = Math.min(1, $el.clientWidth / 1100) }; fit(); new ResizeObserver(fit).observe($el)"
                         :style="'height:' + Math.ceil(552 * s) + 'px'" style="height:552px" class="m12-map-fit">
                    <div class="m12-map" :style="'transform:scale(' + s + ')'" role="img" aria-label="{{ $m('card_title') }}">
                        <div style="position:absolute;right:11px;top:78px;width:206px;height:282px;border:1px dashed #B0AA9C;border-radius:14px;background:#F7F5F0" aria-hidden="true"></div>
                        <div style="position:absolute;right:22px;top:86px;font-size:11px;font-weight:600" class="text-muted" aria-hidden="true">{{ $m('refs_label') }}</div>
                        {{-- الجذع: المرجعيات ← العمود الثاني كله --}}
                        <div class="m12-line-v" style="right:224px;top:{{ $mid(0) }}px;height:{{ $mid(5) - $mid(0) }}px" aria-hidden="true"></div>
                        <div class="m12-line-h" style="right:217px;top:227px;width:7px" aria-hidden="true"></div>
                        @foreach ([0, 1, 2, 3, 4, 5] as $row)
                            <div class="m12-line-h" style="right:224px;top:{{ $mid($row) }}px;width:20px" aria-hidden="true"></div>
                            <div class="m12-head-l" style="right:237px;top:{{ $mid($row) - 4 }}px" aria-hidden="true"></div>
                        @endforeach
                        @foreach ($sameRow as [$from, $to])
                            @php $a = $nodes[$from]; @endphp
                            <div class="m12-line-h" style="right:{{ $x($a['col']) + 180 }}px;top:{{ $mid($a['row']) }}px;width:40px" aria-hidden="true"></div>
                            <div class="m12-head-l" style="right:{{ $x($a['col']) + 213 }}px;top:{{ $mid($a['row']) - 4 }}px" aria-hidden="true"></div>
                        @endforeach
                        {{-- حجز المقعد ← القرار --}}
                        <div class="m12-line-v" style="right:838px;top:164px;height:36px" aria-hidden="true"></div>
                        <div class="m12-head-u" style="right:834px;top:164px" aria-hidden="true"></div>

                        @foreach ($nodes as $node)
                            @php $cls = ['done' => 'is-done', 'followup' => 'is-done', 'locked' => 'is-locked', 'not_started' => ''][$node['status']]; @endphp
                            <div class="m12-node {{ $cls }} {{ $node['optional'] ? 'is-optional' : '' }}" style="right:{{ $x($node['col']) }}px;top:{{ $y($node['row']) }}px" aria-hidden="true">
                                <div class="flex items-center gap-1.5">
                                    <span class="bidi-ltr text-muted" style="font-size:10px;line-height:1.3">{{ $node['code'] }}</span>
                                    @if ($node['optional'])
                                        <span class="rounded-full border border-blue-500/50 px-1.5 text-blue-700" style="font-size:9.5px">{{ __('m12.readiness.optional') }}</span>
                                    @endif
                                </div>
                                <div class="mt-px font-semibold" style="font-size:12.5px;line-height:1.35">{{ $nodeLabel($node) }}</div>
                            </div>
                        @endforeach
                    </div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-t border-line px-6 py-4 text-xs">
                    <span class="inline-flex items-center gap-2"><span class="m12-swatch is-done"></span>{{ $m('legend.done') }}</span>
                    <span class="inline-flex items-center gap-2"><span class="m12-swatch"></span>{{ $m('legend.not_started') }}</span>
                    <span class="inline-flex items-center gap-2"><span class="m12-swatch is-locked"></span>{{ $m('legend.locked') }}</span>
                    <span class="inline-flex items-center gap-2"><span class="m12-swatch is-optional"></span>{{ $m('legend.optional') }}</span>
                </div>
                <details class="border-t border-line px-6 py-3">
                    <summary class="cursor-pointer text-sm font-semibold text-primary-700">{{ $m('list_label') }}</summary>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach ($nodes as $node)
                            <li>
                                <span class="font-semibold">{{ $nodeLabel($node) }}</span>
                                <span class="text-muted bidi-ltr">({{ $node['code'] }})</span> — {{ $nodeState($node) }}
                                @if ($node['optional']) · {{ __('m12.readiness.optional') }} @endif
                                @if ($node['needs'] !== [])
                                    · {{ $m('needs', ['list' => collect($node['needs'])->map(fn ($k) => $m('nodes.' . $k))->implode('، ')]) }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            </section>

            <div class="mt-5 grid grid-cols-1 md:grid-cols-3 gap-5">
                <section class="sf-card border-amber-500/40 bg-amber-100/30 px-6 py-5">
                    <h2 class="text-base font-bold font-display">{{ $m('critical_title') }}</h2>
                    <p class="mt-2 text-xs text-muted leading-[1.8]">{{ $m('critical_body') }}</p>
                </section>
                <section class="sf-card px-6 py-5">
                    <h2 class="text-base font-bold font-display">{{ $m('not_dep_title') }}</h2>
                    <p class="mt-2 text-xs text-muted leading-[1.8]">{{ $m('not_dep_body') }}</p>
                </section>
                <section class="sf-card px-6 py-5">
                    <h2 class="text-base font-bold font-display">{{ $m('longest_title') }}</h2>
                    <p class="mt-2 text-xs text-muted leading-[1.8]">{{ $m('longest_body') }}</p>
                </section>
            </div>
        @endif
    </div>
</x-app-layout>
