{{-- تفاصيل الموعد + الإجراءات: تأكيد · تمت · لم يحضر · إلغاء · فتح ملف العميل --}}
<div x-cloak x-show="v" class="sf-modal-backdrop" @keydown.escape.window="v = null">
    <div class="sf-modal-panel" @click.outside="v = null" role="dialog" aria-modal="true" aria-labelledby="sf-visit-title"
         tabindex="-1" x-ref="visitDialog" x-data="{ cancelling: false }" x-effect="v; cancelling = false">
        <template x-if="v">
            <div class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold text-muted">{{ __('messages.visits.dialog.title') }}</p>
                        <h2 id="sf-visit-title" class="mt-1 text-lg font-bold font-display" x-text="v.name"></h2>
                        <span class="mt-2 inline-flex sf-appt-chip" :class="'sf-appt-' + v.display" x-text="v.status"></span>
                    </div>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="v = null" aria-label="{{ __('messages.visits.dialog.close') }}">
                        <x-icon name="x" class="w-4 h-4" />
                    </button>
                </div>

                <dl class="mt-4 divide-y divide-line text-sm">
                    @foreach (['when', 'type', 'coordinator', 'location', 'branch', 'child', 'phone'] as $field)
                        <div class="flex items-start justify-between gap-3 py-2">
                            <dt class="text-xs text-muted">{{ __('messages.visits.dialog.' . $field) }}</dt>
                            <dd class="text-end font-medium {{ $field === 'phone' ? 'bidi-ltr' : '' }}" x-text="v.{{ $field }} || '—'"></dd>
                        </div>
                    @endforeach
                    <template x-if="v.reason">
                        <div class="flex items-start justify-between gap-3 py-2">
                            <dt class="text-xs text-muted">{{ __('messages.visits.field_cancel_reason') }}</dt>
                            <dd class="text-end" x-text="v.reason"></dd>
                        </div>
                    </template>
                </dl>

                <div class="mt-5 flex flex-wrap items-center gap-2">
                    <template x-if="v.canConfirm">
                        <form method="POST" :action="v.urls.confirm">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm">{{ __('messages.visits.dialog.confirm') }}</button>
                        </form>
                    </template>
                    <template x-if="v.canClose">
                        <div class="contents">
                            <form method="POST" :action="v.urls.complete">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="result" value="attended">
                                <input type="hidden" name="return" value="back">
                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.visits.dialog.mark_done') }}</button>
                            </form>
                            <form method="POST" :action="v.urls.complete">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="result" value="no_show">
                                <input type="hidden" name="return" value="back">
                                <button type="submit" class="sf-btn sf-btn-secondary sf-btn-sm">{{ __('messages.visits.dialog.mark_no_show') }}</button>
                            </form>
                            <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm text-red-700" @click="cancelling = !cancelling" :aria-expanded="cancelling.toString()">
                                {{ __('messages.visits.dialog.cancel') }}
                            </button>
                        </div>
                    </template>
                    <a :href="v.urls.lead" class="sf-btn sf-btn-ghost sf-btn-sm ms-auto">{{ __('messages.visits.dialog.open_lead') }}</a>
                </div>

                <form x-show="cancelling" method="POST" :action="v.urls.cancel" class="mt-4 rounded-xl border border-line bg-background p-3">
                    @csrf
                    @method('PATCH')
                    <label for="visit-cancel-reason" class="sf-field-label !text-xs">{{ __('messages.visits.dialog.cancel_reason') }}</label>
                    <input id="visit-cancel-reason" name="cancel_reason" type="text" maxlength="200" class="sf-input">
                    <button type="submit" class="sf-btn sf-btn-danger sf-btn-sm mt-3">{{ __('messages.visits.dialog.cancel_submit') }}</button>
                </form>
            </div>
        </template>
    </div>
</div>
