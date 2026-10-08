@props([
    'crumbs' => [],
    'title' => null,
])

@php
use App\Support\PanelContext;

$years = PanelContext::academicYears();
$selectedYear = PanelContext::selectedYear();
$initial = mb_substr(auth()->user()->name ?? '؟', 0, 1);
@endphp

<header class="sf-topbar sticky top-0 z-30 flex items-center gap-3 px-4 lg:px-8" aria-label="{{ __('messages.nav.app_bar') }}">

    {{-- مسار التنقل يعكس الطبقات الثلاث: لوحة المؤسسة / الموديول / الشاشة (أو السجل / تبويبه) --}}
    <x-breadcrumbs :items="$crumbs" class="flex min-w-0" />

    <div class="ms-auto flex items-center gap-2">

        <form
            role="search"
            class="hidden xl:flex sf-search w-[22rem]"
            x-data
            @submit.prevent="window.dispatchEvent(new CustomEvent('sf-toast', { detail: { message: @js(__('messages.shell.search_pending')), type: 'info' } }))"
        >
            <x-icon name="search" class="w-4 h-4 shrink-0" />
            <input type="search" placeholder="{{ __('messages.shell.search_placeholder') }}" aria-label="{{ __('messages.shell.search_label') }}">
        </form>

        {{--
            مُبدّل العام الدراسي. يكتب ?year= في عنوان الشاشة الحالية — المرشح نفسه الذي تقرؤه
            شاشات M02 وM04 وM05 — فلا توجد حالة عام ثانية مخفية في الجلسة.
        --}}
        @if ($years->isNotEmpty())
            <div x-data="{ open: false }" class="relative hidden sm:block" @keydown.escape.window="open = false">
                <button
                    type="button"
                    class="sf-topbar-control"
                    x-on:click="open = !open"
                    x-on:click.outside="open = false"
                    aria-haspopup="listbox"
                    :aria-expanded="open.toString()"
                    aria-label="{{ __('messages.shell.year_label') }}"
                >
                    <span class="font-semibold">{{ __('messages.shell.year_prefix') }} <span class="bidi-ltr">{{ $selectedYear?->name }}</span></span>
                    <x-icon name="chevron-down" class="w-4 h-4 text-muted" />
                </button>
                <ul
                    x-cloak
                    x-show="open"
                    x-transition.opacity
                    class="absolute end-0 mt-2 min-w-48 sf-card shadow-pop rounded-xl p-1 z-40"
                    role="listbox"
                    aria-label="{{ __('messages.shell.year_label') }}"
                >
                    @foreach ($years as $year)
                        @php($isSelected = $selectedYear && $selectedYear->id === $year->id)
                        <li role="option" aria-selected="{{ $isSelected ? 'true' : 'false' }}">
                            <a
                                href="{{ request()->fullUrlWithQuery(['year' => $year->id, 'page' => null]) }}"
                                class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg text-xs {{ $isSelected ? 'bg-primary-50 text-primary-700 font-semibold' : 'text-ink hover:bg-primary-50' }}"
                            >
                                <span class="bidi-ltr">{{ $year->name }}</span>
                                @if ($year->is_current)
                                    <span class="text-[10px] text-muted">{{ __('messages.shell.current_year') }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <button
            type="button"
            class="sf-topbar-icon"
            x-data
            @click="window.dispatchEvent(new CustomEvent('sf-toast', { detail: { message: @js(__('messages.shell.no_notifications')), type: 'info' } }))"
            aria-label="{{ __('messages.shell.notifications') }}"
        >
            <x-icon name="bell" class="w-5 h-5" />
        </button>

        <div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false">
            <button
                type="button"
                class="flex h-10 w-10 items-center justify-center rounded-full bg-primary-100 text-primary-700 font-semibold text-sm hover:ring-2 hover:ring-primary-200"
                x-on:click="open = !open"
                x-on:click.outside="open = false"
                aria-haspopup="menu"
                :aria-expanded="open.toString()"
                aria-label="{{ __('messages.shell.account_menu') }}"
            >
                <span aria-hidden="true">{{ $initial }}</span>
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
                class="absolute end-0 mt-2 w-60 sf-card shadow-pop rounded-xl p-1 z-40"
                role="menu"
            >
                <div class="px-3 py-2.5 border-b border-line mb-1">
                    <div class="text-xs font-semibold truncate">{{ auth()->user()->name ?? '' }}</div>
                    <div class="text-[11px] text-muted bidi-ltr truncate">{{ auth()->user()->email ?? '' }}</div>
                </div>
                <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-medium text-ink hover:bg-primary-50" role="menuitem">
                    <x-icon name="user-circle" class="w-4 h-4 text-muted" />
                    {{ __('messages.shell.profile') }}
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
