<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\DiscountRule;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Models\Organization;
use App\Models\AdmissionFormField;
use App\Models\OrganizationSetting;
use App\Services\SettingService;
use App\Services\VisitAvailabilityService;
use Illuminate\Support\Carbon;
use App\Services\SeatService;
use Illuminate\Support\Collection;

/**
 * School Finder — مستودع القراءة العامة للموقع (واجهة ولي الأمر).
 *
 * يبني نفس مفاتيح config('sfpublic.*') لكن مَصدرُها الآن موديلات المنشور
 * الفعلي (M06 S02–S09 ملف المؤسسة · M05 S03 دليل الرسوم المعتمد المُنشر
 * · M05 السعة والمقاعد)، وفق قاعدة «ما لا بيانات له يُخفى لا يُخمَّن»:
 * كل قيمة ناقصة تظهر بوسمها ولا رقمٌ يُخترع. القراءة منشورة فقط:
 * المؤسسة is_published · دليل الرسوم approved و published_at
 * · الخصومات approved · المراجعات status=approved · البرامج is_active.
 */
class SchoolsPublic
{
    public const CURRENCY = 'ر.س';
    private const TAG = '[ غير منشور ]';

    /** سعر بعملة الموقع — رقم مُنسَّق لا يُخترع من غير منشور. */
    private static function money(?float $value): ?string
    {
        return $value === null ? null : number_format($value).' '.self::CURRENCY;
    }

    /** مؤسسة الموقع العام المنشورة — المُعرِّف من الكونفج ليُبدَّل بنقرة. */
    public static function org(): ?Organization
    {
        return Organization::query()
            ->where('slug', config('sfpublic.public_org_slug', 'sf-school-finder'))
            ->where('is_published', true)
            ->with(['publicProfile', 'programs', 'facilities', 'media', 'reviews.branch'])
            ->first();
    }

    /** يدمج مفاتيح sfpublic المربوطة ببيانات المنشور — ابقى غير المربوطة من الكونفج. */
    public static function apply(): void
    {
        $built = self::build();

        if ($built === []) {
            config(['sfpublic.available' => false]); // لا مؤسسة منشورة بالمفتاح — الواقف مركزي في layout يمنع بقاع الكونفج الشبحية

            return;
        }

        config($built + ['sfpublic.available' => true]);
    }

    /* ------------------------------------------------------------------ */

    private static function build(): array
    {
        $org = self::org();

        if (!$org) {
            return [];
        }

        $branches = Branch::where('organization_id', $org->id)->with('publicProfile')->orderBy('sort')->orderBy('id')->get();

        if ($branches->isEmpty()) {
            return [];
        }

        $year = AcademicYear::where('organization_id', $org->id)->where('is_current', true)->first();

        $capsBase = Capacity::where('organization_id', $org->id)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))->get();
        $capsByBranch = $capsBase->groupBy('branch_id');

        $schedule = FeeSchedule::where('organization_id', $org->id)
            ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
            ->whereNotNull('published_at')->first();

        $amounts = []; // branch_id|grade => مبلغ المصروفات الدراسية (البند per_branch_grade)
        if ($schedule) {
            $perGradeItem = $schedule->items()->where('scope', 'per_branch_grade')->with('amounts')->first();

            foreach ($perGradeItem?->amounts instanceof Collection ? $perGradeItem->amounts : collect() as $amount) {
                $amounts[$amount->branch_id.'|'.$amount->grade] = (float) $amount->amount;
            }
        }

        $programs = $org->programs()->where('is_active', true)->orderBy('sort')->get();
        $stageLabels = collect([
            'initial' => __('messages.org.stages.initial'),
            'middle' => __('messages.org.stages.middle'),
            'secondary' => __('messages.org.stages.secondary'),
        ]);

        /* --- فترة التقديم (M11 S04 · application_periods) — للفرع أو الوسم --- */
        $periods = collect((array) app(SettingService::class)->get($org, 'application_periods'));
        $periodText = function ($branchId) use ($periods): ?string {
            $p = $periods->get((string) $branchId) ?? $periods->get((int) $branchId);
            if (! is_array($p) || empty($p['from']) || empty($p['to'])) {
                return null; // لا فترة منشورة — يظهر وسمها لا رقم مُخترَع
            }

            return Carbon::parse($p['from'])->translatedFormat('j F')
                .' – '.Carbon::parse($p['to'])->translatedFormat('j F Y');
        };
        $statusLabel = ['open' => 'التقديم مفتوح', 'future' => 'مُعلن — التقديم لم يُفتح بعد', 'closed' => 'التقديم مغلق'];

        /* --- org (M06 S02) --- */
        $approved = $org->reviews->where('status', 'approved');
        $ratings = $approved->pluck('rating')->filter();

        $orgKey = [
            'slug' => $org->slug,
            'name_ar' => $org->name,
            'name_en' => null, // لا اسم إنجليزي في الموديل — يُخفى لا يُخمَّن
            'initial' => mb_strtoupper(mb_substr((string) $org->name, 0, 1) ?: 'S'),
            'type' => null, // لا حقل نوعٍ في الموديل — الوسم لا تخمين
            'badges' => ['[ نوع المؤسسة غير منشور ]'],
            'verified_badge' => '[ غير مُوثَّقة ]', // التوثيق بيد المنصّة — لم يُنجَز بعد
            'tagline' => $org->tagline,
            'location' => $org->publicProfile?->city ?? '[ لم تُنشر المدينة ]',
            'rating' => $ratings->isNotEmpty() ? number_format($ratings->avg(), 1) : null,
            'rating_out' => '5',
            'reviews_count' => $approved->count(),
            'reviews_scope' => 'نطاقها المؤسسة لا الفرع',
            'has_virtual_tour' => $org->media->where('type', 'virtual_tour')->isNotEmpty(),
            'follow_label' => 'تابع المؤسسة',
            'about_intro' => $org->description,
        ];

        /* --- branches (M06 S03) × السعة (M05) × دليل الرسوم --- */
        $branchKeys = [];
        $branchesData = [];
        $branchIds = []; // مفتاح => معرَّف الفرع
        foreach ($branches as $i => $branch) {
            $key = mb_strtolower((string) $branch->code) ?: 'b'.($i + 1);
            $branchKeys[] = $key;
            $branchIds[$key] = (int) $branch->id;

            $caps = Collection::make($capsByBranch->get($branch->id, []));
            $branchAmounts = $caps->map(fn ($c) => $amounts[(int) $branch->id.'|'.$c->grade] ?? null)->filter()->values();

            $feeRange = $branchAmounts->isEmpty()
                ? self::TAG
                : number_format($branchAmounts->min()).' – '.number_format($branchAmounts->max()).' '.self::CURRENCY;

            $facilitiesNames = $org->facilities
                ->filter(fn ($f) => $f->status !== 'unavailable' && in_array((int) $branch->id, $f->branch_ids ?? [], true))
                ->map(fn ($f) => $f->name)->implode(' · ');

            $branchesData[$key] = [
                'name' => $branch->name,
                'location' => $branch->address ?? '[ لا عنوان منشور ]',
                'approx_point' => null, // لا إحداثيات في الموديل — يبقى الموقع «تقريبيًّا»
                'phone' => $branch->phone ?? self::TAG,
                'reception' => $branch->publicProfile?->reception_hours ?? '[ غير منشورة ]',
                'visit_entry' => self::TAG,
                'transport_zones' => self::TAG,
                'class_capacity' => $caps->isNotEmpty() ? $caps->count().' صفوف' : self::TAG,
                'remaining_seats' => (int) $caps->sum(fn ($c) => max(0, SeatService::availableFor($c))),
                'total_seats' => (int) $caps->sum('approved'),
                'admission_open' => $programs->where('admission_status', 'open')
                    ->contains(fn ($p) => in_array((int) $branch->id, $p->branch_ids ?? [], true)),
                'admission_period' => $periodText($branch->id) ?? '[ لم تُنشر فترة التقديم ]', // من إعدادات S04 أو الوسم
                'fee_range' => $feeRange,
                'teacher_ratio' => self::TAG, // لا موديل معلّمين في اللوحة
                'facilities' => $facilitiesNames ?: self::TAG,
            ];
        }

        $firstKey = $branchKeys[0];
        $secondKey = $branchKeys[1] ?? $branchKeys[0];
        $first = $branchesData[$firstKey];
        $second = $branchesData[$secondKey];

        /* --- المقاعد والرسوم لكل مرحلة (برامج M06 S04 × سطور السعة M05) --- */
        $stageToM05 = ['initial' => 'primary', 'middle' => 'prep', 'secondary' => 'secondary'];
        $feeByStage = [];
        $seatsByStage = [];
        foreach ($stageToM05 as $stage => $m05) {
            $rows = $capsBase->where('stage', $m05);
            $rowsAmounts = $rows->map(fn ($c) => $amounts[$c->branch_id.'|'.$c->grade] ?? null)->filter()->values();

            $feeByStage[$stage] = $rowsAmounts->isEmpty()
                ? self::TAG
                : number_format($rowsAmounts->min()).' – '.number_format($rowsAmounts->max()).' '.self::CURRENCY;
            $seatsByStage[$stage] = ($rowsAmounts->isEmpty() || $rows->isEmpty())
                ? null
                : (int) $rows->sum(fn ($c) => max(0, SeatService::availableFor($c)));
        }

        /* --- البرامج والصفوف (M06 S04) — حالة زر التقديم يرتبط بمنشور البرنامج --- */
        $programsData = $programs->values()->map(function ($p) use ($feeByStage, $seatsByStage, $periodText, $statusLabel) {
            $grades = array_values($p->grades ?? []);

            return [
                'title' => $p->name,
                'grades' => $grades ? ($grades[0].' – '.end($grades)) : self::TAG,
                'curriculum' => $p->curriculum ?? self::TAG,
                'languages' => $p->languages ?? self::TAG,
                'fee' => $feeByStage[$p->stage] ?? self::TAG,
                'seats' => isset($seatsByStage[$p->stage]) ? $seatsByStage[$p->stage].' مقعدًا متاحًا' : '[ المقاعد غير منشورة ]',
                'status' => $statusLabel[$p->admission_status] ?? '[ حالة التقديم غير منشورة ]',
                'period' => $periodText($p->branch_ids[0] ?? null) ?? '[ لم تُنشر فترة التقديم ]',
            ];
        })->all();

        /* --- دليل الرسوم (M05 S03) — الإصدار المعتمد المُنشر وحده --- */
        $feeVersion = self::TAG;
        $generalFees = [];

        if ($schedule && $year) {
            $feeVersion = 'رسوم '.$year->name.' · الإصدار '.$schedule->version.' — معتمد ومُتاح للنشر · يسري من '.$schedule->effective_from->translatedFormat('j F Y');

            $generalFees = $schedule->items()->orderBy('sort')->orderBy('id')->get()
                ->map(static function (FeeScheduleItem $item) {
                    return [
                        'name' => $item->name,
                        'amount' => $item->amount !== null
                            ? number_format((float) $item->amount).' '.self::CURRENCY
                            : '[ حسب الفرع والصف ]',
                        'cycle' => match ($item->periodicity) {
                            'once' => 'مرة واحدة', 'annual' => 'سنوي', 'per_term' => 'لكل فصل',
                            default => (string) $item->periodicity,
                        },
                        'mandatory' => $item->mandatory ? 'إلزامي' : 'اختياري',
                        'range' => match ($item->scope) {
                            'all_grades' => 'كل الصفوف', 'by_route' => 'حسب الخط',
                            'per_branch_grade' => 'حسب الفرع والصف', default => (string) $item->scope,
                        },
                    ];
                })->all();
        }

        /* --- الخصومات المعتمدة (M05 S04) — المعتمدة وحدها --- */
        $discounts = DiscountRule::where('organization_id', $org->id)->where('status', 'approved')->orderBy('id')->get()
            ->map(static function (DiscountRule $rule) {
                $cond = match ($rule->eligibility) {
                    'siblings' => 'طفلان أو أكثر'
                        .($rule->usage_limit === 'per_family' && $rule->usage_limit_count ? ' · حتى '.$rule->usage_limit_count.' لكل أسرة' : ''),
                    'early_payment' => ($rule->eligibility_deadline ? 'السداد الكامل قبل '.$rule->eligibility_deadline->translatedFormat('j F Y') : '')
                        .($rule->usage_limit === 'per_application' ? ' · مرة واحدة لكل طلب' : ''),
                    'staff' => ($rule->eligibility_text ?: 'ولي أمر موظف')
                        .($rule->usage_limit === 'unlimited' ? ' · غير محدود' : ''),
                    default => $rule->eligibility_text ?? '[ شروط غير منشورة ]',
                };

                return [
                    'value' => $rule->kind === 'percentage' && $rule->value !== null
                        ? (fmod((float) $rule->value, 1.0) === 0.0 ? number_format((float) $rule->value, 0) : number_format((float) $rule->value, 1)).'٪ من المصروفات'
                        : '[ المقدار غير منشور ]',
                    'name' => $rule->name,
                    'cond' => trim($cond) ?: '[ شروط غير منشورة ]',
                ];
            })->all();

        /* --- المرافق والخدمات (M06 S05) — «الاسم — النوع · الحالة» --- */
        $kindLabel = ['facility' => 'مرفق', 'service' => 'خدمة', 'digital' => 'مصدر رقمي'];
        $facilities = $org->facilities->where('status', '!=', 'unavailable')->values()
            ->map(static function ($f) use ($kindLabel) {
                return [
                    'name' => $f->name,
                    'kind' => $kindLabel[$f->kind ?? ''] ?? ($f->kind ?? self::TAG),
                    'state' => $f->status === 'active' ? ($f->status_note ?: 'متاح') : 'صيانة',
                ];
            })->all();

        /* --- الصور والفيديو (M06 S07) — الغلاف أولًا، والوصف البديل ما لم يُكتب يوسَم --- */
        $media = $org->media->whereIn('type', ['photo', 'video', 'virtual_tour'])
            ->sortBy([['is_featured', 'desc'], ['sort', 'asc']])
            ->values()
            ->map(static function ($m) {
                return [
                    'title' => $m->title,
                    'alt' => $m->alt_text ?: '[ وصف بديل ناقص ]',
                    'tag' => 'منشورة',
                ];
            })->all();

        /* --- المراجعات (M06 S09) --- */
        $reviews = $approved->sortByDesc('id')->values()->map(static function ($review) {
            return [
                'date' => $review->created_at?->translatedFormat('j F Y') ?? '',
                'branch' => $review->branch ? 'فرع '.$review->branch->name : '[ بلا فرع ]',
                'text' => $review->comment,
                'reply' => $review->reply_text,
            ];
        })->all();

        /* --- نتائج البحث والمقارنة — بطاقة لكل فرع --- */
        $results = [];
        $curricula = $programs->pluck('curriculum')->filter()->unique()->implode('، ') ?: self::TAG;
        $ratingText = ($ratings->isNotEmpty()
            ? number_format($ratings->avg(), 1).' من 5 · '.$approved->count().' مراجعة'
            : '[ لا مراجعات منشورة بعد ]');
        $admissionText = fn ($open) => $open ? 'مفتوح — [ فترة الفرع غير منشورة ]' : 'مغلق';
        $seatsText = fn ($branch) => 'الحالة غير منشورة · المتبقّي '.$branch['remaining_seats'].' من '.$branch['total_seats'];

        $compareRows = [
            ['row' => 'الرسوم', $firstKey => $first['fee_range'], $secondKey => $second['fee_range']],
            ['row' => 'المسافة', $firstKey => '[ لم تُنشر الإحداثيات ]', $secondKey => '[ لم تُنشر الإحداثيات ]'],
            ['row' => 'البورد/المنهج', $firstKey => $curricula, $secondKey => $curricula],
            ['row' => 'التقييم', $firstKey => $ratingText, $secondKey => $ratingText],
            ['row' => 'المرافق', $firstKey => $first['facilities'], $secondKey => $second['facilities']],
            ['row' => 'حالة التقديم', $firstKey => $admissionText($first['admission_open']), $secondKey => $admissionText($second['admission_open'])],
            ['row' => 'حالة المقاعد', $firstKey => $seatsText($first), $secondKey => $seatsText($second)],
        ];

        foreach ($branchKeys as $i => $key) {
            $branch = $branches[$i];
            $b = $branchesData[$key];
            $capsBranch = $capsByBranch->get($branch->id, collect());
            $branchAmounts = $capsBranch->map(fn ($c) => $amounts[(int) $branch->id.'|'.$c->grade] ?? null)->filter();
            $minAmount = $branchAmounts->isNotEmpty() ? $branchAmounts->min() : null;

            $stages = $programs
                ->filter(fn ($p) => in_array((int) $branch->id, $p->branch_ids ?? [], true))
                ->pluck('stage')->unique()
                ->map(fn ($s) => $stageLabels[$s] ?? $s)->implode('، ');

            $results[] = [
                'carrier' => $org->name.' — '.$b['name'],
                'branch' => $key,
                'area' => $b['location'],
                'board' => $curricula,
                'fee_from' => $minAmount !== null ? number_format($minAmount).' '.self::CURRENCY : self::TAG,
                'seats' => $capsBranch->isNotEmpty()
                    ? $b['remaining_seats'].' مقعدًا في '.$capsBranch->count().' صفوف'
                    : self::TAG,
                'stages' => $stages ?: self::TAG,
            ];
        }

        /* --- المدرسة في لمحة — ست حقائق من مصادرها المعلنة --- */
        $transport = $org->facilities->firstWhere('type', 'transport');
        $atGlance = [
            ['label' => 'المنهج', 'value' => $curricula],
            ['label' => 'المراحل', 'value' => $programs->pluck('stage')->unique()->map(fn ($s) => $stageLabels[$s] ?? $s)->implode(' · ') ?: self::TAG],
            ['label' => 'لغات التدريس', 'value' => $programs->pluck('languages')->filter()->unique()->implode(' · ') ?: self::TAG],
            ['label' => 'اليوم الدراسي', 'value' => OrganizationSetting::query()->where('organization_id', $org->id)->where('key', 'working_hours')->value('value') ?? '[ لم تنشره المؤسسة ]'],
            ['label' => 'المواصلات', 'value' => $transport && $transport->status !== 'unavailable' ? ($transport->status_note ? 'متاح '.$transport->status_note : 'متاح') : 'غير متاحة'],
            ['label' => 'الطلاب لكل معلّم', 'value' => self::TAG, 'sub' => 'على مستوى الفرع'],
        ];

        /* --- الزيارة (M03 S04) — توافر الفرع المُنتقى حيًّا: أيام · فترات · قواعد المنع --- */
        $availability = app(VisitAvailabilityService::class);
        $visitBranch = $branches[0];
        $visitDuration = (int) config('schoolfinder.admissions.visit_duration_minutes', 45);
        $paused = $availability->settingsFor($visitBranch)->isPaused();

        $bufferMinutes = $availability->bufferMinutes($org);
        $maxNotice = $availability->maxAdvanceDays($org);

        $visitDays = [];
        $visitTimes = [];
        $selectedDay = null;

        foreach (range(1, 7) as $offset) {
            $date = now()->addDays($offset);
            $slots = $availability->slots($visitBranch, $date, $visitDuration, null, null, true);
            $openSlots = collect($slots)->filter(fn ($s) => $s['available'])->count();
            $isOpen = $availability->hoursOn($visitBranch, $date) !== null;

            $visitDays[] = [
                'day' => $date->translatedFormat('l j F'),
                'date' => $date->translatedFormat('Y-m-d'),
                'slots' => $openSlots,
                'open' => $isOpen,
            ];

            if ($openSlots > 0 && $visitTimes === []) {
                $visitTimes = $slots;
                $selectedDay = $date->translatedFormat('l j F');
            }
        }

        $visit = [
            'types' => collect(config('schoolfinder.visit.types', ['school_visit']))
                ->map(fn ($t) => __('messages.visits.types.'.$t))->values()->all(),
            'duration' => $visitDuration.' دقيقة',
            'max_notice' => $maxNotice !== null ? $maxNotice.' يومًا' : '[ لم يُعتمد في إعدادات الزيارة ]',
            'buffer_note' => $bufferMinutes !== null
                ? 'والفاصل بين المواعيد '.$bufferMinutes.' دقيقة — معتمد في إعدادات الزيارة'
                : 'والفاصل بين المواعيد لم يُعتمد بعد — فالخطوة = مدة الموعد',
            'reception' => $first['reception'],
            'grid_note' => 'بدايات الموعد على خطوة تساوي مدة الموعد '.$visitDuration.' دقيقة'.
                ($bufferMinutes !== null ? ' + الفاصل المعتمد '.$bufferMinutes.' دقيقة' : ''),
            'days' => $visitDays,
            'times' => $visitTimes,
            'selected_day' => $selectedDay,
            'paused' => $paused,
            'pause_note' => $paused
                ? 'الحجز موقوف مؤقتًا لهذا الفرع — إعلان من اللوحة (M03)، والمواعيد القائمة لا تتأثر'
                : null,
        ];

        /* --- سياسة القبول (M11 S04) + نص السياسة المعلن (M06) --- */
        $kinds = [
            'text' => 'نص قصير', 'long_text' => 'نص طويل', 'number' => 'رقم', 'date' => 'تاريخ',
            'list' => 'قائمة اختيار', 'yes_no' => 'نعم / لا', 'phone' => 'هاتف',
            'email' => 'بريد إلكتروني', 'attachment' => 'ملف',
        ];
        $formFields = AdmissionFormField::where('organization_id', $org->id)
            ->where('visible_to_guardian', true)
            ->where(function ($q) use ($visitBranch) {
                $q->whereNull('branch_id')->orWhere('branch_id', $visitBranch->id);
            })
            ->orderBy('sort')->orderBy('id')->get()
            ->map(function ($f) use ($kinds, $branches) {
                return [
                    'name' => $f->name,
                    'kind' => $kinds[$f->kind] ?? $f->kind,
                    'required' => (bool) $f->is_required,
                    'scope' => $f->branch_id ? 'فرع '.$branches->firstWhere('id', $f->branch_id)?->name : 'كل الفروع',
                    'note' => $f->note,
                ];
            })->all();

        $publication = app(SettingService::class)->get($org, 'waitlist_enabled');
        $registrationOpenAt = app(SettingService::class)->get($org, 'registration_open_at');

        $admission = [
            'policy' => $org->publicProfile?->admission_policy ?: '[ لم تُنشر سياسة القبول بعد ]',
            'policy_owner' => 'نصها وقيودها من M06 · وحقول نموذجها من M11 S04',
            'form_fields' => $formFields,
            'form_owner' => 'M11 S04 — الحقول المرئية لولي الأمر وحدها (مكانه في الطلب: الخطوة 4)',
            'waitlist' => $publication === null || $publication === '' ? null : (filter_var($publication, FILTER_VALIDATE_BOOLEAN) ? 'قائمة الانتظار مفعّلة — إعلان من سياسة القبول (S04)' : 'قائمة الانتظار غير مفعّلة — إعلان من سياسة القبول (S04)'),
            'registration_open_at' => filled($registrationOpenAt) ? \Carbon\Carbon::parse($registrationOpenAt)->translatedFormat('j F Y') : null,
        ];

        return [
            'sfpublic.org' => $orgKey,
            'sfpublic.academic_year_label' => $year?->name ?? self::TAG, // العام الدراسي الحالي — منشور من السياق
            'sfpublic.branch_default' => $firstKey,
            'sfpublic.default_branch' => $first,
            'sfpublic.other_branch' => $branchesData[$branchKeys[1]] ?? null,
            'sfpublic.branch_keys' => $branchKeys,
            'sfpublic.branch_names' => collect($branchesData)->pluck('name')->values()->all(),
            'sfpublic.branches' => $branchesData,
            'sfpublic.grades' => $capsBase->pluck('grade')->unique()->values()->all(),
            'sfpublic.at_a_glance' => $atGlance,
            'sfpublic.programs' => $programsData,
            'sfpublic.fee_version' => $feeVersion,
            'sfpublic.general_fees' => $generalFees,
            'sfpublic.discounts' => $discounts,
            'sfpublic.facilities' => $facilities,
            'sfpublic.media' => $media,
            'sfpublic.reviews' => $reviews,
            'sfpublic.results' => $results,
            'sfpublic.compare' => $compareRows,
            'sfpublic.visit' => $visit,
            'sfpublic.admission' => $admission,
            'sfpublic.ads' => self::ads($org),
        ];
    }

    /**
     * الإعلانات (M07) — حملات المؤسسة المنشورة الفاعلة خلال فترة طيرانها.
     * يُعرض فقط: status=active + قناة schoolfinder + اليوم داخل (start_at..end_at).
     * الموقوف/المسوّد/المنتهي لا يُعرض — والفراغ يبقى وسمًا لا حملة مُخترعة (§2.2).
     */
    protected static function ads(Organization $org): array
    {
        $today = Carbon::today();

        $liveAds = AdsCampaign::where('organization_id', $org->id)
            ->where('status', 'active')
            ->whereDate('start_at', '<=', $today)
            ->whereDate('end_at', '>=', $today)
            ->whereNotNull('campaign_type') // §2.2: الموضع لا يعرض حملة مجهولة النوع — ومن هذا مجالها المقفول
            ->orderBy('sort')->orderBy('id')->get()
            ->filter(fn ($c) => in_array('schoolfinder', (array) $c->channels, true))
            ->values();

        $typedInWindow = fn (string $status) => AdsCampaign::where('organization_id', $org->id)
            ->where('status', $status)
            ->whereDate('start_at', '<=', $today)
            ->whereDate('end_at', '>=', $today)
            ->whereNotNull('campaign_type')
            ->exists();

        $creative = fn ($c): array => [
            'name' => $c->name,
            'type' => filled($c->campaign_type) ? $c->campaign_type : '[ نوع الحملة غير مُسنَد ]',
            'headline' => $c->headline ?: self::TAG,
            'body' => $c->body ?: self::TAG,
            'cta' => $c->cta ?: '[ زر الحملة غير معلن ]',
            'landing' => filled($c->landing_url)
                ? $c->landing_url
                : '[ لا نقطة هبوط منشورة — الزر معطّل ولا يتراوَق ]',
            'window' => Carbon::parse($c->start_at)->translatedFormat('j F')
                . ' – ' . Carbon::parse($c->end_at)->translatedFormat('j F Y'),
        ];

        // الفاعل الثالث (لو صار) يُستبعد بموجب حد §2.2: وحدتان لا أكثر.
        return [
            'home' => [
                '01' => $liveAds->get(0) ? $creative($liveAds->get(0)) : null,
                '02' => $liveAds->get(1) ? $creative($liveAds->get(1)) : null,
                // تفسير الفراغ: موقوفة داخل فترتها لا تُعرض (لا موقوفة ولا مُخترعة)
                'paused_note' => $typedInWindow('paused')
                    ? 'حملة موجودة داخل فترة طيرانها لكنها موقوفة مؤقتًا من اللوحة (M07) — الموقف لا يُعرض ولا تُخترع مكانها'
                    : null,
            ],
            'search' => $liveAds->first() ? $creative($liveAds->first()) : null,
            'owner' => 'M07 — من حملات المؤسسة المنشورة داخل فترة طيرانها وبنوعها المُسنَد؛ حدها وحدتان في الرئيسية واثنتان في أول صفحة بحث (§2.2)',
        ];
    }
}
