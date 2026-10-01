@props([
    'title' => null,
    'hint' => null,
])

<div {{ $attributes->merge(['class' => 'sticky bottom-4 z-20']) }} x-data="unsavedChanges()" x-show="$store.unsaved.dirty" x-cloak x-transition>
    <div class="mx-auto max-w-3xl sf-card rounded-xl shadow-pop border border-amber-100 flex flex-col sm:flex-row items-start sm:items-center gap-3 px-4 py-3">
        <div class="flex items-center gap-3 min-w-0">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                <x-icon name="alert" class="w-4 h-4" />
            </div>
            <div class="min-w-0">
                <div class="text-xs font-semibold font-display">{{ $title ?? __('messages.state.unsaved_title') }}</div>
                <div class="text-[11px] text-muted">{{ $hint ?? __('messages.state.unsaved_hint') }}</div>
            </div>
        </div>
        <div class="flex items-center gap-2 ms-auto shrink-0">
            <button type="button" class="sf-btn sf-btn-secondary sf-btn-sm" @click="$store.unsaved.discard()">
                {{ __('messages.state.discard_changes') }}
            </button>
            <button type="button" class="sf-btn sf-btn-primary sf-btn-sm" @click="$store.unsaved.save()">
                {{ __('messages.state.save_changes') }}
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('alpine:init', () => {
    Alpine.store('unsaved', {
        dirty: false,
        mark() { this.dirty = true; },
        save() {
            window.dispatchEvent(new CustomEvent('sf:save'));
            this.dirty = false;
        },
        discard() {
            window.dispatchEvent(new CustomEvent('sf:discard'));
            this.dirty = false;
        },
    });

    Alpine.data('unsavedChanges', () => ({
        init() {
            const forms = this.$root.querySelectorAll('[data-unsaved]');
            forms.forEach(form => {
                ['input', 'change', 'select'].forEach(evt => {
                    form.addEventListener(evt, () => Alpine.store('unsaved').mark(), { passive: true });
                });
            });
        },
    }));
});
</script>
@endpush