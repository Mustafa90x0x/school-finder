{{--
    سطر «ممنوع الآن —». $compact (ص 21): سطر واحد يُختصر بنقاط والنص كاملًا في title،
    ولا يظهر حين تكون كل الإجراءات ممنوعة ($anyOk = false) — سبب كل زر معطّل مقروء على الزر نفسه.
--}}
@if (($line ?? '') !== '' && ($anyOk ?? true))
    @if (! empty($compact))
        <div class="w-0 min-w-full">
            <p class="mt-2 text-xs text-muted truncate" title="{{ __('m04.actions.blocked') }} {{ $line }}">{{ __('m04.actions.blocked') }} {{ $line }}</p>
        </div>
    @else
        <p class="mt-2 text-xs text-muted leading-relaxed">{{ __('m04.actions.blocked') }} {{ $line }}</p>
    @endif
@endif
