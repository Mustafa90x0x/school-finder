@php
/*
 * M06 — ملف المؤسسة كما في لوحة التصميم (ص 28–37): عنوان وشارات الحالة وأزرار الرأس حسب الشاشة،
 * تبويبات الشاشات العشر، ثم محتوى التبويب (organization/tabs/*). كل رقم من قاعدة البيانات.
 */
$moduleName = __('messages.module.M06');
$ui = fn (string $key, array $r = []) => __('messages.org.ui.' . $key, $r);
$tabUrl = fn (string $t, array $q = []) => route('organization.index', ['tab' => $t] + $q);
$missingCount = $readiness->where('done', false)->count();
$hasFeatured = $media->contains('is_featured', true);
$changesCount = $changes->count();
$stateColors = ['draft' => 'b-gray', 'ready' => 'b-teal', 'review' => 'b-blue', 'published' => 'b-green', 'needs_fix' => 'b-red', 'unpublished' => 'b-gray'];
$noWrite = __('m06.no_write');
$noExport = __('m06.no_export');
@endphp

<x-app-layout
    :active="'M06'"
    title="{{ $moduleName }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('organization.index')],
    ]"
>
    <x-slot name="header">
        <x-page-header :title="$moduleName">
            <x-slot name="badge">
                @if ($tab === 'publish')
                    <span class="m06-bd {{ $stateColors[$pubState] }}">{{ __('m06.pub_states.' . $pubState) }}</span>
                @else
                    @if ($changesCount > 0)
                        <span class="m06-bd b-amber">{{ trans_choice('m06.header.changes', $changesCount, ['count' => $changesCount]) }}</span>
                    @endif
                    <span class="m06-bd {{ $org->is_published ? 'b-green' : 'b-gray' }}">{{ $org->is_published ? __('m06.header.published') : __('m06.header.not_published') }}</span>
                @endif
            </x-slot>
            <x-slot name="actions">
                @switch($tab)
                    @case('basic')
                        <button type="submit" form="m06-basics" class="sf-btn sf-btn-secondary" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif>{{ __('m06.header.save_draft') }}</button>
                        <a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-secondary"><x-icon name="eye" class="w-4 h-4" />{{ __('m06.header.preview') }}</a>
                        @break
                    @case('publish')
                        <form method="POST" action="{{ route('organization.draft') }}">
                            @csrf
                            <button type="submit" class="sf-btn sf-btn-secondary" @disabled(! $canWrite) @if (! $canWrite) title="{{ $noWrite }}" @endif>{{ __('m06.header.save_draft') }}</button>
                        </form>
                        @break
                    @case('reviews')
                    @case('followers')
                    @case('publishlog')
                        @php
                            $exportRoute = ['reviews' => 'organization.reviews.export', 'followers' => 'organization.followers.export', 'publishlog' => 'organization.versions.export'][$tab];
                            $exportLabel = $tab === 'followers' ? __('m06.header.export_allowed') : __('m06.header.export');
                        @endphp
                        @if ($canExport)
                            <a href="{{ route($exportRoute) }}" class="sf-btn sf-btn-secondary">{{ $exportLabel }}</a>
                        @else
                            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ $noExport }}" aria-describedby="m06-no-export">{{ $exportLabel }}</button>
                            <span id="m06-no-export" class="sr-only">{{ $noExport }}</span>
                        @endif
                        @break
                    @default
                        <a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-secondary"><x-icon name="eye" class="w-4 h-4" />{{ __('m06.header.preview') }}</a>
                        <a href="{{ $tabUrl('publish') }}" class="sf-btn sf-btn-primary">{{ __('m06.header.review_publish') }}</a>
                @endswitch
            </x-slot>
            <x-slot name="tabs">
                <x-tabs
                    :label="__('m06.header.tabs_label')"
                    :items="[
                        ['key' => 'overview', 'label' => __('messages.org.tabs.overview'), 'url' => $tabUrl('overview')],
                        ['key' => 'basic', 'label' => __('messages.org.tabs.basic'), 'url' => $tabUrl('basic')],
                        ['key' => 'branches', 'label' => __('messages.org.tabs.branches'), 'url' => $tabUrl('branches')],
                        ['key' => 'programs', 'label' => __('messages.org.tabs.programs'), 'url' => $tabUrl('programs')],
                        ['key' => 'facilities', 'label' => __('messages.org.tabs.facilities'), 'url' => $tabUrl('facilities')],
                        ['key' => 'media', 'label' => __('messages.org.tabs.media'), 'url' => $tabUrl('media')],
                        ['key' => 'publish', 'label' => __('messages.org.tabs.publish'), 'url' => $tabUrl('publish')],
                        ['key' => 'reviews', 'label' => __('messages.org.tabs.reviews'), 'url' => $tabUrl('reviews')],
                        ['key' => 'followers', 'label' => __('messages.org.tabs.followers'), 'url' => $tabUrl('followers')],
                        ['key' => 'publishlog', 'label' => __('messages.org.tabs.publishlog'), 'url' => $tabUrl('publishlog')],
                    ]"
                    :active="$tab"
                />
            </x-slot>
        </x-page-header>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        @include('organization.tabs.' . $tab)
    </div>
</x-app-layout>
