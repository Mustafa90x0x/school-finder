{{--
    شريط الإجراءات الثابت (تصميم M07 S02…S05): الإجراء الأساسي و«السابق» يساراً،
    و«إلغاء» و«حفظ كمسودة» و«معاينة الإعلان» يميناً.
    الخطوة 3: «الدفع والمتابعة» لمن يملك الإذن المالي، وإلا «إرسال للموافقة والمتابعة»؛ «التالي» بعد الدفع.
    الخطوة 4: «تأكيد ونشر الحملة».
--}}
@php
    $primaryLabel = match (true) {
        $step === 4 => __('messages.campaigns.review.publish'),
        $step === 3 && $campaign?->paid_at === null => match (true) {
            ! $canPay => __('messages.campaigns.package.request_next'),
            $gatewayConnected ?? false => __('messages.campaigns.package.pay_next'),
            default => __('m07.payment.issue_next'),
        },
        default => __('messages.campaigns.wizard.next'),
    };
@endphp
<div class="sf-wizard-footer">
    <div class="flex items-center gap-2">
        <a href="{{ route('campaigns.index') }}" class="sf-btn sf-btn-ghost text-ink">{{ __('messages.common.cancel') }}</a>
        @if ($step < 4)
            <button type="submit" name="intent" value="draft" class="sf-btn sf-btn-secondary sf-btn-lg">{{ __('messages.campaigns.wizard.save_draft') }}</button>
        @else
            <button type="submit" name="commit" value="save" class="sf-btn sf-btn-secondary sf-btn-lg">{{ __('messages.campaigns.wizard.save_draft') }}</button>
        @endif
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-lg hidden sm:inline-flex" @click="preview = true">
            <x-icon name="eye" class="w-4 h-4" />
            {{ __('messages.campaigns.wizard.preview_ad') }}
        </button>
    </div>
    <div class="flex items-center gap-2">
        @if ($step > 1)
            <a href="{{ route('campaigns.create', ['step' => $step - 1, 'campaign' => $campaign?->id]) }}" class="sf-btn sf-btn-secondary sf-btn-lg hidden sm:inline-flex">{{ __('messages.campaigns.wizard.back') }}</a>
        @endif
        @if ($step === 3 && $campaign?->paid_at === null)
            {{-- سعر الباقة المختارة غير معتمد (قرار معلّق): لا مبلغ يُحسب، فلا دفع ولا طلب. --}}
            <button type="submit" name="intent" value="next" class="sf-btn sf-btn-primary sf-btn-lg"
                    :disabled="pkg && pkg.price === null" :title="pkg && pkg.price === null ? @js(__('m07.payment.price_pending_btn')) : ''">{{ $primaryLabel }}</button>
        @elseif ($step < 4)
            <button type="submit" name="intent" value="next" class="sf-btn sf-btn-primary sf-btn-lg">{{ $primaryLabel }}</button>
        @else
            @php $unmet = ($launchChecks ?? []) !== [] && in_array(false, $launchChecks, true); @endphp
            <button type="submit" name="commit" value="launch" class="sf-btn sf-btn-primary sf-btn-lg" @disabled($unmet) @if ($unmet) title="{{ __('messages.campaigns.review.blocked_note') }}" @endif>{{ $primaryLabel }}</button>
        @endif
    </div>
</div>
