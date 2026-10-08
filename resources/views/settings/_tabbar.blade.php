{{--
    شريط تبويبات الإعدادات (M11) كما في لوحة التصميم — ثلاثة عشر تبويباً بهذا الترتيب.
    «التواصل والإشعارات» (S07) شاشة M12 تُفتح من هنا، و«جاهزية التشغيل» (M11+) لها مسارها.
    الاستخدام: @include('settings._tabbar', ['active' => 'org', 'counts' => [...]])
--}}
@php
$active = $active ?? null;
$counts = $counts ?? [];
$settingsTabKeys = ['org', 'structure', 'leads', 'admissions', 'visits', 'enrollment', 'comms', 'attribution', 'integrations', 'import', 'data', 'security', 'readiness'];
$settingsTabItems = [];
foreach ($settingsTabKeys as $k) {
    $settingsTabItems[] = [
        'key' => $k,
        'label' => __('settings_tabs.' . $k),
        'count' => $counts[$k] ?? null,
        'url' => match ($k) {
            'comms' => route('communications.index'),
            'readiness' => route('settings.readiness.index'),
            default => route('settings.index', ['tab' => $k]),
        },
    ];
}
@endphp
<x-tabs :items="$settingsTabItems" :active="$active" :label="__('messages.module.M11')" class="sf-tabs-wrap" />
