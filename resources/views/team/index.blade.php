{{--
    M09 الفريق والصلاحيات — لوحة التصميم ص 53–56 (أعضاء الفريق · الأدوار · نطاق الوصول · سجل التدقيق).
    كل رقم وقائمة من قاعدة البيانات ضمن مؤسسة المستخدم؛ كل زر يعمل فعلاً أو يظهر معطّلاً بسببه.
--}}
@php
$moduleName = __('messages.module.M09');
$auditQuery = array_filter(request()->only(['actor', 'action', 'module', 'period']));
@endphp

<x-app-layout
    :active="'M09'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="actions">
                @if ($tab === 'members')
                    @if ($can['export'])
                        <a href="{{ route('team.members.export') }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.export_allowed') }}</a>
                    @else
                        <x-action-button variant="secondary" :disabled="true" :reason="\App\Support\M09M10\Access::reason('team_export')" reason-display="hidden">{{ __('m09m10.common.export_allowed') }}</x-action-button>
                    @endif
                    @if ($can['members'])
                        <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('open-modal', 'm09-invite')"><x-icon name="plus" class="w-4 h-4" />{{ __('m09m10.members.invite') }}</button>
                    @else
                        <x-action-button icon="plus" :disabled="true" :reason="\App\Support\M09M10\Access::reason('members')" reason-display="hidden">{{ __('m09m10.members.invite') }}</x-action-button>
                    @endif
                @elseif ($tab === 'roles')
                    @if ($can['roles'])
                        <button type="button" class="sf-btn sf-btn-primary" x-data @click="$dispatch('open-modal', 'm09-role-add')"><x-icon name="plus" class="w-4 h-4" />{{ __('m09m10.roles.create') }}</button>
                    @else
                        <x-action-button icon="plus" :disabled="true" :reason="\App\Support\M09M10\Access::reason('roles')" reason-display="hidden">{{ __('m09m10.roles.create') }}</x-action-button>
                    @endif
                @elseif ($tab === 'scope')
                    <a href="#role-tester" class="sf-btn sf-btn-secondary">{{ __('m09m10.scope.tester.title') }}</a>
                @elseif ($tab === 'audit')
                    @if ($can['audit'] && $can['export'])
                        <a href="{{ route('team.audit.export', $auditQuery) }}" class="sf-btn sf-btn-secondary">{{ __('m09m10.common.export_allowed') }}</a>
                    @else
                        <x-action-button variant="secondary" :disabled="true" :reason="\App\Support\M09M10\Access::reason($can['audit'] ? 'team_export' : 'audit')" reason-display="hidden">{{ __('m09m10.common.export_allowed') }}</x-action-button>
                    @endif
                @endif
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :items="[
                        ['key' => 'members', 'label' => __('messages.team.tabs.members'), 'url' => route('team.index', ['tab' => 'members'])],
                        ['key' => 'roles', 'label' => __('messages.team.tabs.roles'), 'url' => route('team.index', ['tab' => 'roles'])],
                        ['key' => 'scope', 'label' => __('messages.team.tabs.scope'), 'url' => route('team.index', ['tab' => 'scope'])],
                        ['key' => 'audit', 'label' => __('messages.team.tabs.audit'), 'url' => route('team.index', ['tab' => 'audit'])],
                    ]"
                    :active="$tab"
                    :label="__('m09m10.common.module_screens')"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8">
        @include('team.tabs.' . $tab)
    </div>
</x-app-layout>
