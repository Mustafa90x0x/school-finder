<button {{ $attributes->merge(['type' => 'button', 'class' => 'sf-btn sf-btn-secondary']) }}>
    {{ $slot }}
</button>