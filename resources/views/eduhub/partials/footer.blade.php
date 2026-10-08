{{-- src/components/site-footer.tsx — one shared footer for every landing page.
     Quick links, the seven solutions, start actions, contact details.
     Contact data comes from config/eduhub.php (single source of truth). --}}
@php
    $onHome = request()->routeIs('eduhub.index');
    $anchor = fn (string $id) => $onHome ? "#{$id}" : "/#{$id}";
    $contact = config('eduhub.contact');
    $quickLinks = [
        ['المميزات', $anchor('features')],
        ['من نحن', $anchor('team')],
        ['الموارد', $anchor('resources')],
        ['تواصل معنا', $anchor('contact')],
    ];
    $solutions = [
        ['ملف المؤسسة', $anchor('features')],
        ['الاستفسارات والمتابعة', $anchor('inquiries')],
        ['التقديم والقبول', $anchor('admissions')],
        ['المقاعد الشاغرة', $anchor('seats')],
        ['الحملات الإعلانية', $anchor('ads')],
        ['التقارير والتحليلات', $anchor('reports')],
        ['تطبيق الجوال', $anchor('mobile-app')],
    ];
    $rows = [
        [$contact['phone_display'], $contact['hours'], 'phone', 'tel:'.preg_replace('/\s+/', '', $contact['phone_display'])],
        [$contact['email'], $contact['email_note'], 'mail', 'mailto:'.$contact['email']],
        [$contact['address'], $contact['address_note'], 'map-pin', ''],
    ];
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
@endphp
<footer aria-label="فوتر EduHub" class="bg-ink-deep text-primary-foreground">
    <div aria-hidden="true" class="footer-identity-rule mx-auto max-w-6xl px-5 sm:px-6">
        <span dir="ltr">EduHub</span>
    </div>
    <div class="mx-auto max-w-6xl px-5 pt-12 pb-28 sm:px-6 sm:pt-14 lg:pb-14">
        <div class="grid gap-10 md:grid-cols-2 lg:grid-cols-[1.5fr_1fr_1fr_1fr]">
            <div class="min-w-0">
                @include('eduhub.partials.logo')
                <p class="mt-4 max-w-xs text-sm leading-relaxed text-primary-foreground/70">
                    منصة واحدة تدير رحلة ولي الأمر: من أول استفسار حتى قرار القبول — المتابعة، التقديم، المقاعد، الحملات، والتقارير.
                </p>
                <ul class="mt-5 space-y-3">
                    @foreach ($rows as [$value, $note, $kind, $href])
                        <li class="flex items-start gap-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-mint/15 text-mint ring-1 ring-mint/25"><i data-lucide="{{ $kind }}" class="size-4"></i></span>
                            <span class="min-w-0">
                                @if ($href !== '')
                                    <a href="{{ $href }}" class="block text-sm text-primary-foreground underline-offset-4 transition-colors hover:text-mint" dir="ltr">{{ $value }}</a>
                                @else
                                    <b class="block text-sm text-primary-foreground" dir="ltr">{{ $value }}</b>
                                @endif
                                <span class="text-xs text-primary-foreground/60">{{ $note }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <nav aria-label="روابط سريعة" class="min-w-0">
                <h2 class="text-sm font-bold text-mint">روابط سريعة</h2>
                <ul class="mt-4 space-y-1 text-sm">
                    @foreach ($quickLinks as [$label, $href])
                        <li><a href="{{ $href }}" class="inline-flex min-h-11 items-center transition-colors hover:text-mint">{{ $label }}</a></li>
                    @endforeach
                    <li><a href="{{ route('eduhub.questions') }}" class="inline-flex min-h-11 items-center transition-colors hover:text-mint">الأسئلة الشائعة</a></li>
                </ul>
            </nav>

            <nav aria-label="الحلول" class="min-w-0">
                <h2 class="text-sm font-bold text-mint">الحلول</h2>
                <ul class="mt-4 space-y-1 text-sm">
                    @foreach ($solutions as [$label, $href])
                        <li><a href="{{ $href }}" class="inline-flex min-h-11 items-center transition-colors hover:text-mint">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </nav>

            <div class="min-w-0">
                <h2 class="text-sm font-bold text-mint">ابدأ الآن</h2>
                <p class="mt-4 text-sm leading-relaxed text-primary-foreground/70">احكِ لنا كيف تعمل مؤسستك اليوم، وسنرتب عرضًا يركز على الرحلة والموديولات التي تهمك فعلًا.</p>
                <a href="{{ $anchor('contact') }}"
                    class="{{ $btnBase }} mt-4 h-11 w-full bg-mint px-4 py-2 font-semibold shadow text-mint-foreground hover:bg-mint/90 sm:w-auto">اطلب عرضًا توضيحيًا<i data-lucide="arrow-left"></i></a>
                <a href="{{ route('eduhub.questions') }}" class="mt-3 inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-mint transition-colors hover:text-mint/80">
                    <i data-lucide="building-2" class="size-4"></i>اقرأ أسئلة الإدارة الشائعة
                </a>
            </div>
        </div>

        <div class="mt-10 flex flex-col items-center justify-between gap-3 border-t border-white/10 pt-6 text-xs text-primary-foreground/60 sm:flex-row">
            <span>© 2026 EduHub — جميع الحقوق محفوظة</span>
            <span>الأرقام والأسماء المعروضة في الصفحة أمثلة توضيحية.</span>
        </div>
    </div>
</footer>
