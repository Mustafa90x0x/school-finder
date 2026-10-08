{{-- Home header — port of src/routes/index.tsx lines 182-203.
     Disclosure pattern: aria-expanded/controls, Escape restores focus to the
     menu button, destination sections receive focus after activation. --}}
@php
    $navLinks = [
        ['المميزات', '#features'],
        ['من نحن', '#team'],
        ['الموارد', '#resources'],
        ['تواصل معنا', '#contact'],
    ];
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
@endphp
<header x-data="siteHeader()" @keydown.escape="onEscape()"
    class="site-header sticky top-0 z-40 border-b border-primary-foreground/10 bg-ink/95 backdrop-blur">
    <div class="mx-auto grid max-w-6xl grid-cols-[minmax(0,1fr)_auto] items-center gap-3 px-5 py-3 sm:px-6 lg:flex lg:justify-between">
        @include('eduhub.partials.logo')
        <nav aria-label="التنقل الرئيسي" class="hidden gap-6 text-sm text-primary-foreground/75 lg:flex">
            @foreach ($navLinks as [$label, $href])
                <a href="{{ $href }}" x-on:click="focusSection('{{ $href }}')"
                    class="inline-flex min-h-11 items-center transition-colors hover:text-mint">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="flex shrink-0 items-center gap-2 sm:gap-3">
            <a href="#contact"
                class="{{ $btnBase }} hidden h-11 rounded-full bg-mint px-6 py-2 text-mint-foreground shadow-[0_10px_30px_-12px_color-mix(in_oklab,var(--mint)_45%,transparent)] hover:bg-mint/90 sm:inline-flex">انضم كمؤسسة تعليمية<i data-lucide="arrow-left"></i></a>
            <button type="button" x-ref="menuButton" x-on:click="menuOpen = !menuOpen"
                class="{{ $btnBase }} size-11 text-primary-foreground hover:bg-ink-2 hover:text-mint lg:hidden"
                :aria-label="menuOpen ? 'إغلاق القائمة' : 'فتح القائمة'"
                :aria-expanded="menuOpen.toString()" aria-controls="mobile-navigation">
                <span x-show="menuOpen"><i data-lucide="x"></i></span>
                <span x-show="!menuOpen"><i data-lucide="menu"></i></span>
            </button>
        </div>
    </div>
    <nav id="mobile-navigation" x-cloak x-show="menuOpen" aria-label="التنقل للجوال"
        class="border-t border-ink-line bg-ink px-5 py-3 lg:hidden">
        <div class="mx-auto grid max-w-6xl gap-1">
            @foreach ($navLinks as [$label, $href])
                <a href="{{ $href }}" x-on:click="focusSection('{{ $href }}')"
                    class="flex min-h-12 items-center rounded-md px-3 text-primary-foreground hover:bg-ink-2 hover:text-mint">{{ $label }}</a>
            @endforeach
            <a href="#contact" x-on:click="focusSection('#contact')"
                class="{{ $btnBase }} mt-2 h-12 rounded-full bg-mint text-mint-foreground hover:bg-mint/90 sm:hidden">انضم كمؤسسة تعليمية<i data-lucide="arrow-left"></i></a>
        </div>
    </nav>
</header>
