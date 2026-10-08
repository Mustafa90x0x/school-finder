{{--
    حوارا «إعادة الجدولة» و«الإلغاء» — مشتركان بين قائمة الزيارات وتفاصيل الزيارة.
    الفتح بحدثين: sf-reschedule / sf-cancel-visit مع {no, when, date, slots, reschedule, cancel}.
    إعادة الجدولة تأخذ فترتها من توافر الفرع (visits.slots)؛ وإن لم يُضبط التوافر يُختار الوقت يدوياً.
--}}
<div x-data="{
        open: false, v: null, date: '', slots: [], picked: '', manual: '', loading: false, configured: true, message: null, failed: false,
        async load() {
            this.loading = true; this.failed = false; this.picked = '';
            try {
                const r = await fetch(this.v.slots + '?date=' + this.date, { headers: { 'Accept': 'application/json' } });
                if (! r.ok) throw new Error(r.status);
                const j = await r.json();
                this.configured = j.configured; this.slots = j.slots; this.message = j.message;
            } catch (e) { this.failed = true; this.slots = []; }
            this.loading = false;
        },
        value() { return this.configured ? this.picked : (this.manual ? this.manual.replace('T', ' ') : ''); },
    }"
    x-on:sf-reschedule.window="v = $event.detail; date = v.date; open = true; load()" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-resched-title">
            <form method="POST" :action="v ? v.reschedule : ''" class="p-5">
                @csrf
                @method('PATCH')
                <input type="hidden" name="scheduled_at" :value="value()">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="m03-resched-title" class="text-base font-bold font-display" x-text="v ? @js(__('m03.reschedule.title', ['no' => '__NO__'])).replace('__NO__', v.no) : ''"></h2>
                        <p class="mt-1 text-xs text-muted">{{ __('m03.reschedule.hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                <p class="mt-3 text-sm"><span class="text-muted">{{ __('m03.reschedule.current') }}:</span> <span class="font-semibold" x-text="v ? v.when : ''"></span></p>

                <label for="m03-resched-date" class="sf-field-label mt-4">{{ __('m03.reschedule.date') }}</label>
                <input id="m03-resched-date" type="date" class="sf-input bidi-ltr" x-model="date" @change="load()" min="{{ now()->format('Y-m-d') }}">

                <div class="mt-4" x-show="configured">
                    <p class="sf-field-label">{{ __('m03.reschedule.slots') }}</p>
                    <p x-show="loading" class="text-xs text-muted">{{ __('m03.reschedule.loading') }}</p>
                    <p x-show="failed" class="text-xs text-red-700" role="alert">{{ __('m03.reschedule.error') }}</p>
                    <p x-show="! loading && message" class="text-xs text-muted" x-text="message"></p>
                    <p x-show="! loading && ! failed && ! message && slots.length === 0" class="text-xs text-muted">{{ __('m03.reschedule.none') }}</p>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('m03.reschedule.slots') }}">
                        <template x-for="s in slots" :key="s.at">
                            <button type="button" class="sf-chip bidi-ltr" :class="picked === s.at ? 'sf-chip-active' : ''"
                                    role="radio" :aria-checked="(picked === s.at).toString()"
                                    :disabled="! s.available" :title="s.why || ''" @click="picked = s.at" x-text="s.time"></button>
                        </template>
                    </div>
                </div>
                <div class="mt-4" x-show="! configured">
                    <p class="text-xs text-muted">{{ __('m03.reschedule.not_configured') }}</p>
                    <label for="m03-resched-manual" class="sf-field-label mt-2">{{ __('m03.reschedule.manual') }}</label>
                    <input id="m03-resched-manual" type="datetime-local" class="sf-input bidi-ltr" x-model="manual">
                </div>

                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('m03.cancel.back') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary sf-btn-sm" :disabled="! value()">{{ __('m03.reschedule.submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div x-data="{ open: false, v: null, reason: '' }" x-on:sf-cancel-visit.window="v = $event.detail; reason = ''; open = true" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" @click.outside="open = false" role="dialog" aria-modal="true" aria-labelledby="m03-cancel-title">
            <form method="POST" :action="v ? v.cancel : ''" class="p-5">
                @csrf
                @method('PATCH')
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 id="m03-cancel-title" class="text-base font-bold font-display" x-text="v ? @js(__('m03.cancel.title', ['no' => '__NO__'])).replace('__NO__', v.no) : ''"></h2>
                        <p class="mt-1 text-xs text-muted">{{ __('m03.cancel.hint') }}</p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
                <label for="m03-cancel-reason" class="sf-field-label mt-4">{{ __('m03.cancel.reason') }} <span class="text-red-600" aria-hidden="true">*</span></label>
                <input id="m03-cancel-reason" name="cancel_reason" type="text" maxlength="200" required class="sf-input" x-model="reason" aria-describedby="m03-cancel-reason-hint">
                <p id="m03-cancel-reason-hint" class="mt-1 text-xs text-muted">{{ __('m03.cancel.reason_hint') }}</p>
                <fieldset class="mt-4">
                    <legend class="sf-field-label">{{ __('m03.cancel.party') }}</legend>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-1.5"><input type="radio" name="cancelled_by_party" value="" checked> {{ __('m03.cancel.party_none') }}</label>
                        @foreach ((array) __('m03.cancel.parties') as $key => $label)
                            <label class="flex items-center gap-1.5"><input type="radio" name="cancelled_by_party" value="{{ $key }}"> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="mt-5 flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="open = false">{{ __('m03.cancel.back') }}</button>
                    <button type="submit" class="sf-btn sf-btn-danger sf-btn-sm" :disabled="reason.trim() === ''">{{ __('m03.cancel.submit') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
