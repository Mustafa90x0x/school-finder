{{--
    M10 S03 الخطط والتغيير (ص 59). البطاقات من الخطط الفعّالة المتاحة للمؤسسة؛ «معاينة التغيير» تعرض أثر الخطة المختارة
    قبل أي تنفيذ؛ التأكيد ينفّذ لصاحب التفويض المالي (m10.record) أو يحفظ طلباً معلقاً لغيره.
--}}
@php
    $currentPlanId = $subscription?->plan_id;
    $currentPeriod = $subscription?->period ?? 'monthly';
    $period = $preview['period'] ?? request('period', $currentPeriod);
    $period = in_array($period, ['monthly', 'annual'], true) ? $period : 'monthly';
    $lim = fn ($v) => $v === null ? __('m09m10.common.unlimited') : Number::format($v);
@endphp
<div class="flex flex-col xl:flex-row gap-5 items-start pt-5">
    <div class="flex-1 min-w-0 w-full flex flex-col gap-4">
        <section class="sf-card overflow-hidden" aria-labelledby="m10-plans-h">
            <h2 id="m10-plans-h" class="sr-only">{{ __('messages.subscription.tabs.plans') }}</h2>
            <x-m09m10.strip>
                {{ __('m09m10.plans.strip') }}
                <x-slot name="action">
                    <form method="GET" action="{{ route('subscription.index') }}" class="flex items-center gap-2" x-data>
                        <input type="hidden" name="tab" value="plans">
                        @if (request('preview'))<input type="hidden" name="preview" value="{{ (int) request('preview') }}">@endif
                        <label for="m10-period" class="text-xs text-muted whitespace-nowrap">{{ __('m09m10.plans.period') }}</label>
                        <select id="m10-period" name="period" class="sf-input !min-h-8 !py-1 text-xs" @change="$el.form.submit()">
                            @foreach (['monthly', 'annual'] as $p)
                                <option value="{{ $p }}" @selected($period === $p)>{{ __('m09m10.billing.periods.'.$p) }}</option>
                            @endforeach
                        </select>
                    </form>
                </x-slot>
            </x-m09m10.strip>
            @if ($plans->isEmpty())
                <x-state-empty icon="grid" :title="__('m09m10.plans.empty_title')" :hint="__('m09m10.plans.empty_hint')" />
            @else
                <div class="grid gap-4 p-5 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($plans as $plan)
                        @php
                            $isCurrent = $plan->id === $currentPlanId && $subscription && in_array($subscription->status, ['trialing', 'active', 'past_due'], true);
                            $samePeriod = $isCurrent && $currentPeriod === $period;
                            $price = $period === 'annual' ? $plan->price_annual : $plan->price_monthly;
                            $selected = ($preview['target']->id ?? null) === $plan->id;
                        @endphp
                        <article @class(['rounded-[14px] border p-5 flex flex-col gap-2', 'border-primary-600 bg-primary-50/50' => $isCurrent, 'border-line' => ! $isCurrent, 'ring-2 ring-ink/20' => $selected])>
                            {{-- رأس بارتفاع ثابت: شارة «الحالية» في السطر نفسه فلا تدفع السعر إلى أسفل. --}}
                            <div class="flex items-center justify-between gap-2 min-h-[26px]">
                                <span class="sf-badge badge-gray whitespace-nowrap">{{ $plan->display_name }}</span>
                                @if ($isCurrent)<span class="sf-badge badge-teal whitespace-nowrap">{{ __('m09m10.plans.current') }}</span>@endif
                            </div>
                            <div class="font-display text-[24px] font-semibold whitespace-nowrap">{{ \App\Support\M09M10\Display::money($price, $plan->currency) }}</div>
                            <div class="text-xs text-muted">{{ __('m09m10.billing.per_period.'.$period) }}</div>
                            <div class="text-xs text-muted">{{ ! empty($plan->features) ? implode(' · ', $plan->features) : __('m09m10.plans.features_from_plan') }}</div>
                            <div class="text-xs text-muted">{{ __('m09m10.plans.limits_summary', ['users' => $lim($plan->max_users), 'branches' => $lim($plan->max_branches)]) }}</div>
                            <div class="mt-auto pt-2">
                                @if ($samePeriod)
                                    {{-- «خطتك الحالية» زر بإطار كما في التصميم؛ لا إجراء له (سببه لقارئ الشاشة). --}}
                                    <button type="button" class="sf-btn sf-btn-secondary w-full cursor-default" aria-disabled="true" aria-describedby="m10-same-{{ $plan->id }}">{{ __('m09m10.plans.your_plan') }}</button>
                                    <span id="m10-same-{{ $plan->id }}" class="sr-only">{{ __('m09m10.plans.same_reason') }}</span>
                                @else
                                    <a href="{{ route('subscription.index', ['tab' => 'plans', 'preview' => $plan->id, 'period' => $period]) }}#preview"
                                       @class(['sf-btn w-full', 'sf-btn-primary' => ($plan->price_monthly > ($subscription?->plan?->price_monthly ?? 0)), 'sf-btn-secondary' => ! ($plan->price_monthly > ($subscription?->plan?->price_monthly ?? 0))])>
                                        {{ ($plan->price_monthly > ($subscription?->plan?->price_monthly ?? 0)) ? __('m09m10.plans.preview_change') : __('m09m10.plans.request_change') }}
                                    </a>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- معاينة التغيير --}}
        <section id="preview" class="sf-card px-5 py-[18px]" aria-labelledby="m10-preview-h">
            <h2 id="m10-preview-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.plans.preview_title') }}{{ $preview ? ' · '.$preview['target']->display_name : '' }}</h2>
            @if (! $preview)
                <x-m09m10.kv :k="__('m09m10.plans.effective')" :muted="true">{{ __('m09m10.plans.effective_pending') }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.cost')" :muted="true">{{ __('m09m10.plans.cost_pending') }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.features_effect')">{{ __('m09m10.plans.preview_pick') }}</x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.saved_work')">{{ __('m09m10.plans.saved_work_v') }}</x-m09m10.kv>
            @else
                <x-m09m10.kv :k="__('m09m10.plans.effective')">{{ __('m09m10.plans.effective_v') }} <span class="block text-xs font-normal text-muted">{{ __('m09m10.plans.effective_pending') }}</span></x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.cost')">
                    <span class="whitespace-nowrap">{{ \App\Support\M09M10\Display::money($preview['price'], $preview['currency']) }}</span> {{ __('m09m10.billing.per_period.'.$preview['period']) }}
                    <span class="block text-xs font-normal text-muted">{{ __('m09m10.plans.cost_pending') }}</span>
                </x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.features_effect')">
                    @if ($preview['features_added'])<span class="block text-green-700">{{ __('m09m10.plans.features_added', ['items' => implode('، ', $preview['features_added'])]) }}</span>@endif
                    @if ($preview['features_removed'])<span class="block text-red-700">{{ __('m09m10.plans.features_removed', ['items' => implode('، ', $preview['features_removed'])]) }}</span>@endif
                    @if (! $preview['features_added'] && ! $preview['features_removed']){{ __('m09m10.plans.features_same') }}@endif
                </x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.limits_effect')">
                    @forelse ($preview['limits'] as $l)
                        <span @class(['block', 'text-red-700' => $l['over_after']])>
                            {{ __('m09m10.plans.limit_line', ['label' => __('messages.subscription.usage_labels.'.$l['key']), 'from' => $lim($l['current']), 'to' => $lim($l['next']), 'used' => Number::format($l['used'])]) }}
                            @if ($l['over_after']) — {{ __('m09m10.plans.limit_over') }}@endif
                        </span>
                    @empty
                        {{ __('m09m10.plans.features_same') }}
                    @endforelse
                </x-m09m10.kv>
                <x-m09m10.kv :k="__('m09m10.plans.saved_work')">{{ __('m09m10.plans.saved_work_v') }}</x-m09m10.kv>

                @if ($preview['is_current'])
                    <p class="mt-3 text-xs text-muted">{{ __('m09m10.plans.same_reason') }}</p>
                @elseif ($preview['pending'])
                    <p class="mt-3 text-xs text-amber-700">{{ __('m09m10.plans.pending_block') }}</p>
                @else
                    <form method="POST" action="{{ route('subscription.change_requests.store') }}" class="mt-4 space-y-3">
                        @csrf
                        <input type="hidden" name="plan_id" value="{{ $preview['target']->id }}">
                        <input type="hidden" name="period" value="{{ $preview['period'] }}">
                        <x-form-field name="note" :label="__('m09m10.plans.note')" maxlength="500" />
                        @unless ($preview['can_confirm'])
                            <p class="text-xs text-muted">{{ __('m09m10.plans.request_hint') }}</p>
                        @endunless
                        <button type="submit" class="sf-btn sf-btn-primary">{{ $preview['can_confirm'] ? __('m09m10.plans.confirm_apply') : __('m09m10.plans.confirm_request') }}</button>
                    </form>
                @endif
            @endif
            <x-m09m10.note>{{ __('m09m10.plans.preview_note') }}</x-m09m10.note>
        </section>

        @if ($recentRequests->isNotEmpty())
            <section id="requests" class="sf-card px-5 py-[18px]" aria-labelledby="m10-req-h">
                <h2 id="m10-req-h" class="font-display text-[15px] font-semibold">{{ __('m09m10.plans.requests_title') }}</h2>
                @foreach ($recentRequests as $r)
                    <div class="flex flex-wrap items-center justify-between gap-3 py-2.5 border-b border-[#EEEBE4] text-[13px]">
                        <div>
                            <span class="font-semibold">{{ __('m09m10.plans.request_line', ['from' => $r->fromPlan?->display_name ?? '—', 'to' => $r->toPlan?->display_name ?? '—', 'period' => __('m09m10.billing.periods.'.$r->period), 'by' => $r->requester?->name ?? '—']) }}</span>
                            <span class="text-xs text-muted"> · {{ $r->created_at?->translatedFormat('j F H:i') }}</span>
                            @if ($r->note)<div class="text-xs text-muted">{{ $r->note }}</div>@endif
                            @if ($r->decision_reason)<div class="text-xs text-muted">{{ __('m09m10.common.reason') }}: {{ $r->decision_reason }}</div>@endif
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="sf-badge badge-{{ ['pending' => 'amber', 'applied' => 'green', 'rejected' => 'red', 'canceled' => 'gray'][$r->status] }}">{{ __('m09m10.plans.request_statuses.'.$r->status) }}</span>
                            @if ($r->status === 'pending')
                                @if ($canFinance)
                                    <form method="POST" action="{{ route('subscription.change_requests.decide', [$r, 'approve']) }}">@csrf<button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m09m10.plans.approve') }}</button></form>
                                    <form method="POST" action="{{ route('subscription.change_requests.decide', [$r, 'reject']) }}" class="flex items-center gap-1">@csrf
                                        <label class="sr-only" for="rej-{{ $r->id }}">{{ __('m09m10.plans.reject_reason') }}</label>
                                        <input id="rej-{{ $r->id }}" name="reason" required maxlength="500" class="sf-input !min-h-8 !py-1 text-xs w-36" placeholder="{{ __('m09m10.plans.reject_reason') }}">
                                        <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('m09m10.plans.reject') }}</button>
                                    </form>
                                @endif
                                @if ($canFinance || $r->requested_by === auth()->id())
                                    <form method="POST" action="{{ route('subscription.change_requests.decide', [$r, 'cancel']) }}">@csrf<button type="submit" class="sf-btn sf-btn-ghost sf-btn-sm">{{ __('m09m10.plans.withdraw') }}</button></form>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </section>
        @endif
    </div>

    <aside class="w-full xl:w-[340px] shrink-0 flex flex-col gap-4" aria-label="{{ __('m09m10.common.rules') }}">
        <x-m09m10.side-card :title="__('m09m10.plans.side.owner_title')">
            <x-m09m10.kv :k="__('m09m10.plans.side.view')">{{ __('m09m10.plans.side.view_v') }}</x-m09m10.kv>
            <x-m09m10.kv :k="__('m09m10.plans.side.confirm')">{{ __('m09m10.plans.side.confirm_v') }}</x-m09m10.kv>
            <x-m09m10.note>{{ __('m09m10.plans.side.owner_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
        <x-m09m10.side-card :title="__('m09m10.plans.side.separation_title')">
            <x-m09m10.note>{{ __('m09m10.plans.side.separation_note') }}</x-m09m10.note>
        </x-m09m10.side-card>
    </aside>
</div>
