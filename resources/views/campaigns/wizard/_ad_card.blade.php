{{-- بطاقة الإعلان كما يراها ولي الأمر — في عمود الخطوة 2 وفي نافذة «معاينة الإعلان». --}}
<div class="overflow-hidden rounded-[10px] border border-line bg-surface">
    <div class="flex h-[120px] items-center justify-center bg-gray-100 text-xs text-muted">
        <img x-show="imageUrl" :src="imageUrl" alt="" class="h-full w-full object-cover" x-cloak>
        <span x-show="!imageUrl">{{ __('messages.campaigns.adpreview.image') }}</span>
    </div>
    <div class="px-3.5 py-3">
        <div class="text-xs text-muted">{{ __('messages.campaigns.adpreview.sponsored') }} · {{ $organizationName ?? '[' . __('messages.shell.org_name') . ']' }}</div>
        <h3 class="mt-1 text-sm font-semibold" :class="headline ? '' : 'text-muted'" x-text="headline || @js(__('m07.wizard.preview_headline_empty'))"></h3>
        <p class="mt-1.5 text-[13px] leading-relaxed whitespace-pre-line" :class="body ? '' : 'text-muted'" x-text="body || @js(__('messages.campaigns.preview.body_placeholder'))"></p>
        {{-- زر الإجراء بلون الزر الأساسي (كحلي) كما في التصميم؛ عنصر عرض فقط داخل المعاينة --}}
        <span class="sf-btn sf-btn-primary mt-2.5 w-full pointer-events-none" x-text="ctaLabel"></span>
    </div>
</div>
