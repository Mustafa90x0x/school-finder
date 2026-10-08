{{--
    M05 S02 حجوزات المقاعد (لوحة التصميم ص 25).
    لا حجز بلا طلب. الفعّال يخصم مقعداً من المتاح؛ المتحوّل إلى تسجيل لا يخصم شيئاً (مقعده مستهلك بالتسجيل)؛
    المنتهي والمُلغى أعادا المقعد إلى السعة دون إلغاء القرار.
--}}
@php
    $view = in_array(request('view'), \App\Services\SeatScreenService::HOLD_VIEWS, true) ? request('view') : 'all';
    $badge = ['active' => 'teal', 'converted' => 'green', 'expired' => 'gray', 'released' => 'red'];
    $viewUrl = fn ($v) => route('seats.index', array_filter(['tab' => 'reservations', 'view' => $v === 'all' ? null : $v, 'year' => request('year'), 'branch' => request('branch'), 'stage' => request('stage')]));
    $policy = __('m05.holds.policy', ['days' => \App\Support\ArabicCount::days($holds['holdDays']), 'max' => \App\Support\ArabicCount::times($holds['extMax']), 'ext' => \App\Support\ArabicCount::days($holds['extDays'])]);
    $isDefault = $view === 'all' && ! $hasFilters;
@endphp

<nav class="flex flex-wrap gap-2" role="group" aria-label="{{ __('m05.holds.views_label') }}">
    @foreach (\App\Services\SeatScreenService::HOLD_VIEWS as $v)
        <a href="{{ $viewUrl($v) }}" class="sf-status-chip {{ $view === $v ? 'is-on' : '' }}" aria-pressed="{{ $view === $v ? 'true' : 'false' }}">
            {{ __('m05.holds.views.'.$v) }} <span class="sf-status-count">{{ $holds['views'][$v] }}</span>
        </a>
    @endforeach
</nav>

@include('seats.m05._filters', ['show' => ['branch', 'year', 'stage'], 'countText' => $policy])

@if ($holds['total'] === 0 && ! $hasFilters)
    <section class="sf-card">
        <x-state-empty icon="lock" :title="__('m05.holds.empty_title')" :hint="__('m05.holds.empty_hint')">
            <x-slot name="actions">
                <a href="{{ route('applications.index', ['tab' => 'decisions']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m05.holds.open_decisions') }}</a>
            </x-slot>
        </x-state-empty>
    </section>
@elseif ($holds['total'] === 0)
    <section class="sf-card">
        <x-state-filtered-empty icon="filter" :title="__('m05.state.nores_title')" :hint="__('m05.state.nores_hint')">
            <x-slot name="actions">
                <a href="{{ route('seats.index', ['tab' => 'reservations']) }}" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
            </x-slot>
        </x-state-filtered-empty>
    </section>
@else
    <div class="sf-card bg-[#F4F1EA] px-5 py-3 flex items-center gap-3">
        <x-icon name="info" class="w-4 h-4 text-muted" />
        <span class="text-xs font-semibold">{{ __('m05.holds.deduct_line', ['active' => $holds['active'], 'converted' => $holds['converted']]) }}</span>
    </div>

    <section class="sf-card overflow-hidden !p-0" x-data>
        <div class="overflow-x-auto">
            <table class="sf-table w-full text-sm">
                <thead>
                    <tr>
                        <th class="text-right">{{ __('m05.holds.col_no') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_app') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_student') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_seat') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_start') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_end') }}</th>
                        <th class="text-right">{{ __('m05.holds.col_state') }}</th>
                    </tr>
                </thead>
                @forelse ($holds['rows'] as $row)
                    @php
                        $h = $row['hold'];
                        $app = $h->application;
                        $acts = $row['actions'];
                        if (! $canRecord) {
                            foreach (['extend', 'convert', 'release'] as $k) {
                                $acts[$k] = ['allowed' => false, 'reason' => __('m05.why.no_record')];
                            }
                        }
                        $labels = ['extend' => __('m05.holds.act.extend'), 'convert' => __('m05.holds.act.convert'), 'release' => __('m05.holds.act.release')];
                        $blocked = collect($acts)->filter(fn ($a) => ! $a['allowed'])->map(fn ($a, $k) => $labels[$k].': '.$a['reason'])->implode(' · ');
                        $line = match ($h->status) {
                            'active' => __('m05.holds.line.active').($h->extension_count ? ' · '.__('m05.holds.line.extended') : ''),
                            'converted' => __('m05.holds.line.converted', ['no' => $h->registration_number ?? '—', 'date' => \App\Support\M05Date::format($h->converted_at)]),
                            'released' => __('m05.holds.line.released', ['reason' => $h->release_reason]),
                            default => __('m05.holds.line.expired'),
                        };
                    @endphp
                    <tbody id="hold-{{ $h->id }}" class="border-b border-[#EEEBE4] scroll-mt-24 target:bg-primary-50">
                        <tr class="!border-0">
                            <td class="!border-0 !pb-1 whitespace-nowrap"><span class="bidi-ltr font-semibold">{{ $h->number }}</span></td>
                            <td class="!border-0 !pb-1 whitespace-nowrap">
                                @if ($app)
                                    <a href="{{ route('applications.show', $app) }}" class="bidi-ltr text-primary-700 underline">{{ $app->reference }}</a>
                                @endif
                            </td>
                            <td class="!border-0 !pb-1 font-medium whitespace-nowrap">{{ $app?->full_name }}</td>
                            <td class="!border-0 !pb-1 min-w-[14rem]">
                                {{ $h->grade }} · {{ $h->branch?->name }}
                                @if ($row['capacity'])
                                    <div class="text-xs text-muted">{{ __('m05.holds.free_line', ['grade' => $h->grade, 'free' => $row['capacity']['available'], 'cap' => $row['capacity']['approved']]) }}</div>
                                @else
                                    <div class="text-xs text-muted">{{ __('m05.holds.no_capacity_line') }}</div>
                                @endif
                            </td>
                            <td class="!border-0 !pb-1 whitespace-nowrap">{{ \App\Support\M05Date::format($h->starts_at) }}</td>
                            <td class="!border-0 !pb-1 whitespace-nowrap">
                                {{ \App\Support\M05Date::format($h->ends_at) }}
                                @if ($h->extension_count > 0)
                                    <div class="text-xs text-amber-800 mt-0.5">{{ __('m05.holds.was_until', ['date' => \App\Support\M05Date::format($h->original_ends_at)]) }}</div>
                                @endif
                            </td>
                            <td class="!border-0 !pb-1">
                                <x-badge :color="$badge[$h->status] ?? 'gray'">{{ __('m05.holds.status.'.$h->status) }}</x-badge>
                                <div class="text-xs text-muted mt-1 leading-relaxed">{{ $line }}</div>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="7" class="!pt-1 !pb-3">
                                <div class="flex flex-wrap gap-2">
                                    @if ($app)
                                        <a href="{{ route('applications.show', $app) }}" class="sf-btn sf-btn-secondary">{{ __('m05.holds.act.open') }}</a>
                                    @endif
                                    <button type="button" class="sf-btn sf-btn-secondary"
                                            @if (! $acts['extend']['allowed']) disabled title="{{ $acts['extend']['reason'] }}" @endif
                                            @click="$dispatch('sf-m05-hold-reason', { kind: 'extend', no: @js($h->number), url: @js(route('seats.holds.extend', $h)) })">{{ $labels['extend'] }}</button>
                                    <button type="button" class="sf-btn {{ $acts['convert']['allowed'] ? 'sf-btn-primary' : 'sf-btn-secondary' }}"
                                            @if (! $acts['convert']['allowed']) disabled title="{{ $acts['convert']['reason'] }}" @endif
                                            @click="$dispatch('sf-m05-hold-convert', { no: @js($h->number), url: @js(route('seats.holds.convert', $h)) })">{{ $labels['convert'] }}</button>
                                    <button type="button" class="sf-btn sf-btn-secondary"
                                            @if (! $acts['release']['allowed']) disabled title="{{ $acts['release']['reason'] }}" @endif
                                            @click="$dispatch('sf-m05-hold-reason', { kind: 'release', no: @js($h->number), url: @js(route('seats.holds.release', $h)) })">{{ $labels['release'] }}</button>
                                </div>
                                @if ($blocked !== '')
                                    <div class="text-xs text-muted mt-1.5">{{ __('m05.blocked_prefix') }} {{ $blocked }}</div>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr><td colspan="7">
                            <x-state-empty icon="lock" :title="__('m05.holds.view_empty_title')" :hint="__('m05.holds.view_empty_hint')" class="!py-8" />
                        </td></tr>
                    </tbody>
                @endforelse
            </table>
        </div>
        <div class="flex items-center justify-between px-4 py-3 border-t border-line">
            <span class="text-xs text-muted">{{ __('m05.holds.count', ['shown' => $holds['rows']->count(), 'total' => $holds['total']]) }}</span>
            @if ($isDefault)
                <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m05.holds.why.reset') }}">{{ __('m05.holds.reset') }}</button>
            @else
                <a href="{{ route('seats.index', ['tab' => 'reservations']) }}" class="sf-btn sf-btn-secondary">{{ __('m05.holds.reset') }}</a>
            @endif
        </div>
    </section>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.holds.src_title') }}</h2>
        @foreach ([
            __('m05.holds.src_pipeline') => $holds['pipeline'],
            __('m05.holds.src_offers') => $holds['total'],
            __('m05.holds.src_active') => $holds['active'],
            __('m05.holds.src_converted') => $holds['converted'],
        ] as $k => $v)
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ $k }}</span><span class="font-medium bidi-ltr">{{ $v }}</span></div>
        @endforeach
        <p class="text-xs text-muted mt-2 leading-7">{{ __('m05.holds.src_note') }}</p>
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.holds.rules_title') }}</h2>
        @foreach ([
            __('m05.holds.rule_duration') => __('m05.holds.rule_duration_v', ['days' => \App\Support\ArabicCount::days($holds['holdDays'])]),
            __('m05.holds.rule_extension') => __('m05.holds.rule_extension_v', ['max' => \App\Support\ArabicCount::times($holds['extMax']), 'days' => \App\Support\ArabicCount::days($holds['extDays'])]),
            __('m05.holds.rule_release') => $holds['autoRelease'] ? __('m05.holds.rule_release_auto') : __('m05.holds.rule_release_manual'),
        ] as $k => $v)
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ $k }}</span><span class="font-medium text-left">{{ $v }}</span></div>
        @endforeach
        <p class="text-xs text-muted mt-2 leading-7">{{ __('m05.holds.rules_note') }}</p>
        @if (\Illuminate\Support\Facades\Route::has('settings.index'))
            <a href="{{ route('settings.index', ['tab' => 'enrollment']) }}" class="sf-btn sf-btn-secondary mt-2">{{ __('m05.holds.open_rules') }}</a>
        @endif
    </section>
    <section class="sf-card px-5 py-4">
        <h2 class="font-display text-sm font-semibold mb-2">{{ __('m05.holds.effect_title') }}</h2>
        @foreach (['extend', 'convert', 'release'] as $k)
            <div class="flex gap-2 py-1.5 border-b border-[#F0EDE6] text-[13px]"><span class="text-muted flex-1">{{ __('m05.holds.act.'.$k) }}</span><span class="font-medium text-left">{{ __('m05.holds.effect.'.$k) }}</span></div>
        @endforeach
        <a href="{{ route('seats.index', array_filter(['tab' => 'capacity', 'year' => request('year')])) }}" class="sf-btn sf-btn-secondary mt-2">{{ __('m05.holds.open_matrix') }}</a>
    </section>
</div>

{{-- حوار: تمديد / تحرير بسبب مكتوب --}}
<div x-data="{ open: false, kind: 'extend', no: '', url: '' }" x-cloak
     x-on:sf-m05-hold-reason.window="open = true; kind = $event.detail.kind; no = $event.detail.no; url = $event.detail.url">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-hr-title">
            <form method="POST" :action="url" class="p-5">
                @csrf
                <h2 id="m05-hr-title" class="text-sm font-semibold font-display mb-1"
                    x-text="(kind === 'extend' ? @js(__('m05.holds.act.extend')) : @js(__('m05.holds.act.release'))) + ' · ' + no"></h2>
                <p class="text-xs text-muted mb-3" x-text="kind === 'extend' ? @js(__('m05.holds.extend_hint', ['days' => \App\Support\ArabicCount::days($holds['extDays']), 'max' => \App\Support\ArabicCount::times($holds['extMax'])])) : @js(__('m05.holds.release_hint'))"></p>
                <label for="m05-hr-reason" class="sf-label">{{ __('m05.holds.reason') }} *</label>
                <textarea id="m05-hr-reason" name="reason" rows="3" class="sf-input w-full" required minlength="3" maxlength="500"></textarea>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary" x-text="kind === 'extend' ? @js(__('m05.holds.act.extend')) : @js(__('m05.holds.act.release'))"></button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- حوار: إتمام التسجيل --}}
<div x-data="{ open: false, no: '', url: '' }" x-cloak x-on:sf-m05-hold-convert.window="open = true; no = $event.detail.no; url = $event.detail.url">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-hc-title">
            <form method="POST" :action="url" class="p-5">
                @csrf
                <h2 id="m05-hc-title" class="text-sm font-semibold font-display mb-1" x-text="@js(__('m05.holds.act.convert')) + ' · ' + no"></h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.holds.convert_hint') }}</p>
                <label for="m05-hc-no" class="sf-label">{{ __('messages.seats.field_registration_number') }}</label>
                <input id="m05-hc-no" name="registration_number" class="sf-input w-full bidi-ltr" maxlength="40" placeholder="{{ __('m05.holds.reg_auto') }}">
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.holds.act.convert') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- حوار: حجز مقعد لطلب مقبول بلا حجز فعّال --}}
@if ($canRecord && $holds['holdable']->isNotEmpty())
<div x-data="{ open: false }" x-cloak x-on:sf-m05-hold-new.window="open = true">
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m05-hn-title">
            <form method="POST" action="{{ route('seats.holds.store') }}" class="p-5">
                @csrf
                <h2 id="m05-hn-title" class="text-sm font-semibold font-display mb-1">{{ __('m05.holds.new') }}</h2>
                <p class="text-xs text-muted mb-3">{{ __('m05.holds.new_hint', ['days' => \App\Support\ArabicCount::days($holds['holdDays'])]) }}</p>
                <label for="m05-hn-app" class="sf-label">{{ __('m05.holds.col_app') }} *</label>
                <select id="m05-hn-app" name="application_id" class="sf-input w-full" required>
                    @foreach ($holds['holdable'] as $a)
                        <option value="{{ $a->id }}">{{ $a->reference }} · {{ $a->full_name }} · {{ $a->grade }}</option>
                    @endforeach
                </select>
                <div class="flex justify-end gap-2 mt-4">
                    <button type="button" class="sf-btn sf-btn-ghost" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m05.holds.new') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif
