{{-- Feature drawers — shared presentation pattern (AGENTS.md). Port of the
     renders behind src/routes/index.tsx lines 296-305 and src/components/*drawer.tsx.
     Each drawer is mounted here once and stays hidden (x-cloak); the page bus
     (eduhub:open-drawer → Alpine store) decides which overlay/panel is visible.
     Structure per drawer: numbered header, icon + title + one-line tagline, a
     computer-board mock with a parent-facing phone mock beside it, four value
     cards, a capability list, a journey/benefits/preview/demo tab set, and a
     footer CTA that jumps to the demo tab. All figures and names are clearly
     labelled illustrative samples. --}}
@php
    $assets = \Illuminate\Support\Facades\URL::asset('assets/eduhub');
    $app_name = config('app.name', 'EduHub');
@endphp

{{-- ========================================================== 01 — ملف المؤسسة --}}
@php
    $profileNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'القبول والتسجيل', 'الاستفسارات', 'الزيارات', 'المتابعة والتقارير', 'الإعلانات', 'الإعدادات'];
    $profileTabs = ['نبذة عامة', 'القبول', 'المصروفات', 'المرافق', 'الأنشطة', 'الصور', 'التقييمات', 'الموقع'];
    $profileBadges = [
        ['graduation-cap', 'British', 'المنهج', false],
        ['users', 'KG - Year 12', 'المراحل', false],
        ['wallet', '48,000', 'تبدأ من سنويًا', false],
        ['calendar-days', 'التقديم متاح', '2026/2027', true],
    ];
    $profileRating = [
        ['جودة التعليم', 4.9], ['التواصل', 4.6], ['المرافق', 4.7], ['الأنشطة', 4.5], ['القيمة مقابل المصروفات', 4.4],
    ];
    $profileReviews = [
        ['سارة أحمد', '12 مايو 2024', 5, 'بيئة تعليمية رائعة وفريق محترف. ابني سعيد جدًا في المدرسة. التواصل ممتاز والأنشطة متنوعة.', ['جودة التعليم', 'التواصل', 'الأنشطة']],
        ['محمد علي', '28 أبريل 2024', 4, 'مستوى التعليم ممتاز، والمرافق رائعة. أتمنى فقط توفير المزيد من الأنشطة الرياضية.', ['المرافق', 'الأنشطة', 'القيمة مقابل المصروفات']],
    ];
    $profileGallery = [
        ['src' => "$assets/school.jpg", 'label' => 'المبنى الرئيسي'],
        ['src' => "$assets/school-classroom.jpg", 'label' => 'الفصول الدراسية'],
        ['src' => "$assets/school-lab.jpg", 'label' => 'معامل العلوم'],
        ['src' => "$assets/school-sports.jpg", 'label' => 'الملاعب الرياضية'],
        ['src' => "$assets/school-library.jpg", 'label' => 'المكتبة'],
    ];
    $profileSteps = [
        ['إنشاء حساب ولي الأمر', 'مكتمل', true], ['بيانات الطالب', 'مكتمل', true], ['رفع المستندات', 'قيد الرفع', false], ['إرسال طلب التقديم', '', false],
    ];
    $profileValueCards = [
        ['building-2', 'تميّز يظهر من أول نظرة', 'هوية وصور وبرامج تعرض ما يميز مدرستك بوضوح.', 'bg-success/10 text-success'],
        ['file-text', 'كل المعلومات في صفحة واحدة', 'البرامج والرسوم والمقاعد والمرافق أمام ولي الأمر مباشرة.', 'bg-primary/10 text-primary'],
        ['message-square', 'ثقة قبل الزيارة', 'تقييمات أولياء الأمور وآراؤهم تبني صورة صادقة عن مؤسستك.', 'bg-navy/10 text-navy'],
        ['map-pin', 'ظهور أمام الأسر المناسبة', 'موقع واضح ووسائل تواصل تصلك بالأسر القريبة منك.', 'bg-sky/10 text-sky'],
    ];
    $profileIncludes = [
        ['star', 'عرض الهوية والقيم', 'وضّح ما يميز تجربة التعليم في مدرستك وما تقدمه للأسر.'],
        ['image', 'صور وفيديو وجولة افتراضية', 'قرّب تجربة المدرسة بصور المرافق والبيئة التعليمية قبل الزيارة.'],
        ['file-text', 'البرامج والمراحل', 'ساعد الأسرة على معرفة البرامج والمراحل المناسبة لطفلها.'],
        ['wallet', 'الرسوم والمصاريف', 'وضّح الرسوم الدراسية وخيارات الدفع.'],
        ['calendar-days', 'المقاعد المتاحة', 'أظهر المقاعد المتاحة ليبدأ ولي الأمر التقديم على أساس واضح.'],
        ['check', 'التقديم الإلكتروني', 'استقبل طلبات التقديم مباشرة من صفحة مؤسستك.'],
        ['building-2', 'المرافق والأنشطة', 'أبرز الملاعب والمعامل والأنشطة الطلابية التي تقدمها.'],
        ['map-pin', 'الموقع ووسائل التواصل', 'اجعل الوصول إلى مؤسستك والتواصل معها أسهل.'],
        ['message-square', 'التقييمات وآراء أولياء الأمور', 'اعرض تقييمات الأسر وتجاربهم لتكوين صورة أوضح عن مؤسستك.'],
    ];
    $profileJourney = [
        ['search', 'يكتشف ولي الأمر مؤسستك', 'تظهر مؤسستك في نتائج البحث وملفات المدارس المطابقة لاحتياجات الأسرة.'],
        ['image', 'يتصفح الصور والجولة', 'يشاهد المرافق والفصول والمعامل بجولة افتراضية قبل أي تواصل.'],
        ['calendar-days', 'يحجز زيارة أو يراسلك', 'يحدد موعد زيارة أو يرسل استفسارًا مباشرة من صفحة مؤسستك.'],
        ['check', 'يتخذ قرار التقديم', 'يجد الرسوم والمقاعد المتاحة وخطوات التقديم مكتملة أمامه.'],
    ];
    $profileBenefits = [
        'أبرز ما يميز مؤسستك أمام الأسر المناسبة.',
        'اجمع المعلومات التي يحتاجها ولي الأمر في مكان واحد.',
        'سهّل الانتقال من اكتشاف المؤسسة إلى التواصل وحجز الزيارة.',
        'حدّث الصور والبرامج والمعلومات لتعكس مؤسستك باستمرار.',
    ];
@endphp
<div x-data="eduhubDrawer('features')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق ملف المؤسسة"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">01 / 07</span><span class="text-xs font-semibold text-muted-foreground">ميزة أساسية</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-primary text-primary-foreground"><i data-lucide="building-2" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">ملف المؤسسة</h3>
                <p class="mt-2 text-base font-bold text-navy">امنح الأسرة أسبابًا واضحة لاختيار زيارة مدرستك</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">قدّم قصة مدرستك بالبرامج والمرافق والصور والرسوم والتقييمات في صفحة واحدة. اجعل المعلومات التي تحتاجها الأسرة قريبة، وخطوة التواصل أو حجز الزيارة واضحة.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل ملف المؤسسة">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'رحلة ولي الأمر'], ['includes', 'ماذا يتضمن؟'], ['preview', 'معاينة الصفحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة ملف المؤسسة على الكمبيوتر وصفحة التقديم على الجوال">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-40">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($profileNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'ملف المؤسسة' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold text-navy">ملف المؤسسة</p><span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="pencil" class="size-2.5"></i>تحرير الملف</span></div>
                                        <div class="mt-2 overflow-hidden rounded-md border" x-data="eduhubGallery({ items: @js($profileGallery) })">
                                            <div class="relative">
                                                <button type="button" x-on:click="fullscreen = true" class="block w-full cursor-zoom-in" :aria-label="`عرض صورة ${current.label} بملء الشاشة`"><img :src="current.src" :alt="current.label" class="aspect-[2/1] w-full object-cover"></button>
                                                <button type="button" x-on:click="go(-1)" aria-label="الصورة السابقة" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute start-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-right" class="size-4"></i></button>
                                                <button type="button" x-on:click="go(1)" aria-label="الصورة التالية" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute end-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-left" class="size-4"></i></button>
                                                <span class="absolute bottom-3 start-3 flex items-center gap-1.5 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground"><i data-lucide="play" class="size-3 fill-current"></i>جولة افتراضية</span>
                                                <span class="absolute bottom-3 end-3 flex items-center gap-1.5 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground"><i data-lucide="image" class="size-3"></i><span dir="ltr" x-text="`${index + 1}/${items.length}`"></span></span>
                                                <span class="absolute top-3 start-3 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground" x-text="current.label"></span>
                                                <div x-show="fullscreen" data-gallery-fullscreen x-on:keydown.window="onKeydown($event)" role="dialog" aria-modal="true" aria-label="معرض صور المدرسة" class="fixed inset-0 z-[100] flex flex-col bg-ink/95 backdrop-blur-sm" x-on:click="fullscreen = false">
                                                    <div class="flex items-center justify-between p-4" x-on:click.stop>
                                                        <p class="text-sm font-semibold text-primary-foreground"><span x-text="current.label"></span><span class="ms-2 text-xs text-primary-foreground/60" dir="ltr" x-text="`${index + 1}/${items.length}`"></span></p>
                                                        <button x-ref="closeGallery" type="button" x-on:click="fullscreen = false" aria-label="إغلاق المعرض" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint"><i data-lucide="x" class="size-4"></i></button>
                                                    </div>
                                                    <div class="relative flex min-h-0 flex-1 items-center justify-center px-14" x-on:click.stop>
                                                        <img :src="current.src" :alt="current.label" class="max-h-full max-w-full rounded-lg object-contain">
                                                        <button type="button" x-on:click="go(-1)" aria-label="الصورة السابقة" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute start-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-right" class="size-4"></i></button>
                                                        <button type="button" x-on:click="go(1)" aria-label="الصورة التالية" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute end-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-left" class="size-4"></i></button>
                                                    </div>
                                                    <div class="flex justify-center gap-2 overflow-x-auto p-4" x-on:click.stop>
                                                        @foreach ($profileGallery as $i => $photo)
                                                            <button type="button" x-on:click="index = {{ $i }}" :aria-current="index === {{ $i }}" aria-label="عرض {{ $photo['label'] }}" class="shrink-0 overflow-hidden rounded-md border-2 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint {{ $i === 0 ? 'border-mint' : 'border-transparent opacity-60 hover:opacity-100' }}" :class="index === {{ $i }} ? 'border-mint' : 'border-transparent opacity-60 hover:opacity-100'"><img src="{{ $photo['src'] }}" alt="" class="h-14 w-20 object-cover" loading="lazy" width="1024" height="640"></button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mt-2 flex items-start justify-between gap-2">
                                            <div><p class="text-[11px] font-extrabold text-navy">مدرسة النيل الدولية</p><p class="text-[8px] text-muted-foreground" dir="ltr">Nile International School</p><p class="mt-0.5 flex items-center gap-0.5 text-[8px] text-muted-foreground"><i data-lucide="map-pin" class="size-2.5 text-sky"></i>6 أكتوبر، الجيزة</p></div>
                                            <p class="flex items-center gap-0.5 text-[10px] font-extrabold text-navy"><i data-lucide="star" class="size-3 fill-current text-warning"></i><span dir="ltr">4.8</span></p>
                                        </div>
                                        <div class="mt-1.5 grid grid-cols-2 gap-1 sm:grid-cols-4">
                                            @foreach ($profileBadges as [$icon, $value, $label, $hl])
                                                <span class="rounded border bg-soft/60 p-1 text-center"><i data-lucide="{{ $icon }}" class="mx-auto size-3 text-sky"></i><b class="mt-0.5 block truncate text-[8px] {{ $hl ? 'text-success' : 'text-navy' }}">{{ $value }}</b><span class="block truncate text-[7px] text-muted-foreground">{{ $label }}</span></span>
                                            @endforeach
                                        </div>
                                        <div class="mt-1.5 flex gap-0.5 overflow-x-auto rounded bg-soft p-0.5" aria-label="أقسام صفحة المدرسة">
                                            @foreach ($profileTabs as $t)
                                                <span class="shrink-0 rounded px-1.5 py-0.5 {{ $t === 'الصور' ? 'bg-card font-bold text-primary shadow-sm' : 'text-muted-foreground' }}">{{ $t }}</span>
                                            @endforeach
                                        </div>
                                        <div class="mt-1.5 space-y-1">
                                            @foreach (array_slice($profileRating, 0, 3) as [$label, $value])
                                                <div class="flex items-center gap-1"><span class="w-16 truncate text-[8px] text-muted-foreground">{{ $label }}</span><span class="h-1 flex-1 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full bg-sky" style="width: {{ round(($value / 5) * 100) }}%"></span></span><span class="w-4 text-[8px] font-bold text-navy" dir="ltr">{{ $value }}</span></div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-36"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <div class="mt-1.5 overflow-hidden rounded-lg"><img src="{{ $assets }}/school.jpg" alt="" class="h-12 w-full object-cover" loading="lazy"></div>
                                <p class="mt-1.5 font-extrabold text-navy">مدرسة النيل الدولية</p>
                                <p class="flex items-center gap-0.5 text-[8px] text-muted-foreground"><i data-lucide="star" class="size-2.5 fill-current text-warning"></i><span dir="ltr">4.8</span> · 320 تقييم</p>
                                <div class="mt-1.5 flex items-center gap-1 rounded-lg bg-success/10 p-1.5 text-success"><i data-lucide="check" class="size-3.5 shrink-0"></i><span><b>التقديم متاح</b><br>عام 2026/2027</span></div>
                                <ol class="mt-1.5 space-y-1.5">
                                    @foreach ($profileSteps as [$t, $d, $done])
                                        <li class="flex gap-1"><span class="mt-0.5 grid size-3 shrink-0 place-items-center rounded-full {{ $done ? 'bg-success text-primary-foreground' : 'bg-muted' }}">@if ($done)<i data-lucide="check" class="size-2"></i>@endif</span><span class="{{ $done ? 'text-navy' : 'text-muted-foreground' }}">{{ $t }}@if ($d !== '')<br><span class="text-muted-foreground">{{ $d }}</span>@endif</span></li>
                                    @endforeach
                                </ol>
                                <span class="mt-2 block rounded-md bg-primary py-1 text-center font-bold text-primary-foreground">متابعة التقديم</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي لملف المؤسسة وصفحة التقديم لأولياء الأمور</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $profileValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا يوفر لك ملف المؤسسة؟', 'items' => $profileIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من أول نظرة إلى قرار التقديم', 'steps' => $profileJourney])
                </div>

                <div x-show="tab === 'includes'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="mt-6">
                    @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا يوفر لك ملف المؤسسة؟', 'items' => $profileIncludes])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="profile-preview mb-5 mt-5" aria-label="معاينة صفحة ملف مدرسة كما تظهر لأولياء الأمور">
                        <div class="overflow-hidden rounded-2xl border bg-card shadow-[var(--shadow-product)]">
                            <div class="relative" x-data="eduhubGallery({ items: @js($profileGallery) })">
                                <button type="button" x-on:click="fullscreen = true" class="block w-full cursor-zoom-in" :aria-label="`عرض صورة ${current.label} بملء الشاشة`"><img :src="current.src" :alt="current.label" class="aspect-[2/1] w-full object-cover"></button>
                                <button type="button" x-on:click="go(-1)" aria-label="الصورة السابقة" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute start-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-right" class="size-4"></i></button>
                                <button type="button" x-on:click="go(1)" aria-label="الصورة التالية" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute end-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-left" class="size-4"></i></button>
                                <span class="absolute bottom-3 start-3 flex items-center gap-1.5 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground"><i data-lucide="play" class="size-3 fill-current"></i>جولة افتراضية</span>
                                <span class="absolute bottom-3 end-3 flex items-center gap-1.5 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground"><i data-lucide="image" class="size-3"></i><span dir="ltr" x-text="`${index + 1}/${items.length}`"></span></span>
                                <span class="absolute top-3 start-3 rounded-full bg-ink/70 px-3 py-1.5 text-[11px] font-semibold text-primary-foreground" x-text="current.label"></span>
                                <div x-show="fullscreen" data-gallery-fullscreen x-on:keydown.window="onKeydown($event)" role="dialog" aria-modal="true" aria-label="معرض صور المدرسة" class="fixed inset-0 z-[100] flex flex-col bg-ink/95 backdrop-blur-sm" x-on:click="fullscreen = false">
                                    <div class="flex items-center justify-between p-4" x-on:click.stop>
                                        <p class="text-sm font-semibold text-primary-foreground"><span x-text="current.label"></span><span class="ms-2 text-xs text-primary-foreground/60" dir="ltr" x-text="`${index + 1}/${items.length}`"></span></p>
                                        <button x-ref="closeGallery" type="button" x-on:click="fullscreen = false" aria-label="إغلاق المعرض" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint"><i data-lucide="x" class="size-4"></i></button>
                                    </div>
                                    <div class="relative flex min-h-0 flex-1 items-center justify-center px-14" x-on:click.stop>
                                        <img :src="current.src" :alt="current.label" class="max-h-full max-w-full rounded-lg object-contain">
                                        <button type="button" x-on:click="go(-1)" aria-label="الصورة السابقة" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute start-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-right" class="size-4"></i></button>
                                        <button type="button" x-on:click="go(1)" aria-label="الصورة التالية" class="grid size-9 place-items-center rounded-full bg-ink/70 text-primary-foreground transition-colors hover:bg-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint absolute end-3 top-1/2 -translate-y-1/2"><i data-lucide="chevron-left" class="size-4"></i></button>
                                    </div>
                                    <div class="flex justify-center gap-2 overflow-x-auto p-4" x-on:click.stop>
                                        @foreach ($profileGallery as $i => $photo)
                                            <button type="button" x-on:click="index = {{ $i }}" aria-label="عرض {{ $photo['label'] }}" class="shrink-0 overflow-hidden rounded-md border-2 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-mint" :class="index === {{ $i }} ? 'border-mint' : 'border-transparent opacity-60 hover:opacity-100'"><img src="{{ $photo['src'] }}" alt="" class="h-14 w-20 object-cover" loading="lazy" width="1024" height="640"></button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <div class="p-4 sm:p-5">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <p class="font-heading text-lg font-extrabold text-navy">مدرسة النيل الدولية</p>
                                        <p class="mt-0.5 text-xs text-muted-foreground" dir="ltr">Nile International School</p>
                                        <p class="mt-2 flex items-center gap-1 text-xs text-muted-foreground"><i data-lucide="map-pin" class="size-3.5 text-sky"></i>6 أكتوبر، الجيزة</p>
                                    </div>
                                    <div class="text-center">
                                        <p class="flex items-center gap-1 font-heading text-2xl font-extrabold text-navy"><i data-lucide="star" class="size-5 fill-current text-warning"></i><span dir="ltr">4.8</span></p>
                                        <p class="mt-0.5 text-[10px] text-muted-foreground">(320 تقييم)</p>
                                    </div>
                                </div>
                                <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                    @foreach ($profileBadges as [$icon, $value, $label, $hl])
                                        <div class="rounded-xl border bg-soft/60 p-2.5 text-center"><i data-lucide="{{ $icon }}" class="mx-auto size-4 text-sky"></i><p class="mt-1.5 text-[11px] font-bold {{ $hl ? 'text-success' : 'text-navy' }}">{{ $value }}</p><p class="text-[10px] text-muted-foreground">{{ $label }}</p></div>
                                    @endforeach
                                </div>
                                <div class="mt-4 flex gap-1 overflow-x-auto rounded-xl bg-soft p-1" aria-label="أقسام صفحة المدرسة">
                                    @foreach ($profileTabs as $t)
                                        <span class="shrink-0 rounded-lg px-3 py-2 text-[11px] font-semibold {{ $t === 'التقييمات' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground' }}">{{ $t }}</span>
                                    @endforeach
                                </div>
                                <div class="mt-5">
                                    <p class="font-heading text-base font-extrabold text-navy">تقييمات أولياء الأمور</p>
                                    <div class="mt-3 grid gap-3 sm:grid-cols-[auto_1fr]">
                                        <div class="rounded-xl border p-4 text-center">
                                            <p class="font-heading text-4xl font-extrabold text-navy" dir="ltr">4.8</p>
                                            <span class="mx-auto mt-1 flex w-fit gap-0.5 text-warning" aria-label="تقييم 5 من 5"><i data-lucide="star" class="size-4 fill-current"></i><i data-lucide="star" class="size-4 fill-current"></i><i data-lucide="star" class="size-4 fill-current"></i><i data-lucide="star" class="size-4 fill-current"></i><i data-lucide="star" class="size-4 fill-current"></i></span>
                                            <p class="mt-1 text-[10px] text-muted-foreground">(320 تقييم)</p>
                                            <p class="mt-1 text-[10px] font-semibold text-muted-foreground">تقييم عام من أولياء الأمور</p>
                                        </div>
                                        <div class="space-y-2 self-center">
                                            @foreach ($profileRating as [$label, $value])
                                                <div class="flex items-center gap-2 text-[11px]"><span class="w-8 font-bold text-navy" dir="ltr">{{ $value }}</span><span class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full bg-sky" style="width: {{ round(($value / 5) * 100) }}%"></span></span><span class="w-24 text-muted-foreground">{{ $label }}</span></div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="mt-3 space-y-3">
                                        @foreach ($profileReviews as [$name, $date, $stars, $text, $tags])
                                            <article class="rounded-xl border p-3.5">
                                                <div class="flex items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="grid size-8 place-items-center rounded-full bg-sky/10 text-xs font-bold text-sky">{{ mb_substr($name, 0, 1) }}</span>
                                                        <div><p class="text-xs font-bold text-navy">{{ $name }}</p><span class="flex gap-0.5 text-warning" aria-label="تقييم {{ $stars }} من 5">@for ($s = 0; $s < 5; $s++)<i data-lucide="star" class="size-3.5 {{ $s < $stars ? 'fill-current' : 'fill-muted text-muted' }}"></i>@endfor</span></div>
                                                    </div>
                                                    <span class="text-[10px] text-muted-foreground">{{ $date }}</span>
                                                </div>
                                                <p class="mt-2 text-xs leading-relaxed text-muted-foreground">{{ $text }}</p>
                                                <div class="mt-2 flex flex-wrap gap-1.5">@foreach ($tags as $tag)<span class="rounded-full bg-sky/10 px-2.5 py-1 text-[10px] font-semibold text-sky">{{ $tag }}</span>@endforeach</div>
                                            </article>
                                        @endforeach
                                    </div>
                                    <div class="mt-3 grid gap-2 sm:grid-cols-2">
                                        <span class="flex h-11 items-center justify-center gap-2 rounded-xl border border-primary/30 bg-card text-xs font-bold text-primary"><i data-lucide="pencil" class="size-3.5"></i>أضف تقييمك</span>
                                        <span class="flex h-11 items-center justify-center gap-2 rounded-xl bg-soft text-xs font-bold text-primary">عرض جميع التقييمات (320)<i data-lucide="arrow-left" class="size-3.5"></i></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي لصفحة مدرسة كما تظهر لأولياء الأمور</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">هوية مؤسستك، مرافقها وبرامجها في صفحة واحدة، مع عرض ملائم للجوال والكمبيوتر.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'واجهة تعبّر عن مؤسستك', 'items' => $profileBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'ملف المؤسسة'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد كيف يصبح ملف مدرستك بداية للتواصل</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint px-4 py-2 text-sm font-medium text-mint-foreground transition-colors hover:bg-mint/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
            <button type="button" x-on:click="tab = 'journey'; $refs.panel.scrollTo({ top: 0 })" class="mt-1 inline-flex min-h-11 items-center gap-1 px-0 text-base font-semibold text-navy no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring hover:underline">عرض التفاصيل الكاملة<i data-lucide="arrow-left" class="size-4"></i></button>
        </div>
    </div>
</div>

{{-- ===================================================== 02 — إدارة الاستفسارات --}}
@php
    $inqNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'القبول والتسجيل', 'الاستفسارات', 'الزيارات', 'المتابعة والتقارير', 'الإعلانات', 'الإعدادات'];
    $inqFilters = [['الكل', 124, true], ['جديد', 32, false], ['قيد المتابعة', 56, false], ['زيارة مؤكدة', 24, false], ['تم التسجيل', 12, false]];
    $inqRows = [
        ['سارة محمود', 'KG1', 'جديد', 'bg-sky/10 text-sky', '2026/10/06', 'منى'],
        ['أحمد علي', 'Grade 3', 'زيارة مؤكدة', 'bg-success/10 text-success', '2026/10/05', 'كريم'],
        ['نادية سمير', 'Grade 1', 'قيد المتابعة', 'bg-warning/10 text-warning', '2026/10/04', 'منى'],
        ['خالد إبراهيم', 'KG2', 'لم يتم الرد', 'bg-navy/10 text-navy', '2026/10/02', '—'],
        ['ريم حسن', 'Grade 5', 'تم التسجيل', 'bg-mint/15 text-mint-foreground', '2026/10/01', 'كريم'],
    ];
    $inqPhoneRows = [
        ['سارة محمود', 'KG1', 'جديد', 'bg-sky/10 text-sky', '2026/10/06'],
        ['أحمد علي', 'Grade 3', 'زيارة مؤكدة', 'bg-success/10 text-success', '2026/10/05'],
        ['نادية سمير', 'Grade 1', 'قيد المتابعة', 'bg-warning/10 text-warning', '2026/10/04'],
        ['خالد إبراهيم', 'KG2', 'جديد', 'bg-sky/10 text-sky', '2026/10/03'],
        ['ريم حسن', 'Grade 5', 'تم التسجيل', 'bg-mint/15 text-mint-foreground', '2026/10/01'],
    ];
    $inqSteps = [
        ['تم استلام استفسارك', '2026/10/06', true], ['ردت المؤسسة عليك', '2026/10/06', true], ['زيارة مؤكدة — الخميس', '2026/10/09', true], ['بدء إجراءات التسجيل', '', false],
    ];
    $inqStages = [
        ['عملاء جدد', 14, 'bg-sky/10 text-sky'], ['تواصل أولي', 22, 'bg-primary/10 text-primary'], ['زيارة مجدولة', 9, 'bg-warning/10 text-warning'], ['جاهز للتقديم', 6, 'bg-success/10 text-success'],
    ];
    $inqLeads = [
        ['منى عبد الرحمن', 'Grade 4', 'إعلان ممول', 'ساخن', 'flame', 'bg-navy/10 text-navy', 'مكالمة متابعة اليوم 2:00 م', 'جاهز للتقديم'],
        ['طارق السيد', 'KG1', 'البحث في المنصة', 'دافئ', 'file-text', 'bg-warning/10 text-warning', 'زيارة مجدولة الخميس', 'زيارة مجدولة'],
        ['هدى مصطفى', 'Grade 6', 'توصية ولي أمر', 'دافئ', 'file-text', 'bg-warning/10 text-warning', 'إرسال المصروفات التفصيلية', 'تواصل أولي'],
        ['كريم فؤاد', 'Grade 2', 'الموقع الإلكتروني', 'بارد', 'clock', 'bg-sky/10 text-sky', 'رسالة تعريفية بعد 3 أيام', 'عملاء جدد'],
    ];
    $inqValueCards = [
        ['message-square', 'فرص مجمّعة لا رسائل متفرقة', 'صندوق موحّد يمنح فريقك سياقًا واضحًا لكل أسرة.', 'bg-success/10 text-success'],
        ['clock', 'متابعة لها مسؤول', 'تنبيهات وتوزيع مهام يوضحان من يتابع كل فرصة.', 'bg-primary/10 text-primary'],
        ['calendar-days', 'من الاهتمام إلى الزيارة', 'موعد وتذكير يدعمان انتقال الأسرة إلى الخطوة التالية.', 'bg-navy/10 text-navy'],
        ['bar-chart-3', 'مصادر تستحق التركيز', 'قارن القنوات بحسب تقدم الأسر نحو التقديم والتسجيل.', 'bg-sky/10 text-sky'],
    ];
    $inqIncludes = [
        ['message-square', 'صندوق وارد موحّد', 'اجمع قنوات التواصل ليبدأ فريقك من صورة كاملة، لا رسائل متفرقة.'],
        ['user-check', 'تمييز الفرص الجادة', 'انقل الاستفسار الجاد إلى قائمة العملاء المحتملين لتتابعه حسب درجة الاهتمام.'],
        ['filter', 'تصنيف وفلترة ذكية', 'حدّد المرحلة والمصدر والحالة لتصل إلى الفرص التي تحتاج اهتمامك.'],
        ['calendar-days', 'جدولة الزيارات', 'اجعل زيارة المدرسة خطوة واضحة بموعد محدد وتذكير تلقائي.'],
        ['bell', 'تنبيهات فورية', 'تنبيه عند وصول استفسار جديد يساعد الفريق على بدء التواصل في الوقت المناسب.'],
        ['users', 'توزيع على الفريق', 'حدّد مسؤول المتابعة ليعرف كل عضو الفرص المسندة إليه.'],
        ['clock', 'سجل المتابعة', 'استكمل الحوار من حيث انتهى، مع سجل لكل تواصل منذ أول رسالة.'],
        ['bar-chart-3', 'قياس جودة المصادر', 'قارن مصادر الاستفسارات بما ينتج عنها من تقديم وتسجيل، لا بعدد الرسائل فقط.'],
    ];
    $inqJourney = [
        ['message-square', 'استفسار جديد', 'يصلك الاستفسار فورًا مع بيانات ولي الأمر والمرحلة المطلوبة.'],
        ['user-check', 'عميل محتمل', 'حوّل الاستفسارات الجادة إلى عملاء محتملين وابدأ خطة المتابعة.'],
        ['calendar-days', 'زيارة مؤكدة', 'احجز موعد الزيارة وأرسل تذكيرًا تلقائيًا قبل الموعد.'],
        ['check', 'تسجيل مكتمل', 'حوّل الزيارة إلى طلب قبول وتابعه حتى التسجيل.'],
    ];
    $inqBenefits = [
        'ابدأ حوارًا منظّمًا مع ولي الأمر اعتمادًا على بياناته واحتياجه.',
        'امنح الاستفسارات الجادة أولوية وخطوة متابعة محددة.',
        'قارن القنوات بحسب ما ينتج عنها من طلبات وتسجيلات.',
        'وضّح مسؤولية كل فرصة وسجل التواصل بين أعضاء الفريق.',
        'واصل المتابعة بعد الزيارة حتى ينتقل ولي الأمر إلى طلب القبول.',
    ];
@endphp
<div x-data="eduhubDrawer('inquiries')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق إدارة الاستفسارات"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">02 / 07</span><span class="text-xs font-semibold text-muted-foreground">ميزة أساسية</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-primary text-primary-foreground"><i data-lucide="message-square" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">إدارة الاستفسارات والعملاء المحتملين</h3>
                <p class="mt-2 text-base font-bold text-navy">اهتمام الأسرة يستحق متابعة تقرّبه من التقديم</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">اجمع الاستفسارات من المنصة والموقع والإعلانات، وميّز الأسر الجادة، وأسند المتابعة لفريقك. من أول رد إلى الزيارة وطلب القبول، تبقى الخطوة التالية واضحة لكل فرصة.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل إدارة الاستفسارات والعملاء المحتملين">
                        @foreach ([['overview', 'نظرة عامة'], ['leads', 'العملاء المحتملون'], ['journey', 'رحلة الاستفسار'], ['preview', 'معاينة اللوحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة صندوق الاستفسارات على الكمبيوتر وحالة الاستفسار على الجوال">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($inqNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'الاستفسارات' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold text-navy">صندوق الاستفسارات</p><span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة استفسار</span></div>
                                        <div class="mt-2 flex gap-1 overflow-x-auto">
                                            @foreach ($inqFilters as [$l, $c, $active])
                                                <span class="shrink-0 rounded px-1.5 py-0.5 {{ isset($active) && $active ? 'bg-primary/10 font-bold text-primary' : 'bg-muted text-muted-foreground' }}">{{ $l }} ({{ $c }})</span>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 flex gap-1"><span class="rounded border px-1.5 py-0.5">المرحلة</span><span class="rounded border px-1.5 py-0.5">المصدر</span><span class="flex flex-1 items-center gap-1 rounded border px-1.5 py-0.5 text-muted-foreground"><i data-lucide="search" class="size-2.5"></i>ابحث بالاسم أو رقم الهاتف…</span></div>
                                        <table class="mt-2 w-full text-start">
                                            <thead class="text-muted-foreground"><tr><th class="py-1 text-start font-medium">ولي الأمر</th><th class="text-start font-medium">المرحلة</th><th class="text-start font-medium">الحالة</th><th class="hidden text-start font-medium sm:table-cell">التاريخ</th><th class="text-start font-medium">المسؤول</th></tr></thead>
                                            <tbody class="divide-y">
                                                @foreach ($inqRows as [$name, $stage, $status, $tone, $date, $assigned])
                                                    <tr><td class="py-1.5 font-semibold text-navy"><span class="me-1 inline-grid size-4 place-items-center rounded-full bg-primary/10 text-[8px] text-primary">{{ mb_substr($name, 0, 1) }}</span>{{ $name }}</td><td dir="ltr" class="text-end">{{ $stage }}</td><td><span class="rounded-full px-1.5 py-0.5 font-bold {{ $tone }}">{{ $status }}</span></td><td class="hidden sm:table-cell">{{ $date }}</td><td class="text-muted-foreground">{{ $assigned }}</td></tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1.5 font-extrabold text-navy">استفسارك</p>
                                <div class="mt-1.5 flex items-center gap-1 rounded-lg bg-success/10 p-1.5 text-success"><i data-lucide="check" class="size-3.5 shrink-0"></i><span><b>زيارة مؤكدة</b><br>المؤسسة في انتظارك الخميس</span></div>
                                <ol class="mt-1.5 space-y-1.5">
                                    @foreach ($inqSteps as [$t, $d, $done])
                                        <li class="flex gap-1"><span class="mt-0.5 grid size-3 shrink-0 place-items-center rounded-full {{ $done ? 'bg-success text-primary-foreground' : 'bg-muted' }}">@if ($done)<i data-lucide="check" class="size-2"></i>@endif</span><span class="{{ $done ? 'text-navy' : 'text-muted-foreground' }}">{{ $t }}@if ($d !== '')<br><span class="text-muted-foreground">{{ $d }}</span>@endif</span></li>
                                    @endforeach
                                </ol>
                                <span class="mt-2 block rounded-md bg-primary py-1 text-center font-bold text-primary-foreground">تأكيد الحضور</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي لصندوق الاستفسارات وتطبيق ولي الأمر</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $inqValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا تتيح لك إدارة الاستفسارات؟', 'items' => $inqIncludes])
                    </div>
                </div>

                <div x-show="tab === 'leads'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة لوحة العملاء المحتملين كما تظهر لفريق المؤسسة">
                        <div class="overflow-hidden rounded-2xl border bg-card shadow-[var(--shadow-product)]">
                            <div class="flex items-center justify-between gap-2 border-b p-4">
                                <div><p class="font-heading text-base font-extrabold text-navy">العملاء المحتملون</p><p class="mt-0.5 text-[11px] text-muted-foreground">51 عميلًا محتملًا هذا الشهر</p></div>
                                <span class="flex h-9 items-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-bold text-primary-foreground"><i data-lucide="plus" class="size-3.5"></i>إضافة عميل</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 border-b p-4 sm:grid-cols-4" aria-label="مراحل العملاء المحتملين">
                                @foreach ($inqStages as [$label, $count, $tone])
                                    <div class="rounded-xl p-3 text-center {{ $tone }}"><b class="block text-xl" dir="ltr">{{ $count }}</b><span class="mt-0.5 block text-[10px] font-semibold">{{ $label }}</span></div>
                                @endforeach
                            </div>
                            <ul class="divide-y">
                                @foreach ($inqLeads as [$name, $stage, $source, $heat, $heatIcon, $heatTone, $next, $stageLabel])
                                    <li class="flex items-start gap-3 p-4">
                                        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-bold text-primary">{{ mb_substr($name, 0, 1) }}</span>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="truncate text-sm font-bold text-navy">{{ $name }}</p>
                                                <span class="flex shrink-0 items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-bold {{ $heatTone }}"><i data-lucide="{{ $heatIcon }}" class="size-3"></i>{{ $heat }}</span>
                                            </div>
                                            <p class="mt-1 text-[11px] text-muted-foreground"><span dir="ltr">{{ $stage }}</span> · {{ $source }} · {{ $stageLabel }}</p>
                                            <p class="mt-1.5 flex items-center gap-1 text-[10px] font-semibold text-primary"><i data-lucide="clock" class="size-3"></i>{{ $next }}</p>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            <div class="flex items-center gap-2 border-t bg-soft/60 p-3">
                                <span class="flex flex-1 items-center rounded-lg border bg-card px-3 py-2 text-[11px] text-muted-foreground">سجّل نتيجة آخر تواصل مع العميل…</span>
                                <span class="grid size-9 place-items-center rounded-lg bg-mint text-mint-foreground"><i data-lucide="send" class="size-4"></i></span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة العملاء المحتملين كما تظهر لفريق المؤسسة</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">تابع كل أسرة حسب مرحلتها ودرجة اهتمامها، وحدّد الإجراء التالي: مكالمة، زيارة أو إرسال معلومات التقديم.</p>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من أول سؤال حتى التسجيل', 'steps' => $inqJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة صندوق الاستفسارات على الكمبيوتر وحالة الاستفسار على الجوال">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($inqNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'الاستفسارات' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold text-navy">صندوق الاستفسارات</p><span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة استفسار</span></div>
                                        <div class="mt-2 flex gap-1 overflow-x-auto">
                                            @foreach ($inqFilters as [$l, $c, $active])
                                                <span class="shrink-0 rounded px-1.5 py-0.5 {{ isset($active) && $active ? 'bg-primary/10 font-bold text-primary' : 'bg-muted text-muted-foreground' }}">{{ $l }} ({{ $c }})</span>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 flex gap-1"><span class="rounded border px-1.5 py-0.5">المرحلة</span><span class="rounded border px-1.5 py-0.5">المصدر</span><span class="flex flex-1 items-center gap-1 rounded border px-1.5 py-0.5 text-muted-foreground"><i data-lucide="search" class="size-2.5"></i>ابحث بالاسم أو رقم الهاتف…</span></div>
                                        <table class="mt-2 w-full text-start">
                                            <thead class="text-muted-foreground"><tr><th class="py-1 text-start font-medium">ولي الأمر</th><th class="text-start font-medium">المرحلة</th><th class="text-start font-medium">الحالة</th><th class="hidden text-start font-medium sm:table-cell">التاريخ</th><th class="text-start font-medium">المسؤول</th></tr></thead>
                                            <tbody class="divide-y">
                                                @foreach ($inqPhoneRows as [$name, $stage, $status, $tone, $date])
                                                    <tr><td class="py-1.5 font-semibold text-navy"><span class="me-1 inline-grid size-4 place-items-center rounded-full bg-primary/10 text-[8px] text-primary">{{ mb_substr($name, 0, 1) }}</span>{{ $name }}</td><td dir="ltr" class="text-end">{{ $stage }}</td><td><span class="rounded-full px-1.5 py-0.5 font-bold {{ $tone }}">{{ $status }}</span></td><td class="hidden sm:table-cell">{{ $date }}</td><td class="text-muted-foreground">{{ $name === 'خالد إبراهيم' ? '—' : ($name === 'أحمد علي' ? 'كريم' : 'منى') }}</td></tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1.5 font-extrabold text-navy">استفسارك</p>
                                <div class="mt-1.5 flex items-center gap-1 rounded-lg bg-success/10 p-1.5 text-success"><i data-lucide="check" class="size-3.5 shrink-0"></i><span><b>زيارة مؤكدة</b><br>المؤسسة في انتظارك الخميس</span></div>
                                <ol class="mt-1.5 space-y-1.5">
                                    @foreach ($inqSteps as [$t, $d, $done])
                                        <li class="flex gap-1"><span class="mt-0.5 grid size-3 shrink-0 place-items-center rounded-full {{ $done ? 'bg-success text-primary-foreground' : 'bg-muted' }}">@if ($done)<i data-lucide="check" class="size-2"></i>@endif</span><span class="{{ $done ? 'text-navy' : 'text-muted-foreground' }}">{{ $t }}@if ($d !== '')<br><span class="text-muted-foreground">{{ $d }}</span>@endif</span></li>
                                    @endforeach
                                </ol>
                                <span class="mt-2 block rounded-md bg-primary py-1 text-center font-bold text-primary-foreground">تأكيد الحضور</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي لصندوق الاستفسارات وتطبيق ولي الأمر</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">صندوق وارد موحّد يعمل على الجوال والكمبيوتر، مع فلاتر الحالات وتوزيع الاستفسارات على الفريق.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'متابعة تحافظ على اهتمام الأسرة', 'items' => $inqBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'إدارة الاستفسارات والعملاء المحتملين'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد كيف ينتقل اهتمام الأسرة إلى طلب قبول</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint px-4 py-2 text-sm font-medium text-mint-foreground transition-colors hover:bg-mint/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
            <button type="button" x-on:click="tab = 'journey'; $refs.panel.scrollTo({ top: 0 })" class="mt-1 inline-flex min-h-11 items-center gap-1 px-0 text-base font-semibold text-navy no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring hover:underline">عرض التفاصيل الكاملة<i data-lucide="arrow-left" class="size-4"></i></button>
        </div>
    </div>
</div>

{{-- ========================================================= 03 — إدارة القبول --}}
@php
    $admNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'القبول والتسجيل', 'الاستفسارات', 'الزيارات', 'المتابعة والتقارير', 'الإعلانات', 'الإعدادات'];
    $admFilters = [[['الكل', 128]], [['جديد', 22]], [['قيد المراجعة', 14]], [['مقبول', 42]], [['مستندات ناقصة', 12]]];
    $admRows = [
        ['علي حسن', 'KG1', 'جديد', 'bg-primary/10 text-primary', '2026/09/14'],
        ['عمر خالد', 'Grade 1', 'قيد المراجعة', 'bg-warning/10 text-warning', '2026/09/12'],
        ['لينا محمد', 'KG2', 'مقبول', 'bg-success/10 text-success', '2026/09/10'],
        ['مازن أحمد', 'Grade 2', 'مستندات ناقصة', 'bg-navy/10 text-navy', '2026/09/08'],
        ['نور عمرو', 'Grade 1', 'مقابلة مجدولة', 'bg-sky/10 text-sky', '2026/09/06'],
    ];
    $admSteps = [
        ['تم استلام الطلب', '2026/09/10', true], ['جارٍ مراجعة المستندات', '2026/09/12', true], ['تم القبول', '2026/09/14', true], ['إكمال إجراءات التسجيل', '', false],
    ];
    $admValueCards = [
        ['users', 'ملف واحد لقرار أوضح', 'البيانات والمستندات وحالة الطلب أمام فريق المراجعة.', 'bg-success/10 text-success'],
        ['clock', 'عمل منظّم بدل التشتت', 'مسؤوليات وملاحظات تجمع عمل الفريق حول كل طلب.', 'bg-primary/10 text-primary'],
        ['user-check', 'ولي الأمر يعرف الخطوة التالية', 'تحديثات حالة الطلب تدعم استكمال إجراءات التسجيل.', 'bg-navy/10 text-navy'],
        ['bar-chart-3', 'اكتشف مواضع التباطؤ', 'تابع تقدم الطلبات وأداء مراحل القبول بالأرقام.', 'bg-sky/10 text-sky'],
    ];
    $admIncludes = [
        ['clipboard-list', 'ملف كامل لكل طلب', 'راجع بيانات الطالب وولي الأمر والمستندات دون التنقل بين ملفات متفرقة.'],
        ['file-check', 'مراحل قبول واضحة', 'اعرف أين وصل الطلب وما يحتاجه للانتقال من المراجعة إلى المقابلة وقرار القبول.'],
        ['message-square', 'ملاحظات الفريق', 'وحّد سياق المراجعة بملاحظات داخلية وتواصل مع ولي الأمر من صفحة الطلب.'],
        ['calendar-days', 'جدولة المقابلات', 'نسّق موعد المقابلة مع الطالب وولي الأمر وادعم الحضور بتذكيرات تلقائية.'],
        ['bar-chart-3', 'تقارير القبول', 'راقب تقدم الطلبات ومعدلات القبول لتعرف المراحل التي تحتاج تدخّلًا.'],
        ['users', 'توزيع المراجعة', 'حدّد مسؤول المراجعة لكل طلب لتبقى الخطوة التالية معلومة للفريق.'],
    ];
    $admJourney = [
        ['file-text', 'طلب جديد', 'يصل الطلب إلكترونيًا مع بيانات الطالب والمستندات المرفقة.'],
        ['search', 'مراجعة الملف', 'راجع البيانات والمستندات وسجّل ملاحظاتك للفريق.'],
        ['calendar-days', 'مقابلة وتقييم', 'احجز مقابلة الطالب وولي الأمر وسجّل نتيجة التقييم.'],
        ['user-check', 'قرار القبول', 'اقبل الطلب وأرسل إشعارًا تلقائيًا لولي الأمر بخطوات التسجيل.'],
    ];
    $admBenefits = [
        'اجمع الطلبات والمستندات بدل متابعة البريد والأوراق المتفرقة.',
        'امنح كل عضو رؤية واضحة للطلبات المسندة إليه وحالتها.',
        'راجع اكتمال مستندات الطالب قبل الانتقال إلى المقابلة.',
        'حدّد المراحل التي تتباطأ فيها الطلبات لتوجّه المتابعة.',
    ];
@endphp
<div x-data="eduhubDrawer('admissions')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق إدارة القبول"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">03 / 07</span><span class="text-xs font-semibold text-muted-foreground">ميزة أساسية</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-primary text-primary-foreground"><i data-lucide="clipboard-list" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">إدارة القبول والتسجيل</h3>
                <p class="mt-2 text-base font-bold text-navy">كل طلب له مسار، وكل خطوة تقرّب التسجيل</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">حوّل طلبات التقديم إلى عملية قبول منظّمة: ملف يجمع البيانات والمستندات، ومراجعات ومقابلات لها مسؤول واضح، وتحديثات تُبقي ولي الأمر على علم بالخطوة التالية حتى التسجيل.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل إدارة القبول">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'رحلة الطلب'], ['preview', 'معاينة اللوحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة لوحة القبول على الكمبيوتر وحالة الطلب على الجوال">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($admNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'القبول والتسجيل' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold text-navy">طلبات القبول</p><span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة طلب جديد</span></div>
                                        <div class="mt-2 flex gap-1 overflow-x-auto">@foreach ([['الكل', 128], ['جديد', 22], ['قيد المراجعة', 14], ['مقبول', 42], ['مستندات ناقصة', 12]] as $i => [$l, $c])<span class="shrink-0 rounded px-1.5 py-0.5 {{ $i === 0 ? 'bg-primary/10 font-bold text-primary' : 'bg-muted text-muted-foreground' }}">{{ $l }} ({{ $c }})</span>@endforeach</div>
                                        <div class="mt-2 flex gap-1"><span class="rounded border px-1.5 py-0.5">2026/2027</span><span class="rounded border px-1.5 py-0.5">KG1</span><span class="flex flex-1 items-center gap-1 rounded border px-1.5 py-0.5 text-muted-foreground"><i data-lucide="search" class="size-2.5"></i>ابحث باسم الطالب أو ولي الأمر…</span></div>
                                        <table class="mt-2 w-full text-start">
                                            <thead class="text-muted-foreground"><tr><th class="py-1 text-start font-medium">الطالب</th><th class="text-start font-medium">المرحلة</th><th class="text-start font-medium">الحالة</th><th class="hidden text-start font-medium sm:table-cell">التاريخ</th><th class="text-start font-medium">إجراء</th></tr></thead>
                                            <tbody class="divide-y">
                                                @foreach ($admRows as [$name, $stage, $status, $tone, $date])
                                                    <tr><td class="py-1.5 font-semibold text-navy"><span class="me-1 inline-grid size-4 place-items-center rounded-full bg-primary/10 text-[8px] text-primary">{{ mb_substr($name, 0, 1) }}</span>{{ $name }}</td><td dir="ltr" class="text-end">{{ $stage }}</td><td><span class="rounded-full px-1.5 py-0.5 font-bold {{ $tone }}">{{ $status }}</span></td><td class="hidden sm:table-cell">{{ $date }}</td><td class="text-muted-foreground">عرض</td></tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1.5 font-extrabold text-navy">حالة طلب القبول</p>
                                <div class="mt-1.5 flex items-center gap-1 rounded-lg bg-success/10 p-1.5 text-success"><i data-lucide="check" class="size-3.5 shrink-0"></i><span><b>تم قبول الطلب</b><br>نرحب بانضمام طفلك إلينا</span></div>
                                <ol class="mt-1.5 space-y-1.5">
                                    @foreach ($admSteps as [$t, $d, $done])
                                        <li class="flex gap-1"><span class="mt-0.5 grid size-3 shrink-0 place-items-center rounded-full {{ $done ? 'bg-success text-primary-foreground' : 'bg-muted' }}">@if ($done)<i data-lucide="check" class="size-2"></i>@endif</span><span class="{{ $done ? 'text-navy' : 'text-muted-foreground' }}">{{ $t }}@if ($d !== '')<br><span class="text-muted-foreground">{{ $d }}</span>@endif</span></li>
                                    @endforeach
                                </ol>
                                <span class="mt-2 block rounded-md bg-primary py-1 text-center font-bold text-primary-foreground">إكمال التسجيل</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة القبول وتطبيق ولي الأمر</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $admValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا تتيح لك إدارة القبول؟', 'items' => $admIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من أول طلب حتى التسجيل', 'steps' => $admJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة لوحة القبول على الكمبيوتر وحالة الطلب على الجوال">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($admNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'القبول والتسجيل' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between"><p class="text-[11px] font-extrabold text-navy">طلبات القبول</p><span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة طلب جديد</span></div>
                                        <div class="mt-2 flex gap-1 overflow-x-auto">@foreach ([['الكل', 128], ['جديد', 22], ['قيد المراجعة', 14], ['مقبول', 42], ['مستندات ناقصة', 12]] as $i => [$l, $c])<span class="shrink-0 rounded px-1.5 py-0.5 {{ $i === 0 ? 'bg-primary/10 font-bold text-primary' : 'bg-muted text-muted-foreground' }}">{{ $l }} ({{ $c }})</span>@endforeach</div>
                                        <div class="mt-2 flex gap-1"><span class="rounded border px-1.5 py-0.5">2026/2027</span><span class="rounded border px-1.5 py-0.5">KG1</span><span class="flex flex-1 items-center gap-1 rounded border px-1.5 py-0.5 text-muted-foreground"><i data-lucide="search" class="size-2.5"></i>ابحث باسم الطالب أو ولي الأمر…</span></div>
                                        <table class="mt-2 w-full text-start">
                                            <thead class="text-muted-foreground"><tr><th class="py-1 text-start font-medium">الطالب</th><th class="text-start font-medium">المرحلة</th><th class="text-start font-medium">الحالة</th><th class="hidden text-start font-medium sm:table-cell">التاريخ</th><th class="text-start font-medium">إجراء</th></tr></thead>
                                            <tbody class="divide-y">
                                                @foreach ($admRows as [$name, $stage, $status, $tone, $date])
                                                    <tr><td class="py-1.5 font-semibold text-navy"><span class="me-1 inline-grid size-4 place-items-center rounded-full bg-primary/10 text-[8px] text-primary">{{ mb_substr($name, 0, 1) }}</span>{{ $name }}</td><td dir="ltr" class="text-end">{{ $stage }}</td><td><span class="rounded-full px-1.5 py-0.5 font-bold {{ $tone }}">{{ $status }}</span></td><td class="hidden sm:table-cell">{{ $date }}</td><td class="text-muted-foreground">عرض</td></tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1.5 font-extrabold text-navy">حالة طلب القبول</p>
                                <div class="mt-1.5 flex items-center gap-1 rounded-lg bg-success/10 p-1.5 text-success"><i data-lucide="check" class="size-3.5 shrink-0"></i><span><b>تم قبول الطلب</b><br>نرحب بانضمام طفلك إلينا</span></div>
                                <ol class="mt-1.5 space-y-1.5">
                                    @foreach ($admSteps as [$t, $d, $done])
                                        <li class="flex gap-1"><span class="mt-0.5 grid size-3 shrink-0 place-items-center rounded-full {{ $done ? 'bg-success text-primary-foreground' : 'bg-muted' }}">@if ($done)<i data-lucide="check" class="size-2"></i>@endif</span><span class="{{ $done ? 'text-navy' : 'text-muted-foreground' }}">{{ $t }}@if ($d !== '')<br><span class="text-muted-foreground">{{ $d }}</span>@endif</span></li>
                                    @endforeach
                                </ol>
                                <span class="mt-2 block rounded-md bg-primary py-1 text-center font-bold text-primary-foreground">إكمال التسجيل</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة القبول وتطبيق ولي الأمر</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">لوحة قبول موحّدة تعمل على الجوال والكمبيوتر، مع فلاتر المراحل والملاحظات الداخلية.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'قبول منظّم يدعم اكتمال التسجيل', 'items' => $admBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'إدارة القبول'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد رحلة الطلب من التقديم إلى التسجيل</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint px-4 py-2 text-sm font-medium text-mint-foreground transition-colors hover:bg-mint/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
            <button type="button" x-on:click="tab = 'journey'; $refs.panel.scrollTo({ top: 0 })" class="mt-1 inline-flex min-h-11 items-center gap-1 px-0 text-base font-semibold text-navy no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring hover:underline">عرض التفاصيل الكاملة<i data-lucide="arrow-left" class="size-4"></i></button>
        </div>
    </div>
</div>

{{-- ==================================================== 04 — إدارة المقاعد الشاغرة --}}
@php
    $seatsNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'التقديم والقبول', 'المقاعد الشاغرة', 'الإعلانات', 'التقارير', 'الإعدادات'];
    $seatsKpis = [
        ['إجمالي السعة', '30', 'users', 'bg-primary/10 text-primary'],
        ['المسجلين', '12', 'user-check', 'bg-success/10 text-success'],
        ['قيد الإجراء', '5', 'clipboard-list', 'bg-warning/15 text-warning'],
        ['المقاعد المتاحة', '18', 'graduation-cap', 'bg-success/10 text-success'],
        ['قائمة الانتظار', '3', 'users', 'bg-primary/10 text-primary'],
    ];
    $seatsRows = [
        ['KG1', 30, 12, 5, 18, 'متاح', 'bg-success/10 text-success'],
        ['KG2', 30, 28, 1, 1, 'مقاعد محدودة', 'bg-warning/15 text-warning'],
        ['Grade 1', 32, 32, 3, 0, 'مكتمل', 'bg-navy/10 text-navy'],
        ['Grade 2', 28, 24, 4, 4, 'مقاعد محدودة', 'bg-warning/15 text-warning'],
        ['Grade 3', 30, 21, 3, 9, 'متاح', 'bg-success/10 text-success'],
    ];
    $seatsLegend = [
        ['المسجلين', '12', 'bg-primary'], ['قيد الإجراء', '5', 'bg-warning'], ['المقاعد المتاحة', '18', 'bg-success'], ['قائمة الانتظار', '3', 'bg-primary/50'],
    ];
    $seatsValueCards = [
        ['bar-chart-3', 'قبول على أساس السعة', 'السعة والتسجيلات والطلبات وقوائم الانتظار أمامك في صورة واحدة.', 'bg-success/10 text-success'],
        ['bell', 'تنبيهات ذكية', 'تنبيه عند قرب الامتلاء ومتابعة التغيرات لحظة بلحظة.', 'bg-navy/10 text-navy'],
        ['refresh-cw', 'تحديث فوري للموقع', 'تنعكس حالة المقاعد تلقائيًا على صفحة مؤسستك لأولياء الأمور.', 'bg-sky/10 text-sky'],
        ['target', 'تسويق يخدم الإشغال', 'ركّز الحملات على المراحل التي تحتاج إلى طلبات جديدة.', 'bg-primary/10 text-primary'],
    ];
    $seatsIncludes = [
        ['eye', 'رؤية فورية', 'اعرف السعة والمتاح في كل مرحلة وشعبة قبل توجيه طلبات جديدة.'],
        ['bell', 'تنبيهات ذكية', 'استعد لاقتراب اكتمال المرحلة بتنبيه يساعدك على مراجعة خطة القبول.'],
        ['megaphone', 'ربط بالحملات', 'وجّه الحملات إلى المراحل الأقل إشغالًا بدل التسويق لجميع المراحل بنفس الأولوية.'],
        ['users', 'توزيع الشُعب', 'خطّط الشُعب والمستويات حسب الطلب الفعلي لكل مرحلة.'],
        ['calendar-check', 'خطط العام الدراسي', 'خطّط سعة العام القادم على أساس توزيع المقاعد والطلب.'],
        ['bar-chart-3', 'تقارير الإشغال', 'اتجاهات الطلب لكل مرحلة عبر الأشهر وسنوات سابقة.'],
    ];
    $seatsJourney = [
        ['graduation-cap', 'حدّد الطاقة الاستيعابية', 'حدّد السعة لكل مرحلة وشعبة لتبدأ التخطيط من أرقام واضحة.'],
        ['eye', 'راقب الإشغال', 'لوحة محدّثة لحظيًا تُظهر المقاعد المتاحة والمسجلة.'],
        ['bell', 'تنبيه قبل الامتلاء', 'تنبيه فوري حين تقارب أي مرحلة اكتمال مقاعدها.'],
        ['megaphone', 'وجّه الطلب إلى المتاح', 'وجّه حملة إعلانية للمراحل التي تحتاج تسجيلات.'],
    ];
    $seatsBenefits = [
        'ميّز المراحل القريبة من الاكتمال عن المراحل التي تحتاج إلى طلبات.',
        'خطّط توزيع الشُعب وفق السعة والطلب الفعلي.',
        'وجّه جهود التسويق نحو المراحل الأقل إشغالًا.',
        'استعد للعام الدراسي بخطة سعة تستند إلى بيانات الإشغال.',
    ];
@endphp
<div x-data="eduhubDrawer('seats')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق إدارة المقاعد"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">04 / 07</span><span class="text-xs font-semibold text-muted-foreground">الميزة الرابعة</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-warning text-primary-foreground"><i data-lucide="users" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">إدارة المقاعد الشاغرة</h3>
                <p class="mt-2 text-base font-bold text-navy">اعرف أين تقترب من الامتلاء وأين تحتاج إلى طلب جديد</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">اجمع السعة والتسجيلات والطلبات قيد الإجراء وقوائم الانتظار في رؤية واحدة. خطّط القبول وفق المتاح، وحدّث حالة المقاعد للأسر، ووجّه الحملات إلى المراحل التي تحتاج إلى تسجيلات.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل إدارة المقاعد">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'رحلة المقعد'], ['preview', 'معاينة اللوحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة لوحة المقاعد الشاغرة على الكمبيوتر وتطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($seatsNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'المقاعد الشاغرة' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <p class="text-[10px] font-extrabold text-navy">إدارة المقاعد</p>
                                        <div class="mt-2 grid grid-cols-4 gap-1">@foreach (['العام الدراسي 2026/2027', 'الفرع الرئيسي', 'المرحلة KG', 'الصف KG1'] as $f)<span class="flex items-center justify-between gap-0.5 rounded border px-1.5 py-0.5 text-[8px] text-muted-foreground">{{ $f }}<i data-lucide="chevron-down" class="size-2 shrink-0"></i></span>@endforeach</div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            @foreach ($seatsKpis as [$label, $value, $icon, $tone])
                                                <div class="rounded border p-1 text-center"><span class="mx-auto grid size-4 place-items-center rounded-full {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2"></i></span><b class="mt-0.5 block text-[10px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 overflow-hidden rounded border">
                                            <div class="grid grid-cols-6 gap-1 border-b bg-soft px-1.5 py-1 text-[7px] font-bold text-muted-foreground"><span>المرحلة / الصف</span><span>إجمالي السعة</span><span>المسجلين</span><span>قيد الإجراء</span><span>المتاح</span><span>الحالة</span></div>
                                            @foreach ($seatsRows as [$level, $capacity, $enrolled, $pending, $available, $status, $tone])
                                                <div class="grid grid-cols-6 items-center gap-1 border-b px-1.5 py-1 text-[8px] last:border-0"><b class="text-navy" dir="ltr">{{ $level }}</b><span>{{ $capacity }}</span><span>{{ $enrolled }}</span><span>{{ $pending }}</span><b class="text-navy">{{ $available }}</b><span class="w-fit rounded-full px-1.5 py-0.5 text-[7px] font-bold {{ $tone }}">{{ $status }}</span></div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1 text-center font-extrabold text-navy">المقاعد الشاغرة <span dir="ltr">KG1</span></p>
                                <div class="relative mx-auto mt-1.5 size-20 rounded-full" style="background: conic-gradient(var(--success) 0 60%, var(--primary) 60% 75%, var(--warning) 75% 87%, var(--primary) 87% 100%)" aria-hidden="true">
                                    <span class="absolute inset-2.5 grid place-items-center rounded-full bg-card text-center"><span><b class="block text-sm text-navy">18</b><span class="block text-[7px] text-muted-foreground">مقعدًا متاحًا</span><span class="block text-[6px] text-muted-foreground">من أصل 30</span></span></span>
                                </div>
                                <ul class="mt-1.5 space-y-0.5">
                                    @foreach ($seatsLegend as [$label, $value, $dot])
                                        <li class="flex items-center gap-1 text-[8px] text-muted-foreground"><span class="size-1.5 rounded-full {{ $dot }}"></span>{{ $label }}<b class="ms-auto text-navy">{{ $value }}</b></li>
                                    @endforeach
                                </ul>
                                <span class="mt-1.5 block rounded bg-primary py-1 text-center font-bold text-primary-foreground">قدّم الآن</span>
                                <span class="mt-1 block rounded border border-primary py-1 text-center font-bold text-primary">حجز زيارة</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة المقاعد وتطبيق ولي الأمر</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $seatsValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا تتيح لك إدارة المقاعد؟', 'items' => $seatsIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من التخطيط إلى المقعد المكتمل', 'steps' => $seatsJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة لوحة المقاعد الشاغرة على الكمبيوتر وتطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($seatsNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'المقاعد الشاغرة' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <p class="text-[10px] font-extrabold text-navy">إدارة المقاعد</p>
                                        <div class="mt-2 grid grid-cols-4 gap-1">@foreach (['العام الدراسي 2026/2027', 'الفرع الرئيسي', 'المرحلة KG', 'الصف KG1'] as $f)<span class="flex items-center justify-between gap-0.5 rounded border px-1.5 py-0.5 text-[8px] text-muted-foreground">{{ $f }}<i data-lucide="chevron-down" class="size-2 shrink-0"></i></span>@endforeach</div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            @foreach ($seatsKpis as [$label, $value, $icon, $tone])
                                                <div class="rounded border p-1 text-center"><span class="mx-auto grid size-4 place-items-center rounded-full {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2"></i></span><b class="mt-0.5 block text-[10px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 overflow-hidden rounded border">
                                            <div class="grid grid-cols-6 gap-1 border-b bg-soft px-1.5 py-1 text-[7px] font-bold text-muted-foreground"><span>المرحلة / الصف</span><span>إجمالي السعة</span><span>المسجلين</span><span>قيد الإجراء</span><span>المتاح</span><span>الحالة</span></div>
                                            @foreach ($seatsRows as [$level, $capacity, $enrolled, $pending, $available, $status, $tone])
                                                <div class="grid grid-cols-6 items-center gap-1 border-b px-1.5 py-1 text-[8px] last:border-0"><b class="text-navy" dir="ltr">{{ $level }}</b><span>{{ $capacity }}</span><span>{{ $enrolled }}</span><span>{{ $pending }}</span><b class="text-navy">{{ $available }}</b><span class="w-fit rounded-full px-1.5 py-0.5 text-[7px] font-bold {{ $tone }}">{{ $status }}</span></div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <p class="text-center font-bold text-navy" dir="ltr">EduHub</p>
                                <p class="mt-1 text-center font-extrabold text-navy">المقاعد الشاغرة <span dir="ltr">KG1</span></p>
                                <div class="relative mx-auto mt-1.5 size-20 rounded-full" style="background: conic-gradient(var(--success) 0 60%, var(--primary) 60% 75%, var(--warning) 75% 87%, var(--primary) 87% 100%)" aria-hidden="true">
                                    <span class="absolute inset-2.5 grid place-items-center rounded-full bg-card text-center"><span><b class="block text-sm text-navy">18</b><span class="block text-[7px] text-muted-foreground">مقعدًا متاحًا</span><span class="block text-[6px] text-muted-foreground">من أصل 30</span></span></span>
                                </div>
                                <ul class="mt-1.5 space-y-0.5">
                                    @foreach ($seatsLegend as [$label, $value, $dot])
                                        <li class="flex items-center gap-1 text-[8px] text-muted-foreground"><span class="size-1.5 rounded-full {{ $dot }}"></span>{{ $label }}<b class="ms-auto text-navy">{{ $value }}</b></li>
                                    @endforeach
                                </ul>
                                <span class="mt-1.5 block rounded bg-primary py-1 text-center font-bold text-primary-foreground">قدّم الآن</span>
                                <span class="mt-1 block rounded border border-primary py-1 text-center font-bold text-primary">حجز زيارة</span>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة المقاعد وتطبيق ولي الأمر</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">لوحة إشغال تعمل على الجوال والكمبيوتر، مع تنبيهات تلقائية قبل امتلاء أي مرحلة.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'مقاعد واضحة، وأولويات تسجيل أدق', 'items' => $seatsBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'إدارة المقاعد'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد كيف ترتبط المقاعد المتاحة بخطة القبول والتسويق</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
        </div>
    </div>
</div>

{{-- ========================================================= 05 — الإعلانات الذكية --}}
@php
    $adsNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'القبول والتسجيل', 'الاستفسارات', 'العملاء المحتملون', 'الإعلانات', 'التقارير', 'الإعدادات'];
    $adsKpis = [
        ['مرات الظهور', '124,580', 'eye', 'bg-sky/10 text-sky'],
        ['النقرات', '8,240', 'mouse-pointer-click', 'bg-primary/10 text-primary'],
        ['الاستفسارات', '1,320', 'megaphone', 'bg-success/10 text-success'],
        ['زيارات الموقع', '420', 'search', 'bg-warning/15 text-warning'],
        ['طلبات التقدم', '215', 'users', 'bg-primary/10 text-primary'],
    ];
    $adsBudget = [['إجمالي الحملة', '20,000 ج'], ['تم الإنفاق', '8,450 ج'], ['المتبقي', '11,550 ج'], ['متبقي', '12 يوم']];
    $adsChart = [
        ['الظهور', 'stroke-primary', 'M0,54 L14,50 L28,46 L42,47 L56,42 L70,38 L84,40 L98,32 L112,28 L126,24 L140,26 L154,20'],
        ['النقرات', 'stroke-sky', 'M0,66 L14,63 L28,60 L42,58 L56,55 L70,52 L84,50 L98,46 L112,44 L126,40 L140,41 L154,36'],
        ['الاستفسارات', 'stroke-success', 'M0,74 L14,72 L28,69 L42,68 L56,65 L70,62 L84,61 L98,58 L112,56 L126,54 L140,54 L154,50'],
        ['طلبات التقدم', 'stroke-warning', 'M0,80 L14,79 L28,77 L42,76 L56,73 L70,71 L84,70 L98,67 L112,66 L126,63 L140,64 L154,60'],
    ];
    $adsWeeks = ['1 سبتمبر', '8 سبتمبر', '15 سبتمبر', '22 سبتمبر', '28 سبتمبر'];
    $adsFunnel = [
        ['مرات الظهور', '124,580', '100%', 'w-full', 'bg-sky'],
        ['النقرات', '8,240', '6.6%', 'w-[62%]', 'bg-primary'],
        ['الاستفسارات', '1,320', '1.1%', 'w-[32%]', 'bg-success'],
        ['زيارات الموقع', '420', '0.3%', 'w-[18%]', 'bg-warning'],
        ['طلبات التقدم', '215', '0.17%', 'w-[12%]', 'bg-primary'],
    ];
    $adsValueCards = [
        ['eye', 'حضور وقت البحث', 'صورة مدرستك وعلامة «مميز» تدعمان اكتشافها أثناء البحث.', 'bg-primary/10 text-primary'],
        ['target', 'استهداف دقيق للجمهور', 'وجّه الاستهداف إلى المنطقة والمراحل التي تحتاج إلى طلبات.', 'bg-sky/10 text-sky'],
        ['wallet', 'تحكم كامل بالحملة', 'ميزانية ومدة مرنة تعدّلها أو توقفها في أي وقت.', 'bg-success/10 text-success'],
        ['bar-chart-3', 'تقارير أداء مفصلة', 'قِس تقدم الأسر من المشاهدة إلى الاستفسار والتقديم.', 'bg-warning/15 text-warning'],
    ];
    $adsIncludes = [
        ['eye', 'ظهور مميز في أعلى النتائج', 'أبرز مدرستك بعلامة «مميز» في نتائج البحث أمام الأسر الباحثة عن خيارات تعليمية.'],
        ['target', 'استهداف دقيق للجمهور', 'حدّد المنطقة والمرحلة الدراسية ليخدم الاستهداف احتياجك إلى طلبات جديدة.'],
        ['wallet', 'تحكم كامل بالحملة', 'حدّد الميزانية والمدة، وأوقفها أو عدّلها في أي وقت.'],
        ['bar-chart-3', 'تقارير أداء مفصلة', 'اربط الظهور والنقرات بالاستفسارات وطلبات التقديم لتقيّم أثر كل حملة.'],
        ['megaphone', 'إعلان مميز في القائمة', 'بطاقة إعلانك تبرز بلون مميز وصورة المدرسة وزر تواصل مباشر.'],
        ['trending-up', 'مسار تحويل واضح', 'راقب الانتقال من المشاهدة إلى الاستفسار وطلب التقديم لتحدّد ما يحتاج تحسينًا.'],
    ];
    $adsJourney = [
        ['target', 'حدّد جمهورك', 'اختر المنطقة والمرحلة الدراسية التي تريد الوصول إليها.'],
        ['wallet', 'اضبط الميزانية', 'حدّد الميزانية والمدة وفق أولويات القبول في المراحل المستهدفة.'],
        ['megaphone', 'انشر إعلانك', 'إعلانك يظهر مميزًا في أعلى نتائج البحث أمام الأسر المناسبة.'],
        ['trending-up', 'تابع وحسّن', 'راجع الاستفسارات وطلبات التقديم لتوجّه تعديلات الحملة.'],
    ];
    $adsBenefits = [
        'كن حاضرًا أثناء بحث الأسر عن مدارس في منطقتك.',
        'وجّه الاستهداف بحسب المنطقة والمرحلة الدراسية المطلوبة.',
        'قارن الحملات بما ينتج عنها من استفسارات وطلبات تقديم.',
        'عدّل الميزانية والمدة أو أوقف الحملة وفق الأداء وأولوياتك.',
    ];
@endphp
<div x-data="eduhubDrawer('ads')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق الإعلانات الذكية"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">05 / 07</span><span class="text-xs font-semibold text-muted-foreground">ميزة أساسية</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-primary text-primary-foreground"><i data-lucide="megaphone" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">الإعلانات الذكية</h3>
                <p class="mt-2 text-base font-bold text-navy">استهدف الطلب الذي تحتاجه، وقِس ما يحدث بعد الإعلان</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">وجّه حملاتك إلى المنطقة والمراحل التي تخدم خطة التسجيل. أبرز مدرستك أمام الأسر الباحثة، واضبط الميزانية والمدة، ثم تابع الاستفسارات وطلبات التقديم إلى جانب الظهور والنقرات.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل الإعلانات الذكية">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'رحلة الحملة'], ['preview', 'معاينة اللوحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة لوحة الحملة على الكمبيوتر وإعلان مميز في تطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($adsNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'الإعلانات' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between gap-1">
                                            <p class="text-[10px] font-extrabold text-navy">KG1 - الفصل 2025/2026 <span class="rounded bg-success/10 px-1 py-0.5 text-success">نشطة</span></p>
                                            <span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة حملة</span>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            @foreach ($adsKpis as [$label, $value, $icon, $tone])
                                                <div class="rounded p-1 text-center {{ $tone }}"><i data-lucide="{{ $icon }}" class="mx-auto size-2.5"></i><b class="mt-0.5 block text-[9px]">{{ $value }}</b><span class="text-[7px] opacity-80">{{ $label }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 rounded border p-1.5">
                                            <div class="flex items-center justify-between"><p class="font-bold text-navy">الميزانية</p><span dir="ltr" class="text-[8px] text-muted-foreground">2025-09-30</span></div>
                                            <div class="mt-1 grid grid-cols-4 gap-1 text-center">
                                                @foreach ($adsBudget as [$label, $value])
                                                    <div><span class="block text-[7px] text-muted-foreground">{{ $label }}</span><b class="text-[9px] text-navy">{{ $value }}</b></div>
                                                @endforeach
                                            </div>
                                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"><span class="block h-full w-[62%] rounded-full bg-success"></span><span class="sr-only">62%</span></div>
                                            <div class="mt-1.5 grid grid-cols-3 gap-1 text-center text-[8px]">
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-navy/10 py-0.5 font-semibold text-navy"><i data-lucide="pause" class="size-2"></i>إيقاف الحملة</span>
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-primary/10 py-0.5 font-semibold text-primary"><i data-lucide="pencil" class="size-2"></i>تعديل الميزانية</span>
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-primary/10 py-0.5 font-semibold text-primary"><i data-lucide="calendar-days" class="size-2"></i>تعديل المدة</span>
                                            </div>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            <div class="col-span-3 rounded border p-1.5">
                                                <p class="font-bold text-navy">أداء الحملة <span class="font-normal text-muted-foreground">(آخر 30 يوم)</span></p>
                                                <div class="mt-1 flex flex-wrap gap-1">@foreach ($adsChart as [$label, $color])<span class="flex items-center gap-0.5 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ str_replace('stroke-', 'bg-', $color) }}"></span>{{ $label }}</span>@endforeach</div>
                                                <svg viewBox="0 0 160 88" class="mt-1 h-20 w-full" aria-hidden="true">
                                                    @foreach ([0, 22, 44, 66, 88] as $y)<line x1="0" x2="160" y1="{{ $y }}" y2="{{ $y }}" class="stroke-muted" stroke-width="0.5"></line>@endforeach
                                                    @foreach ($adsChart as $i => [$label, $color, $path])<path d="{{ $path }}" class="{{ $color }}" fill="none" stroke-width="1.5" stroke-linecap="round"></path>@endforeach
                                                </svg>
                                                <div class="flex justify-between text-[7px] text-muted-foreground" dir="ltr">@foreach ($adsWeeks as $w)<span>{{ $w }}</span>@endforeach</div>
                                            </div>
                                            <div class="col-span-2 rounded border p-1.5">
                                                <p class="font-bold text-navy">مسار التحويل</p>
                                                <ul class="mt-1 space-y-1">
                                                    @foreach ($adsFunnel as [$label, $value, $pct, $w, $tone])
                                                        <li><span class="flex items-center justify-between text-[7px] text-muted-foreground"><span>{{ $label }}</span>{{ $pct }}</span><span class="block h-[5px] overflow-hidden rounded-full bg-muted"><span class="block h-full {{ $w }} rounded-full {{ $tone }}"></span></span><b class="text-[8px] text-navy">{{ $value }}</b></li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <div class="flex items-center justify-between"><p class="text-center font-bold text-navy" dir="ltr">EduHub</p><i data-lucide="search" class="size-2.5 text-muted-foreground"></i></div>
                                <span class="mt-1 flex items-center gap-1 rounded border px-1.5 py-1 text-muted-foreground">مدارس دولية في 6 أكتوبر</span>
                                <div class="mt-1 flex gap-1 text-[8px]"><span class="rounded bg-primary px-1.5 py-0.5 font-bold text-primary-foreground">الكل</span><span class="rounded bg-muted px-1.5 py-0.5">حضانات</span><span class="rounded bg-muted px-1.5 py-0.5">مدارس</span></div>
                                <div class="mt-1.5 overflow-hidden rounded-lg border-2 border-primary">
                                    <div class="relative">
                                        <img src="{{ $assets }}/school.jpg" alt="صورة مدرسة النيل الدولية في الإعلان المميز" class="h-14 w-full object-cover">
                                        <span class="absolute top-1 start-1 flex items-center gap-0.5 rounded bg-warning px-1 py-0.5 text-[7px] font-bold text-primary-foreground"><i data-lucide="megaphone" class="size-2"></i>إعلان مميز</span>
                                    </div>
                                    <div class="p-1.5">
                                        <p class="font-extrabold text-navy">مدرسة النيل الدولية</p>
                                        <p class="text-[8px] text-muted-foreground">بنية تعليمية متكاملة لمستقبل أفضل</p>
                                        <p class="text-[8px] text-muted-foreground"><span dir="ltr">KG - Grade 12</span> · <i data-lucide="star" class="inline size-2 fill-current text-warning"></i> 4.8 (124)</p>
                                        <span class="mt-1 block rounded bg-primary py-1 text-center font-bold text-primary-foreground">عرض التفاصيل</span>
                                    </div>
                                </div>
                                <div class="mt-1 flex items-center gap-1 rounded-lg border p-1.5">
                                    <div class="size-6 shrink-0 rounded bg-sky/20"></div>
                                    <div><p class="font-semibold text-navy">مدرسة رويال</p><p class="text-[7px] text-muted-foreground"><span dir="ltr">KG - Grade 12</span> · (86)</p></div>
                                </div>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة الحملة وتطبيق ولي الأمر</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $adsValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا تتيح لك الإعلانات الذكية؟', 'items' => $adsIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من الاستهداف إلى التسجيلات', 'steps' => $adsJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة لوحة الحملة على الكمبيوتر وإعلان مميز في تطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($adsNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'الإعلانات' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between gap-1">
                                            <p class="text-[10px] font-extrabold text-navy">KG1 - الفصل 2025/2026 <span class="rounded bg-success/10 px-1 py-0.5 text-success">نشطة</span></p>
                                            <span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="plus" class="size-2.5"></i>إضافة حملة</span>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            @foreach ($adsKpis as [$label, $value, $icon, $tone])
                                                <div class="rounded p-1 text-center {{ $tone }}"><i data-lucide="{{ $icon }}" class="mx-auto size-2.5"></i><b class="mt-0.5 block text-[9px]">{{ $value }}</b><span class="text-[7px] opacity-80">{{ $label }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 rounded border p-1.5">
                                            <div class="flex items-center justify-between"><p class="font-bold text-navy">الميزانية</p><span dir="ltr" class="text-[8px] text-muted-foreground">2025-09-30</span></div>
                                            <div class="mt-1 grid grid-cols-4 gap-1 text-center">
                                                @foreach ($adsBudget as [$label, $value])
                                                    <div><span class="block text-[7px] text-muted-foreground">{{ $label }}</span><b class="text-[9px] text-navy">{{ $value }}</b></div>
                                                @endforeach
                                            </div>
                                            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-muted"><span class="block h-full w-[62%] rounded-full bg-success"></span><span class="sr-only">62%</span></div>
                                            <div class="mt-1.5 grid grid-cols-3 gap-1 text-center text-[8px]">
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-navy/10 py-0.5 font-semibold text-navy"><i data-lucide="pause" class="size-2"></i>إيقاف الحملة</span>
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-primary/10 py-0.5 font-semibold text-primary"><i data-lucide="pencil" class="size-2"></i>تعديل الميزانية</span>
                                                <span class="flex items-center justify-center gap-0.5 rounded bg-primary/10 py-0.5 font-semibold text-primary"><i data-lucide="calendar-days" class="size-2"></i>تعديل المدة</span>
                                            </div>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            <div class="col-span-3 rounded border p-1.5">
                                                <p class="font-bold text-navy">أداء الحملة <span class="font-normal text-muted-foreground">(آخر 30 يوم)</span></p>
                                                <div class="mt-1 flex flex-wrap gap-1">@foreach ($adsChart as [$label, $color])<span class="flex items-center gap-0.5 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ str_replace('stroke-', 'bg-', $color) }}"></span>{{ $label }}</span>@endforeach</div>
                                                <svg viewBox="0 0 160 88" class="mt-1 h-20 w-full" aria-hidden="true">
                                                    @foreach ([0, 22, 44, 66, 88] as $y)<line x1="0" x2="160" y1="{{ $y }}" y2="{{ $y }}" class="stroke-muted" stroke-width="0.5"></line>@endforeach
                                                    @foreach ($adsChart as [$label, $color, $path])<path d="{{ $path }}" class="{{ $color }}" fill="none" stroke-width="1.5" stroke-linecap="round"></path>@endforeach
                                                </svg>
                                                <div class="flex justify-between text-[7px] text-muted-foreground" dir="ltr">@foreach ($adsWeeks as $w)<span>{{ $w }}</span>@endforeach</div>
                                            </div>
                                            <div class="col-span-2 rounded border p-1.5">
                                                <p class="font-bold text-navy">مسار التحويل</p>
                                                <ul class="mt-1 space-y-1">
                                                    @foreach ($adsFunnel as [$label, $value, $pct, $w, $tone])
                                                        <li><span class="flex items-center justify-between text-[7px] text-muted-foreground"><span>{{ $label }}</span>{{ $pct }}</span><span class="block h-[5px] overflow-hidden rounded-full bg-muted"><span class="block h-full {{ $w }} rounded-full {{ $tone }}"></span></span><b class="text-[8px] text-navy">{{ $value }}</b></li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <div class="flex items-center justify-between"><p class="text-center font-bold text-navy" dir="ltr">EduHub</p><i data-lucide="search" class="size-2.5 text-muted-foreground"></i></div>
                                <span class="mt-1 flex items-center gap-1 rounded border px-1.5 py-1 text-muted-foreground">مدارس دولية في 6 أكتوبر</span>
                                <div class="mt-1 flex gap-1 text-[8px]"><span class="rounded bg-primary px-1.5 py-0.5 font-bold text-primary-foreground">الكل</span><span class="rounded bg-muted px-1.5 py-0.5">حضانات</span><span class="rounded bg-muted px-1.5 py-0.5">مدارس</span></div>
                                <div class="mt-1.5 overflow-hidden rounded-lg border-2 border-primary">
                                    <div class="relative">
                                        <img src="{{ $assets }}/school.jpg" alt="صورة مدرسة النيل الدولية في الإعلان المميز" class="h-14 w-full object-cover">
                                        <span class="absolute top-1 start-1 flex items-center gap-0.5 rounded bg-warning px-1 py-0.5 text-[7px] font-bold text-primary-foreground"><i data-lucide="megaphone" class="size-2"></i>إعلان مميز</span>
                                    </div>
                                    <div class="p-1.5">
                                        <p class="font-extrabold text-navy">مدرسة النيل الدولية</p>
                                        <p class="text-[8px] text-muted-foreground">بنية تعليمية متكاملة لمستقبل أفضل</p>
                                        <p class="text-[8px] text-muted-foreground"><span dir="ltr">KG - Grade 12</span> · <i data-lucide="star" class="inline size-2 fill-current text-warning"></i> 4.8 (124)</p>
                                        <span class="mt-1 block rounded bg-primary py-1 text-center font-bold text-primary-foreground">عرض التفاصيل</span>
                                    </div>
                                </div>
                                <div class="mt-1 flex items-center gap-1 rounded-lg border p-1.5">
                                    <div class="size-6 shrink-0 rounded bg-sky/20"></div>
                                    <div><p class="font-semibold text-navy">مدرسة رويال</p><p class="text-[7px] text-muted-foreground"><span dir="ltr">KG - Grade 12</span> · (86)</p></div>
                                </div>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة الحملة وتطبيق ولي الأمر</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">لوحة حملة واحدة تعرض الميزانية والأداء ومسار التحويل، وإعلان مميز يظهر لتطبيق أولياء الأمور على الجوال.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'حملات تُقاس بقربها من التقديم', 'items' => $adsBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'الإعلانات الذكية'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد كيف تخدم حملاتك المراحل التي تحتاج إلى تسجيلات</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint px-4 py-2 text-sm font-medium text-mint-foreground transition-colors hover:bg-mint/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
            <button type="button" x-on:click="tab = 'journey'; $refs.panel.scrollTo({ top: 0 })" class="mt-1 inline-flex min-h-11 items-center gap-1 px-0 text-base font-semibold text-navy no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring hover:underline">عرض التفاصيل الكاملة<i data-lucide="arrow-left" class="size-4"></i></button>
        </div>
    </div>
</div>

{{-- ======================================================= 06 — التقارير والتحليلات --}}
@php
    $repNav = ['الرئيسية', 'ملف المؤسسة', 'البرامج والمراحل', 'الرسوم والمقاعد', 'التقديم والقبول', 'المقاعد الشاغرة', 'الإعلانات', 'التقارير', 'الإعدادات'];
    $repKpis = [
        ['مشاهدات الملف', '12,450', '+18%', 'eye', 'bg-sky/10 text-sky'],
        ['استفسارات مؤهلة', '1,320', '+24%', 'users', 'bg-success/10 text-success'],
        ['زيارات محجوزة', '420', '+12%', 'calendar-days', 'bg-warning/15 text-warning'],
        ['طلبات تقديم', '310', '+21%', 'layers', 'bg-primary/10 text-primary'],
        ['طلبات مقبولة', '186', '+15%', 'user-check', 'bg-navy/10 text-navy'],
        ['تسجيلات مكتملة', '142', '+17%', 'graduation-cap', 'bg-sky/10 text-sky'],
    ];
    $repFunnel = [
        ['مشاهدة الملف', '12,450', '100%', 'bg-primary text-primary-foreground'],
        ['استفسار', '1,320', '10.6%', 'bg-sky text-primary-foreground'],
        ['زيارة', '420', '31.8%', 'bg-primary/80 text-primary-foreground'],
        ['تقديم', '310', '73.8%', 'bg-warning/80 text-primary-foreground'],
        ['قبول', '186', '60.0%', 'bg-navy text-primary-foreground'],
        ['تسجيل', '142', '76.3%', 'bg-success text-primary-foreground'],
    ];
    $repTrend = [
        ['مشاهدات الملف', 'stroke-primary', 'M0,40 L20,36 L40,30 L60,33 L80,26 L100,22 L120,25 L140,18'],
        ['الاستفسارات', 'stroke-success', 'M0,58 L20,55 L40,50 L60,52 L80,47 L100,44 L120,46 L140,40'],
        ['طلبات التقدم', 'stroke-warning', 'M0,68 L20,66 L40,62 L60,64 L80,60 L100,58 L120,59 L140,54'],
        ['التسجيلات', 'stroke-navy', 'M0,76 L20,74 L40,71 L60,72 L80,69 L100,67 L120,68 L140,63'],
    ];
    $repDays = ['1 Sep', '7 Sep', '14 Sep', '21 Sep', '30 Sep'];
    $repSources = [
        ['البحث العضوي', 'bg-primary'], ['الإعلانات المدفوعة', 'bg-sky'], ['مشاركة مباشرة', 'bg-success'], ['المنصات الاجتماعية', 'bg-warning'], ['أخرى', 'bg-muted-foreground/40'],
    ];
    $repPhoneRows = [
        ['eye', 'مشاهدات الملف', '12,450', '+18%', 'bg-sky/10 text-sky'],
        ['users', 'استفسارات', '1,320', '+24%', 'bg-success/10 text-success'],
        ['calendar-days', 'زيارات محجوزة', '420', '+12%', 'bg-primary/10 text-primary'],
    ];
    $repStages = [['KG1', 85, 'bg-success'], ['Grade 1', 62, 'bg-warning']];
    $repValueCards = [
        ['eye', 'رؤية كاملة لرحلة ولي الأمر', 'تابع الرحلة من أول مشاهدة حتى التسجيل.', 'bg-primary/10 text-primary'],
        ['target', 'اعرف أين تفقد فرص التسجيل', 'حدد المرحلة التي ينخفض عندها التحويل.', 'bg-navy/10 text-navy'],
        ['bar-chart-3', 'قرارات مبنية على البيانات', 'حدّد مواضع التباطؤ وأولويات المتابعة استنادًا إلى مؤشرات التحويل.', 'bg-sky/10 text-sky'],
        ['share-2', 'تقارير حسب الفرع والمرحلة', 'قارن الأداء بسهولة بين الفروع والمراحل والبرامج والفترات الزمنية.', 'bg-success/10 text-success'],
    ];
    $repIncludes = [
        ['eye', 'تحليلات شاملة', 'مشاهدات ملفك واستفساراتك وزياراتك في مكان واحد.'],
        ['trending-up', 'اتجاهات زمنية', 'قارن الأداء بين الأسابيع والأشهر والعام السابق.'],
        ['pie-chart', 'مصادر العملاء', 'قارن المصادر بحسب تقدم الأسر نحو التقديم والتسجيل.'],
        ['target', 'معدل التحويل', 'من مشاهدة إلى تسجيل مكتمل، بأرقام كل خطوة.'],
        ['download', 'تقارير قابلة للتصدير', 'صدّر تقريرًا جاهزًا لاجتماع مجلس الإدارة.'],
        ['bell', 'تنبيهات الأداء', 'إشعار عند أي ارتفاع أو انخفاض مفاجئ في الطلب.'],
    ];
    $repJourney = [
        ['layers', 'تُجمع البيانات تلقائيًا', 'تجتمع بيانات المشاهدات والاستفسارات والزيارات لتتابع الرحلة في مكان واحد.'],
        ['bar-chart-3', 'رؤية واضحة', 'لوحة تُلخص أهم مؤشرات الأداء في نظرة واحدة.'],
        ['pie-chart', 'افهم المصادر', 'اعرف أي قناة تجلب أفضل العملاء المحتملين.'],
        ['trending-up', 'قرارات أذكى', 'استثمر في ما ينجح وعدّل ما لا ينجح بأرقام واضحة.'],
    ];
    $repBenefits = [
        'قرارات مبنية على أرقام لا على انطباعات.',
        'قارن أثر الحملات على الاستفسارات والتقديم لتحدّد ما يحتاج تعديلًا.',
        'تقارير جاهزة للعرض على مجلس الإدارة أو المستثمرين.',
        'راجع اتجاهات الطلب السابقة لتستعد لموسم القبول.',
    ];
@endphp
<div x-data="eduhubDrawer('reports')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق التقارير والتحليلات"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">06 / 07</span><span class="text-xs font-semibold text-muted-foreground">الميزة السادسة</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-success text-primary-foreground"><i data-lucide="bar-chart-3" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">التقارير والتحليلات</h3>
                <p class="mt-2 text-base font-bold text-navy">قِس ما يقود إلى التسجيل، لا حجم النشاط فقط</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">اربط بيانات التسويق والاستفسارات والقبول والإشغال في رؤية واحدة. قارن المصادر والفروع والمراحل، وحدّد أين تتقدم الفرص وأين تحتاج إلى متابعة قبل قرارك التالي.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل التقارير والتحليلات">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'من البيانات للقرار'], ['preview', 'معاينة اللوحة'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="معاينة لوحة التقارير والتحليلات على الكمبيوتر وتطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($repNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'التقارير' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between gap-1">
                                            <p class="text-[10px] font-extrabold text-navy">التقارير والتحليلات</p>
                                            <span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="download" class="size-2.5"></i>تصدير التقرير</span>
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-1">@foreach (['العام الدراسي 2025/2026', 'جميع المراحل', 'جميع الفروع', '01 سبتمبر - 30 سبتمبر 2025'] as $f)<span class="flex items-center gap-0.5 rounded border px-1.5 py-0.5 text-[8px] text-muted-foreground">{{ $f }}<i data-lucide="chevron-down" class="size-2"></i></span>@endforeach</div>
                                        <div class="mt-2 grid grid-cols-3 gap-1 sm:grid-cols-6">
                                            @foreach ($repKpis as [$label, $value, $change, $icon, $tone])
                                                <div class="rounded border p-1 text-center"><span class="mx-auto grid size-4 place-items-center rounded-full {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2"></i></span><b class="mt-0.5 block text-[9px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span><span class="block text-[7px] font-bold text-success" dir="ltr">{{ $change }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 rounded border p-1.5">
                                            <div class="flex items-center justify-between"><p class="font-bold text-navy">رحلة ولي الأمر من البحث إلى التسجيل</p><span class="flex items-center gap-0.5 text-[7px] text-muted-foreground">معدل التحويل بين المراحل<i data-lucide="chevron-down" class="size-2"></i></span></div>
                                            <div class="mt-1 grid grid-cols-6 gap-0.5">
                                                @foreach ($repFunnel as [$label, $value, $pct, $tone])
                                                    <div class="rounded px-1 py-1 text-center {{ $tone }}"><span class="block text-[7px]">{{ $label }}</span><b class="block text-[9px]">{{ $value }}</b><span class="block text-[7px] opacity-80" dir="ltr">{{ $pct }}</span></div>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            <div class="col-span-3 rounded border p-1.5">
                                                <p class="font-bold text-navy">الاتجاهات الزمنية</p>
                                                <div class="mt-1 flex flex-wrap gap-1">@foreach ($repTrend as [$label, $color])<span class="flex items-center gap-0.5 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ str_replace('stroke-', 'bg-', $color) }}"></span>{{ $label }}</span>@endforeach</div>
                                                <svg viewBox="0 0 140 84" class="mt-1 h-20 w-full" aria-hidden="true">
                                                    @foreach ([0, 21, 42, 63, 84] as $y)<line x1="0" x2="140" y1="{{ $y }}" y2="{{ $y }}" class="stroke-muted" stroke-width="0.5"></line>@endforeach
                                                    @foreach ($repTrend as [$label, $color, $path])<path d="{{ $path }}" class="{{ $color }}" fill="none" stroke-width="1.5" stroke-linecap="round"></path>@endforeach
                                                </svg>
                                                <div class="flex justify-between text-[7px] text-muted-foreground" dir="ltr">@foreach ($repDays as $d)<span>{{ $d }}</span>@endforeach</div>
                                            </div>
                                            <div class="col-span-2 rounded border p-1.5">
                                                <p class="font-bold text-navy">مصادر العملاء المحتملين</p>
                                                <div class="relative mx-auto mt-1 size-16 rounded-full" style="background: conic-gradient(var(--primary) 0 38%, var(--sky) 38% 62%, var(--success) 62% 80%, var(--warning) 80% 92%, var(--muted-foreground) 92% 100%)" aria-hidden="true">
                                                    <span class="absolute inset-3 grid place-items-center rounded-full bg-card text-center"><span><b class="block text-[9px] text-navy">1,320</b><span class="block text-[6px] text-muted-foreground">استفسار</span></span></span>
                                                </div>
                                                <ul class="mt-1 space-y-0.5">
                                                    @foreach ($repSources as [$label, $fill])
                                                        <li class="flex items-center gap-1 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ $fill }}"></span>{{ $label }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <div class="flex items-center justify-between"><p class="font-bold text-navy" dir="ltr">EduHub</p><i data-lucide="search" class="size-2.5 text-muted-foreground"></i></div>
                                <p class="mt-1 text-center font-extrabold text-navy">أداء مؤسستك</p>
                                <span class="mt-1 flex items-center gap-1 rounded border px-1.5 py-1 text-[8px] text-muted-foreground"><i data-lucide="search" class="size-2"></i>سبتمبر 2025<i data-lucide="chevron-down" class="ms-auto size-2"></i></span>
                                <ul class="mt-1.5 space-y-1">
                                    @foreach ($repPhoneRows as [$icon, $label, $value, $change, $tone])
                                        <li class="flex items-center gap-1.5 rounded-lg border p-1.5"><span class="grid size-5 shrink-0 place-items-center rounded-md {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2.5"></i></span><span class="min-w-0 flex-1"><b class="block text-[9px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span></span><span class="text-[7px] font-bold text-success" dir="ltr">{{ $change }}</span></li>
                                    @endforeach
                                </ul>
                                <p class="mt-1.5 font-bold text-navy">أداء المراحل</p>
                                <ul class="mt-1 space-y-1">
                                    @foreach ($repStages as [$label, $pct, $fill])
                                        <li class="text-[8px]"><span class="flex justify-between text-muted-foreground"><span dir="ltr">{{ $label }}</span><b class="text-navy" dir="ltr">{{ $pct }}%</b></span><span class="mt-0.5 block h-1.5 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full {{ $fill }}" style="width: {{ $pct }}%"></span></span></li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة التقارير وتطبيق ولي الأمر</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $repValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا تتيح لك التقارير والتحليلات؟', 'items' => $repIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من البيانات إلى قرار أذكى', 'steps' => $repJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-5" aria-label="معاينة لوحة التقارير والتحليلات على الكمبيوتر وتطبيق ولي الأمر">
                        <div class="relative pb-6">
                            <div class="me-0 rounded-t-xl border-4 border-b-0 border-navy bg-navy sm:me-24">
                                <div class="flex overflow-hidden rounded-t-md bg-card text-[9px]">
                                    <aside class="hidden w-24 shrink-0 bg-navy py-2 sm:block">
                                        <p class="px-2 pb-2 font-heading text-[10px] font-bold text-primary-foreground" dir="ltr">EduHub</p>
                                        @foreach ($repNav as $n)
                                            <p class="px-2 py-1 {{ $n === 'التقارير' ? 'bg-primary text-primary-foreground' : 'text-primary-foreground/70' }}">{{ $n }}</p>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-2">
                                        <div class="flex items-center justify-between gap-1">
                                            <p class="text-[10px] font-extrabold text-navy">التقارير والتحليلات</p>
                                            <span class="flex items-center gap-1 rounded bg-primary px-2 py-1 text-primary-foreground"><i data-lucide="download" class="size-2.5"></i>تصدير التقرير</span>
                                        </div>
                                        <div class="mt-2 flex flex-wrap gap-1">@foreach (['العام الدراسي 2025/2026', 'جميع المراحل', 'جميع الفروع', '01 سبتمبر - 30 سبتمبر 2025'] as $f)<span class="flex items-center gap-0.5 rounded border px-1.5 py-0.5 text-[8px] text-muted-foreground">{{ $f }}<i data-lucide="chevron-down" class="size-2"></i></span>@endforeach</div>
                                        <div class="mt-2 grid grid-cols-3 gap-1 sm:grid-cols-6">
                                            @foreach ($repKpis as [$label, $value, $change, $icon, $tone])
                                                <div class="rounded border p-1 text-center"><span class="mx-auto grid size-4 place-items-center rounded-full {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2"></i></span><b class="mt-0.5 block text-[9px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span><span class="block text-[7px] font-bold text-success" dir="ltr">{{ $change }}</span></div>
                                            @endforeach
                                        </div>
                                        <div class="mt-2 rounded border p-1.5">
                                            <div class="flex items-center justify-between"><p class="font-bold text-navy">رحلة ولي الأمر من البحث إلى التسجيل</p><span class="flex items-center gap-0.5 text-[7px] text-muted-foreground">معدل التحويل بين المراحل<i data-lucide="chevron-down" class="size-2"></i></span></div>
                                            <div class="mt-1 grid grid-cols-6 gap-0.5">
                                                @foreach ($repFunnel as [$label, $value, $pct, $tone])
                                                    <div class="rounded px-1 py-1 text-center {{ $tone }}"><span class="block text-[7px]">{{ $label }}</span><b class="block text-[9px]">{{ $value }}</b><span class="block text-[7px] opacity-80" dir="ltr">{{ $pct }}</span></div>
                                                @endforeach
                                            </div>
                                        </div>
                                        <div class="mt-2 grid grid-cols-5 gap-1">
                                            <div class="col-span-3 rounded border p-1.5">
                                                <p class="font-bold text-navy">الاتجاهات الزمنية</p>
                                                <div class="mt-1 flex flex-wrap gap-1">@foreach ($repTrend as [$label, $color])<span class="flex items-center gap-0.5 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ str_replace('stroke-', 'bg-', $color) }}"></span>{{ $label }}</span>@endforeach</div>
                                                <svg viewBox="0 0 140 84" class="mt-1 h-20 w-full" aria-hidden="true">
                                                    @foreach ([0, 21, 42, 63, 84] as $y)<line x1="0" x2="140" y1="{{ $y }}" y2="{{ $y }}" class="stroke-muted" stroke-width="0.5"></line>@endforeach
                                                    @foreach ($repTrend as [$label, $color, $path])<path d="{{ $path }}" class="{{ $color }}" fill="none" stroke-width="1.5" stroke-linecap="round"></path>@endforeach
                                                </svg>
                                                <div class="flex justify-between text-[7px] text-muted-foreground" dir="ltr">@foreach ($repDays as $d)<span>{{ $d }}</span>@endforeach</div>
                                            </div>
                                            <div class="col-span-2 rounded border p-1.5">
                                                <p class="font-bold text-navy">مصادر العملاء المحتملين</p>
                                                <div class="relative mx-auto mt-1 size-16 rounded-full" style="background: conic-gradient(var(--primary) 0 38%, var(--sky) 38% 62%, var(--success) 62% 80%, var(--warning) 80% 92%, var(--muted-foreground) 92% 100%)" aria-hidden="true">
                                                    <span class="absolute inset-3 grid place-items-center rounded-full bg-card text-center"><span><b class="block text-[9px] text-navy">1,320</b><span class="block text-[6px] text-muted-foreground">استفسار</span></span></span>
                                                </div>
                                                <ul class="mt-1 space-y-0.5">
                                                    @foreach ($repSources as [$label, $fill])
                                                        <li class="flex items-center gap-1 text-[7px] text-muted-foreground"><span class="size-1.5 rounded-full {{ $fill }}"></span>{{ $label }}</li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="me-0 h-2 rounded-b-xl bg-muted-foreground/30 sm:me-20"></div>
                            <div class="absolute -bottom-2 end-0 hidden w-36 rounded-[1.4rem] border-4 border-navy bg-card p-2 text-[9px] shadow-[var(--shadow-product)] sm:block">
                                <div class="flex items-center justify-between"><p class="font-bold text-navy" dir="ltr">EduHub</p><i data-lucide="search" class="size-2.5 text-muted-foreground"></i></div>
                                <p class="mt-1 text-center font-extrabold text-navy">أداء مؤسستك</p>
                                <span class="mt-1 flex items-center gap-1 rounded border px-1.5 py-1 text-[8px] text-muted-foreground"><i data-lucide="search" class="size-2"></i>سبتمبر 2025<i data-lucide="chevron-down" class="ms-auto size-2"></i></span>
                                <ul class="mt-1.5 space-y-1">
                                    @foreach ($repPhoneRows as [$icon, $label, $value, $change, $tone])
                                        <li class="flex items-center gap-1.5 rounded-lg border p-1.5"><span class="grid size-5 shrink-0 place-items-center rounded-md {{ $tone }}"><i data-lucide="{{ $icon }}" class="size-2.5"></i></span><span class="min-w-0 flex-1"><b class="block text-[9px] text-navy">{{ $value }}</b><span class="block text-[7px] text-muted-foreground">{{ $label }}</span></span><span class="text-[7px] font-bold text-success" dir="ltr">{{ $change }}</span></li>
                                    @endforeach
                                </ul>
                                <p class="mt-1.5 font-bold text-navy">أداء المراحل</p>
                                <ul class="mt-1 space-y-1">
                                    @foreach ($repStages as [$label, $pct, $fill])
                                        <li class="text-[8px]"><span class="flex justify-between text-muted-foreground"><span dir="ltr">{{ $label }}</span><b class="text-navy" dir="ltr">{{ $pct }}%</b></span><span class="mt-0.5 block h-1.5 overflow-hidden rounded-full bg-muted"><span class="block h-full rounded-full {{ $fill }}" style="width: {{ $pct }}%"></span></span></li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي للوحة التقارير وتطبيق ولي الأمر</figcaption>
                    </figure>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">لوحة تحليلات تعمل على الجوال والكمبيوتر، مع تقارير قابلة للتصدير في أي وقت.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'أرقام تخدم قراراتك', 'items' => $repBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'التقارير والتحليلات'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد مؤشرات تربط التسويق بالقبول وإشغال المقاعد</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
        </div>
    </div>
</div>

{{-- ====================================================== 07 — تطبيق المؤسسات --}}
@php
    $appSidebar = [
        ['layout-dashboard', 'الرئيسية', false],
        ['users', 'ملف المؤسسة', false],
        ['message-square', 'الاستفسارات', false],
        ['check-circle-2', 'القبول والتسجيل', false],
        ['megaphone', 'الإعلانات', false],
        ['bell', 'الإشعارات', true],
        ['settings', 'الإعدادات', false],
    ];
    $appNotifications = [
        ['استفسار جديد', 'سارة محمود تسأل عن KG1', 'قبل 5 دقائق', 'bg-primary/10 text-primary'],
        ['زيارة مجدولة', 'عائلة علي — غدًا 10:00 ص', 'قبل ساعة', 'bg-sky/10 text-sky'],
        ['طلب قبول جديد', 'عمر خالد — Grade 2', 'أمس 6:20 م', 'bg-success/10 text-success'],
        ['مقعد شارف على الامتلاء', 'KG1 — تبقّى مقعدان', 'أمس 4:10 م', 'bg-navy/10 text-navy'],
    ];
    $appStats = [['12', 'استفسار اليوم'], ['6', 'زيارات مجدولة'], ['4', 'طلبات جديدة']];
    $appValueCards = [
        ['smartphone', 'متابعة بلا ارتباط بالمكتب', 'تابع اهتمام الأسر ومواعيد الزيارات وتقدم الطلبات من هاتفك.'],
        ['bell', 'إشعارات فورية', 'اعرف ما يحتاج متابعة عند وصول استفسار أو زيارة أو طلب جديد.'],
        ['users', 'فريق متصل', 'حافظ على وضوح المسؤوليات بمتابعة المهام مع فريقك من أي مكان.'],
        ['shield-check', 'آمن ومحمي', 'صلاحيات كل عضو مضبوطة وبيانات مؤسستك مشفرة.'],
    ];
    $appIncludes = [
        ['smartphone', 'متابعة بلا ارتباط بالمكتب', 'تابع اهتمام الأسر ومواعيد الزيارات وتقدم الطلبات من هاتفك.'],
        ['bell', 'إشعارات فورية', 'اعرف ما يحتاج متابعة عند وصول استفسار أو زيارة أو طلب جديد.'],
        ['zap', 'وصول سريع', 'راجع أرقام اليوم لتحدّد أولويات المتابعة قبل بدء العمل.'],
        ['users', 'فريق متصل', 'حافظ على وضوح المسؤوليات بمتابعة المهام مع فريقك من أي مكان.'],
        ['search', 'بحث فوري', 'اعثر على أي طالب أو طلب أو استفسار في ثوانٍ.'],
        ['shield-check', 'آمن ومحمي', 'صلاحيات كل عضو مضبوطة وبيانات مؤسستك مشفرة.'],
    ];
    $appJourney = [
        ['smartphone', 'حمّل التطبيق', 'متوفر لأجهزة Android وiOS لأعضاء فريق المؤسسة.'],
        ['bell', 'استقبل الإشعارات', 'كل استفسار أو زيارة تصلك لحظيًا على هاتفك.'],
        ['check', 'تصرّف أينما كنت', 'رد على الاستفسارات وحدّث حالة الطلبات من هاتفك.'],
        ['users', 'فريقك كله متصل', 'صلاحيات مضبوطة لكل عضو من لوحة الويب نفسها.'],
    ];
    $appBenefits = [
        'اطّلع على الاستفسارات الجديدة من هاتفك وحدّد وقت متابعتها.',
        'ابدأ يومك بصورة واضحة عن الاستفسارات والزيارات والطلبات.',
        'فريقك يتابع العمل من أي مكان وبنفس الصلاحيات.',
        'تسجيل دخول آمن وصلاحيات محددة لكل عضو.',
    ];
@endphp
<div x-data="eduhubDrawer('mobile-app')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق تطبيق المؤسسات"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">07 / 07</span><span class="text-xs font-semibold text-muted-foreground">ميزة أساسية</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-primary text-primary-foreground"><i data-lucide="smartphone" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">تطبيق الجوال للمؤسسات</h3>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">تابع فرص التسجيل من هاتفك: استفسارات وزيارات وطلبات في مكان واحد، مع تنبيهات وإجراءات تُبقيك قريبًا من فريقك حتى بعيدًا عن المكتب.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل تطبيق المؤسسات">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'رحلة الإشعار'], ['preview', 'معاينة التطبيق'], ['benefits', 'فوائد لك'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mt-6" aria-label="معاينة لوحة الإشعارات على الكمبيوتر وتطبيق الجوال">
                        <div class="flex flex-col items-center gap-5 lg:flex-row lg:items-start">
                            <div class="w-full flex-1 overflow-hidden rounded-2xl border bg-card shadow-[var(--shadow-product)]">
                                <div class="flex items-center gap-1.5 border-b bg-soft px-4 py-2.5">
                                    <span class="size-2.5 rounded-full bg-sky/60"></span><span class="size-2.5 rounded-full bg-mint/70"></span><span class="size-2.5 rounded-full bg-success/60"></span>
                                    <span class="ms-2 rounded-md bg-card px-3 py-1 text-[10px] text-muted-foreground" dir="ltr">app.eduhub.com/notifications</span>
                                </div>
                                <div class="flex">
                                    <aside class="hidden w-36 shrink-0 flex-col gap-0.5 bg-navy p-2 sm:flex">
                                        <b class="px-2 py-2 text-[11px] text-primary-foreground">Edu<span class="text-mint">Hub</span></b>
                                        @foreach ($appSidebar as [$icon, $label, $active])
                                            <span class="flex items-center gap-1.5 rounded-md px-2 py-1.5 text-[10px] font-semibold {{ $active ? 'bg-mint text-mint-foreground' : 'text-primary-foreground/70' }}"><i data-lucide="{{ $icon }}" class="size-3"></i>{{ $label }}</span>
                                        @endforeach
                                    </aside>
                                    <div class="min-w-0 flex-1 p-3">
                                        <div class="flex items-center justify-between gap-2">
                                            <div><b class="text-xs text-navy">مركز الإشعارات</b><p class="text-[9px] text-muted-foreground">كل ما يحتاج متابعتك اليوم</p></div>
                                            <span class="rounded-full bg-success/10 px-2 py-0.5 text-[9px] font-bold text-success">متصل الآن</span>
                                        </div>
                                        <div class="mt-2.5 grid grid-cols-3 gap-1.5 text-center">
                                            @foreach ($appStats as [$n, $l])
                                                <div class="rounded-lg bg-soft p-2"><b class="text-sm text-navy">{{ $n }}</b><p class="text-[8px] text-muted-foreground">{{ $l }}</p></div>
                                            @endforeach
                                        </div>
                                        <ul class="mt-2.5 divide-y rounded-lg border">
                                            @foreach ($appNotifications as [$title, $text, $time, $tone])
                                                <li class="flex items-start gap-2 px-2.5 py-2"><span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full {{ $tone }}"><i data-lucide="bell" class="size-3"></i></span><div class="min-w-0 flex-1"><p class="truncate text-[10px] font-bold text-navy">{{ $title }}</p><p class="truncate text-[9px] text-muted-foreground">{{ $text }}</p></div><span class="shrink-0 text-[8px] text-muted-foreground">{{ $time }}</span></li>
                                            @endforeach
                                        </ul>
                                        <div class="mt-2.5 flex gap-1.5">
                                            <span class="rounded-md bg-primary px-2.5 py-1.5 text-[9px] font-bold text-primary-foreground">الرد على الاستفسارات</span>
                                            <span class="rounded-md border px-2.5 py-1.5 text-[9px] font-semibold text-navy">تأكيد الزيارات</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="w-full max-w-[240px] shrink-0 lg:-ms-10 lg:mt-10">
                                <figure aria-label="نموذج توضيحي لتطبيق الجوال">
                                    <div class="mx-auto w-full max-w-[290px] rounded-[2rem] border-4 border-navy/90 bg-card shadow-[var(--shadow-product)]">
                                        <div class="mx-auto mt-2 h-1.5 w-16 rounded-full bg-muted"></div>
                                        <div class="flex items-center gap-2 border-b px-4 py-3">
                                            <b class="text-sm text-navy">Edu<span class="text-success">Hub</span></b>
                                            <span class="ms-auto grid size-7 place-items-center rounded-full bg-primary/10 text-primary"><i data-lucide="bell" class="size-3.5"></i></span>
                                            <span class="grid size-7 place-items-center rounded-full bg-mint text-[10px] font-bold text-mint-foreground">SM</span>
                                        </div>
                                        <div class="px-4 pt-3">
                                            <p class="text-sm font-bold text-navy">صباح الخير، سمير 👋</p>
                                            <p class="text-[11px] text-muted-foreground">لديك 4 إشعارات جديدة تحتاج متابعة</p>
                                            <div class="mt-3 grid grid-cols-3 gap-1.5 text-center">
                                                @foreach ($appStats as [$n, $l])
                                                    <div class="rounded-lg bg-soft p-2"><b class="text-sm text-navy">{{ $n }}</b><p class="text-[9px] text-muted-foreground">{{ $l }}</p></div>
                                                @endforeach
                                            </div>
                                            <p class="mt-3 text-xs font-bold text-navy">أحدث الإشعارات</p>
                                        </div>
                                        <ul class="divide-y px-4 pb-2">
                                            @foreach (array_slice($appNotifications, 0, 3) as [$title, $text, $time, $tone])
                                                <li class="flex items-start gap-2 py-2.5"><span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full {{ $tone }}"><i data-lucide="bell" class="size-3.5"></i></span><div class="min-w-0 flex-1"><p class="truncate text-[11px] font-bold text-navy">{{ $title }}</p><p class="truncate text-[10px] text-muted-foreground">{{ $text }}</p></div><span class="shrink-0 text-[9px] text-muted-foreground">{{ $time }}</span></li>
                                            @endforeach
                                        </ul>
                                        <div class="flex items-center justify-around border-t px-2 py-2.5 text-[9px] text-muted-foreground">
                                            @foreach ([['الرئيسية', true], ['الطلبات', false], ['التقارير', false], ['الحساب', false]] as [$l, $active])
                                                <span class="rounded-md px-2 py-1 font-semibold {{ $active ? 'bg-primary/10 text-primary' : '' }}">{{ $l }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                    <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نفس البيانات تصلك لحظيًا على هاتفك</figcaption>
                                </figure>
                            </div>
                        </div>
                        <figcaption class="mt-3 text-center text-[11px] text-muted-foreground">نموذج توضيحي — الأسماء والأرقام أمثلة للعرض فقط</figcaption>
                    </figure>
                    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        @foreach ($appValueCards as [$icon, $title, $text])
                            <div class="rounded-xl border bg-card p-4">
                                <span class="grid size-10 place-items-center rounded-lg bg-mint/15 text-mint-foreground"><i data-lucide="{{ $icon }}" class="size-5"></i></span>
                                <h4 class="mt-3 text-sm font-bold text-navy">{{ $title }}</h4>
                                <p class="mt-1 text-xs leading-relaxed text-muted-foreground">{{ $text }}</p>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا يتيح لك تطبيق المؤسسات؟', 'items' => $appIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.journey', ['heading' => 'من الإشعار إلى القرار', 'steps' => $appJourney])
                </div>

                <div x-show="tab === 'preview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <div class="mt-5">
                        <figure aria-label="نموذج توضيحي لتطبيق المؤسسات على الهاتف">
                            <div class="mx-auto w-full max-w-[290px] rounded-[2rem] border-4 border-navy/90 bg-card shadow-[var(--shadow-product)]">
                                <div class="mx-auto mt-2 h-1.5 w-16 rounded-full bg-muted"></div>
                                <div class="flex items-center gap-2 border-b px-4 py-3">
                                    <b class="text-sm text-navy">Edu<span class="text-success">Hub</span></b>
                                    <span class="ms-auto grid size-7 place-items-center rounded-full bg-primary/10 text-primary"><i data-lucide="bell" class="size-3.5"></i></span>
                                    <span class="grid size-7 place-items-center rounded-full bg-mint text-[10px] font-bold text-mint-foreground">SM</span>
                                </div>
                                <div class="px-4 pt-3">
                                    <p class="text-sm font-bold text-navy">صباح الخير، سمير 👋</p>
                                    <p class="text-[11px] text-muted-foreground">لديك 4 إشعارات جديدة تحتاج متابعة</p>
                                    <div class="mt-3 grid grid-cols-3 gap-1.5 text-center">
                                        @foreach ($appStats as [$n, $l])
                                            <div class="rounded-lg bg-soft p-2"><b class="text-sm text-navy">{{ $n }}</b><p class="text-[9px] text-muted-foreground">{{ $l }}</p></div>
                                        @endforeach
                                    </div>
                                    <p class="mt-3 text-xs font-bold text-navy">أحدث الإشعارات</p>
                                </div>
                                <ul class="divide-y px-4 pb-2">
                                    @foreach (array_slice($appNotifications, 0, 3) as [$title, $text, $time, $tone])
                                        <li class="flex items-start gap-2 py-2.5"><span class="mt-0.5 grid size-7 shrink-0 place-items-center rounded-full {{ $tone }}"><i data-lucide="bell" class="size-3.5"></i></span><div class="min-w-0 flex-1"><p class="truncate text-[11px] font-bold text-navy">{{ $title }}</p><p class="truncate text-[10px] text-muted-foreground">{{ $text }}</p></div><span class="shrink-0 text-[9px] text-muted-foreground">{{ $time }}</span></li>
                                    @endforeach
                                </ul>
                                <div class="flex items-center justify-around border-t px-2 py-2.5 text-[9px] text-muted-foreground">
                                    @foreach ([['الرئيسية', true], ['الطلبات', false], ['التقارير', false], ['الحساب', false]] as [$l, $active])
                                        <span class="rounded-md px-2 py-1 font-semibold {{ $active ? 'bg-primary/10 text-primary' : '' }}">{{ $l }}</span>
                                    @endforeach
                                </div>
                            </div>
                            <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي لتطبيق المؤسسات على الهاتف</figcaption>
                        </figure>
                    </div>
                    <p class="mt-5 text-sm leading-relaxed text-muted-foreground">نفس بيانات لوحة الويب، بتصميم مصمم للهاتف أولًا وسرعة وصول لحظية.</p>
                </div>

                <div x-show="tab === 'benefits'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer.benefits', ['heading' => 'مؤسستك تتحرك معك', 'items' => $appBenefits])
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'تطبيق المؤسسات'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد كيف تتابع فرص التسجيل من هاتفك</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 items-center justify-center gap-2 rounded-md bg-mint px-4 py-2 text-sm font-medium text-mint-foreground transition-colors hover:bg-mint/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا تجريبيًا<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
            <button type="button" x-on:click="tab = 'journey'; $refs.panel.scrollTo({ top: 0 })" class="mt-1 inline-flex min-h-11 items-center gap-1 px-0 text-base font-semibold text-navy no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring hover:underline">عرض التفاصيل الكاملة<i data-lucide="arrow-left" class="size-4"></i></button>
        </div>
    </div>
</div>

{{-- ============================================================= 08 — النظام الخاص --}}
@php
    $wlBrands = [
        ['مدرسة النيل الدولية', 'apply.nile-school.edu', 'ن', 'bg-navy text-primary-foreground', 'bg-navy text-primary-foreground'],
        ['أكاديمية الرواد', 'join.alrowad.academy', 'ر', 'bg-success text-primary-foreground', 'bg-success text-primary-foreground'],
        ['مدارس المستقبل', 'admissions.future.sch', 'م', 'bg-warning text-primary-foreground', 'bg-warning text-primary-foreground'],
    ];
    $wlValueCards = [
        ['palette', 'هويتك أنت', 'تجربة متسقة تعرّف الأسرة بمدرستك في كل شاشة.', 'bg-mint/15 text-mint-foreground'],
        ['globe', 'نطاق خاص', 'ابدأ رحلة التقديم من عنوان يحمل هوية مدرستك.', 'bg-sky/10 text-sky'],
        ['code-2', 'SDK وAPI', 'ادمج التسجيل داخل موقعك أو تطبيقك.', 'bg-primary/10 text-primary'],
        ['shield-check', 'بياناتك لك', 'الطلبات وبيانات الطلاب تبقى داخل نظامك.', 'bg-success/10 text-success'],
    ];
    $wlIncludes = [
        ['code-2', 'نظام التقديم', 'اجمع بيانات الطالب ومستنداته في طلب تقديم يحمل هوية مدرستك.'],
        ['users', 'إدارة المقاعد', 'وجّه قرارات القبول وفق المتاح والأولوية وقوائم الانتظار.'],
        ['calendar-days', 'الحجز', 'نظّم الزيارات والمقابلات والاختبارات بمواعيد واضحة للأسر والفريق.'],
        ['layers', 'المتابعة', 'حدّد الخطوة التالية لكل طلب من أول استفسار حتى قرار القبول أو الاعتذار.'],
        ['mail', 'الرسائل', 'أبقِ الأسرة على علم بالمواعيد وحالة الطلب برسائل تحمل اسم مدرستك.'],
        ['sparkles', 'الإعلانات', 'اجمع إعلانات القبول والمواعيد والتذكيرات حول خطة المدرسة.'],
        ['shield-check', 'الإدارة', 'امنح فريقك مسؤوليات وصلاحيات واضحة وتقارير لكل فرع.'],
        ['globe', 'تضمين وAPI', 'ضع استمارة التقديم داخل موقعك واربطها بأنظمتك عبر API.'],
    ];
    $wlJourney = [
        ['palette', 'نضبط هويتك', 'نستلم الشعار والألوان والنطاق ونجهز النظام.'],
        ['code-2', 'نربط موقعك', 'تضمين الاستمارة أو ربط API مع أنظمتك الحالية.'],
        ['users', 'ندرّب فريقك', 'جلسة تشغيل لفريق القبول قبل بداية الموسم.'],
        ['sparkles', 'تنطلق باسمك', 'أولياء الأمور يرون مدرستك فقط من أول خطوة.'],
    ];
@endphp
<div x-data="eduhubDrawer('white-label')">
    <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="eu-sheet-overlay" x-on:click="close()" aria-hidden="true"></div>
    <div x-show="open" x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        class="eu-sheet-panel institution-drawer" role="dialog" aria-modal="true">
        <button type="button" x-on:click="close()" class="eu-sheet-close" aria-label="إغلاق النظام الخاص"><i data-lucide="x" class="size-5"></i></button>
        <div class="flex h-16 shrink-0 items-center gap-3 border-b px-5 sm:px-6"><span class="rounded-md bg-mint/15 px-2.5 py-1 text-xs font-bold text-mint-foreground" dir="ltr">White label</span><span class="text-xs font-semibold text-muted-foreground">منتج مستقل</span></div>
        <div x-ref="panel" tabindex="-1" class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-6 pt-6 sm:px-6" x-on:keydown.tab="trapTab($event)">
            <div class="text-center">
                <span class="mx-auto grid size-12 place-items-center rounded-full bg-navy text-primary-foreground"><i data-lucide="palette" class="size-6"></i></span>
                <h3 class="mt-4 font-heading text-3xl font-extrabold text-navy">النظام الخاص باسم مدرستك</h3>
                <p class="mt-2 text-base font-bold text-navy">رحلة قبول متكاملة تديرها مدرستك وتظهر باسمها</p>
                <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed">اجمع التقديم والمقاعد والحجز والمتابعة والرسائل والإعلانات في نظام يحمل اسم مدرستك. يعمل فريقك من مكان واحد، وتعيش الأسرة رحلة متسقة على نطاقك وبشعارك.</p>
            </div>
            <div class="mt-6">
                <div class="overflow-x-auto">
                    <div class="flex h-auto min-w-full justify-between gap-0.5 rounded-md bg-soft p-1" role="tablist" aria-label="تفاصيل النظام الخاص">
                        @foreach ([['overview', 'نظرة عامة'], ['journey', 'خطوات الإطلاق'], ['demo', 'اطلب عرضًا']] as [$key, $label])
                            <button type="button" role="tab" :aria-selected="tab === '{{ $key }}'" x-on:click="tab = '{{ $key }}'"
                                :class="tab === '{{ $key }}' ? 'bg-card text-primary shadow-sm' : 'text-muted-foreground'"
                                class="min-h-11 shrink-0 rounded-md px-3 text-xs font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div x-show="tab === 'overview'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <figure class="mb-5 mt-6" aria-label="نفس صفحة القبول بهويات ثلاث مدارس">
                        <div class="grid gap-3 sm:grid-cols-3">
                            @foreach ($wlBrands as [$name, $domain, $initial, $tone, $button])
                                <div class="overflow-hidden rounded-xl border bg-card text-[9px] shadow-[var(--shadow-product)]">
                                    <div class="flex items-center gap-1 border-b bg-soft px-2 py-1"><span class="size-1.5 rounded-full bg-muted-foreground/40"></span><span class="size-1.5 rounded-full bg-muted-foreground/40"></span><span class="ms-1 truncate text-[8px] text-muted-foreground" dir="ltr">{{ $domain }}</span></div>
                                    <div class="p-3 text-center">
                                        <span class="mx-auto grid size-8 place-items-center rounded-full text-sm font-bold {{ $tone }}">{{ $initial }}</span>
                                        <p class="mt-2 text-[10px] font-extrabold text-navy">{{ $name }}</p>
                                        <p class="text-muted-foreground">التقديم للعام 2026/2027</p>
                                        <div class="mt-2 space-y-1">@foreach (['اسم الطالب', 'المرحلة', 'رقم ولي الأمر'] as $f)<span class="block rounded border px-1.5 py-1 text-start text-[8px] text-muted-foreground">{{ $f }}</span>@endforeach</div>
                                        <span class="mt-2 block rounded py-1 font-bold {{ $button }}">قدّم الآن</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <figcaption class="mt-2 text-center text-[11px] text-muted-foreground">نموذج توضيحي — نفس النظام بثلاث هويات مدارس مختلفة</figcaption>
                    </figure>
                    @include('eduhub.partials.drawer.value-cards', ['cards' => $wlValueCards])
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.capabilities', ['heading' => 'ماذا يشمل النظام الخاص؟', 'items' => $wlIncludes])
                    </div>
                </div>

                <div x-show="tab === 'journey'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    <div class="mt-6">
                        @include('eduhub.partials.drawer.journey', ['heading' => 'من الاتصال إلى الانطلاق باسمك', 'steps' => $wlJourney])
                    </div>
                </div>

                <div x-show="tab === 'demo'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100">
                    @include('eduhub.partials.drawer-demo-form', ['feature' => 'النظام الخاص باسم مدرستك'])
                </div>
            </div>
        </div>
        <div class="shrink-0 border-t bg-soft px-5 py-4 sm:px-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm font-semibold text-navy">شاهد رحلة القبول كاملة بهوية مدرستك</p>
                <button type="button" x-on:click="requestDemo()" class="inline-flex h-12 shrink-0 items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring">اطلب عرضًا للنظام الخاص<i data-lucide="calendar-days" class="size-4"></i></button>
            </div>
        </div>
    </div>
</div>