{{-- «إنشاء مهمة متابعة» على فرصة الزيارة — إجراء M02 القائم (leads.tasks.store) بقواعده (فرصة مفتوحة ومُسندة). --}}
@php
    $followWhy = ! $canTask ? __('m03.show.no_task_permission') : $taskBlocker;
@endphp
<div x-data="{ open: false }" class="contents">
    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = true" @disabled($followWhy !== null) @if ($followWhy) title="{{ $followWhy }}" @endif>{{ __('m03.show.followup') }}</button>
    <div x-show="open" x-cloak class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-followup-title">
            <form method="POST" action="{{ route('leads.tasks.store', $opportunity) }}" class="p-5">
                @csrf
                <h2 id="m03-followup-title" class="text-base font-bold font-display">{{ __('m03.show.followup') }}</h2>
                <label for="m03-fu-title" class="sf-field-label mt-4">{{ __('m03.show.followup_task_title') }}</label>
                <input id="m03-fu-title" type="text" name="title" maxlength="160" required class="sf-input" value="{{ __('m03.show.followup_title', ['no' => $visit->reference]) }}">
                <label for="m03-fu-due" class="sf-field-label mt-3">{{ __('m03.show.followup_due') }}</label>
                <input id="m03-fu-due" type="datetime-local" name="due_at" required class="sf-input bidi-ltr" value="{{ now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i') }}">
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('messages.common.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('m03.show.followup_submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
