{{-- بطاقة جانبية: عنوان + صفوف (مفتاح/قيمة) + ملاحظة. --}}
<section class="sf-card p-5" @isset($id) id="{{ $id }}" @endisset>
    <h2 class="font-display font-semibold text-[15px]">{{ $title }}</h2>
    @foreach ($kv ?? [] as [$k, $v])
        <div class="m11-kv"><span class="text-muted">{{ $k }}</span><span class="font-medium text-left">{!! $v !!}</span></div>
    @endforeach
    @isset($text)
        <p class="text-xs text-muted leading-[1.8] mt-2.5 mb-0">{{ $text }}</p>
    @endisset
</section>
