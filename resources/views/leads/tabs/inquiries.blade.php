{{--
    M02 — الاستفسارات (PDF ص 5). محوران لا محور: الحالة (جديد/قيد المعالجة/تم الرد/مغلق) تُضبط بإجراء،
    والانتظار (الردّ علينا / بانتظار ولي الأمر) يُشتق من اتجاه آخر كلام. وحالة التسليم محور ثالث:
    «فشل التسليم» لا يساوي ردّاً، ويظهر منفصلاً عن الانتظار. الصف المختار هو ما تعرضه لوحة المحادثة.
--}}
@php
    $query = request()->except(['page', 'inquiry']);
    $viewUrl = fn (string $v) => route('leads.index', array_filter(array_merge(request()->except(['page', 'inquiry', 'view']), ['tab' => 'inquiries', 'view' => $v === 'open' ? null : $v])));
    $filterUrl = fn (string $key, $value) => route('leads.index', array_filter(array_merge($query, [$key => $value]), fn ($v) => $v !== null && $v !== ''));
    $selectUrl = fn ($row) => route('leads.index', array_merge(request()->except('inquiry'), ['inquiry' => $row->id]));
    $fmt = fn ($at) => $at === null ? '—' : ($at->isToday() ? __('m02.overview.today_at', ['time' => $at->format('H:i')]) : ($at->isYesterday() ? __('m02.overview.yesterday_at', ['time' => $at->format('H:i')]) : $at->translatedFormat('j F H:i')));
@endphp

<nav class="flex flex-wrap gap-1.5" aria-label="{{ __('m02.inquiries.views_label') }}">
    @foreach (\App\Services\LeadListService::INQUIRY_VIEWS as $v)
        <a href="{{ $viewUrl($v) }}" class="sf-chip {{ $iview === $v ? 'sf-chip-active' : '' }}" @if ($iview === $v) aria-current="true" @endif>
            {{ __('m02.inquiries.views.'.$v) }}
            <span class="sf-tab-count">{{ Number::format($inquiryCounters[$v]) }}</span>
        </a>
    @endforeach
</nav>

<div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('messages.leads.list.filters_label') }}">
    @include('leads._filter_pill', ['key' => 'channel', 'label' => __('m02.inquiries.cols.channel'), 'current' => request('channel'), 'url' => $filterUrl,
        'options' => collect(config('schoolfinder.opportunity.channels'))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.'.$c)])->all()])
    @include('leads._filter_pill', ['key' => 'status', 'label' => __('m02.inquiries.delivery'), 'current' => $filters['status'] ?? null, 'url' => $filterUrl,
        'options' => collect(\App\Services\InquiryService::deliveryStatuses())->mapWithKeys(fn ($s) => [$s => __('messages.leads.inquiry_statuses.'.$s)])->all()])
    @include('leads._filter_pill', ['key' => 'received', 'label' => __('m01m02.inbox.f_date'), 'current' => request('received'), 'url' => $filterUrl,
        'options' => \App\Support\M01M02\Periods::options()])
    @include('leads._filter_pill', ['key' => 'assignee', 'label' => __('m02.inquiries.cols.assignee'), 'current' => $filters['assignee'] ?? null, 'url' => $filterUrl,
        'options' => ['none' => __('messages.leads.list.unassigned')] + $team->pluck('name', 'id')->all()])
    @include('leads._filter_pill', ['key' => 'branch', 'label' => __('messages.leads.list.f_branch'), 'current' => $filters['branch'] ?? null, 'url' => $filterUrl,
        'options' => $branches->pluck('name', 'id')->all()])
    <form method="GET" action="{{ route('leads.index') }}" class="sf-filter-pill !py-0 !pe-1">
        @foreach (collect($query)->except('search') as $k => $v)
            @if (! is_array($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif
        @endforeach
        <x-icon name="search" class="w-3.5 h-3.5 text-muted" />
        <input type="search" name="search" value="{{ $search }}" class="w-36 border-0 bg-transparent p-0 text-[0.8125rem] focus:ring-0"
               placeholder="{{ __('messages.leads.search_placeholder') }}" aria-label="{{ __('messages.common.search') }}">
    </form>
    <span class="ms-auto text-sm text-muted" role="status">{{ __('m02.inquiries.count', ['count' => Number::format($inquiryRows->total())]) }}</span>
</div>
<div class="sf-card px-5 py-3 flex items-start gap-3 text-xs text-muted leading-relaxed">
    <x-icon name="info" class="w-4 h-4 shrink-0 mt-0.5" />
    <p>{!! __('m01m02.inbox.note') !!}</p>
</div>

<div class="space-y-4">
    <div class="sf-card overflow-hidden min-w-0">
        @if ($inquiryRows->isEmpty())
            @if ($hasFilters || $iview !== 'open')
                <x-state-filtered-empty icon="filter">
                    <x-slot name="actions">
                        <a href="{{ route('leads.index', ['tab' => 'inquiries']) }}" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.common.clear_filters') }}</a>
                    </x-slot>
                </x-state-filtered-empty>
            @else
                <x-state-empty icon="inbox" :title="__('m02.inquiries.empty_title')" :hint="__('m02.inquiries.empty_hint')" />
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="sf-table w-full text-sm min-w-[60rem]">
                    <thead>
                        <tr>
                            @foreach (['client', 'topic', 'channel', 'received', 'last_reply', 'assignee', 'status'] as $col)
                                <th class="text-right whitespace-nowrap">{{ __('m02.inquiries.cols.'.$col) }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    @foreach ($inquiryRows as $row)
                            @php
                                $w = \App\Services\InquiryService::waiting($row);
                                $last = \App\Services\InquiryService::lastReply($row);
                                $isSel = $selectedInquiry && $selectedInquiry->id === $row->id;
                            @endphp
                        <tbody class="sf-row-group {{ $isSel ? 'is-previewed' : '' }}">
                            <tr class="align-top">
                                <td>
                                    <a href="{{ $selectUrl($row) }}" class="font-bold text-ink hover:text-primary-700" @if ($isSel) aria-current="true" @endif>{{ $row->opportunity?->contact_name }}</a>
                                    <div class="text-xs text-muted">
                                        {{ filled($row->opportunity?->first_name) ? $row->opportunity->first_name : __('m02.list.child_not_set') }}
                                        @if ($row->opportunity?->grade) · {{ $row->opportunity->grade }} @endif
                                        @if ($row->opportunity?->branch) · {{ $row->opportunity->branch->name }} @endif
                                    </div>
                                </td>
                                <td class="max-w-[16rem]">{{ $row->topic ?: \Illuminate\Support\Str::limit($row->content, 60) }}</td>
                                <td>{{ $row->channel_label }}</td>
                                <td class="whitespace-nowrap">{{ $fmt($row->sent_at ?? $row->created_at) }}</td>
                                <td class="whitespace-nowrap">{{ $last ? $fmt($last->sent_at ?? $last->created_at) : __('m02.inquiries.not_replied') }}</td>
                                <td>{{ $row->assignee?->name ?? __('messages.leads.list.unassigned') }}</td>
                                <td class="whitespace-nowrap">
                                    <x-status-badge :label="$row->processing_status_label" :tone="config('schoolfinder.opportunity.inquiry_processing_statuses.'.$row->processing_status.'.color', 'gray')" />
                                    @if ($w['waiting'])
                                        <span class="sf-badge {{ $w['waiting'] === 'us' ? 'badge-amber' : 'badge-blue' }}">{{ __('m02.inquiry.waiting.'.$w['waiting']) }}</span>
                                    @endif
                                    @if ($w['delivery_failed'])
                                        <span class="block mt-1 sf-badge badge-red">{{ __('m02.inquiry.delivery_failed') }}</span>
                                    @endif
                                </td>
                            </tr>
                            <tr class="sf-lead-subrow">
                                <td colspan="7" class="!pt-0">@include('leads._inquiry_actions', ['root' => $row, 'canRecord' => $canRecord, 'team' => null])</td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>
            <x-pagination :paginator="$inquiryRows" :always="true" />
        @endif
    </div>

    {{-- fx3-leads (ص 68): بطاقة المحادثة المختارة أعرض من بطاقتي العدّ كما في التصميم، فتبقى أزرارها الأربعة في صف واحد --}}
    <div class="grid grid-cols-1 {{ $selectedInquiry ? 'lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)]' : 'lg:grid-cols-2' }} gap-4 items-start">
        {{-- المحادثة المختارة --}}
        @if ($selectedInquiry)
            @php $sw = \App\Services\InquiryService::waiting($selectedInquiry); $sl = \App\Services\InquiryService::lastReply($selectedInquiry); @endphp
            <aside class="sf-card p-5" aria-labelledby="sf-inq-title">
                <div class="text-xs font-semibold text-muted">{{ __('m02.inquiries.selected') }}</div>
                <h2 id="sf-inq-title" class="mt-1 text-base font-bold">{{ $selectedInquiry->opportunity?->contact_name }}</h2>
                <p class="text-xs text-muted">
                    {{ $selectedInquiry->opportunity?->first_name }} @if ($selectedInquiry->opportunity?->grade) · {{ $selectedInquiry->opportunity->grade }} @endif
                    · <a href="{{ route('leads.show', ['opportunity' => $selectedInquiry->opportunity_id, 'tab' => 'inquiries']) }}" class="bidi-ltr hover:underline">{{ $selectedInquiry->opportunity?->reference }}</a>
                </p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    <x-status-badge :label="$selectedInquiry->processing_status_label" :tone="config('schoolfinder.opportunity.inquiry_processing_statuses.'.$selectedInquiry->processing_status.'.color', 'gray')" />
                    @if ($sw['waiting'])<span class="sf-badge {{ $sw['waiting'] === 'us' ? 'badge-amber' : 'badge-blue' }}">{{ __('m02.inquiry.waiting.'.$sw['waiting']) }}</span>@endif
                    @if ($sw['delivery_failed'])<span class="sf-badge badge-red">{{ __('m02.inquiry.delivery_failed') }}</span>@endif
                </div>
                <dl class="mt-3 divide-y divide-line text-sm">
                    <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted whitespace-nowrap">{{ __('m02.inquiries.cols.topic') }}</dt><dd class="text-end font-semibold">{{ $selectedInquiry->topic ?: \Illuminate\Support\Str::limit($selectedInquiry->content, 60) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted whitespace-nowrap">{{ __('m02.inquiries.cols.channel') }}</dt><dd class="text-end">{{ $selectedInquiry->channel_label }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted whitespace-nowrap">{{ __('m02.inquiries.cols.received') }}</dt><dd class="text-end">{{ $fmt($selectedInquiry->sent_at ?? $selectedInquiry->created_at) }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted whitespace-nowrap">{{ __('m02.inquiries.last_reply_ours') }}</dt><dd class="text-end">{{ $sl ? $fmt($sl->sent_at ?? $sl->created_at) : __('m02.inquiries.not_replied') }}</dd></div>
                    <div class="flex justify-between gap-3 py-2"><dt class="text-xs text-muted whitespace-nowrap">{{ __('m02.inquiries.cols.assignee') }}</dt><dd class="text-end">{{ $selectedInquiry->assignee?->name ?? __('messages.leads.list.unassigned') }}</dd></div>
                </dl>
                <ol class="mt-3 space-y-2 max-h-72 overflow-y-auto" aria-label="{{ __('m02.inquiries.thread') }}">
                    @foreach (\App\Services\InquiryService::threadMessages($selectedInquiry) as $m)
                        <li class="rounded-lg px-3 py-2 text-sm {{ $m->direction === 'out' ? 'bg-primary-50 ms-6' : 'bg-background me-6 border border-line' }}">
                            <p>{{ $m->content }}</p>
                            <p class="mt-1 text-[11px] text-muted">
                                {{ __('messages.leads.direction_'.$m->direction) }} · {{ $fmt($m->sent_at ?? $m->created_at) }}
                                @if ($m->direction === 'out') · {{ $m->sender?->name }} · {{ $m->status_label }}@endif
                            </p>
                        </li>
                    @endforeach
                </ol>
                @php $selStates = \App\Services\InquiryService::actionStates($selectedInquiry, auth()->user()); @endphp
                <p class="mt-3 text-xs"><b>{{ __('m01m02.inbox.allows') }}</b>
                    {{ $canRecord ? ($selStates['reply']['allowed'] ? __('m01m02.inbox.allows_reply') : $selStates['reply']['reason']) : __('m02.inquiry.reasons.no_permission') }}</p>
                <p class="mt-1 text-[11px] text-muted">{{ __('m02.inquiries.two_axes') }}</p>
                {{-- لوحة الرد (ص 68): الرد يُسجَّل باسم كاتبه كرسالة صادرة؛ القالب من الإعدادات · التواصل لم يُربط هنا بعد --}}
                <form id="reply" method="POST" action="{{ route('leads.inquiries.action', ['opportunity' => $selectedInquiry->opportunity_id, 'inquiry' => $selectedInquiry->id, 'action' => 'reply']) }}" class="mt-3 space-y-2">
                    @csrf
                    <input type="hidden" name="channel" value="{{ $selectedInquiry->channel }}">
                    <input type="hidden" name="status" value="submitted">
                    @php $replyOk = $canRecord && $selStates['reply']['allowed']; @endphp
                    <label for="inbox-reply" class="sr-only">{{ __('m02.inquiries.reply_text') }}</label>
                    <textarea id="inbox-reply" name="content" rows="3" maxlength="2000" class="sf-input w-full" required
                              placeholder="{{ __('m01m02.inbox.reply_placeholder') }}"
                              @disabled(! $replyOk) @if (! $replyOk) title="{{ $canRecord ? $selStates['reply']['reason'] : __('m02.inquiry.reasons.no_permission') }}" @endif></textarea>
                    @if ($replyOk)
                        <button type="submit" class="sf-btn sf-btn-primary">{{ __('m02.inquiries.actions.reply') }}</button>
                    @endif
                </form>
                <div class="mt-3">@include('leads._inquiry_actions', ['root' => $selectedInquiry, 'canRecord' => $canRecord, 'team' => null])</div>
            </aside>
        @endif

        <x-card>
            <h3 class="sf-card-title mb-2">{{ __('m02.inquiries.statuses_title') }}</h3>
            <dl class="divide-y divide-line text-sm">
                @foreach (['new', 'in_progress', 'replied'] as $k)
                    <div class="flex justify-between py-2"><dt>{{ __('m02.inquiry.processing.'.$k) }}</dt><dd class="bidi-ltr font-semibold">{{ $inquiryCounters[$k] }}</dd></div>
                @endforeach
                <div class="flex justify-between py-2 font-semibold"><dt>{{ __('m02.inquiries.views.open') }}</dt><dd class="bidi-ltr">{{ $inquiryCounters['open'] }}</dd></div>
                <div class="flex justify-between py-2 text-muted"><dt>{{ __('m02.inquiries.views.closed') }}</dt><dd class="bidi-ltr">{{ $inquiryCounters['closed'] }}</dd></div>
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.inquiries.statuses_hint') }}</p>
        </x-card>

        <x-card>
            <h3 class="sf-card-title mb-2">{{ __('m02.inquiries.needs_action_title') }}</h3>
            <dl class="divide-y divide-line text-sm">
                @foreach (['needs_first_reply', 'unassigned', 'replied_waiting', 'ready_to_close'] as $k)
                    <div class="flex justify-between py-2"><dt>{{ __('m02.inquiries.needs_action.'.$k) }}</dt><dd class="bidi-ltr font-semibold">{{ $inquiryCounters[$k] }}</dd></div>
                @endforeach
            </dl>
            <p class="mt-2 text-[11px] text-muted">{{ __('m02.inquiries.needs_action_hint') }}</p>
        </x-card>
    </div>
</div>
