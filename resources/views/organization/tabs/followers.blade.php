{{-- M06 S09 المتابعون (لوحة التصميم ص 36): أرقام مجمعة فقط — الإجمالي والنمو الشهري وإشارات الاهتمام | من المتابع إلى الفرصة · جمهور الحملة --}}
@php
    $fl = fn (string $key, array $x = []) => __('m06.followers.' . $key, $x);
    $ins = $followerInsights;
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="m06-card overflow-hidden">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $fl('notice') }}</span></div>
            @if ($ins['total'] === 0)
                <div class="m06-emp">
                    <x-icon name="users" class="w-6 h-6 text-muted" />
                    <h3>{{ $fl('empty_title') }}</h3>
                    <p>{{ $fl('empty_body') }}</p>
                </div>
            @else
                <div class="flex items-end justify-between gap-3 px-5 pt-5">
                    <div>
                        <span class="text-xs text-muted">{{ $fl('total') }}</span>
                        <div class="font-display text-[30px] font-semibold leading-tight">{{ Number::format($ins['total']) }}</div>
                    </div>
                    <span class="m06-bd b-green">{{ $fl('recent', ['count' => Number::format($ins['recent']), 'days' => $ins['recent_days']]) }}</span>
                </div>
                <figure class="px-5 pt-6 pb-5" aria-label="{{ $fl('chart_label') }}">
                    <div class="flex items-end gap-3 h-[150px]" role="list">
                        @foreach ($ins['series'] as $point)
                            @php $h = max(4, (int) round($point['count'] / $ins['max'] * 120)); @endphp
                            <div class="flex-1 flex flex-col items-center justify-end gap-1.5 h-full" role="listitem" aria-label="{{ $point['label'] }}: {{ $point['count'] }}">
                                <span class="font-display text-xs font-semibold">{{ Number::format($point['count']) }}</span>
                                <div class="w-full rounded-t bg-primary" style="height: {{ $h }}px"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex gap-3 mt-2" aria-hidden="true">
                        @foreach ($ins['series'] as $point)
                            <span class="flex-1 text-center text-xs text-muted">{{ $point['label'] }}</span>
                        @endforeach
                    </div>
                </figure>
            @endif
        </section>

        @if ($ins['total'] > 0)
            <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-interest">
                <h2 id="m06-interest" class="m06-title">{{ $fl('interest_title') }}</h2>
                @forelse ($ins['stages'] as $stage)
                    <div class="m06-row"><span class="k">{{ __('messages.org.stages.' . $stage['stage']) }}</span><span class="v">{{ Number::format($stage['percent']) }}٪</span></div>
                @empty
                    @if ($ins['branches']->isEmpty())<p class="mt-2 text-sm text-muted">{{ $fl('no_signals') }}</p>@endif
                @endforelse
                @if ($ins['branches']->isNotEmpty())
                    <div class="m06-row"><span class="k">{{ $fl('top_branches') }}</span><span class="v">{{ $ins['branches']->map(fn ($b) => $b['name'] . ' ' . Number::format($b['percent']) . '٪')->implode(' · ') }}</span></div>
                @endif
                <p class="m06-note">{{ $fl('interest_note') }}</p>
            </section>
        @endif
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-tolead">
            <h2 id="m06-tolead" class="m06-title">{{ $fl('to_lead_title') }}</h2>
            <p class="m06-note">{{ $fl('to_lead_note') }}</p>
            @if ($canModule['M02'])
                <a href="{{ route('leads.index') }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ $fl('open_leads') }}</a>
            @else
                <button type="button" class="sf-btn sf-btn-secondary w-full mt-3" disabled title="{{ __('m06.no_module', ['module' => __('messages.module.M02')]) }}">{{ $fl('open_leads') }}</button>
            @endif
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-aud">
            <h2 id="m06-aud" class="m06-title">{{ $fl('audience_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $fl('audience_available') }}</span><span class="v text-muted">{{ $fl('audience_value') }}</span></div>
            <p class="m06-note">{{ $fl('audience_note') }}</p>
        </section>
    </aside>
</div>
