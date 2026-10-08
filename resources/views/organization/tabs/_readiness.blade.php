{{-- جاهزية النشر: كل عنصر ناقص برابط إلى التبويب الذي يُستكمل فيه --}}
<section class="sf-card px-6 py-5" aria-labelledby="sf-org-ready">
    <div class="flex items-center justify-between gap-2">
        <h2 id="sf-org-ready" class="text-lg font-bold font-display">{{ $ui('readiness') }}</h2>
        <span class="sf-badge {{ $missingCount ? 'badge-amber' : 'badge-green' }}">{{ $missingCount ? $ui('missing_count', ['count' => $missingCount]) : $ui('ready_all') }}</span>
    </div>
    <ul class="mt-2 divide-y divide-line">
        @foreach ($readiness as $item)
            <li class="sf-check-item items-center">
                <span class="sf-check-dot {{ $item['done'] ? 'is-done' : '' }}" aria-hidden="true"><x-icon name="check" class="w-3 h-3" /></span>
                <span class="flex-1 text-sm {{ $item['done'] ? 'text-ink' : 'text-muted' }}">
                    {{ $item['label'] }}<span class="sr-only"> — {{ $item['done'] ? '✓' : $ui('missing_count', ['count' => 1]) }}</span>
                </span>
                @unless ($item['done'])
                    <a href="{{ $tabUrl($item['tab']) }}" class="text-xs font-semibold text-primary-700 hover:underline">{{ $ui('complete') }}</a>
                @endunless
            </li>
        @endforeach
    </ul>
</section>
