@props(['name', 'show' => false, 'maxWidth' => 'lg'])
{{--
    حوار M09/M10 بنمط sf-modal (الغطاء + اللوحة) — يُفتح بحدث open-modal باسمه، ويُغلق بـ close أو Esc أو النقر خارجه.
    يحبس التركيز داخله ويعيده للزر الذي فتحه.
--}}
@php $width = ['md' => 'max-w-md', 'lg' => 'max-w-lg', 'xl' => 'max-w-xl', '2xl' => 'max-w-3xl'][$maxWidth] ?? 'max-w-lg'; @endphp
<div x-data="{ open: @js((bool) $show), opener: null }"
     x-on:open-modal.window="if ($event.detail === @js($name)) { opener = document.activeElement; open = true; $nextTick(() => $refs.panel.querySelector('input:not([type=hidden]):not([disabled]), select, textarea, button')?.focus()) }"
     x-on:close-modal.window="if ($event.detail === @js($name)) open = false"
     x-on:close.stop="open = false; opener?.focus()"
     x-on:keydown.escape.window="if (open) { open = false; opener?.focus() }">
    <div x-cloak x-show="open" class="sf-modal-backdrop" x-transition.opacity>
        <div x-ref="panel" class="sf-modal-panel {{ $width }}" role="dialog" aria-modal="true" @click.outside="open = false">
            {{ $slot }}
        </div>
    </div>
</div>
