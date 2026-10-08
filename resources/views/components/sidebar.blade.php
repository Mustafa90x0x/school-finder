@props(['active' => null])

{{-- سطح المكتب: القائمة الجانبية يميناً (RTL) والمحتوى يساراً. --}}
{{-- العمود بطول الصفحة كاملة (خلفيته ممتدة كما في لوحة التصميم)، والقائمة نفسها لاصقة بارتفاع الشاشة. --}}
<div class="hidden lg:block sf-sidebar shrink-0 z-30">
    <aside class="flex flex-col h-screen sticky top-0">
        <x-sidebar-nav :active="$active" />
    </aside>
</div>

{{--
    الهاتف/اللوحي: «المزيد» في الشريط السفلي يفتح هذه الورقة (MobMenu — M01…M12).
    الموديولات التي لا نسخة هاتف لها تبقى ظاهرة بوسم «سطح المكتب» ولا تُحذف.
--}}
<div x-data="{ open: false }" @open-sidebar.window="open = true" @keydown.escape.window="open = false" class="lg:hidden">
    <div
        x-cloak
        x-show="open"
        x-transition.opacity
        class="fixed inset-0 z-40 bg-black/40"
        x-on:click="open = false"
    ></div>
    <aside
        x-cloak
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-x-6"
        x-transition:enter-end="opacity-100 translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-x-0"
        x-transition:leave-end="opacity-0 translate-x-6"
        class="fixed inset-y-0 right-0 z-50 w-80 max-w-[88vw] flex flex-col bg-background border-s border-line overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('messages.shell.full_menu') }}"
    >
        <div class="flex justify-end px-3 pt-3">
            <button type="button" class="sf-touch text-muted hover:text-ink" x-on:click="open = false" aria-label="{{ __('messages.common.close') }}">
                <x-icon name="x" class="w-5 h-5" />
            </button>
        </div>
        <x-sidebar-nav :active="$active" mobile />
    </aside>
</div>
