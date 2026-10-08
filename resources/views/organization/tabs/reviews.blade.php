{{-- M06 S08 المراجعات (لوحة التصميم ص 35): مرشحات + قائمة المراجعات بالرد العام وطلب مراجعة المحتوى | ملخص التقييم · الرد والخصوصية --}}
@php
    $r = fn (string $key, array $x = []) => __('m06.reviews.' . $key, $x);
    $f = $reviewFilters;
    $url = fn (string $key, $value) => route('organization.index', array_filter(['tab' => 'reviews'] + array_merge($f, [$key => $value]), fn ($v) => $v !== null && $v !== ''));
    $branchOptions = $branchNames->filter(fn ($n, $id) => $scopeIds === null || in_array((int) $id, $scopeIds, true))->all();
    $ratingOptions = collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($n) => [$n => $r('stars', ['n' => $n])])->all();
    $hasFilters = $f['show'] || $f['branch'] || $f['rating'];
    $canActOn = fn ($review) => $canWrite && ($scopeIds === null || ($review->branch_id !== null && in_array((int) $review->branch_id, $scopeIds, true)));
    $chip = fn (?string $show, string $label, int $count) => '<a href="' . e($url('show', $show)) . '" class="sf-chip ' . ($f['show'] === $show ? 'sf-chip-active' : '') . '" aria-pressed="' . ($f['show'] === $show ? 'true' : 'false') . '">' . e($label) . ' <span class="sf-chip-count">' . e(Number::format($count)) . '</span></a>';
@endphp

<div class="flex flex-col lg:flex-row gap-5 items-start">
    <div class="flex-1 min-w-0 w-full">
        <section class="m06-card overflow-hidden">
            <div class="m06-info"><x-icon name="info" class="w-4 h-4 shrink-0" /><span class="grow">{{ $r('notice') }}</span></div>
            <div class="flex flex-wrap items-center gap-2 px-5 pt-4" role="group" aria-label="{{ __('messages.org.tabs.reviews') }}">
                {!! $chip(null, $r('all'), $reviewCounts['all']) !!}
                {!! $chip('unanswered', $r('unanswered'), $reviewCounts['unanswered']) !!}
                {!! $chip('flagged', $r('flagged'), $reviewCounts['flagged']) !!}
                @include('leads._filter_pill', ['key' => 'branch', 'label' => $r('branch'), 'options' => $branchOptions, 'current' => $f['branch'], 'url' => $url])
                @include('leads._filter_pill', ['key' => 'rating', 'label' => $r('rating'), 'options' => $ratingOptions, 'current' => $f['rating'], 'url' => $url])
            </div>

            @if ($reviewCounts['all'] === 0)
                <div class="m06-emp">
                    <x-icon name="spark" class="w-6 h-6 text-muted" />
                    <h3>{{ $r('empty_title') }}</h3>
                    <p>{{ $r('empty_body') }}</p>
                </div>
            @elseif ($reviewList->isEmpty())
                <div class="m06-emp">
                    <h3>{{ $r('filtered_empty') }}</h3>
                    <a href="{{ $tabUrl('reviews') }}" class="sf-btn sf-btn-secondary mt-1">{{ $r('clear') }}</a>
                </div>
            @else
                <ul class="px-5 pb-2">
                    @foreach ($reviewList as $review)
                        @php
                            $replyBag = $errors->getBag('m06_review_' . $review->id);
                            $flagBag = $errors->getBag('m06_flag_' . $review->id);
                            $can = $canActOn($review);
                            $when = $review->created_at?->translatedFormat('j F Y');
                        @endphp
                        <li class="py-4 border-b border-[#EEEBE4] last:border-b-0" x-data="{ replying: @js($replyBag->any()), flagging: @js($flagBag->any()) }">
                            <div class="flex flex-wrap items-center gap-2.5">
                                <span class="text-amber-500 tracking-wider" aria-label="{{ $ui('stars', ['rating' => $review->rating]) }}">{{ str_repeat('★', $review->rating) }}<span class="text-line" aria-hidden="true">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                                <span class="text-xs text-muted grow">{{ $when }} · {{ $review->branch?->name ?? $r('org_wide') }}</span>
                                <span class="m06-bd {{ $review->reply_text ? 'b-green' : 'b-amber' }}">{{ $review->reply_text ? $r('replied') : $r('no_reply') }}</span>
                                @if ($review->flagged_at || $review->status === 'pending')
                                    <span class="m06-bd b-blue" title="{{ $review->flagged_at ? $r('under_review_flagged') : $r('under_review_pending') }}">{{ $r('under_review') }}</span>
                                @endif
                                @if ($review->status === 'hidden')<span class="m06-bd b-gray" title="{{ $r('moderation_hint') }}">{{ $review->status_label }}</span>@endif
                            </div>
                            <p class="mt-2 text-sm leading-relaxed">{{ $review->comment ?: '—' }}</p>
                            @if ($review->reply_text)
                                <div class="mt-2.5 rounded-lg bg-[#FAF8F4] border border-[#EEEBE4] px-3.5 py-2.5">
                                    <div class="text-xs font-semibold">{{ $r('org_reply') }}</div>
                                    <p class="mt-1 text-sm">{{ $review->reply_text }}</p>
                                </div>
                            @endif
                            <div class="flex flex-wrap gap-2 mt-3">
                                <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="replying = !replying; flagging = false" :aria-expanded="replying" @disabled(! $can)
                                        @if (! $can) title="{{ $canWrite ? __('m06.branch_out_of_scope') : __('m06.no_write') }}" @endif
                                        aria-label="{{ $review->reply_text ? $r('edit_reply') : $r('reply') }}: {{ $when }}">{{ $review->reply_text ? $r('edit_reply') : $r('reply') }}</button>
                                @if ($review->flagged_at)
                                    <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" disabled title="{{ $r('already_flagged') }}">{{ $r('flag_sent', ['when' => \App\Services\OrgDraftService::when($review->flagged_at)]) }}</button>
                                @else
                                    <button type="button" class="sf-btn sf-btn-secondary m06-btn-s" @click="flagging = !flagging; replying = false" :aria-expanded="flagging" @disabled(! $can)
                                            @if (! $can) title="{{ $canWrite ? __('m06.branch_out_of_scope') : __('m06.no_write') }}" @endif>{{ $r('flag') }}</button>
                                @endif
                            </div>
                            @if ($can)
                                <form x-cloak x-show="replying" method="POST" action="{{ route('organization.reviews.reply', $review) }}" class="mt-3 m06-fld">
                                    @csrf
                                    <label for="rv-reply-{{ $review->id }}">{{ $r('reply_label') }}</label>
                                    <textarea id="rv-reply-{{ $review->id }}" name="reply" rows="3" required aria-describedby="rv-reply-h-{{ $review->id }}">{{ $replyBag->any() ? old('reply') : $review->reply_text }}</textarea>
                                    <div class="hint" id="rv-reply-h-{{ $review->id }}">{{ $r('reply_hint') }}</div>
                                    @if ($replyBag->any())<p class="mt-1 text-xs text-red-700">{{ $replyBag->first() }}</p>@endif
                                    <div class="flex justify-end gap-2 mt-2">
                                        <button type="button" class="sf-btn sf-btn-ghost m06-btn-s" @click="replying = false">{{ __('m06.cancel') }}</button>
                                        <button type="submit" class="sf-btn sf-btn-primary m06-btn-s">{{ __('m06.save') }}</button>
                                    </div>
                                </form>
                                @unless ($review->flagged_at)
                                    <form x-cloak x-show="flagging" method="POST" action="{{ route('organization.reviews.flag', $review) }}" class="mt-3 m06-fld">
                                        @csrf
                                        <label for="rv-flag-{{ $review->id }}">{{ $r('flag_reason') }}</label>
                                        <textarea id="rv-flag-{{ $review->id }}" name="reason" rows="2" required aria-describedby="rv-flag-h-{{ $review->id }}">{{ old('reason') }}</textarea>
                                        <div class="hint" id="rv-flag-h-{{ $review->id }}">{{ $r('flag_hint') }}</div>
                                        @if ($flagBag->any())<p class="mt-1 text-xs text-red-700">{{ $flagBag->first() }}</p>@endif
                                        <div class="flex justify-end gap-2 mt-2">
                                            <button type="button" class="sf-btn sf-btn-ghost m06-btn-s" @click="flagging = false">{{ __('m06.cancel') }}</button>
                                            <button type="submit" class="sf-btn sf-btn-primary m06-btn-s">{{ $r('send_flag') }}</button>
                                        </div>
                                    </form>
                                @endunless
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <aside class="w-full lg:w-[340px] shrink-0 flex flex-col gap-4">
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-rsum">
            <h2 id="m06-rsum" class="m06-title">{{ $r('summary_title') }}</h2>
            <div class="m06-row"><span class="k">{{ $r('avg') }}</span><span class="v">{{ $reviewSummary['avg'] ? $r('avg_value', ['avg' => Number::format($reviewSummary['avg'], 1)]) : '—' }}</span></div>
            <p class="m06-note -mt-1 mb-1">{{ $r('avg_basis', ['shown' => Number::format($reviewSummary['shown']), 'total' => Number::format($reviewSummary['total'])]) }}</p>
            <div class="m06-row"><span class="k">{{ $r('count') }}</span><span class="v">{{ Number::format($reviewSummary['total']) }}</span></div>
            <div class="m06-row"><span class="k">{{ $r('unanswered_count') }}</span><span class="v">{{ Number::format($reviewSummary['unanswered']) }}</span></div>
            <p class="m06-note">{{ $r('summary_note') }}</p>
        </section>
        <section class="m06-card px-5 py-[18px]" aria-labelledby="m06-rpriv">
            <h2 id="m06-rpriv" class="m06-title">{{ $r('privacy_title') }}</h2>
            <p class="m06-note">{{ $r('privacy_note') }}</p>
            @if ($canModule['M02'])
                <a href="{{ route('leads.index') }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ $r('open_lead') }}</a>
            @else
                <button type="button" class="sf-btn sf-btn-secondary w-full mt-3" disabled title="{{ __('m06.no_module', ['module' => __('messages.module.M02')]) }}">{{ $r('open_lead') }}</button>
            @endif
        </section>
    </aside>
</div>
