{{-- ترقيم «1–6 من 14» مع السابق/التالي (المعطّل يحمل سببه) — $paginator --}}
<nav class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3" aria-label="{{ __('messages.applications.list.pagination') }}">
    <span class="text-xs text-muted">
        @if ($paginator->total() === 0)
            {{ __('m04.list.no_records') }}
        @else
            {{ __('messages.applications.list.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => Number::format($paginator->total())]) }}
        @endif
    </span>
    <div class="flex items-center gap-2">
        @if ($paginator->onFirstPage())
            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m04.why.first_page') }}">{{ __('messages.applications.list.prev') }}</button>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" class="sf-btn sf-btn-secondary" rel="prev">{{ __('messages.applications.list.prev') }}</a>
        @endif
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" class="sf-btn sf-btn-secondary" rel="next">{{ __('messages.applications.list.next') }}</a>
        @else
            <button type="button" class="sf-btn sf-btn-secondary" disabled title="{{ __('m04.why.last_page') }}">{{ __('messages.applications.list.next') }}</button>
        @endif
    </div>
</nav>
