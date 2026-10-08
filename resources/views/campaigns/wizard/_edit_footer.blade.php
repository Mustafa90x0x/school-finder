{{-- شريط الإجراءات في نمط «تعديل حملة منشورة»: إلغاء يعود إلى الإعداد، والحفظ يرفع الإصدار. --}}
<div class="sf-wizard-footer">
    <div class="flex items-center gap-2">
        <a href="{{ route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings']) }}" class="sf-btn sf-btn-ghost text-ink">{{ __('messages.common.cancel') }}</a>
        <button type="button" class="sf-btn sf-btn-secondary sf-btn-lg hidden sm:inline-flex" @click="preview = true">
            <x-icon name="eye" class="w-4 h-4" />
            {{ __('messages.campaigns.wizard.preview_ad') }}
        </button>
        <span class="hidden md:inline text-xs text-muted">{{ $step === 1 ? __('m07.edit.note', ['v' => $campaign->version + 1]) : __('m07.edit.creative_note') }}</span>
    </div>
    <button type="submit" class="sf-btn sf-btn-primary sf-btn-lg">{{ $step === 1 ? __('m07.edit.save') : __('m07.edit.add') }}</button>
</div>
