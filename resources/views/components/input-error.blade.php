@props(['messages'])

@if ($messages)
    <ul {{ $attributes->merge(['class' => 'sf-error-text space-y-1 list-none p-0 m-0']) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif