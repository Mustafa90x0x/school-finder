<div
    x-data
    class="fixed bottom-4 left-4 z-[60] flex flex-col items-start gap-2"
    x-on:sf-toast.window="toast($event.detail)"
>
    <template x-for="t in $store.toasts.items" :key="t.id">
        <div
            x-show="t.visible"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-2"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="sf-card rounded-xl shadow-pop px-4 py-3 flex items-center gap-3 max-w-sm"
            :class="t.type === 'error' ? 'border-red-100' : (t.type === 'success' ? 'border-green-100' : 'border-line')"
            role="status"
        >
            <span
                class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full"
                :class="t.type === 'error' ? 'bg-red-100 text-red-500' : (t.type === 'success' ? 'bg-green-100 text-green-500' : 'bg-primary-100 text-primary-700')"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="w-3.5 h-3.5">
                    <path x-show="t.type !== 'error'" d="M4.5 12.75l6 6 9-13.5" />
                    <path x-show="t.type === 'error'" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </span>
            <p class="text-xs font-medium text-ink" x-text="t.message"></p>
        </div>
    </template>
</div>

@push('scripts')
<script>
function toast(detail) {
    const toasts = Alpine.store('toasts');
    const item = {
        id: Date.now() + Math.random(),
        message: detail?.message ?? '',
        type: detail?.type ?? 'info',
        visible: true,
    };
    toasts.items.push(item);
    setTimeout(() => {
        item.visible = false;
        setTimeout(() => {
            toasts.items = toasts.items.filter(t => t.id !== item.id);
        }, 180);
    }, 4000);
}
document.addEventListener('alpine:init', () => {
    Alpine.store('toasts', { items: [] });
});
</script>
@endpush