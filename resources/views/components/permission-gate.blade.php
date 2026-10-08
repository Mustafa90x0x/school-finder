{{--
    بوابة عرض مبنية على الصلاحيات القائمة (PermissionScopeService) — ليست نظام صلاحيات ثانياً
    ولا بديلاً عن فحص الخادم: المسار والمتحكم والخدمة تبقى الحَكَم، وهذه للواجهة فقط.

    الأنماط:
        // يظهر المحتوى لمن يملك الصلاحية، ولا شيء لغيره (افتراضي)
        <x-permission-gate module="M05" level="record"> … </x-permission-gate>

        // لغير المالك: محتوى بديل (مثلاً زر معطّل بسببه)
        <x-permission-gate module="M05" level="record">
            … الإجراء …
            <x-slot:denied>
                <x-action-button :disabled="true" :reason="__('messages.ui.permission_missing')">تعديل السعة</x-action-button>
            </x-slot:denied>
        </x-permission-gate>

        // لغير المالك: سطر يشرح الصلاحية المطلوبة
        <x-permission-gate permission-key="m06.publish" fallback="reason"> … </x-permission-gate>

    module + level (screen | record | link | export | document) أو permission-key لمفتاح صريح.
--}}
@props([
    'module' => null,
    'level' => 'screen',
    'permissionKey' => null,
    'fallback' => 'hide',
])

@php
    $user = auth()->user();

    if ($permissionKey !== null) {
        $allowed = \App\Services\PermissionScopeService::canKey($user, $permissionKey);
        $required = $permissionKey;
    } elseif ($module !== null) {
        $allowed = \App\Services\PermissionScopeService::can($user, $module, $level);
        $required = \App\Services\PermissionScopeService::permissionKey($module, $level);
    } else {
        // بلا صلاحية محددة لا يُفترض الإذن: البوابة تُغلق ولا تُفتح على خطأ استعمال.
        $allowed = false;
        $required = null;
    }
@endphp

@if ($allowed)
    {{ $slot }}
@elseif (isset($denied))
    {{ $denied }}
@elseif ($fallback === 'reason')
    <p {{ $attributes->merge(['class' => 'text-[11px] text-muted']) }} role="note">
        {{ __('messages.ui.permission_missing') }}
        @if ($required)
            <span class="bidi-ltr">({{ $required }})</span>
        @endif
    </p>
@endif
