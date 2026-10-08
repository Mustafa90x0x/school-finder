{{-- زر «تعديل» يفتح الحوار المجاور، ويُعاد فتحه تلقائياً بعد خطأ تحقق في الصف نفسه. --}}
@if ($canManage)
    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="$refs.dlg.showModal()" x-init="@js(session('settings_row') === $dlgRow) && $nextTick(() => $refs.dlg.showModal())">
        <x-icon name="edit" class="w-3.5 h-3.5" />{{ $label ?? __('m11.edit') }}
    </button>
@else
    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" disabled title="{{ __('m11.no_manage_reason') }}">{{ $label ?? __('m11.edit') }}</button>
@endif
