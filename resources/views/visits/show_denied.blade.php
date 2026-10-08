{{-- M03 S03 — نقص الصلاحية: موعد خارج نطاق الفروع (لا تُعرض بياناته) --}}
<x-app-layout
    :active="'M03'"
    title="{{ __('messages.module.M03') }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => __('messages.module.M03'), 'url' => route('visits.index')],
        ['label' => __('m03.show.crumb')],
    ]"
>
    <x-slot name="header">
        <div class="border-b border-line bg-surface px-4 lg:px-8 pt-4 pb-5">
            <a href="{{ route('visits.index', ['tab' => 'list']) }}" class="inline-flex min-h-6 items-center text-xs font-semibold text-primary-700 hover:underline">→ {{ __('m03.show.back') }}</a>
            <h1 class="mt-3 text-2xl font-semibold font-display">{{ __('m03.show.denied_heading') }}</h1>
        </div>
    </x-slot>
    <div class="px-4 lg:px-8 py-5">
        <x-card><x-state-permission :title="__('m03.show.denied_title')" :hint="__('m03.show.denied_hint')" /></x-card>
    </div>
</x-app-layout>
