{{--
    شارة حالة عامة — تستهلك مفردات الحالة القائمة ولا تعرّف حالات جديدة.

    الاستعمال المباشر:
        <x-status-badge :label="$lead->stage_label" :tone="$lead->stage_color" />
    من مفردات قائمة (اللون من خريطة، والنص من مفتاح ترجمة):
        <x-status-badge :value="$key" :colors="config('schoolfinder.visit.display_statuses')"
                        label-key="messages.visits.display_statuses" />
    أو بحالة دلالية:
        <x-status-badge label="…" state="warning" icon="clock" />

    الحالة مكتوبة نصاً دائماً، فلا يعتمد المعنى على اللون وحده.
--}}
@props([
    'label' => null,
    'value' => null,
    'colors' => [],
    'labelKey' => null,
    'tone' => null,
    'state' => null,
    'icon' => null,
    'dot' => false,
])

@php
    $tones = ['teal', 'green', 'amber', 'red', 'blue', 'gray', 'primary', 'indigo', 'purple'];
    $states = [
        'success' => 'green',
        'warning' => 'amber',
        'danger' => 'red',
        'info' => 'blue',
        'active' => 'teal',
        'neutral' => 'gray',
    ];

    $mapped = $value !== null ? ($colors[$value] ?? null) : null;
    $mapped = is_array($mapped) ? ($mapped['color'] ?? null) : $mapped;

    $resolvedTone = $tone ?? $mapped ?? ($states[$state] ?? null) ?? 'gray';
    $resolvedTone = in_array($resolvedTone, $tones, true) ? $resolvedTone : 'gray';

    $text = $label;
    if ($text === null && $value !== null) {
        $text = $labelKey ? __($labelKey.'.'.$value) : (string) $value;
    }
@endphp

<span {{ $attributes->merge(['class' => 'sf-badge badge-'.$resolvedTone]) }} @if ($state) data-state="{{ $state }}" @endif>
    @if ($icon)
        <x-icon :name="$icon" class="w-3 h-3 shrink-0" aria-hidden="true" />
    @elseif ($dot)
        <span class="sf-dot" aria-hidden="true"></span>
    @endif
    <span>{{ $text }}</span>
</span>
