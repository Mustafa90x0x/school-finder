@props([
    'crumbs' => [],
    'title' => null,
])

<header class="sf-topbar sticky top-0 z-30 flex items-center gap-2 px-4 lg:px-8">
    <button
        type="button"
        class="lg:hidden inline-flex items-center justify-center h-10 w-10 rounded-lg text-muted hover:bg-primary-50 hover:text-ink"
        @click="$dispatch('open-sidebar')"
        aria-label="فتح القائمة"
    >
        <x-icon name="menu" class="w-6 h-6" />
    </button>

    <x-breadcrumbs :items="$crumbs" class="hidden md:flex min-w-0" />

    <div class="ms-auto flex items-center gap-1.5">

        <form
            class="hidden lg:block sf-search w-72"
            x-data
            @submit.prevent="window.dispatchEvent(new CustomEvent('sf-toast', { detail: { message: 'البحث الشامل يُفعَّل في مرحلة لاحقة', type: 'info' } }))"
        >
            <x-icon name="search" class="w-4 h-4" />
            <input type="search" placeholder="{{ __('messages.common.search_placeholder') }}" aria-label="{{ __('messages.common.search') }}">
        </form>

        <button
            type="button"
            class="relative inline-flex items-center justify-center h-10 w-10 rounded-lg text-muted hover:bg-primary-50 hover:text-ink"
            @click="window.dispatchEvent(new CustomEvent('sf-toast', { detail: { message: 'لا توجد إشعارات جديدة', type: 'info' } }))"
            aria-label="الإشعارات"
        >
            <x-icon name="bell" class="w-5 h-5" />
        </button>

        <div x-data="{ open: false }" class="relative">
            <button
                type="button"
                class="inline-flex items-center gap-2 ms-1 pe-1.5 ps-0.5 h-10 rounded-lg text-muted hover:text-ink"
                x-on:click="open = !open"
                x-on:click.outside="open = false"
                aria-haspopup="true"
                :aria-expanded="open.toString()"
            >
                <span class="flex h-8 w-8 items-center justify-center rounded-full bg-primary-100 text-primary-700 font-semibold text-sm">
                    {{ mb_substr(auth()->user()->name ?? '؟', 0, 1) }}
                </span>
                <x-icon name="chevron-down" class="w-4 h-4" />
            </button>
            <div
                x-cloak
                x-show="open"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
                class="absolute end-0 mt-2 w-56 sf-card shadow-pop rounded-xl p-1"
                role="menu"
            >
                <div class="px-3 py-2.5 border-b border-line mb-1">
                    <div class="text-xs font-semibold truncate">{{ auth()->user()->name ?? '' }}</div>
                    <div class="text-[10px] text-muted bidi-ltr truncate">{{ auth()->user()->email ?? '' }}</div>
                </div>
                <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium text-ink hover:bg-primary-50" role="menuitem">
                    <x-icon name="user-circle" class="w-4 h-4 text-muted" />
                    {{ __('messages.nav.home') }}
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium text-red-500 hover:bg-red-100/60" role="menuitem">
                        <x-icon name="logout" class="w-4 h-4" />
                        {{ __('messages.auth.logout') }}
                    </button>
                </form>
            </div>
        </div>

    </div>
</header>