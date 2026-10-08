{{-- بطاقة صفوف إعدادات بعنوان. --}}
<section class="sf-card p-5" aria-labelledby="m11-card-{{ $page }}">
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <h2 id="m11-card-{{ $page }}" class="font-display font-semibold text-base">{{ $cardTitle }}</h2>
        @isset($badge){!! $badge !!}@endisset
    </div>
    @foreach ($rows as $row)
        @include('settings.pages._row', ['row' => $row])
    @endforeach
</section>
