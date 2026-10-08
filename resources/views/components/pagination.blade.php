{{--
    ترقيم صفحات من مُرقِّم Laravel كما هو — لا يغيّر حجم الصفحة ولا دلالة الاستعلام؛
    الروابط من الـ paginator نفسه (withQueryString يحفظ المرشحات).

        <x-pagination :paginator="$leads" />
        <x-pagination :paginator="$rows" :numbers="true" />

    يدعم LengthAwarePaginator («1–8 من 248») و Paginator البسيط («الصفحة 2»).
    لا يُرسم شيء حين تكون النتائج صفحة واحدة، ما لم يُطلب always.
--}}
@props([
    'paginator',
    'numbers' => false,
    'always' => false,
    'label' => null,
])

@php
    $aware = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $show = $always || $paginator->hasPages();
@endphp

@if ($show)
    <nav {{ $attributes->merge(['class' => 'flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3']) }} aria-label="{{ $label ?? __('messages.ui.pagination') }}">
        <span class="text-xs text-muted" aria-live="polite">
            @if ($aware && $paginator->total() > 0)
                {{ __('messages.ui.range', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => \Illuminate\Support\Number::format($paginator->total())]) }}
            @else
                {{ __('messages.ui.range_simple', ['page' => $paginator->currentPage()]) }}
            @endif
        </span>

        <div class="flex items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="sf-btn sf-btn-secondary sf-btn-sm opacity-50" aria-disabled="true">{{ __('messages.ui.prev') }}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="sf-btn sf-btn-secondary sf-btn-sm" rel="prev">{{ __('messages.ui.prev') }}</a>
            @endif

            @if ($numbers && $aware && $paginator->lastPage() > 1)
                @php
                    $current = $paginator->currentPage();
                    $last = $paginator->lastPage();
                    $pages = collect([1, $current - 1, $current, $current + 1, $last])
                        ->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values();
                @endphp
                <ul class="flex items-center gap-1 list-none p-0 m-0">
                    @foreach ($pages as $i => $page)
                        @if ($i > 0 && $page - $pages[$i - 1] > 1)
                            <li aria-hidden="true" class="px-1 text-xs text-muted">…</li>
                        @endif
                        <li>
                            @if ($page === $current)
                                <span class="sf-btn sf-btn-primary sf-btn-sm" aria-current="page">
                                    <span class="sr-only">{{ __('messages.ui.page', ['page' => '']) }}</span>{{ \Illuminate\Support\Number::format($page) }}
                                </span>
                            @else
                                <a href="{{ $paginator->url($page) }}" class="sf-btn sf-btn-ghost sf-btn-sm" aria-label="{{ __('messages.ui.page', ['page' => $page]) }}">{{ \Illuminate\Support\Number::format($page) }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="sf-btn sf-btn-secondary sf-btn-sm" rel="next">{{ __('messages.ui.next') }}</a>
            @else
                <span class="sf-btn sf-btn-secondary sf-btn-sm opacity-50" aria-disabled="true">{{ __('messages.ui.next') }}</span>
            @endif
        </div>
    </nav>
@endif
