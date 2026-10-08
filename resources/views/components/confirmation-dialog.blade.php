{{--
    حوار تأكيد قبل إجراء مُغيِّر — نموذج حقيقي (CSRF + الفعل) يرسله الخادم ويتحقق منه.

        <button type="button" x-data @click="$dispatch('sf-confirm-open', 'cancel-visit-12')">إلغاء الموعد</button>

        <x-confirmation-dialog
            name="cancel-visit-12"
            :action="route('visits.cancel', $visit)"
            method="PATCH"
            :title="__('…')"
            :message="__('…')"
            tone="danger"
            reason-name="cancel_reason"
            :reason-required="true" />

    reason-name: حقل سبب اختياري (مثل سبب الإلغاء) — إلزامه في الخادم، و required هنا للإرشاد فقط.
    الخانة الافتراضية تضيف حقولاً أخرى للنموذج. Escape يغلق، والتركيز يُحبس داخل الحوار ويعود للمُشغِّل.
--}}
@props([
    'name',
    'action',
    'method' => 'POST',
    'title' => null,
    'message' => null,
    'confirmLabel' => null,
    'cancelLabel' => null,
    'tone' => 'primary',
    'reasonName' => null,
    'reasonLabel' => null,
    'reasonRequired' => false,
    'open' => false,
])

@php
    $uid = 'sf-confirm-'.\Illuminate\Support\Str::slug($name);
    $method = strtoupper($method);
    $spoof = ! in_array($method, ['GET', 'POST'], true);
@endphp

<div
    x-data="{
        open: @js((bool) $open),
        trigger: null,
        show() { this.trigger = document.activeElement; this.open = true; this.$nextTick(() => this.$refs.panel.querySelector('textarea, input:not([type=hidden]), button')?.focus()); },
        hide() { this.open = false; this.$nextTick(() => this.trigger?.focus()); },
        trap(e) {
            const nodes = [...this.$refs.panel.querySelectorAll('a[href], button:not([disabled]), textarea, input:not([type=hidden]), select')];
            if (nodes.length === 0) return;
            const first = nodes[0], last = nodes[nodes.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (! e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        },
    }"
    x-on:sf-confirm-open.window="$event.detail === @js($name) && show()"
    x-on:sf-confirm-close.window="$event.detail === @js($name) && hide()"
    x-on:keydown.escape.window="open && hide()"
>
    <div x-show="open" x-cloak class="sf-modal-backdrop" x-on:click.self="hide()" @if (! $open) style="display: none" @endif>
        <div
            x-ref="panel"
            class="sf-modal-panel p-5"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="{{ $uid }}-title"
            aria-describedby="{{ $uid }}-message"
            x-on:keydown.tab="trap($event)"
        >
            <h2 id="{{ $uid }}-title" class="text-base font-semibold font-display text-ink">{{ $title ?? __('messages.ui.confirm_title') }}</h2>
            <p id="{{ $uid }}-message" class="mt-2 text-sm text-muted">{{ $message ?? __('messages.ui.confirm_message') }}</p>

            <form method="POST" action="{{ $action }}" class="mt-4 space-y-4">
                @csrf
                @if ($spoof)
                    @method($method)
                @endif

                @if ($reasonName)
                    <x-form-field
                        :name="$reasonName"
                        type="textarea"
                        :label="$reasonLabel ?? __('messages.ui.reason')"
                        :required="$reasonRequired"
                        :id="$uid.'-reason'"
                    />
                @endif

                {{ $slot }}

                <div class="flex items-center justify-end gap-2">
                    <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" x-on:click="hide()">{{ $cancelLabel ?? __('messages.ui.cancel') }}</button>
                    <button type="submit" class="sf-btn sf-btn-sm {{ $tone === 'danger' ? 'sf-btn-danger' : 'sf-btn-primary' }}">{{ $confirmLabel ?? __('messages.ui.confirm') }}</button>
                </div>
            </form>
        </div>
    </div>
</div>
