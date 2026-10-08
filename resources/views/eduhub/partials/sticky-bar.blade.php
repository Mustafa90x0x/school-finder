{{-- src/components/sticky-conversion-bar.tsx — WhatsApp bubble (large screens)
     and the fixed action bar (phones). Both hide while #contact or the footer
     is on screen so the page never asks twice. WhatsApp glyph is drawn inline
     (lucide ships no brand icon). --}}
@php
    $contact = config('eduhub.contact');
    $onHome = request()->routeIs('eduhub.index');
    $contactHref = $onHome ? '#contact' : '/#contact';
    $waMessage = config('eduhub.whatsapp_message');
    $waHref = 'https://wa.me/'.$contact['whatsapp_number'].'?text='.rawurlencode($waMessage);
    $waLabel = 'تواصل مع EduHub على واتساب على الرقم '.$contact['phone_display'];
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
@endphp
<div x-data="stickyBar()" x-init="init()">
    {{-- Desktop: a single WhatsApp bubble in the corner. --}}
    <a href="{{ $waHref }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $waLabel }}"
        :aria-hidden="hidden.toString()" :tabindex="hidden ? '-1' : null"
        :class="hidden ? 'pointer-events-none opacity-0' : 'opacity-100'"
        class="fixed bottom-6 left-6 z-30 hidden items-center gap-2.5 rounded-full bg-mint py-3 pr-5 pl-4 font-bold text-mint-foreground shadow-[0_16px_40px_-12px_color-mix(in_oklab,var(--mint)_55%,transparent)] ring-1 ring-mint/40 transition-opacity duration-200 lg:inline-flex">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" class="size-5">
            <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.87 9.87 0 0 0 4.74 1.21c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2zm0 18.1h-.01a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.11.82.83-3.03-.2-.31a8.19 8.19 0 0 1-1.26-4.34c0-4.54 3.7-8.23 8.24-8.23 2.2 0 4.27.86 5.82 2.41a8.17 8.17 0 0 1 2.41 5.83c0 4.54-3.7 8.18-8.24 8.18zm4.52-6.16c-.25-.13-1.47-.72-1.69-.81-.23-.08-.39-.13-.56.12-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.05-.39-2-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.13-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.13-.56-1.35-.77-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.13.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.15-1.18-.06-.1-.23-.16-.48-.29z" />
        </svg>
        <span class="text-sm">اتكلم معانا على واتساب</span>
    </a>

    {{-- Phones: a fixed bar with the two actions that actually convert. --}}
    <div role="region" aria-label="أزرار التواصل" :aria-hidden="hidden.toString()"
        :class="hidden ? 'pointer-events-none opacity-0' : 'opacity-100'"
        class="fixed inset-x-0 bottom-0 z-30 border-t border-ink-line bg-ink/95 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] backdrop-blur transition-opacity duration-200 lg:hidden">
        <div class="flex items-center gap-3">
            <a href="{{ $contactHref }}"
                class="{{ $btnBase }} h-12 flex-1 bg-mint px-4 py-2 font-bold shadow text-mint-foreground hover:bg-mint/90">اطلب عرضًا توضيحيًا<i data-lucide="arrow-left"></i></a>
            <a href="{{ $waHref }}" target="_blank" rel="noopener noreferrer" aria-label="{{ $waLabel }}"
                class="grid size-12 shrink-0 place-items-center rounded-lg bg-mint/15 text-mint ring-1 ring-mint/30">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" class="size-6">
                    <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.87 9.87 0 0 0 4.74 1.21c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2zm0 18.1h-.01a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.11.82.83-3.03-.2-.31a8.19 8.19 0 0 1-1.26-4.34c0-4.54 3.7-8.23 8.24-8.23 2.2 0 4.27.86 5.82 2.41a8.17 8.17 0 0 1 2.41 5.83c0 4.54-3.7 8.18-8.24 8.18zm4.52-6.16c-.25-.13-1.47-.72-1.69-.81-.23-.08-.39-.13-.56.12-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.05-.39-2-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.13-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.13-.56-1.35-.77-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.13.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.15-1.18-.06-.1-.23-.16-.48-.29z" />
                </svg>
            </a>
        </div>
    </div>
</div>
