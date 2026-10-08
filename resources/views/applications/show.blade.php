@php
/*
 * M04 S03 — ملف الطلب (لوحة التصميم ص 16–19): العنوان «الاسم رقم الطلب»، «فتح ملف العميل» و«طباعة الطلب»،
 * سطر الحالة (المعالجة · القرار · التسجيل · الفرع · الصف · العام · ولي الأمر · المصدر)، وتبويبات السجل الخمسة.
 */
use App\Http\Controllers\ApplicationController;
use App\Services\M04\AdmissionState;

$moduleName = __('messages.module.M04');
$stage = AdmissionState::stageCell($application);
$decision = AdmissionState::decisionCell($application);
$enrollmentKey = AdmissionState::enrollmentState($application);
$scope = collect([$application->branch?->name, $application->grade, $application->academicYear?->name])->filter()->implode(' · ');
$title = trim($application->full_name.' '.$application->reference);
@endphp

<x-app-layout
    :active="'M04'"
    title="{{ $title }}"
    :crumbs="[
        ['label' => __('messages.breadcrumb.dashboard'), 'url' => route('dashboard')],
        ['label' => $moduleName, 'url' => route('applications.index')],
        ['label' => __('m04.file.crumb'), 'url' => route('applications.show', $application)],
    ]"
>
    <x-slot name="header">
        <div class="px-4 lg:px-8 pt-6 lg:pt-8 pb-4 print:pt-2">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <h1 class="text-2xl lg:text-[2rem] font-bold font-display leading-tight">
                    {{ $application->full_name }} <span class="bidi-ltr">{{ $application->reference }}</span>
                </h1>
                <div class="flex flex-wrap items-center gap-2 print:hidden">
                    @if ($application->opportunity)
                        <a href="{{ route('leads.show', $application->opportunity) }}" class="sf-btn sf-btn-secondary">{{ __('m04.file.open_lead') }}</a>
                    @endif
                    <button type="button" class="sf-btn sf-btn-secondary" onclick="window.print()">{{ __('m04.file.print') }}</button>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-xs">
                <span class="text-muted">{{ __('m04.file.processing') }}</span>
                @include('applications.m04._badge', $stage)
                <span class="text-muted">{{ __('m04.file.decision') }}</span>
                @if ($decision)
                    @include('applications.m04._badge', $decision)
                @else
                    <span class="sf-badge badge-gray">{{ __('m04.decision.none_short') }}</span>
                @endif
                <span class="text-muted">{{ __('m04.file.enrollment') }}</span>
                @include('applications.m04._badge', ['label' => __('m04.enrollment.'.$enrollmentKey), 'color' => AdmissionState::ENROLLMENT_COLORS[$enrollmentKey]])
                <span class="ms-auto text-muted">{{ $scope }}</span>
                <span class="text-muted" aria-hidden="true">·</span>
                @if ($application->opportunity)
                    <a href="{{ route('leads.show', $application->opportunity) }}" class="text-primary-700 underline underline-offset-2">{{ $application->guardian_name ?: $application->opportunity->full_name }}</a>
                @else
                    <span>{{ $application->guardian_name ?: '—' }}</span>
                @endif
                <span class="text-muted">{{ ApplicationController::sourceLabel($application) }}</span>
            </div>

            <div class="mt-5 print:hidden">
                {{-- تبويبات السجل الخمسة لملف الطلب (M04 S03) — لا تغيّر الموديول النشط --}}
                <x-tabs
                    :label="__('messages.applications.record_tabs_label')"
                    :items="[
                        ['key' => 'overview',   'label' => __('messages.applications.tabs_profile.overview'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'overview'])],
                        ['key' => 'documents',  'label' => __('messages.applications.tabs_profile.documents'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'documents'])],
                        ['key' => 'evaluation', 'label' => __('messages.applications.tabs_profile.evaluation'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'evaluation'])],
                        ['key' => 'decision',   'label' => __('messages.applications.tabs_profile.decision'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'decision'])],
                        ['key' => 'activity',   'label' => __('messages.applications.tabs_profile.activity'), 'url' => route('applications.show', ['application' => $application, 'tab' => 'activity'])],
                    ]"
                    :active="$tab"
                />
            </div>
        </div>
    </x-slot>

    <div class="px-4 lg:px-8 pb-8 space-y-4">
        @include('applications.m04._errors')

        @if ($tab === 'overview')
            @include('applications.file._overview')
        @elseif ($tab === 'documents')
            @include('applications.file._documents')
        @elseif ($tab === 'evaluation')
            @include('applications.file._evaluation')
        @elseif ($tab === 'decision')
            @include('applications.file._decision')
        @elseif ($tab === 'activity')
            @include('applications.file._activity')
        @endif
    </div>

    @include('applications.file._edit_dialog')
    @include('applications.m04._dialog', ['team' => $team])
</x-app-layout>
