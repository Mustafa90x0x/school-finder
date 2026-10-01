@props(['active' => null])

@php
$groups = \App\Support\ModuleCatalog::groups();
@endphp

<aside class="hidden lg:flex flex-col sf-sidebar h-screen sticky top-0 shrink-0 z-30">
    <x-sidebar-nav :active="$active" />
</aside>

<div x-data="{ open: false }" @open-sidebar.window="open = true" class="lg:hidden">
    <div
        x-cloak
        x-show="open"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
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
        class="fixed inset-y-0 right-0 z-50 w-72 max-w-[85vw] bg-surface border-e border-line overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-label="{{ __('messages.sidebar.sections') }}"
    >
        <x-sidebar-nav :active="$active" />
    </aside>
</div>