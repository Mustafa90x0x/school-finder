{{--
    إجراءات المهمة (PDF ص 6 و13): بدء التنفيذ · إنجاز (بنتيجة) · تأجيل مع سبب · إلغاء المهمة (بسبب).
    الإجراءات الممكنة من TaskService::allowedActions — والمعطّل يُكتب سببه («ممنوع الآن — …»).
    الخادم يتحقق من كل شيء (LeadActionController@taskAction)؛ الحقول المطلوبة هنا للإرشاد.

    @param \App\Models\OpportunityTask $task
    @param bool $canRecord
--}}
@php
    $allowed = \App\Services\TaskService::allowedActions($task);
    $lead = $task->opportunity;
    $url = fn (string $action) => route('leads.tasks.action', ['opportunity' => $task->opportunity_id, 'task' => $task->id, 'action' => $action]);
    $why = fn (string $action) => match (true) {
        ! $canRecord => __('m02.inquiry.reasons.no_permission'),
        $action === 'start' && $task->status === 'in_progress' => __('m02.task.already_started'),
        default => __('m02.tasks.reason_finished', ['status' => $task->status_label]),
    };
    $uid = 'task-'.$task->id.(($inline ?? false) ? '-dlg' : '');
    // fx-leads: داخل حوار المهمة (ص 11) تُعرض نماذج الإجراء في مكانها لا كقائمة منبثقة.
    $formClass = ($inline ?? false) ? 'mt-2 w-full sf-card p-3 space-y-3 text-start' : 'absolute z-30 mt-2 end-0 w-72 sf-card shadow-pop p-3 space-y-3 text-start';
@endphp

@if (($inline ?? false) && $allowed === [])
    <p class="text-xs text-muted">{{ $why('complete') }}</p>
@else
<div class="flex flex-wrap items-start gap-1.5">
    @if ($canRecord && in_array('start', $allowed, true))
        <form method="POST" action="{{ $url('start') }}">
            @csrf
            <button type="submit" class="sf-btn sf-btn-secondary{{ ($inline ?? false) ? ' sf-btn-sm' : '' }}">{{ __('m02.tasks.actions.start') }}</button>
        </form>
    @else
        <x-action-button variant="secondary" :size="($inline ?? false) ? 'sm' : null" :disabled="true" :reason="$why('start')" reason-display="hidden">{{ __('m02.tasks.actions.start') }}</x-action-button>
    @endif

    @foreach (['complete', 'postpone', 'cancel'] as $action)
        @if ($canRecord && in_array($action, $allowed, true))
            <details class="{{ ($inline ?? false) ? 'open:basis-full' : 'relative' }}">
                <summary class="sf-btn {{ $action === 'complete' ? 'sf-btn-primary' : 'sf-btn-secondary' }}{{ ($inline ?? false) ? ' sf-btn-sm' : '' }} list-none cursor-pointer">{{ __('m02.tasks.actions.'.$action) }}</summary>
                <form method="POST" action="{{ $url($action) }}" class="{{ $formClass }}">
                    @csrf
                    @if ($action === 'complete')
                        <x-form-field name="result" type="textarea" :label="__('m02.task.attributes.result')" :id="$uid.'-result'" required bag="m02" />
                    @elseif ($action === 'postpone')
                        <x-form-field name="due_at" type="datetime-local" :label="__('m02.task.attributes.new_due_at')" :id="$uid.'-due'" required bag="m02" />
                        <x-form-field name="postpone_reason" type="textarea" :label="__('m02.task.attributes.postpone_reason')" :id="$uid.'-pr'" required bag="m02" />
                    @else
                        <x-form-field name="cancel_reason" type="textarea" :label="__('m02.task.attributes.cancel_reason')" :id="$uid.'-cr'" required bag="m02" />
                    @endif
                    <button type="submit" class="sf-btn{{ ($inline ?? false) ? ' sf-btn-sm' : '' }} w-full {{ $action === 'cancel' ? 'sf-btn-danger' : 'sf-btn-primary' }}">{{ __('m02.tasks.actions.'.$action) }}</button>
                </form>
            </details>
        @else
            <x-action-button variant="secondary" :size="($inline ?? false) ? 'sm' : null" :disabled="true" :reason="$why($action)" reason-display="hidden">{{ __('m02.tasks.actions.'.$action) }}</x-action-button>
        @endif
    @endforeach
</div>
@if ($canRecord && $task->status === 'in_progress')
    <p class="mt-1 text-[11px] text-muted">{{ __('messages.ui.blocked_prefix') }} — {{ __('m02.tasks.actions.start') }}: {{ __('m02.task.already_started') }}</p>
@endif
@endif
