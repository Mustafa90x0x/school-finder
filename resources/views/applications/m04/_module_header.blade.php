{{--
    رأس موديول M04 (لوحة التصميم ص 6، 20–23): العنوان · «تصدير» (و«طلب جديد» في «كل الطلبات») ·
    تبويبات الموديول الخمسة؛ العدّاد على الطوابير الأربعة = ما ينتظر إجراءً فيها.
--}}
<x-page-header :title="__('messages.module.M04')">
    <x-slot name="actions">
        @if ($canExport)
            <a href="{{ route('applications.export', $exportParams ?? []) }}" class="sf-btn sf-btn-secondary">{{ __('messages.applications.list.export') }}</a>
        @else
            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m04.why.no_export_permission') }}">{{ __('messages.applications.list.export') }}</button>
        @endif
        @if ($activeTab === 'all')
            <a href="{{ route('applications.create') }}" class="sf-btn sf-btn-primary">
                <x-icon name="plus" class="w-4 h-4" />
                {{ __('messages.applications.list.new') }}
            </a>
        @endif
    </x-slot>
    <x-slot name="tabs">
        <x-tabs
            :items="[
                ['key' => 'all',        'label' => __('messages.applications.tabs.all'), 'url' => route('applications.index', ['tab' => 'all'])],
                ['key' => 'documents',  'label' => __('messages.applications.tabs.documents'), 'count' => $counts['documents'], 'url' => route('applications.index', ['tab' => 'documents'])],
                ['key' => 'interviews', 'label' => __('messages.applications.tabs.interviews'), 'count' => $counts['interviews'], 'url' => route('applications.index', ['tab' => 'interviews'])],
                ['key' => 'decisions',  'label' => __('messages.applications.tabs.decisions'), 'count' => $counts['decisions'], 'url' => route('applications.index', ['tab' => 'decisions'])],
                ['key' => 'enrolled',   'label' => __('messages.applications.tabs.enrolled'), 'count' => $counts['enrolled'], 'url' => route('applications.index', ['tab' => 'enrolled'])],
            ]"
            :active="$activeTab"
        />
    </x-slot>
</x-page-header>
