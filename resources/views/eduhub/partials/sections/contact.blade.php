{{-- Contact — port of src/routes/index.tsx lines 343-393 (merged with the join
     invitation). Form posts to demo-requests.store through the Alpine demoForm
     component; without JS the browser performs a normal POST. --}}
@php
    $contact = config('eduhub.contact');
    $waHref = 'https://wa.me/'.$contact['whatsapp_number'].'?text='.rawurlencode(config('eduhub.whatsapp_message'));
    $phoneHref = 'tel:'.preg_replace('/\s+/', '', $contact['phone_display']);
    $benefits = [
        'عرض توضيحي مخصص لاحتياج المؤسسة',
        'مراجعة رحلة الاستفسار والقبول الحالية',
        'نركز على الموديولات التي تحتاجها المؤسسة فعليًا',
    ];
    $rows = [
        ['phone', $contact['phone_display'], $contact['hours'], $phoneHref],
        ['mail', $contact['email'], $contact['email_note'], 'mailto:'.$contact['email']],
        ['map-pin', $contact['address'], $contact['address_note'], ''],
    ];
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
@endphp
<section data-scroll-reveal id="contact" aria-labelledby="contact-heading" class="closing-section contact-section relative isolate overflow-hidden bg-ink">
    <span aria-hidden="true" data-scroll-reveal class="landing-angle landing-angle-top"></span>
    <div class="mx-auto grid max-w-6xl items-start gap-10 px-5 py-16 sm:px-6 lg:grid-cols-[1fr_1.1fr] lg:gap-16 lg:py-24">
        <div>
            <p class="text-xs font-semibold text-mint">تواصل معنا</p>
            <h2 id="contact-heading" class="mt-4 text-[30px] font-bold leading-snug text-primary-foreground sm:text-4xl">جاهز لنمو <span class="text-mint">مؤسستك التعليمية؟</span></h2>
            <p class="mt-3 max-w-md text-sm leading-relaxed text-primary-foreground/80 md:text-base">احكِ لنا كيف تعمل مؤسستك اليوم، وسنرتب عرضًا يركز على الرحلة والموديولات التي تهمك فعلًا.</p>
            <ul class="mt-6 space-y-3 text-sm text-primary-foreground/85">
                @foreach ($benefits as $benefit)
                    <li class="flex gap-2"><i data-lucide="check" class="mt-0.5 size-4 shrink-0 text-mint"></i>{{ $benefit }}</li>
                @endforeach
            </ul>
            <ul class="mt-8 grid gap-3">
                @foreach ($rows as [$icon, $value, $note, $href])
                    <li class="flex min-w-0 items-center gap-4 rounded-2xl border border-primary-foreground/10 bg-ink-2/60 px-4 py-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-mint/15 text-mint"><i data-lucide="{{ $icon }}" class="size-5"></i></span>
                        <div class="min-w-0 flex-1 break-words">
                            @if ($href !== '')
                                <a href="{{ $href }}" class="block text-sm text-primary-foreground underline-offset-4 transition-colors hover:text-mint" dir="ltr">{{ $value }}</a>
                            @else
                                <b class="block text-sm text-primary-foreground" dir="ltr">{{ $value }}</b>
                            @endif
                            <span class="text-xs text-primary-foreground/70">{{ $note }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            <a href="{{ $waHref }}" target="_blank" rel="noopener noreferrer"
                class="{{ $btnBase }} mt-6 h-14 w-full justify-between rounded-2xl border border-mint/40 bg-mint/10 px-5 py-2 shadow-sm font-bold text-mint hover:bg-mint/20 hover:text-mint">
                <span class="inline-flex items-center gap-3">
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="currentColor" class="size-5">
                        <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.87 9.87 0 0 0 4.74 1.21c5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2zm0 18.1h-.01a8.2 8.2 0 0 1-4.18-1.15l-.3-.18-3.11.82.83-3.03-.2-.31a8.19 8.19 0 0 1-1.26-4.34c0-4.54 3.7-8.23 8.24-8.23 2.2 0 4.27.86 5.82 2.41a8.17 8.17 0 0 1 2.41 5.83c0 4.54-3.7 8.18-8.24 8.18zm4.52-6.16c-.25-.13-1.47-.72-1.69-.81-.23-.08-.39-.13-.56.12-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.05-.39-2-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.13-.14.17-.25.25-.41.08-.17.04-.31-.02-.43-.06-.13-.56-1.35-.77-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.43.06-.66.31-.22.25-.86.85-.86 2.07 0 1.22.89 2.4 1.01 2.56.13.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.15-1.18-.06-.1-.23-.16-.48-.29z" />
                    </svg>
                    تواصل معنا على واتساب
                </span>
                <i data-lucide="arrow-left" class="size-5"></i>
            </a>
        </div>

        <div class="contact-form min-w-0 rounded-lg border bg-card p-6 text-card-foreground shadow-[var(--shadow-product)] sm:p-8">
            <h3 class="text-2xl font-bold text-navy">اطلب عرضًا توضيحيًا</h3>
            <p class="mb-6 mt-2 text-sm text-muted-foreground">نبدأ باحتياج مؤسستك، ونرتّب عرضًا يناسب طريقة عمل فريقك.</p>

            <div x-data="demoForm({ originFromSession: true, source: 'نموذج التواصل', sourceCta: 'contact_form' })">
                <div x-show="sent" x-cloak class="grid place-items-center gap-3 py-10 text-center" role="status">
                    <span class="grid size-12 place-items-center rounded-full bg-success/15 text-success"><i data-lucide="check" class="size-6"></i></span>
                    <b class="text-lg text-navy">استلمنا رسالتك!</b>
                    <p class="max-w-sm text-sm text-muted-foreground">سيتواصل معك فريقنا خلال يوم عمل واحد لتجهيز العرض المناسب لمؤسستك.</p>
                    <button type="button" x-on:click="reset()" class="{{ $btnBase }} h-9 px-4 py-2 text-primary underline-offset-4 hover:underline">إرسال رسالة أخرى</button>
                </div>

                <form x-show="!sent" x-on:submit.prevent="submit" method="POST" action="{{ route('demo-requests.store') }}" class="grid gap-5 sm:grid-cols-2">
                    @csrf
                    <label class="block text-sm">
                        <span class="text-xs font-medium text-navy">الاسم</span>
                        <input required class="mt-1 w-full rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background" name="name" maxlength="100" placeholder="اسمك الكامل" x-model="values.name">
                        <span x-show="errors.name" class="mt-1 block text-xs text-destructive" x-text="errors.name"></span>
                    </label>
                    <label class="block text-sm">
                        <span class="text-xs font-medium text-navy">رقم الهاتف</span>
                        <input required type="tel" dir="ltr" class="mt-1 w-full rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background" name="phone" maxlength="100" placeholder="+20 1XX XXX XXXX" x-model="values.phone">
                        <span x-show="errors.phone" class="mt-1 block text-xs text-destructive" x-text="errors.phone"></span>
                    </label>
                    <label class="block text-sm">
                        <span class="text-xs font-medium text-navy">المؤسسة التعليمية <span class="font-normal text-muted-foreground">(اختياري)</span></span>
                        <input class="mt-1 w-full rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background" name="institution" maxlength="100" placeholder="اسم المدرسة" x-model="values.institution">
                        <span x-show="errors.institution" class="mt-1 block text-xs text-destructive" x-text="errors.institution"></span>
                    </label>
                    <label class="block text-sm">
                        <span class="text-xs font-medium text-navy">البريد الإلكتروني <span class="font-normal text-muted-foreground">(اختياري)</span></span>
                        <input type="email" dir="ltr" class="mt-1 w-full rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background" name="email" maxlength="255" placeholder="name@school.com" x-model="values.email">
                        <span x-show="errors.email" class="mt-1 block text-xs text-destructive" x-text="errors.email"></span>
                    </label>
                    <label class="block text-sm sm:col-span-2">
                        <span class="text-xs font-medium text-navy">ما الذي تريد تحسينه؟</span>
                        <textarea name="notes" maxlength="1000" rows="3" class="mt-1 w-full resize-none rounded-xl border border-border bg-soft px-4 py-2 text-sm outline-none transition-colors focus:border-mint focus:bg-background" placeholder="أخبرنا عن مؤسستك واحتياجك..." x-model="values.notes"></textarea>
                        <span x-show="errors.notes" class="mt-1 block text-xs text-destructive" x-text="errors.notes"></span>
                    </label>
                    <div class="sm:col-span-2">
                        <p x-show="failed" x-cloak role="alert" class="mb-2 text-sm text-destructive">تعذّر إرسال الرسالة، حاول مرة أخرى.</p>
                        <button type="submit" x-bind:disabled="sending"
                            class="{{ $btnBase }} h-12 w-full rounded-xl bg-mint px-4 py-2 font-semibold text-mint-foreground shadow-[0_16px_40px_-16px_color-mix(in_oklab,var(--mint)_50%,transparent)] hover:bg-mint/90">
                            <span x-show="!sending">أرسل طلب العرض</span>
                            <span x-show="sending">جارٍ الإرسال...</span>
                            <i data-lucide="send"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</section>
