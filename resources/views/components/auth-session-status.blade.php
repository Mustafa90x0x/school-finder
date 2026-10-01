@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'sf-badge badge-green']) }}>
        <span class="sf-dot"></span>
        {{ $status }}
    </div>
@endif