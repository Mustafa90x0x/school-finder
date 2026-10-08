{{--
    حوار إجراءات M04 الموحّد: يُفتح بحدث m04-dialog {kind, action, title, subtitle?, value?, options?}.
    كل حوار نموذج POST حقيقي (CSRF) إلى مسار الإجراء؛ القاعدة تُفرض في الخدمة.
    $team: أعضاء الفريق النشطون (للإسناد والمُقيّم).
--}}
@php $team = $team ?? collect(); @endphp
<div x-data="{ open: false, d: {} }" x-on:m04-dialog.window="d = $event.detail; open = true; $nextTick(() => $refs.first && $refs.first.focus())" x-cloak>
    <div x-show="open" class="sf-modal-backdrop" @keydown.escape.window="open = false">
        <div class="sf-modal-panel" role="dialog" aria-modal="true" :aria-label="d.title" @click.outside="open = false">
            <form method="POST" :action="d.action" class="p-5 space-y-4">
                @csrf
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-base font-semibold font-display" x-text="d.title"></h2>
                        <p class="mt-1 text-xs text-muted" x-show="d.subtitle" x-text="d.subtitle"></p>
                    </div>
                    <button type="button" class="sf-btn sf-btn-ghost sf-btn-sm" @click="open = false" aria-label="{{ __('messages.common.close') }}">
                        <x-icon name="x" class="w-4 h-4" />
                    </button>
                </div>

                {{-- إسناد الطلب --}}
                <template x-if="d.kind === 'assign'">
                    <div>
                        <label class="sf-label" for="m04-assign">{{ __('m04.form.assign_to') }}</label>
                        <select id="m04-assign" name="assigned_to" class="sf-input mt-1 w-full" x-ref="first">
                            <option value="">{{ __('m04.list.no_one') }}</option>
                            @foreach ($team as $member)
                                <option value="{{ $member->id }}" :selected="String(d.value) === '{{ $member->id }}'">{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </template>

                {{-- رفض مستند مع سبب --}}
                <template x-if="d.kind === 'reject'">
                    <div>
                        <label class="sf-label" for="m04-reject">{{ __('m04.file.reject_reason') }} <span class="text-red-600">*</span></label>
                        <input id="m04-reject" name="reason" class="sf-input mt-1 w-full" maxlength="255" required x-ref="first">
                        <p class="sf-hint mt-1">{{ __('m04.file.reject_reason_hint') }}</p>
                    </div>
                </template>

                {{-- طلب استكمال --}}
                <template x-if="d.kind === 'ask'">
                    <div>
                        <label class="sf-label" for="m04-ask">{{ __('m04.file.completion_note_field') }}</label>
                        <textarea id="m04-ask" name="note" rows="3" class="sf-input mt-1 w-full" maxlength="1000" x-ref="first"></textarea>
                        <p class="sf-hint mt-1">{{ __('m04.file.completion_note_hint') }}</p>
                    </div>
                </template>

                {{-- جدولة سجلّ تقييم --}}
                <template x-if="d.kind === 'schedule'">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <input type="hidden" name="kind" :value="d.value">
                        <div>
                            <label class="sf-label" for="m04-at">{{ __('m04.form.scheduled_at') }} <span class="text-red-600">*</span></label>
                            <input id="m04-at" type="datetime-local" name="scheduled_at" class="sf-input mt-1 w-full" required x-ref="first">
                        </div>
                        <div>
                            <label class="sf-label" for="m04-dur">{{ __('m04.form.duration') }}</label>
                            <input id="m04-dur" type="number" name="duration_minutes" min="5" max="480" class="sf-input mt-1 w-full" placeholder="{{ app(\App\Services\SettingService::class)->appointmentDuration(auth()->user()?->organization) }}">
                        </div>
                        <div>
                            <label class="sf-label" for="m04-loc">{{ __('m04.form.location') }}</label>
                            <input id="m04-loc" name="location" maxlength="120" class="sf-input mt-1 w-full">
                        </div>
                        <div>
                            <label class="sf-label" for="m04-assessor">{{ __('m04.form.assessor') }}</label>
                            <select id="m04-assessor" name="interviewer_id" class="sf-input mt-1 w-full">
                                <option value="">{{ __('m04.form.none') }}</option>
                                @foreach ($team as $member)
                                    <option value="{{ $member->id }}">{{ $member->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="sf-label" for="m04-notes">{{ __('m04.form.notes') }}</label>
                            <textarea id="m04-notes" name="notes" rows="2" class="sf-input mt-1 w-full" maxlength="2000"></textarea>
                        </div>
                    </div>
                </template>

                {{-- إعادة الجدولة --}}
                <template x-if="d.kind === 'reschedule'">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="sf-label" for="m04-reat">{{ __('m04.form.scheduled_at') }} <span class="text-red-600">*</span></label>
                            <input id="m04-reat" type="datetime-local" name="scheduled_at" class="sf-input mt-1 w-full" required x-ref="first">
                        </div>
                        <div>
                            <label class="sf-label" for="m04-reloc">{{ __('m04.form.location') }}</label>
                            <input id="m04-reloc" name="location" maxlength="120" class="sf-input mt-1 w-full" :value="d.location || ''">
                        </div>
                    </div>
                </template>

                {{-- الحضور --}}
                <template x-if="d.kind === 'attendance'">
                    <fieldset>
                        <legend class="sf-label">{{ __('m04.form.attendance') }}</legend>
                        <div class="mt-2 flex gap-4 text-sm">
                            <label class="inline-flex items-center gap-2"><input type="radio" name="attended" value="1" checked x-ref="first"> {{ __('m04.form.attended') }}</label>
                            <label class="inline-flex items-center gap-2"><input type="radio" name="attended" value="0"> {{ __('m04.form.no_show') }}</label>
                        </div>
                    </fieldset>
                </template>

                {{-- النتيجة --}}
                <template x-if="d.kind === 'result'">
                    <div class="space-y-4">
                        <div>
                            <label class="sf-label" for="m04-outcome">{{ __('m04.form.outcome') }} <span class="text-red-600">*</span></label>
                            <input id="m04-outcome" name="outcome" maxlength="120" class="sf-input mt-1 w-full" required x-ref="first">
                            <p class="sf-hint mt-1">{{ __('m04.form.outcome_hint') }}</p>
                        </div>
                        <div>
                            <label class="sf-label" for="m04-rec">{{ __('m04.form.recommendation') }} <span class="text-red-600">*</span></label>
                            <select id="m04-rec" name="recommendation" class="sf-input mt-1 w-full" required>
                                @foreach (config('m04.assessment.recommendations', []) as $rec)
                                    <option value="{{ $rec }}">{{ __('m04.recommendation.'.$rec) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="sf-label" for="m04-inote">{{ __('m04.form.internal_note') }}</label>
                            <textarea id="m04-inote" name="internal_note" rows="2" class="sf-input mt-1 w-full" maxlength="2000"></textarea>
                        </div>
                    </div>
                </template>

                {{-- إسناد مُقيّم --}}
                <template x-if="d.kind === 'assessor'">
                    <div>
                        <label class="sf-label" for="m04-as">{{ __('m04.form.assessor') }} <span class="text-red-600">*</span></label>
                        <select id="m04-as" name="interviewer_id" class="sf-input mt-1 w-full" required x-ref="first">
                            @foreach ($team as $member)
                                <option value="{{ $member->id }}">{{ $member->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </template>

                {{-- إصدار قرار --}}
                <template x-if="d.kind === 'decision'">
                    <div>
                        <input type="hidden" name="decision_type" :value="d.value">
                        <label class="sf-label" for="m04-dreason">{{ __('m04.form.reason') }} <span class="text-red-600">*</span></label>
                        <textarea id="m04-dreason" name="reason" rows="3" class="sf-input mt-1 w-full" maxlength="1000" required x-ref="first"></textarea>
                        <p class="sf-hint mt-1">{{ __('m04.form.reason_hint') }}</p>
                        <p class="sf-hint mt-1" x-show="d.value === 'reject'">{{ __('m04.form.reject_reason_pending') }}</p>
                    </div>
                </template>

                {{-- تعديل القرار --}}
                <template x-if="d.kind === 'revise'">
                    <div class="space-y-4">
                        <div>
                            <label class="sf-label" for="m04-rtype">{{ __('m04.form.new_type') }} <span class="text-red-600">*</span></label>
                            <select id="m04-rtype" name="decision_type" class="sf-input mt-1 w-full" required x-ref="first">
                                @foreach (config('schoolfinder.application.decision_types', []) as $type)
                                    <option value="{{ $type }}" :selected="d.value === '{{ $type }}'">{{ __('m04.decision.'.$type) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="sf-label" for="m04-rreason">{{ __('m04.form.reason') }} <span class="text-red-600">*</span></label>
                            <textarea id="m04-rreason" name="reason" rows="3" class="sf-input mt-1 w-full" maxlength="1000" required></textarea>
                            <p class="sf-hint mt-1">{{ __('m04.form.reason_hint') }}</p>
                        </div>
                    </div>
                </template>

                {{-- تمديد الحجز --}}
                <template x-if="d.kind === 'extend'">
                    <div class="space-y-4">
                        <div>
                            <label class="sf-label" for="m04-until">{{ __('m04.form.until') }} <span class="text-red-600">*</span></label>
                            <input id="m04-until" type="date" name="until" class="sf-input mt-1 w-full" required :min="d.min" x-ref="first">
                        </div>
                        <div>
                            <label class="sf-label" for="m04-hreason">{{ __('m04.form.hold_reason') }} <span class="text-red-600">*</span></label>
                            <input id="m04-hreason" name="reason" maxlength="255" class="sf-input mt-1 w-full" required>
                        </div>
                    </div>
                </template>

                {{-- تحرير الحجز --}}
                <template x-if="d.kind === 'release'">
                    <div>
                        <label class="sf-label" for="m04-rlreason">{{ __('m04.form.release_reason') }} <span class="text-red-600">*</span></label>
                        <input id="m04-rlreason" name="reason" maxlength="255" class="sf-input mt-1 w-full" required x-ref="first">
                    </div>
                </template>

                {{-- إتمام التسجيل --}}
                <template x-if="d.kind === 'enroll'">
                    <div>
                        <label class="sf-label" for="m04-regno">{{ __('m04.form.registration_number') }}</label>
                        <input id="m04-regno" name="registration_number" maxlength="40" class="sf-input mt-1 w-full bidi-ltr" x-ref="first">
                        <p class="sf-hint mt-1">{{ __('m04.form.registration_hint') }}</p>
                    </div>
                </template>

                {{-- تسجيل استثناء --}}
                <template x-if="d.kind === 'exception'">
                    <div class="space-y-4">
                        <div>
                            <label class="sf-label" for="m04-ekind">{{ __('m04.form.exception_kind') }} <span class="text-red-600">*</span></label>
                            <select id="m04-ekind" name="kind" class="sf-input mt-1 w-full" required x-ref="first">
                                <template x-for="o in (d.options || [])" :key="o.value">
                                    <option :value="o.value" x-text="o.label"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="sf-label" for="m04-ereason">{{ __('m04.form.exception_reason') }} <span class="text-red-600">*</span></label>
                            <textarea id="m04-ereason" name="reason" rows="3" class="sf-input mt-1 w-full" maxlength="1000" required></textarea>
                        </div>
                    </div>
                </template>

                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" class="sf-btn sf-btn-secondary" @click="open = false">{{ __('m04.actions.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-primary">{{ __('m04.actions.confirm') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
