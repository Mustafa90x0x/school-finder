{{--
    زر إجراء يعرض سبب المنع حين يكون معطّلاً — «ممنوع الآن — {الإجراء}: {السبب}».

    الاستعمال:
        <x-action-button type="submit">حفظ</x-action-button>
        <x-action-button href="{{ $url }}" variant="secondary" size="sm">فتح</x-action-button>
        <x-action-button :disabled="true" reason="الحضور يُسجَّل في يوم الموعد لا قبله">تسجيل الحضور</x-action-button>
        <x-action-button :permission="['M05', 'record']">تعديل السعة</x-action-button>
        <x-action-button permission-key="m06.publish">نشر</x-action-button>

    السبب يأتي من المتحكم أو الخدمة (قاعدة الخادم نفسها)، لا يُخترع هنا.
    reason-display="inline" (افتراضي) يكتب السبب تحت الزر؛ "hidden" يبقيه لقارئ الشاشة وحده.
    الصلاحية تُقرأ من PermissionScopeService — بلا نظام صلاحيات ثانٍ؛ والخادم يبقى الحَكَم.
--}}
@props([
    'href' => null,
    'type' => 'button',
    'variant' => 'primary',
    'size' => null,
    'icon' => null,
    'disabled' => false,
    'reason' => null,
    'reasonDisplay' => 'inline',
    'permission' => null,
    'permissionKey' => null,
])

@php
    $user = auth()->user();

    if ($permissionKey !== null) {
        $permitted = \App\Services\PermissionScopeService::canKey($user, $permissionKey);
        $requiredKey = $permissionKey;
    } elseif (is_array($permission) && count($permission) >= 1) {
        [$pModule, $pLevel] = [$permission[0], $permission[1] ?? 'screen'];
        $permitted = \App\Services\PermissionScopeService::can($user, $pModule, $pLevel);
        $requiredKey = \App\Services\PermissionScopeService::permissionKey($pModule, $pLevel);
    } else {
        $permitted = true;
        $requiredKey = null;
    }

    $isDisabled = (bool) $disabled || ! $permitted;
    $why = $reason;
    if (! $permitted && $why === null) {
        $why = __('messages.ui.permission_required', ['permission' => $requiredKey]);
    }

    $variants = ['primary', 'secondary', 'ghost', 'danger'];
    $variant = in_array($variant, $variants, true) ? $variant : 'primary';
    $classes = 'sf-btn sf-btn-'.$variant.($size === 'sm' ? ' sf-btn-sm' : ($size === 'lg' ? ' sf-btn-lg' : ''));

    $reasonId = $isDisabled && $why ? 'sf-reason-'.\Illuminate\Support\Str::random(8) : null;
    $label = trim(strip_tags((string) $slot));
@endphp

<span class="inline-flex flex-col items-start gap-1">
    @if ($isDisabled)
        <button
            type="button"
            disabled
            aria-disabled="true"
            @if ($reasonId) aria-describedby="{{ $reasonId }}" title="{{ $why }}" @endif
            {{ $attributes->except(['form', 'formaction', 'onclick', 'x-on:click', '@click'])->merge(['class' => $classes]) }}
        >
            @if ($icon)<x-icon :name="$icon" class="w-4 h-4" />@endif
            {{ $slot }}
        </button>
    @elseif ($href)
        <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
            @if ($icon)<x-icon :name="$icon" class="w-4 h-4" />@endif
            {{ $slot }}
        </a>
    @else
        <button type="{{ in_array($type, ['button', 'submit', 'reset'], true) ? $type : 'button' }}" {{ $attributes->merge(['class' => $classes]) }}>
            @if ($icon)<x-icon :name="$icon" class="w-4 h-4" />@endif
            {{ $slot }}
        </button>
    @endif

    @if ($reasonId)
        <span id="{{ $reasonId }}" @class(['text-[11px] text-muted leading-snug', 'sr-only' => $reasonDisplay === 'hidden'])>
            {{ __('messages.ui.blocked_prefix') }} — @if ($label !== ''){{ $label }}: @endif{{ $why }}
        </span>
    @endif
</span>
