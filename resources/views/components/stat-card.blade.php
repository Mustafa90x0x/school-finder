@props([
    'label' => '',
    'value' => '—',
    'hint' => null,
    'icon' => null,
    'progress' => null,
    'progressLabel' => null,
    'badge' => null,
])

<div {{ $attributes->merge(['class' => 'sf-card p-5']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="sf-section-label mb-1.5">{{ $label }}</div>
            <div class="text-2xl font-display font-semibold bidi-ltr leading-8">{{ $value }}</div>

            @if ($badge)
                <span class="mt-2 sf-badge badge-{{ $badge['color'] ?? 'gray' }}">
                    @if ($badge['dot'] ?? true)
                        <span class="sf-dot"></span>
                    @endif
                    {{ $badge['label'] ?? '' }}
                </span>
            @endif

            @if ($hint)
                <div class="mt-2 text-xs text-muted">{{ $hint }}</div>
            @endif
        </div>

        @if ($icon)
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700">
                <x-icon :name="$icon" class="w-5 h-5" />
            </div>
        @endif
    </div>

    @if ($progress !== null)
        <div class="mt-4">
            <div class="flex items-center justify-between text-[10px] mb-1">
                <span class="text-muted">{{ $progressLabel ?? '' }}</span>
                <span class="font-semibold bidi-ltr text-ink">{{ number_format($progress, 0, '.', ',') }}%</span>
            </div>
            <div
                class="h-1.5 w-full rounded-full bg-gray-100 overflow-hidden"
                role="progressbar"
                aria-valuenow="{{ (int) $progress }}"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div class="h-full rounded-full bg-primary-600" style="width: {{ max(0, min(100, (float) $progress)) }}%"></div>
            </div>
        </div>
    @endif
</div>