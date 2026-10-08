{{-- مرشّح حقيقي: حبة تفتح قائمة روابط (GET) — النشط حبة داكنة. --}}
<div class="relative" x-data="{ open: false }" @keydown.escape="open = false" @click.outside="open = false">
    <button type="button" class="sf-chip {{ $active ? 'sf-chip-active' : '' }}" :aria-expanded="open.toString()" aria-haspopup="true" @click="open = ! open">
        {{ $label }} <x-icon name="chevron-down" class="w-3.5 h-3.5" />
    </button>
    <div x-show="open" x-cloak class="absolute z-30 mt-1 min-w-52 max-h-72 overflow-y-auto sf-card p-1 shadow-pop" style="display:none" role="menu">
        @foreach ($items as $item)
            <a href="{{ $item['url'] }}" role="menuitem" class="sf-menu-item {{ $item['on'] ? 'is-on' : '' }}">{{ $item['label'] }}</a>
        @endforeach
    </div>
</div>
