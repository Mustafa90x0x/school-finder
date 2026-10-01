{{--
    $outOfScope يفصل سبب المنع عن غيره: الرفض هنا فحص نطاق فرع لا
    فحص صلاحية، فعرض «مطلوب: m02.record» يوهم المستخدم بأن منحه إياه
    سيفتح السجل — وهو لن يفعل.
--}}
@props(['module' => null, 'requiredPermission' => null, 'outOfScope' => false])

@php
$moduleData = \App\Support\ModuleCatalog::find($module ?? '');
$moduleName = $moduleData ? __('messages.module.' . $module) : __('messages.module.code');
@endphp

<x-app-layout
    :active="$module"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-page-header
        :title="$outOfScope ? __('messages.state.scope_title') : __('messages.state.permission_title')"
        :subtitle="$moduleName"
    />

    <div class="p-4 lg:p-8">
        <x-card>
            <x-state-permission
                :title="$outOfScope ? __('messages.state.scope_title') : null"
                :hint="$outOfScope ? __('messages.state.scope_hint') : null"
                :required-permission="$outOfScope ? null : $requiredPermission"
            >
                <x-slot name="actions">
                    <a href="{{ route('dashboard') }}" class="sf-btn sf-btn-primary">
                        {{ __('messages.breadcrumb.dashboard') }}
                    </a>
                    @if (auth()->user()?->isSuperAdmin())
                        <a href="{{ route('team.index') }}" class="sf-btn sf-btn-secondary">
                            {{ __('messages.state.permission_learn_more') }}
                        </a>
                    @endif
                </x-slot>
            </x-state-permission>
        </x-card>
    </div>
</x-app-layout>