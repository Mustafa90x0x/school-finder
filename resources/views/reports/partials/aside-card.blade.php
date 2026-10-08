{{-- بطاقة جانبية: عنوان + صفوف مفتاح/قيمة + ملاحظة. $rows = [[k, v, (url|null), (class|null)], …] --}}
<section class="sf-card px-5 py-4">
    <h2 class="font-display text-[15px] font-semibold">{{ $title }}</h2>
    @foreach ($rows ?? [] as $row)
        <div class="m08-row">
            <span class="k">{{ $row[0] }}</span>
            <span class="v {{ $row[3] ?? '' }}">
                @if (! empty($row[2]))
                    <a href="{{ $row[2] }}" class="text-primary-700 hover:underline">{{ $row[1] }}</a>
                @else
                    {{ $row[1] }}
                @endif
            </span>
        </div>
    @endforeach
    @if (! empty($note))
        <p class="mt-2.5 text-xs text-muted leading-[1.8]">{{ $note }}</p>
    @endif
    @isset($button)
        <a href="{{ $button[1] }}" class="sf-btn sf-btn-secondary w-full mt-3">{{ $button[0] }}</a>
    @endisset
</section>
