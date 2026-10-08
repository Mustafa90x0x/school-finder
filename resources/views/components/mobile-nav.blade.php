@props(['active' => null])

@php
/*
 * القائمة الثابتة على الهاتف (ملف التسليم ص 3): الشريط الجانبي يصير شريطاً سفلياً
 * بأربعة تبويبات + «المزيد». «المزيد» يفتح القائمة الكاملة (الموديولات الاثنا عشر).
 * القاعدة: الهاتف يسجل ما حدث، وسطح المكتب يقرر ما سيحدث.
 */
$tab = request()->query('tab');
$routeName = request()->route()?->getName();

$items = [
    [
        'label' => __('messages.shell.mob_home'),
        'icon' => 'home',
        'url' => route('dashboard'),
        'active' => $active === 'M01',
    ],
    [
        'label' => __('messages.shell.mob_inbox'),
        'icon' => 'inbox',
        'url' => route('leads.index', ['tab' => 'inquiries']),
        'active' => $active === 'M02' && $routeName === 'leads.index' && $tab === 'inquiries',
    ],
    [
        'label' => __('messages.shell.mob_visits'),
        'icon' => 'calendar',
        'url' => route('visits.index'),
        'active' => $active === 'M03',
    ],
    [
        'label' => __('messages.shell.mob_leads'),
        'icon' => 'users',
        'url' => route('leads.index'),
        'active' => $active === 'M02' && ! ($routeName === 'leads.index' && $tab === 'inquiries'),
    ],
];

$anyActive = collect($items)->contains('active', true);
@endphp

<nav class="sf-mobile-nav lg:hidden" aria-label="{{ __('messages.shell.mobile_nav') }}">
    <ul class="grid grid-cols-5">
        @foreach ($items as $item)
            <li>
                <a
                    href="{{ $item['url'] }}"
                    class="sf-mobile-nav-item {{ $item['active'] ? 'is-active' : '' }}"
                    @if ($item['active']) aria-current="page" @endif
                >
                    <x-icon :name="$item['icon']" class="w-6 h-6" />
                    <span>{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
        <li>
            <button
                type="button"
                class="sf-mobile-nav-item w-full {{ $anyActive ? '' : 'is-active' }}"
                x-data
                @click="$dispatch('open-sidebar')"
                aria-haspopup="dialog"
            >
                <x-icon name="menu" class="w-6 h-6" />
                <span>{{ __('messages.common.more') }}</span>
            </button>
        </li>
    </ul>
</nav>
