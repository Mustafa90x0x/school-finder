{{-- Hero — port of src/routes/index.tsx lines 205-243 (copy, dashboard mock,
     skyline SVG, student photo, three value icons). --}}
@php
    $btnBase = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-50 disabled:cursor-not-allowed [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0';
    $nav = [
        ['layout-dashboard', 'Dashboard', true],
        ['file-text', 'Applications', false],
        ['users', 'Students', false],
        ['megaphone', 'Marketing', false],
        ['bar-chart-3', 'Reports', false],
        ['settings', 'Settings', false],
    ];
    $kpi = [
        ['1,248', 'Total Applications', '24%', 'bg-sky/10 text-sky'],
        ['892', 'Enrolled Students', '18%', 'bg-success/10 text-success'],
        ['356', 'In Progress', '12%', 'bg-warning/10 text-warning'],
        ['92%', 'Conversion Rate', '8%', 'bg-muted text-navy'],
    ];
    $rows = [
        ['Youssef A.', 'Grade 1', 'Enrolled', 'green', '12 Sep'],
        ['Lana M.', 'KG2', 'Application', 'blue', '11 Sep'],
        ['Omar H.', 'Grade 5', 'Interview', 'orange', '10 Sep'],
        ['Nour E.', 'Grade 8', 'Enrolled', 'green', '9 Sep'],
        ['Maya A.', 'Grade 3', 'Application', 'blue', '8 Sep'],
    ];
    $pillTones = [
        'blue' => 'bg-primary/10 text-primary',
        'green' => 'bg-success/15 text-success',
        'orange' => 'bg-warning/15 text-warning',
        'red' => 'bg-navy/10 text-navy',
    ];
    $bars = [['Jan', 34], ['Feb', 46], ['Mar', 58], ['Apr', 70], ['May', 84], ['Jun', 100]];
    $values = [
        ['megaphone', 'تسويق أكثر فاعلية'],
        ['users', 'مزيد من الطلاب المؤهلين'],
        ['trending-up', 'تسجيل أسهل ونتائج أفضل'],
    ];
@endphp
<section class="landing-hero relative overflow-hidden bg-ink">
    <span aria-hidden="true" data-scroll-reveal class="landing-hero-angle"></span>
    <svg aria-hidden viewBox="0 0 150 100" width="150" height="100" fill="none" stroke="var(--sky)" stroke-width="1" class="pointer-events-none absolute right-4 top-6 opacity-20 sm:right-8 sm:top-10 sm:opacity-30">
        <path d="M40 18 L62 29 L40 40 L18 29 Z M18 29 L40 40 L40 66 L18 55 Z M62 29 L40 40 L40 66 L62 55 Z" />
        <path d="M105 54 L121 62 L105 70 L89 62 Z M89 62 L105 70 L105 90 L89 82 Z M121 62 L105 70 L105 90 L121 82 Z" />
    </svg>
    <div dir="ltr" class="relative z-10 mx-auto grid max-w-6xl items-center gap-6 px-4 py-8 sm:px-6 sm:py-10 lg:grid-cols-[1.02fr_1fr] lg:gap-14 lg:py-12">
        <div dir="rtl" class="min-w-0 text-center sm:text-right">
            <p class="hidden text-[11px] font-semibold uppercase tracking-[0.22em] md:block text-sky">Better schools / brighter futures</p>
            <p class="mt-0 text-xl font-extrabold tracking-tight text-primary-foreground/90 sm:mt-4 sm:text-2xl" dir="ltr">Edu<span class="text-mint">Hub</span></p>
            <h1 class="mt-3 text-[28px] font-extrabold leading-[1.25] text-primary-foreground sm:mt-5 sm:text-4xl sm:leading-[1.3] md:text-5xl lg:text-6xl lg:leading-[1.25]">من أول استفسار <span class="text-mint">حتى قرار القبول.</span></h1>
            <p class="mx-auto mt-3 max-w-lg text-sm leading-relaxed text-primary-foreground/70 sm:mx-0 sm:mt-4 sm:max-w-md md:text-base">منصة واحدة تساعد مؤسستك على إدارة الظهور، العملاء المحتملين، التقديم والقبول، المقاعد، الحملات، والتحليلات — بتجربة مترابطة من أول تواصل حتى المتابعة.</p>
            <div class="mt-5 grid grid-cols-1 gap-3 sm:mt-6 sm:flex sm:justify-start">
                <a href="#contact" onclick="sessionStorage.setItem('sf-lead-origin', 'hero')"
                    class="{{ $btnBase }} h-11 w-full rounded-xl bg-mint px-6 font-bold text-mint-foreground shadow-[0_16px_40px_-16px_color-mix(in_oklab,var(--mint)_50%,transparent)] hover:bg-mint/90 sm:h-12 sm:w-auto sm:px-8">اطلب عرضًا توضيحيًا<i data-lucide="arrow-left"></i></a>
                <a href="#features"
                    class="{{ $btnBase }} h-11 w-full rounded-xl border border-primary-foreground/15 bg-primary-foreground/5 px-6 font-bold text-primary-foreground shadow-sm backdrop-blur-sm hover:bg-primary-foreground/10 hover:text-mint sm:h-12 sm:w-auto sm:px-8">شاهد كيف يعمل</a>
            </div>
            <p class="mt-2 text-xs text-primary-foreground/60 sm:mt-3">نبدأ بفهم احتياج المؤسسة ومسار العمل الحالي أولًا.</p>
            <div class="mx-auto mt-6 grid max-w-sm grid-cols-3 gap-2 sm:mx-0 sm:mt-8 sm:max-w-md sm:gap-4">
                @foreach ($values as [$icon, $text])
                    <div class="text-center">
                        <span class="mx-auto grid size-10 place-items-center rounded-full bg-mint/15 text-mint ring-1 ring-mint/25 sm:size-12"><i data-lucide="{{ $icon }}" class="size-4 sm:size-5"></i></span>
                        <p class="mt-2 text-[11px] font-medium leading-snug text-primary-foreground/90 sm:mt-2.5 sm:text-xs">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <p dir="ltr" class="mt-8 hidden text-left text-[10px] uppercase leading-relaxed tracking-[0.18em] text-primary-foreground/55 md:block">For a brighter<br>generation in Egypt</p>
        </div>
        <div dir="ltr" class="relative mx-auto w-full min-w-0 max-w-xl overflow-hidden pb-0 lg:max-w-2xl lg:overflow-visible lg:pb-16">
            {{-- Dashboard mock (HeroDashboard) --}}
            <div class="hero-dashboard [perspective:1200px] sm:[perspective:1400px] lg:[perspective:1600px]">
                <div class="origin-center rounded-2xl bg-background p-1 shadow-[var(--shadow-device)] ring-1 ring-primary-foreground/10 [transform:rotateY(3deg)_rotateX(1deg)] sm:p-1.5 sm:[transform:rotateY(5deg)_rotateX(1.5deg)] lg:[transform:rotateY(9deg)_rotateX(2deg)]">
                    <div class="overflow-hidden rounded-xl bg-background text-[9px] sm:text-[10px]">
                        <div class="flex items-center gap-1.5 border-b px-2 py-1.5 sm:gap-2 sm:px-3 sm:py-2">
                            <b class="whitespace-nowrap text-navy">Edu<span class="text-success">Hub</span></b>
                            <span class="mx-auto hidden w-1/2 items-center gap-1 rounded-md bg-muted px-2 py-1 text-muted-foreground sm:flex"><i data-lucide="search" class="size-3 shrink-0"></i>Search students, applications...</span>
                            <i data-lucide="bell" class="size-3 shrink-0 text-muted-foreground"></i>
                            <span class="grid size-4 shrink-0 place-items-center rounded-full bg-primary/10 text-[7px] font-bold text-primary sm:size-5 sm:text-[8px]">SM</span>
                            <span class="flex shrink-0 items-center gap-0.5 rounded-md border px-1 py-0.5 text-[8px] sm:gap-1 sm:px-1.5 sm:text-[9px]">School Manager<i data-lucide="chevron-down" class="size-2.5 sm:size-3"></i></span>
                        </div>
                        <div class="flex">
                            <aside class="hidden w-24 shrink-0 space-y-1 bg-ink p-1.5 text-[8px] text-primary-foreground/70 sm:block sm:w-28 sm:p-2 sm:text-[9px]">
                                @foreach ($nav as [$icon, $title, $active])
                                    <div class="flex items-center gap-1 rounded-md px-1.5 py-1 sm:gap-1.5 sm:px-2 sm:py-1.5 {{ $active ? 'bg-sky font-semibold text-primary-foreground' : '' }}"><i data-lucide="{{ $icon }}" class="size-2.5 shrink-0 sm:size-3"></i>{{ $title }}</div>
                                @endforeach
                            </aside>
                            <div class="min-w-0 flex-1 p-2 sm:p-3">
                                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-1.5 sm:gap-2">
                                    <b class="min-w-0 text-[10px] text-navy sm:text-[11px]">Admissions Overview</b>
                                    <span class="flex shrink-0 items-center gap-0.5 rounded-md border px-1 py-0.5 text-[8px] sm:gap-1 sm:px-1.5 sm:text-[9px]">This Academic Year<i data-lucide="chevron-down" class="size-2.5 sm:size-3"></i></span>
                                </div>
                                <div class="mt-1.5 grid grid-cols-2 gap-1 sm:mt-2 sm:gap-1.5 sm:grid-cols-4">
                                    @foreach ($kpi as [$value, $label, $delta, $tone])
                                        <div class="rounded-lg p-1.5 sm:p-2 {{ $tone }}">
                                            <div class="text-xs font-extrabold sm:text-sm">{{ $value }}</div>
                                            <div class="text-[7px] leading-tight opacity-80 sm:text-[8px]">{{ $label }}</div>
                                            <div class="mt-0.5 text-[7px] font-semibold sm:mt-1 sm:text-[8px]">↑ {{ $delta }}</div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="mt-1.5 grid grid-cols-1 gap-1.5 sm:mt-2 sm:gap-2 sm:grid-cols-[1.5fr_1fr]">
                                    <div class="rounded-lg border p-1.5 sm:p-2">
                                        <div class="flex items-center justify-between gap-1.5 sm:gap-2">
                                            <b class="truncate text-navy">Recent Applications</b>
                                            <a href="#" class="shrink-0 whitespace-nowrap text-sky">View All</a>
                                        </div>
                                        <div class="mt-1 space-y-1 sm:mt-1.5 sm:space-y-1.5">
                                            @foreach ($rows as [$name, $grade, $status, $tone, $date])
                                                <div class="flex items-center gap-0.5 sm:gap-1">
                                                    <span class="grid size-3.5 shrink-0 place-items-center rounded-full bg-muted text-[6px] font-bold text-muted-foreground sm:size-4 sm:text-[7px]">{{ mb_substr($name, 0, 1) }}</span>
                                                    <span class="min-w-0 flex-1 truncate text-[9px] font-medium sm:text-[10px]">{{ $name }}</span>
                                                    <span class="hidden shrink-0 text-muted-foreground lg:inline">{{ $grade }}</span>
                                                    <span class="ms-auto shrink-0"><span class="rounded-md px-1.5 py-0.5 text-[9px] font-medium sm:px-2 sm:text-[11px] {{ $pillTones[$tone] }}">{{ $status }}</span></span>
                                                    <span class="hidden shrink-0 text-muted-foreground 2xl:inline">{{ $date }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div class="rounded-lg border p-1.5 sm:p-2">
                                        <div class="flex items-center justify-between gap-1.5 sm:gap-2">
                                            <b class="truncate text-navy">Applications Trend</b>
                                            <span class="flex shrink-0 items-center gap-0.5 rounded border px-1 py-0.5 text-[7px] sm:text-[8px]">Monthly<i data-lucide="chevron-down" class="size-2 sm:size-2.5"></i></span>
                                        </div>
                                        <div class="mt-2 flex h-16 items-end gap-1 sm:mt-3 sm:h-20 sm:gap-1.5">
                                            @foreach ($bars as $i => [$month, $height])
                                                <div class="flex h-full flex-1 flex-col justify-end gap-0.5 sm:gap-1">
                                                    <div class="w-full rounded-t {{ $loop->last ? 'bg-mint' : 'bg-sky/70' }}" style="height: {{ $height }}%"></div>
                                                    <span class="text-center text-[6px] text-muted-foreground sm:text-[7px]">{{ $month }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="absolute bottom-4 right-[13rem] z-20 hidden items-center gap-2.5 rounded-full bg-mint py-1.5 pl-4 pr-1.5 text-mint-foreground shadow-2xl lg:flex">
                <span class="text-[10px] font-bold leading-tight">More Students<br>A Brighter Egypt</span>
                <span class="grid size-6 place-items-center rounded-full bg-ink"><i data-lucide="arrow-right" class="size-3 text-primary-foreground"></i></span>
            </div>
            <img src="{{ asset('assets/eduhub/student.png') }}" alt="طالب مبتسم يحمل دفاتر ملونة" width="768" height="1024" class="pointer-events-none absolute -bottom-1 -right-8 z-30 hidden h-[15rem] w-auto object-contain lg:block">
        </div>
    </div>
    {{-- HeroSkyline --}}
    <svg aria-hidden width="100%" height="110" viewBox="0 0 1200 150" preserveAspectRatio="none" fill="none" stroke="var(--sky)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="pointer-events-none absolute inset-x-0 bottom-0 z-0 opacity-30 sm:h-[150px] sm:opacity-40 [mask-image:linear-gradient(to_right,transparent,black_45%,black_85%,transparent)]">
        <path vector-effect="non-scaling-stroke" d="M340 150 L420 60 L500 150 M420 60 L452 150" />
        <path vector-effect="non-scaling-stroke" d="M468 150 L528 86 L588 150 M528 86 L550 150" />
        <path vector-effect="non-scaling-stroke" d="M622 150 C628 128 632 112 624 96" />
        <path vector-effect="non-scaling-stroke" d="M624 96 C612 88 602 88 594 94 M624 96 C636 88 646 88 654 94 M624 96 C616 84 612 78 608 72 M624 96 C632 84 636 78 640 72" />
        <path vector-effect="non-scaling-stroke" d="M724 150 L730 82 M752 150 L746 82 M738 74 L738 44" />
        <ellipse vector-effect="non-scaling-stroke" cx="738" cy="78" rx="24" ry="8" />
        <path vector-effect="non-scaling-stroke" d="M860 112 A44 44 0 0 1 948 112 M852 112 L956 112 L956 150 M852 112 L852 150" />
        <path vector-effect="non-scaling-stroke" d="M836 150 L836 92 M844 150 L844 92 M834 92 L846 92 M840 92 L840 76" />
        <path vector-effect="non-scaling-stroke" d="M964 150 L964 92 M972 150 L972 92 M962 92 L974 92 M968 92 L968 76" />
        <path vector-effect="non-scaling-stroke" d="M1024 150 L1024 106 L1094 106 L1094 150 M1040 106 L1040 92 L1078 92 L1078 106" />
    </svg>
</section>
