{{--
    إجراءات الاستفسار (PDF ص 5 و11): إسناد لي · بدء المعالجة · تسجيل رد · إغلاق · إعادة الفتح [+ إسناد لعضو].
    الحالة تُضبط بإجراء؛ الانتظار مشتق ولا زرّ له. أسباب المنع من InquiryService::actionStates
    — القاعدة نفسها التي يطبقها الخادم — وتُكتب مجمّعة في سطر «ممنوع الآن — …» كما في المرجع.

    @param \App\Models\Inquiry $root
    @param bool $canRecord
    @param \Illuminate\Support\Collection|null $team  (لإسناد عضو آخر — اختياري)
    @param string|null $layout  'file' = ترتيب ملف العميل (ص 9): الرد · إنشاء مهمة متابعة · إسناد · إغلاق الاستفسار · إعادة الفتح
    @param array|null $followUp  ['why' => ?string, 'title' => string] زر «إنشاء مهمة متابعة» (ص 9 فقط)
--}}
@php
    $states = \App\Services\InquiryService::actionStates($root, auth()->user());
    if (! $canRecord) {
        $states = array_map(fn () => ['allowed' => false, 'reason' => __('m02.inquiry.reasons.no_permission')], $states);
    }
    $url = fn (string $action) => route('leads.inquiries.action', ['opportunity' => $root->opportunity_id, 'inquiry' => $root->id, 'action' => $action]);
    $labels = [
        'assign_self' => __('m02.inquiries.actions.assign_me'),
        'start' => __('m02.inquiries.actions.start'),
        'reply' => __('m02.inquiries.actions.reply'),
        'close' => __('m02.inquiries.actions.close'),
        'reopen' => __('m02.inquiries.actions.reopen'),
    ];
    $denied = collect($states)->filter(fn ($s, $k) => ! $s['allowed'] && $k !== 'reopen')
        ->map(fn ($s, $k) => $labels[$k].': '.$s['reason']);
    $uid = 'inq-'.$root->id;
    $closed = $root->processing_status === 'closed';
    $isFile = ($layout ?? null) === 'file';
    if ($isFile) {
        $labels['reply'] = __('fx_leads.inquiry.reply');
        $labels['close'] = __('fx_leads.inquiry.close');
    }
    $followUp = $followUp ?? null;
@endphp

<div class="space-y-2">
    <div class="flex flex-wrap items-start gap-1.5">
        @if ($isFile)
        @if ($states['reply']['allowed'])
            <details class="relative">
                <summary class="sf-btn sf-btn-primary list-none cursor-pointer">{{ $labels['reply'] }}</summary>
                <form method="POST" action="{{ $url('reply') }}" class="absolute z-30 mt-2 end-0 w-80 sf-card shadow-pop p-3 space-y-3 text-start">
                    @csrf
                    <x-form-field name="content" type="textarea" :label="__('m02.inquiries.reply_text')" :id="$uid.'-content'" required bag="m02" />
                    <div class="grid grid-cols-2 gap-2">
                        <x-form-field name="channel" type="select" :label="__('messages.leads.field_channel')" :id="$uid.'-channel'" bag="m02"
                            :value="$root->channel"
                            :options="collect(config('schoolfinder.opportunity.channels'))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.'.$c)])->all()" />
                        <x-form-field name="status" type="select" :label="__('m02.inquiries.delivery')" :id="$uid.'-status'" bag="m02"
                            value="submitted"
                            :options="collect(\App\Services\InquiryService::deliveryStatuses())->mapWithKeys(fn ($s) => [$s => __('messages.leads.inquiry_statuses.'.$s)])->all()" />
                    </div>
                    <p class="text-[11px] text-muted">{{ __('m02.inquiries.reply_hint') }}</p>
                    <button type="submit" class="sf-btn sf-btn-primary w-full">{{ $labels['reply'] }}</button>
                </form>
            </details>
        @else
            <x-action-button :disabled="true" :reason="$states['reply']['reason']" reason-display="hidden">{{ $labels['reply'] }}</x-action-button>
        @endif

        @if ($followUp)
            @if ($followUp['why'] === null)
                <button type="button" class="sf-btn sf-btn-secondary" x-data @click="$dispatch('sf-open-task', { title: @js($followUp['title']) })">{{ __('m02.file.actions.follow_up_task') }}</button>
            @else
                <x-action-button variant="secondary" :disabled="true" :reason="$followUp['why']" reason-display="hidden">{{ __('m02.file.actions.follow_up_task') }}</x-action-button>
            @endif
        @endif
        @if (! empty($team) && $canRecord && ! $closed)
            <details class="relative">
                <summary class="sf-btn sf-btn-secondary list-none cursor-pointer">{{ __('m02.inquiries.actions.assign') }}</summary>
                <form method="POST" action="{{ $url('assign') }}" class="absolute z-30 mt-2 end-0 w-64 sf-card shadow-pop p-3 space-y-3 text-start">
                    @csrf
                    <x-form-field name="assigned_to" type="select" :label="__('m02.inquiries.cols.assignee')" :id="$uid.'-assignee'" bag="m02"
                        :value="$root->assigned_to" :placeholder="__('messages.leads.list.unassigned')"
                        :options="$team->pluck('name', 'id')->all()" />
                    <button type="submit" class="sf-btn sf-btn-primary w-full">{{ __('m02.inquiries.actions.assign') }}</button>
                </form>
            </details>
        @endif
        @if ($closed)
            @if ($states['reopen']['allowed'])
                <form method="POST" action="{{ $url('reopen') }}">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels['reopen'] }}</button>
                </form>
            @else
                <x-action-button variant="secondary" :disabled="true" :reason="$states['reopen']['reason']" reason-display="hidden">{{ $labels['reopen'] }}</x-action-button>
            @endif
        @elseif ($states['close']['allowed'])
            <form method="POST" action="{{ $url('close') }}">
                @csrf
                <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels['close'] }}</button>
            </form>
        @else
            <x-action-button variant="secondary" :disabled="true" :reason="$states['close']['reason']" reason-display="hidden">{{ $labels['close'] }}</x-action-button>
        @endif

        @foreach (['assign_self' => 'assign-me', 'start' => 'start'] as $key => $action)
            @if ($states[$key]['allowed'])
                <form method="POST" action="{{ $url($action) }}">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels[$key] }}</button>
                </form>
            @else
                <x-action-button variant="secondary" :disabled="true" :reason="$states[$key]['reason']" reason-display="hidden">{{ $labels[$key] }}</x-action-button>
            @endif
        @endforeach

        @else
        @foreach (['assign_self' => 'assign-me', 'start' => 'start'] as $key => $action)
            @if ($states[$key]['allowed'])
                <form method="POST" action="{{ $url($action) }}">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels[$key] }}</button>
                </form>
            @else
                <x-action-button variant="secondary" :disabled="true" :reason="$states[$key]['reason']" reason-display="hidden">{{ $labels[$key] }}</x-action-button>
            @endif
        @endforeach

        @if ($states['reply']['allowed'])
            <details class="relative">
                <summary class="sf-btn sf-btn-primary list-none cursor-pointer">{{ $labels['reply'] }}</summary>
                <form method="POST" action="{{ $url('reply') }}" class="absolute z-30 mt-2 end-0 w-80 sf-card shadow-pop p-3 space-y-3 text-start">
                    @csrf
                    <x-form-field name="content" type="textarea" :label="__('m02.inquiries.reply_text')" :id="$uid.'-content'" required bag="m02" />
                    <div class="grid grid-cols-2 gap-2">
                        <x-form-field name="channel" type="select" :label="__('messages.leads.field_channel')" :id="$uid.'-channel'" bag="m02"
                            :value="$root->channel"
                            :options="collect(config('schoolfinder.opportunity.channels'))->mapWithKeys(fn ($c) => [$c => __('messages.leads.channels.'.$c)])->all()" />
                        <x-form-field name="status" type="select" :label="__('m02.inquiries.delivery')" :id="$uid.'-status'" bag="m02"
                            value="submitted"
                            :options="collect(\App\Services\InquiryService::deliveryStatuses())->mapWithKeys(fn ($s) => [$s => __('messages.leads.inquiry_statuses.'.$s)])->all()" />
                    </div>
                    <p class="text-[11px] text-muted">{{ __('m02.inquiries.reply_hint') }}</p>
                    <button type="submit" class="sf-btn sf-btn-primary w-full">{{ $labels['reply'] }}</button>
                </form>
            </details>
        @else
            <x-action-button :disabled="true" :reason="$states['reply']['reason']" reason-display="hidden">{{ $labels['reply'] }}</x-action-button>
        @endif

        @if ($closed)
            @if ($states['reopen']['allowed'])
                <form method="POST" action="{{ $url('reopen') }}">
                    @csrf
                    <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels['reopen'] }}</button>
                </form>
            @else
                <x-action-button variant="secondary" :disabled="true" :reason="$states['reopen']['reason']" reason-display="hidden">{{ $labels['reopen'] }}</x-action-button>
            @endif
        @elseif ($states['close']['allowed'])
            <form method="POST" action="{{ $url('close') }}">
                @csrf
                <button type="submit" class="sf-btn sf-btn-secondary">{{ $labels['close'] }}</button>
            </form>
        @else
            <x-action-button variant="secondary" :disabled="true" :reason="$states['close']['reason']" reason-display="hidden">{{ $labels['close'] }}</x-action-button>
        @endif

        @if (! empty($team) && $canRecord && ! $closed)
            <details class="relative">
                <summary class="sf-btn sf-btn-secondary list-none cursor-pointer">{{ __('m02.inquiries.actions.assign') }}</summary>
                <form method="POST" action="{{ $url('assign') }}" class="absolute z-30 mt-2 end-0 w-64 sf-card shadow-pop p-3 space-y-3 text-start">
                    @csrf
                    <x-form-field name="assigned_to" type="select" :label="__('m02.inquiries.cols.assignee')" :id="$uid.'-assignee'" bag="m02"
                        :value="$root->assigned_to" :placeholder="__('messages.leads.list.unassigned')"
                        :options="$team->pluck('name', 'id')->all()" />
                    <button type="submit" class="sf-btn sf-btn-primary w-full">{{ __('m02.inquiries.actions.assign') }}</button>
                </form>
            </details>
        @endif
        @endif
    </div>

    @if ($closed)
        <p class="text-[11px] text-muted">{{ __('m02.inquiries.closed_hint') }}</p>
    @elseif ($denied->isNotEmpty())
        <p class="text-[11px] text-muted">{{ __('messages.ui.blocked_prefix') }} — {{ $denied->implode(' · ') }}</p>
    @endif
</div>
