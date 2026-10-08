@php
/*
 * زر إجراء M04 — يعمل فعلاً أو يظهر معطّلًا ومعه سببه (لا يختفي).
 * $name · $state ['ok' => bool, 'why' => string] · $primary (bool)
 * وإحدى: $post (رابط POST مباشر) · $dialog (تفاصيل حوار m04-dialog) · $href (رابط GET) · $form (معرّف نموذج خارجي)
 */
$ok = (bool) ($state['ok'] ?? false);
$why = (string) ($state['why'] ?? '');
$cls = 'sf-btn '.($ok && ! empty($primary) ? 'sf-btn-primary' : 'sf-btn-secondary');
$describedBy = 'why-'.\Illuminate\Support\Str::random(8);
@endphp
@if (! $ok)
    <button type="button" class="{{ $cls }}" disabled title="{{ $why }}" aria-describedby="{{ $describedBy }}">{{ $name }}</button>
    <span id="{{ $describedBy }}" class="sr-only">{{ $why }}</span>
@elseif (! empty($post))
    <form method="POST" action="{{ $post }}" class="inline">
        @csrf
        @foreach (($fields ?? []) as $k => $v)
            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
        @endforeach
        <button type="submit" class="{{ $cls }}">{{ $name }}</button>
    </form>
@elseif (! empty($dialog))
    <button type="button" class="{{ $cls }}" x-data @click="$dispatch('m04-dialog', @js($dialog))">{{ $name }}</button>
@elseif (! empty($href))
    <a href="{{ $href }}" class="{{ $cls }}" @if (! empty($external)) target="_blank" rel="noopener" @endif>{{ $name }}</a>
@endif
