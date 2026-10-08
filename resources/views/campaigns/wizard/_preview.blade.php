{{-- «معاينة الإعلان»: نافذة بالبطاقة نفسها التي في الخطوة 2، بالقيم الحالية قبل الحفظ. --}}
<div x-cloak x-show="preview" class="sf-modal-backdrop" @keydown.escape.window="preview = false" @click.self="preview = false">
    <div class="sf-modal-panel max-w-sm p-4" role="dialog" aria-modal="true" aria-labelledby="cw-preview-title">
        <div class="flex items-center justify-between mb-3">
            <h2 id="cw-preview-title" class="text-sm font-bold font-display">{{ __('messages.campaigns.preview.title') }}</h2>
            <button type="button" class="sf-touch text-muted hover:text-ink" @click="preview = false" aria-label="{{ __('messages.common.close') }}">
                <x-icon name="x" class="w-5 h-5" />
            </button>
        </div>
        @include('campaigns.wizard._ad_card')
        <p class="mt-3 text-[11px] text-muted">{{ __('messages.campaigns.preview.hint') }}</p>
    </div>
</div>
