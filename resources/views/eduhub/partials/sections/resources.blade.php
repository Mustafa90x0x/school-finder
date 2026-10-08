{{-- Resources — port of src/components/resources-section.tsx.
     Each "اطلب المورد" links to WhatsApp with a pre-filled Arabic message. --}}
@php
    $contact = config('eduhub.contact');
    $wa = fn (string $message) => 'https://wa.me/'.$contact['whatsapp_number'].'?text='.rawurlencode($message);
    $resources = [
        ['book-open', 'دليل القبول الإلكتروني', 'خطوة بخطوة لبناء دورة قبول سلسة داخل مدرستك.', 'دليل PDF'],
        ['file-text', 'مقالات تسويق التعليم', 'كيف تظهر مدرستك في نتائج البحث وتتميّز عروضها.', 'مقالات'],
        ['video', 'فيديوهات المنتج', 'جولات قصيرة تشرح إدارة الاستفسارات والقبول والمقاعد.', 'فيديوهات'],
        ['calendar-days', 'ندوات مباشرة', 'لقاءات مع خبراء القبول والتسويق المدرسي.', 'ندوات'],
    ];
@endphp
<section id="resources" aria-labelledby="resources-heading" data-scroll-reveal class="closing-section border-y bg-soft">
    <div class="mx-auto max-w-6xl px-5 py-16 sm:px-6 lg:py-24">
        <div class="mx-auto max-w-2xl text-center">
            <p dir="ltr" class="text-start text-xs font-semibold text-sky">Resources</p>
            <h2 id="resources-heading" class="mt-4 text-[30px] font-bold leading-snug text-navy sm:text-4xl">موارد تساعدك <span class="text-sky">تبدأ صح</span></h2>
            <p class="mt-3 text-base text-muted-foreground">أدلة ومقالات وندوات من فريق EduHub لفريق القبول في مدرستك. اكتب لنا على واتساب ونرسل لك المورد الذي يهمك.</p>
        </div>
        <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:mt-12 lg:grid-cols-4">
            @foreach ($resources as [$icon, $title, $text, $format])
                <li class="flex min-w-0 flex-col rounded-lg border bg-card p-6 sm:min-h-60">
                    <div class="flex items-center justify-between gap-3">
                        <span class="grid size-12 shrink-0 place-items-center rounded-lg border border-mint/20 bg-mint/15 text-navy"><i data-lucide="{{ $icon }}" aria-hidden="true" class="size-6"></i></span>
                        <span class="text-xs text-muted-foreground">{{ $format }}</span>
                    </div>
                    <h3 class="mt-7 text-lg font-bold text-navy">{{ $title }}</h3>
                    <p class="mt-2 text-sm text-muted-foreground">{{ $text }}</p>
                    <a href="{{ $wa('مرحبًا EduHub، مهتم بالحصول على: '.$title.'.') }}" target="_blank" rel="noopener noreferrer"
                        class="group mt-auto inline-flex min-h-11 items-center gap-1.5 pt-5 text-sm font-semibold text-sky transition-colors hover:text-navy">
                        اطلب المورد
                        <i data-lucide="arrow-left" aria-hidden="true" class="size-4 transition-transform group-hover:-translate-x-1"></i>
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
