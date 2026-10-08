<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\Fee;
use App\Models\Inquiry;
use App\Models\Interview;
use App\Models\Invoice;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Models\OrganizationSetting;
use App\Models\PaymentMethod;
use App\Models\ReadinessStep;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\Concerns\SeedsM04Pipeline;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * بيانات توضيحية (Demo) للوحة المؤسسة.
 * لا تمثّل أرقاماً من الإنتاج؛ الأرقام في المرجع بيان توضيحي.
 */
class DemoDataSeeder extends Seeder
{
    use SeedsM04Pipeline;

    public function run(): void
    {
        // Repair Phase 0 (DEP-09): حارس ثانٍ لمن يستدعي هذا الـ seeder مباشرة
        // (db:seed --class=DemoDataSeeder). `app()->environment()` يقرأ
        // config('app.env') فيعمل مع config:cache بخلاف env().
        if (app()->environment('production')) {
            throw new \RuntimeException('DemoDataSeeder refuses to run when APP_ENV=production (demo accounts and fake records). Use `php artisan app:bootstrap`.');
        }

        $organization = Organization::firstOrCreate(
            ['slug' => 'sf-school-finder'],
            [
                'name' => 'SF School Finder',
                'description' => 'مؤسسة تعليمية توضيحية لدليل لوحة المؤسسة.',
                'status' => 'active',
                'timezone' => 'Asia/Riyadh',
                'locale' => 'ar',
            ]
        );

        foreach ([
            ['name' => 'الفرع الرئيسي', 'code' => 'HQ'],
            ['name' => 'فرع النخيل', 'code' => 'NK'],
        ] as $i => $branch) {
            Branch::firstOrCreate(
                ['organization_id' => $organization->id, 'code' => $branch['code']],
                [...$branch, 'sort' => $i]
            );
        }

        $admin = User::firstOrCreate(
            ['email' => env('SF_ADMIN_EMAIL', 'admin@example.test')],
            [
                'name' => env('SF_ADMIN_NAME', 'مدير النظام'),
                'password' => env('SF_ADMIN_PASSWORD', 'changeme123'),
                'email_verified_at' => now(),
                'organization_id' => $organization->id,
                'is_active' => true,
            ]
        );

        if (! RoleUser::where('user_id', $admin->id)->where('organization_id', $organization->id)->exists()) {
            RoleUser::create([
                'user_id' => $admin->id,
                'organization_id' => $organization->id,
                'role_id' => Role::where('key', 'super-admin')->value('id'),
                'branch_scope' => null,
            ]);
        }

        // مستخدم تجريبي بنطاق محدود لإظهار حالة "نقص صلاحية" — كلمة المرور من المتغير فقط.
        $limited = User::firstOrCreate(
            ['email' => env('SF_LIMITED_EMAIL', 'admissions@example.test')],
            [
                'name' => env('SF_LIMITED_NAME', 'مدير القبول'),
                'password' => env('SF_ADMIN_PASSWORD', 'changeme123'),
                'email_verified_at' => now(),
                'organization_id' => $organization->id,
                'is_active' => true,
            ]
        );

        if (! RoleUser::where('user_id', $limited->id)->where('organization_id', $organization->id)->exists()) {
            RoleUser::create([
                'user_id' => $limited->id,
                'organization_id' => $organization->id,
                'role_id' => Role::where('key', 'admissions-manager')->value('id'),
                'branch_scope' => null,
            ]);
        }

        $this->seedAcademicYears($organization);
        $this->seedOpportunities($organization);
        $this->seedApplications($organization);
        $this->syncCrmStages($organization);
        $this->seedVisits($organization);
        $this->seedCapacities($organization);
        $this->seedFees($organization);
        $this->seedComms($organization);
        $this->seedOrgProfile($organization);
        $this->seedOrgPublicProfileM06($organization);
        $this->seedCampaigns($organization);
        $this->seedM07WizardCampaigns($organization);
        $this->seedTeam($organization);
        $this->seedSubscription($organization);
        $this->seedSettings($organization);
        $this->seedM01M02Demo($organization);
        $this->seedVisitAvailability($organization);
        $this->seedM04Pipeline($organization); // M04: مسار القبول (لوحة التصميم ص 6، 16–23)
        $this->seedM05Design($organization);
        $this->seedM08SavedReports($organization, $admin);
        $this->seedM09M10Demo($organization);
        $this->seedM12CommsDemo($organization);
        $this->seedDemoDocumentFiles($organization); // fx-adm: ملفات توضيحية للمستندات المرفوعة (معاينة/اعتماد)
        $this->seedM12PreflightDemo($organization); // M12: تشغيل فحص ما قبل التشغيل تجريبي (ص 80)
        // fx3-leads: الطلبات المنشأة مباشرةً في البيانات التجريبية (M04 وغيرها) لا تمر بـ ApplicationService،
        // فتُزامَن مرحلة CRM «تم التحويل للتقديم» بالخدمة نفسها — تعريف واحد للشارة والعدادات.
        app(\App\Services\OpportunityService::class)->syncConvertedFromApplications($admin, $organization->id);
        $this->seedM11AdmissionFields($organization, $admin); // fx3-settings: حقول نموذج تقديم إضافية توضيحية (ص 65)

        $this->command?->info(sprintf(
            'حساب تجريبي: %s (كلمة المرور من .env: SF_ADMIN_PASSWORD)',
            env('SF_ADMIN_EMAIL', 'admin@example.test')
        ));
        $this->command?->info(sprintf(
            'حساب محدود الصلاحية: %s',
            env('SF_LIMITED_EMAIL', 'admissions@example.test')
        ));
    }

    /**
     * fx3-settings — حقول المؤسسة الإضافية في نموذج التقديم (ص 65) حتى لا يبقى القسم فارغًا محليًا.
     * بيانات توضيحية فقط: تُتخطى في الاختبارات، ولا تُضاف إن كان للمؤسسة حقول.
     */
    private function seedM11AdmissionFields(Organization $organization, User $admin): void
    {
        if (app()->runningUnitTests() || \App\Models\AdmissionFormField::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $branchId = Branch::where('organization_id', $organization->id)->where('code', 'NK')->value('id');

        foreach ([
            ['name' => 'الأخ أو الأخت في المدرسة', 'kind' => 'yes_no', 'is_required' => false, 'branch_id' => null, 'note' => 'يُستخدم في أولوية الأشقاء إن اعتمدتها السياسة'],
            ['name' => 'اللغة الثانية المفضلة', 'kind' => 'list', 'is_required' => false, 'branch_id' => $branchId, 'note' => null],
            ['name' => 'احتياج تعليمي أو صحي', 'kind' => 'long_text', 'is_required' => false, 'branch_id' => null, 'note' => null],
            ['name' => 'جهة اتصال للطوارئ', 'kind' => 'phone', 'is_required' => true, 'branch_id' => null, 'note' => null],
        ] as $i => $field) {
            \App\Models\AdmissionFormField::create($field + [
                'organization_id' => $organization->id,
                'visible_to_guardian' => true,
                'sort' => $i + 1,
                'created_by' => $admin->id,
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* M02 العملاء المحتملون                                                */
    /* ------------------------------------------------------------------ */

    private function seedAcademicYears(Organization $organization): void
    {
        $rows = [
            ['name' => '2024 - 2025', 'code' => '2024-25', 'sort' => 1, 'is_current' => false],
            ['name' => '2025 - 2026', 'code' => '2025-26', 'sort' => 2, 'is_current' => false],
            ['name' => '2026 - 2027', 'code' => '2026-27', 'sort' => 3, 'is_current' => true],
        ];

        foreach ($rows as $year) {
            AcademicYear::firstOrCreate(
                ['organization_id' => $organization->id, 'code' => $year['code']],
                [...$year, 'organization_id' => $organization->id]
            );
        }
    }

    private function seedOpportunities(Organization $organization): void
    {
        if (Opportunity::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $branches = Branch::where('organization_id', $organization->id)->get();
        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->firstOrFail();
        $users = User::where('organization_id', $organization->id)->where('is_active', true)->pluck('id')->all();

        $sample = [
            ['أحمد', 'العتيبي', '0501112233'],
            ['سارة', 'القحطاني', '0552223344'],
            ['محمد', 'الشمري', '0503334455'],
            ['نورة', 'السبيعي', '0554445566'],
            ['عبدالله', 'الدوسري', '0505556677'],
            ['ريم', 'الغامدي', '0556667788'],
            ['فيصل', 'الحربي', '0507778899'],
            ['لمى', 'الزهراني', '0558889900'],
            ['خالد', 'الرشيد', '0509990011'],
            ['هند', 'المطيري', '0551002233'],
        ];

        $stages = ['new', 'contacted', 'visit', 'applied', 'decision', 'enrolled', 'rejected'];
        $gradePool = ['الأول الابتدائي', 'الثاني الابتدائي', 'الأول المتوسط', 'الثالث المتوسط', 'الأول الثانوي', 'الثاني الثانوي'];

        foreach ($sample as $i => $row) {
            [$first, $last, $phone] = $row;
            $branch = $branches->get($i % $branches->count());
            $status = $stages[$i % count($stages)];
            $source = collect(config('schoolfinder.opportunity.channels'))->random();
            $now = now()->subDays(rand(0, 40));

            $opportunity = Opportunity::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'academic_year_id' => $year->id,
                'status' => $status,
                'grade' => $gradePool[$i % count($gradePool)],
                'first_name' => $first,
                'last_name' => $last,
                'english_name' => $first . ' ' . $last,
                'birth_date' => now()->subYears(rand(7, 17))->subDays(rand(0, 300))->toDateString(),
                'phone' => $phone,
                'email' => 'lead' . ($i + 1) . '@example.test',
                'guardian_name' => $first . ' ' . $last,
                'guardian_relation' => $i % 3 === 0 ? 'أب' : 'أم',
                'source' => $source,
                'notes' => $i % 2 === 0 ? 'عميل محتمل من حملة "التسجيل المبكر" — يحتاج متابعة هاتفية.' : null,
                'assigned_to' => $users[array_rand($users)],
                'created_by' => $users[0],
                'updated_by' => $users[0],
                'last_activity_at' => $now,
                'next_follow_up_at' => $status === 'enrolled' || $status === 'rejected' ? null : now()->addDays(rand(0, 12)),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // C-3 (Phase 2): أول رسالة واردة هي الاستفسار (الجذر)، وما بعدها ردود ومتابعات في محادثته.
            $conversations = random_int(1, 3);
            $root = null;
            foreach (range(1, $conversations) as $c) {
                // fx-leads: أحداث ماضية فقط — لا تواريخ مستقبلية لرسائل أُرسلت فعلاً (كانت addDays تُراكم على $now).
                $sentAt = $now->copy()->addHours(6 * ($c - 1))->addMinutes(rand(0, 50));
                if ($sentAt->gt(now()->subMinutes(10))) {
                    $sentAt = now()->subMinutes(10 + 45 * ($conversations - $c + 1));
                }
                $message = Inquiry::create([
                    'organization_id' => $organization->id,
                    'opportunity_id' => $opportunity->id,
                    'parent_id' => $root?->id,
                    'processing_status' => $c === 1 ? 'new' : null,
                    'channel' => collect(config('schoolfinder.opportunity.channels'))->random(),
                    'direction' => $c % 2 === 0 ? 'out' : 'in',
                    'status' => collect(config('schoolfinder.opportunity.inquiry_statuses'))->random(),
                    'content' => $c === 1
                        ? 'استفسار عن التسجيل للعام ' . $year->name . ' ورسوم القبول والتسجيل.'
                        : ($c === 2
                            ? 'تم الرد على الاستفسار وتأكيد موعد الزيارة للتعرف على المرافق.'
                            : 'متابعة بعد الزيارة: هل اتخذتم قرار التسجيل؟'),
                    'sent_by' => $c % 2 === 0 ? $users[array_rand($users)] : null,
                    'sent_at' => $sentAt,
                    'created_at' => $sentAt,
                    'updated_at' => $sentAt,
                ]);

                $root ??= $message;

                // رد صادر ناجح يجعل الاستفسار «تم الرد» — القاعدة نفسها في InquiryService.
                if ($message->direction === 'out' && $message->status !== 'failed' && $root->processing_status === 'new') {
                    $root->forceFill(['processing_status' => 'replied', 'replied_at' => $message->sent_at])->save();
                }
            }
        }
    }

    /**
     * C-1 (Phase 2): مرحلة CRM والنتيجة للبيانات التجريبية بالقواعد نفسها التي يطبّقها ترحيل
     * 0020_01 على البيانات القائمة — دون مهام مصطنعة.
     */
    private function syncCrmStages(Organization $organization): void
    {
        $leads = Opportunity::where('organization_id', $organization->id);
        $converted = Application::where('organization_id', $organization->id)->select('opportunity_id');

        (clone $leads)->whereIn('id', $converted)->update(['crm_stage' => 'converted']);

        foreach (['new' => 'new', 'contacted' => 'contacted', 'visit' => 'visit_booked'] as $legacy => $stage) {
            (clone $leads)->whereNotIn('id', $converted)->where('status', $legacy)->update(['crm_stage' => $stage]);
        }

        (clone $leads)->whereNotIn('id', $converted)->whereNotIn('status', ['new', 'contacted', 'visit'])
            ->update(['crm_stage' => 'contacted']);

        (clone $leads)->where('status', 'rejected')->update([
            'outcome' => 'closed',
            'close_reason' => 'legacy:status_rejected',
            'closed_at' => now(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* M04 التقديم والقبول                                                   */
    /* ------------------------------------------------------------------ */

    private function seedApplications(Organization $organization): void
    {
        if (Application::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->firstOrFail();
        $users = User::where('organization_id', $organization->id)->where('is_active', true)->pluck('id')->all();
        $opportunities = Opportunity::where('organization_id', $organization->id)
            ->whereIn('status', ['applied', 'decision', 'enrolled', 'rejected'])
            ->get();

        foreach ($opportunities as $index => $opportunity) {
            $mapped = match ($opportunity->status) {
                'applied' => collect(['submitted', 'docs_review', 'evaluation', 'interview'])->random(),
                'decision' => 'decision',
                'enrolled' => 'enrolled',
                'rejected' => 'withdrawn',
                default => 'draft',
            };

            $decisionType = null;
            $seatHold = null;
            if (in_array($opportunity->status, ['decision', 'enrolled'], true)) {
                $decisionType = $opportunity->status === 'enrolled' ? 'accept' : collect(['accept', 'waitlist', 'reject'])->random();
                if ($decisionType === 'accept') {
                    $seatHold = now()->addDays((int) config('schoolfinder.admissions.reservation_duration', 30));
                }
            }

            // التسلسل الزمني: الإرسال أولًا، ثم رفع المستندات، ثم اعتمادها، ثم القرار.
            $sentAt = now()->subDays(rand(21, 28))->setTime(rand(8, 15), rand(0, 59));

            $application = Application::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'academic_year_id' => $year->id,
                'branch_id' => $opportunity->branch_id,
                'status' => $mapped,
                'grade' => $opportunity->grade,
                'first_name' => $opportunity->first_name,
                'last_name' => $opportunity->last_name,
                'english_name' => $opportunity->english_name,
                'birth_date' => $opportunity->birth_date,
                'phone' => $opportunity->phone,
                'email' => $opportunity->email,
                'guardian_name' => $opportunity->guardian_name,
                'guardian_relation' => $opportunity->guardian_relation,
                'decision_type' => $decisionType,
                'decided_at' => $decisionType ? now()->subDays(rand(1, 9)) : null,
                'decided_by' => $decisionType ? $users[array_rand($users)] : null,
                'seat_hold_until' => $seatHold,
                'notes' => $index % 3 === 0 ? 'اكتملت بيانات الطالب من ملف العميل؛ يتبقى اعتماد المستندات.' : null,
                'assigned_to' => $users[array_rand($users)],
                'last_activity_at' => now()->subHours(rand(1, 90)),
                'created_at' => $sentAt,
                'updated_at' => $sentAt,
            ]);

            $this->seedApplicationDocuments($organization, $application, $index);

            if (in_array($mapped, ['evaluation', 'interview', 'decision'], true) && $index % 2 === 0) {
                Interview::create([
                    'organization_id' => $organization->id,
                    'application_id' => $application->id,
                    'scheduled_at' => now()->addDays(rand(1, 9))->setTime(rand(8, 13), rand(0, 59)),
                    'duration_minutes' => 30,
                    'location' => 'مكتب القبول — ' . ($application->branch?->name ?? 'فرع'),
                    'interviewer_id' => $users[array_rand($users)],
                    'result' => 'pending',
                    'notes' => 'مقابلة أولية للتعرف على الطالب وولي الأمر.',
                ]);
            }
        }
    }

    private function seedApplicationDocuments(Organization $organization, Application $application, int $index): void
    {
        foreach (config('schoolfinder.application.documents', []) as $doc) {
            $status = match (true) {
                ! $doc['required'] && $index % 2 === 0 => 'submitted',
                $index % 3 === 0 => 'approved',
                $application->status === 'enrolled' => 'approved',
                $index % 4 === 1 => 'submitted',
                default => 'missing',
            };

            // الرفع بعد إرسال الطلب، والاعتماد بعد الرفع (لا يسبق الاعتمادُ الإرسال).
            $submittedAt = $application->created_at->copy()->addHours(rand(1, 72));
            ApplicationDocument::create([
                'organization_id' => $organization->id,
                'application_id' => $application->id,
                'key' => $doc['key'],
                'name' => $doc['name'],
                'required' => $doc['required'],
                'status' => $status,
                'submitted_at' => in_array($status, ['submitted', 'approved'], true) ? $submittedAt : null,
                'approved_at' => $status === 'approved' ? $submittedAt->copy()->addDays(rand(1, 4)) : null,
            ]);
        }
    }

    /**
     * fx-adm — المستند «المرفوع» في البيانات التوضيحية يحتاج ملفًا مخزَّنًا فعلًا، وإلا تعطّلت «معاينة»
     * و«اعتماد» على كل الصفوف (لا يُعتمد مستند لا يُفتح). يُولَّد PDF توضيحي صغير لكل مستند مرفوع بلا ملف.
     * لا يعمل داخل الاختبارات، ولا يتكرر (يتخطى ما له ملف).
     */
    private function seedDemoDocumentFiles(Organization $organization): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $disk = (string) config('schoolfinder.documents.disk', 'local');
        ApplicationDocument::where('organization_id', $organization->id)
            ->where('status', '!=', 'missing')->whereNull('path')
            ->each(function (ApplicationDocument $d) use ($disk) {
                $pdf = $this->demoPdf($d->name);
                $path = 'documents/'.$d->organization_id.'/'.$d->id.'/'.\Illuminate\Support\Str::random(32).'.pdf';
                \Illuminate\Support\Facades\Storage::disk($disk)->put($path, $pdf);
                $d->forceFill([
                    'disk' => $disk, 'path' => $path, 'original_name' => 'demo-'.$d->key.'.pdf', 'mime_type' => 'application/pdf',
                    'size_bytes' => strlen($pdf), 'checksum' => hash('sha256', $pdf),
                    'uploaded_at' => $d->submitted_at, 'quarantined_until' => null,
                    'scan_result' => \App\Services\DocumentScanResult::CLEAN, 'scan_engine' => 'demo-seed',
                    'scan_detail' => 'ملف توضيحي مولَّد محليًا', 'scanned_at' => $d->submitted_at,
                ])->save();
            });
    }

    /** PDF صالح من صفحة واحدة (نص لاتيني فقط؛ الخط القياسي لا يدعم العربية). */
    private function demoPdf(string $title): string
    {
        $text = 'School Finder - demo document #'.substr(md5($title), 0, 6);
        $stream = "BT /F1 18 Tf 72 720 Td ({$text}) Tj ET";
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $i => $o) {
            $offsets[] = strlen($out);
            $out .= ($i + 1)." 0 obj\n{$o}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $out .= sprintf("%010d 00000 n \n", $off);
        }

        return $out."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /* ------------------------------------------------------------------ */
    /* M03 الزيارات والمواعيد                                                */
    /* ------------------------------------------------------------------ */

    private function seedVisits(Organization $organization): void
    {
        if (Visit::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $users = User::where('organization_id', $organization->id)->where('is_active', true)->pluck('id')->all();
        $opportunities = Opportunity::where('organization_id', $organization->id)
            ->whereNotIn('status', ['rejected'])
            ->get();

        // موزعة: اليوم/القادمة/مكتملة + واحدة ملغاة
        $today = now();
        $statuses = ['completed', 'completed', 'scheduled', 'scheduled', 'scheduled'];

        foreach ($opportunities->take(6) as $index => $opportunity) {
            $status = $statuses[$index % count($statuses)];

            $scheduledAt = match ($status) {
                'completed' => $today->copy()->subDays(rand(1, 12))->setTime(rand(8, 14), rand(0, 59)),
                'scheduled' => $index % 2 === 0
                    ? $today->copy()->setTime(9 + intdiv($index, 2), 0)
                    : $today->copy()->addDays(rand(1, 5))->setTime(rand(9, 12), 0),
                default => $today->copy()->addDays(rand(1, 5))->setTime(rand(9, 12), 0),
            };
            // fx3-leads: لا يُحجز في البيانات التجريبية على عطلة الأسبوع (الجمعة/السبت مغلقان في توافر الفروع،
            // و«غدًا 10:30» في يوم مغلق تعارضٌ حقيقي يُحتسب) — يُزاح الموعد إلى أقرب يوم عمل في الاتجاه نفسه.
            while (in_array(strtolower($scheduledAt->format('D')), ['fri', 'sat'], true)) {
                $scheduledAt->addDays($status === 'completed' ? -1 : 1);
            }

            $visit = Visit::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'branch_id' => $opportunity->branch_id,
                'type' => $index === 3 ? 'scheduled_call' : 'school_visit',
                'scheduled_at' => $scheduledAt,
                // موعد مجدول من كل اثنين مؤكد مع ولي الأمر (تقويم M03: محجوزة / مؤكدة).
                'confirmed_at' => $status === 'scheduled' && $index % 2 === 0 ? now()->subHour() : null,
                'duration_minutes' => (int) config('schoolfinder.admissions.visit_duration_minutes', 45),
                'location' => collect(['مبنى الإدارة', 'مبنى الروضة والابتدائي', 'القاعة الرئيسية'])->random(),
                'responsible_id' => $users[array_rand($users)],
                'status' => $status,
                'result' => $status === 'completed' ? (rand(0, 3) === 0 ? 'no_show' : 'attended') : 'pending',
                'cancel_reason' => $status === 'cancelled' ? 'اعتذار ولي الأمر عن الموعد' : null,
                'notes' => $status === 'completed' ? 'انطباع إيجابي؛ تمت جولة على المرافق وعرض الأقسام.' : null,
            ]);
            $this->backdateVisitBooking($visit);
        }
    }

    /* ------------------------------------------------------------------ */
    /* M03 (لوحة التصميم ص 12–15): توافر الفروع ومواعيد بدورة حياة كاملة    */
    /* ------------------------------------------------------------------ */

    /**
     * بيانات عرض محلية فقط: لا تعمل داخل الاختبارات، لأن توافراً مضبوطاً يفرض ساعات العمل والسعة
     * على كل حجز، واختبارات الحجز القائمة تحجز في أوقات حرة. اختبارات M03 تضبط التوافر بنفسها.
     */
    private function seedVisitAvailability(Organization $organization): void
    {
        if (app()->runningUnitTests() || \App\Models\VisitWeeklyHour::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $users = User::where('organization_id', $organization->id)->where('is_active', true)->orderBy('id')->get();
        $branches = Branch::where('organization_id', $organization->id)->orderBy('id')->get();
        $opportunities = Opportunity::where('organization_id', $organization->id)->whereNotIn('status', ['rejected'])->orderBy('id')->get();

        foreach ($branches as $i => $branch) {
            foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $weekday) {
                $open = in_array($weekday, ['sun', 'mon', 'tue', 'wed', 'thu'], true);
                \App\Models\VisitWeeklyHour::create([
                    'organization_id' => $organization->id, 'branch_id' => $branch->id, 'weekday' => $weekday,
                    'is_open' => $open, 'opens_at' => $open ? '08:00' : null, 'closes_at' => $open ? ($weekday === 'wed' ? '13:00' : '15:00') : null,
                ]);
            }
            \App\Models\VisitBranchSetting::create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'concurrent_capacity' => 2]);

            $holiday = now()->addDays(8 + $i);
            while (in_array(strtolower($holiday->format('D')), ['fri', 'sat'], true)) {
                $holiday->addDay();
            }
            \App\Models\VisitAvailabilityException::create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'date' => $holiday->toDateString(), 'reason' => 'إجازة الفرع']);
            \App\Models\VisitAvailabilityException::create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'date' => $holiday->copy()->addDays(2)->toDateString(), 'starts_at' => '09:00', 'ends_at' => '12:00', 'reason' => 'صيانة المبنى']);

            foreach ($users->take(2) as $j => $user) {
                \App\Models\VisitCoordinator::create(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'user_id' => $user->id, 'concurrent_capacity' => 2 - $j]);
            }
        }

        // مواعيد إضافية موزعة: قادمة (محجوزة/مؤكدة/معاد جدولتها)، سابقة تمت بنتيجة، لم يحضر، ملغاة بسبب.
        $workday = function (int $offset, int $hour, int $minute = 0) {
            $d = now()->addDays($offset);
            while (in_array(strtolower($d->format('D')), ['fri', 'sat'], true)) {
                $d->addDays($offset >= 0 ? 1 : -1);
            }

            return $d->setTime($hour, $minute);
        };
        $plan = [
            [1, 9, 30, 'confirmed'], [1, 11, 0, 'booked'], [2, 10, 0, 'booked'], [3, 12, 0, 'confirmed', 'rescheduled'],
            [4, 9, 0, 'booked'], [-1, 11, 0, 'done', 'سألت عن المواصلات والأنشطة؛ تتابع بعد أسبوع'],
            [-3, 10, 0, 'done', 'جاهزة لبدء التقديم؛ أُرسل رابط النموذج'], [-5, 13, 30, 'no_show'],
            [-6, 9, 0, 'cancelled', 'ألغت الأسرة قبل الموعد', 'guardian'], [-8, 11, 30, 'done', 'أبدت الأسرة اهتمامًا وطلبت دليل الرسوم'],
            [-9, 10, 30, 'cancelled', 'تعارض مع المنسق وأُعيد العرض', 'school'], [-12, 9, 30, 'done', null],
        ];

        foreach ($plan as $k => $row) {
            $opportunity = $opportunities[($k + 6) % max(1, $opportunities->count())] ?? null;
            if (! $opportunity) {
                break;
            }
            [$offset, $hour, $minute, $state] = $row;
            $at = $workday($offset, $hour, $minute);
            $user = $users[$k % max(1, $users->count())] ?? null;
            $done = in_array($state, ['done', 'no_show'], true);

            $visit = Visit::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'branch_id' => $opportunity->branch_id,
                'type' => $k % 5 === 4 ? 'scheduled_call' : 'school_visit',
                'scheduled_at' => $at,
                'previous_scheduled_at' => ($row[4] ?? null) === 'rescheduled' ? $at->copy()->subDay()->setTime(9, 0) : null,
                'rescheduled_count' => ($row[4] ?? null) === 'rescheduled' ? 1 : 0,
                'confirmed_at' => in_array($state, ['confirmed', 'done'], true) ? $at->copy()->subDay()->min(now()->subHour()) : null,
                'duration_minutes' => 45,
                'location' => 'مبنى الإدارة',
                'expected_attendees' => 2,
                'responsible_id' => $user?->id,
                'status' => $done ? 'completed' : ($state === 'cancelled' ? 'cancelled' : 'scheduled'),
                'result' => $state === 'done' ? 'attended' : ($state === 'no_show' ? 'no_show' : 'pending'),
                'outcome_notes' => $state === 'done' ? ($row[4] ?? null) : null,
                'outcome_recorded_at' => $done ? $at->copy()->addMinutes(50) : null,
                'outcome_recorded_by' => $done ? $user?->id : null,
                'cancel_reason' => $state === 'cancelled' ? $row[4] : null,
                'cancelled_at' => $state === 'cancelled' ? $at->copy()->subDay() : null,
                'cancelled_by' => $state === 'cancelled' ? $user?->id : null,
                'cancelled_by_party' => $state === 'cancelled' ? $row[5] : null,
                'notes' => 'اهتمام بالمواصلات ورسوم الأخوة',
            ]);
            $this->backdateVisitBooking($visit);
        }
    }

    /**
     * fx3-leads: وقت الحجز في البيانات التجريبية قبل الموعد وقبل التأكيد/الإلغاء ولا يتجاوز الآن
     * — فيقرأ «النشاط» (ص 8) حدث «حجز زيارة» في مكانه الزمني الصحيح.
     */
    private function backdateVisitBooking(Visit $visit): void
    {
        $booked = $visit->scheduled_at->copy()->subDays(2)->setTime(9, 15)
            ->min(now()->subHours(3))
            ->min($visit->confirmed_at ?? now())
            ->min($visit->cancelled_at ?? now());
        $visit->forceFill(['created_at' => $booked, 'updated_at' => $booked])->saveQuietly();
    }

    /* ------------------------------------------------------------------ */
    /* M05 المقاعد والرسوم                                                   */
    /* ------------------------------------------------------------------ */

    private function seedCapacities(Organization $organization): void
    {
        if (Capacity::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->firstOrFail();
        $branches = Branch::where('organization_id', $organization->id)->get();
        $grades = ['الأول الابتدائي', 'الثاني الابتدائي', 'الأول المتوسط', 'الثالث المتوسط', 'الأول الثانوي', 'الثاني الثانوي'];

        foreach ($branches as $branch) {
            foreach ($grades as $index => $grade) {
                Capacity::create([
                    'organization_id' => $organization->id,
                    'branch_id' => $branch->id,
                    'academic_year_id' => $year->id,
                    'grade' => $grade,
                    'approved' => 100 - $index * 5,
                    'status' => 'active',
                ]);
            }
        }
    }

    private function seedFees(Organization $organization): void
    {
        if (Fee::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->firstOrFail();
        $branches = Branch::where('organization_id', $organization->id)->get();

        foreach ($branches as $branch) {
            Fee::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'academic_year_id' => $year->id,
                'name' => 'رسم القبول والتسجيل',
                'kind' => 'admission',
                'grade' => null,
                'amount' => 500.00,
                'active' => true,
                'notes' => 'يُدفع لمرة واحدة عند تأكيد التسجيل (سند الدفع في ملف التقاص).',
            ]);

            Fee::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'academic_year_id' => $year->id,
                'name' => 'رسم العام الدراسي',
                'kind' => 'installment',
                'grade' => null,
                'amount' => 15000.00,
                'active' => true,
                'notes' => 'يُسدد على قسطين (بداية الفصلين).',
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* M12 التواصل والإشعارات                                                */
    /* ------------------------------------------------------------------ */

    private function seedComms(Organization $organization): void
    {
        if (CommChannel::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $user = User::where('organization_id', $organization->id)
            ->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))
            ->first();

        foreach (config('schoolfinder.comms.channels') as $key => $cfg) {
            CommChannel::create([
                'organization_id' => $organization->id,
                'key' => $key,
                'name' => \App\Services\CommsService::channelLabel($key),
                'is_enabled' => (bool) $cfg['enabled'],
                'configured_at' => now(),
                'adapter' => match ($key) {
                    'whatsapp', 'sms', 'email', 'phone', 'chat' => (($cfg['enabled'] ?? true) ? 'internal' : null),
                    default => null,
                },
            ]);
        }

        $templates = [
            ['name' => 'رسالة ترحيب واتساب', 'scenario' => 'welcome', 'channel' => 'whatsapp', 'subject' => null, 'body' => 'أهلاً بك في مدرستنا! ننتظرك لاستكمال خطوات التسجيل.'],
            ['name' => 'تذكير بالزيارة', 'scenario' => 'visit_reminder', 'channel' => 'sms', 'subject' => null, 'body' => 'تذكير بموعد زيارتك المحدد للمدرسة.'],
            ['name' => 'إشعار القبول', 'scenario' => 'acceptance', 'channel' => 'email', 'subject' => 'تهانينا بقبول ابنكم', 'body' => 'يسعدنا إبلاغكم بقبول الطالب. يرجى مراجعة إجراءات التسجيل.'],
            ['name' => 'متابعة استفسار عام', 'scenario' => 'followup', 'channel' => 'whatsapp', 'subject' => null, 'body' => 'نود متابعة استفساركم السابق. نتمنى لكم يوماً سعيداً.'],
        ];

        $approvedTemplate = null;
        foreach ($templates as $i => $template) {
            $created = MessageTemplate::create([
                'organization_id' => $organization->id,
                'name' => $template['name'],
                'scenario' => $template['scenario'],
                'channel' => $template['channel'],
                'subject' => $template['subject'],
                'body' => $template['body'],
                'is_active' => true,
                'is_approved' => $i === 0,
                'approved_by' => $i === 0 ? $user?->id : null,
                'approved_at' => $i === 0 ? now() : null,
                'created_by' => $user?->name,
            ]);
            if ($i === 0) {
                $approvedTemplate = $created;
            }
        }

        $opportunities = Opportunity::where('organization_id', $organization->id)->get();
        if ($approvedTemplate && $opportunities->isNotEmpty()) {
            foreach ($opportunities->take(3) as $index => $opportunity) {
                $application = Application::where('organization_id', $organization->id)
                    ->where('opportunity_id', $opportunity->id)
                    ->latest('id')
                    ->first();

                $status = ['sent', 'delivered', 'read'][$index % 3];

                DeliveryLog::create([
                    'organization_id' => $organization->id,
                    'template_id' => $approvedTemplate->id,
                    'opportunity_id' => $opportunity->id,
                    'application_id' => $application?->id,
                    'channel' => $approvedTemplate->channel,
                    'recipient' => $opportunity->phone ?: $opportunity->email ?: '—',
                    'direction' => 'out',
                    'status' => $status,
                    'sent_at' => now()->subHours($index + 1),
                    'delivered_at' => $status === 'delivered' || $status === 'read' ? now()->subHours($index) : null,
                    'read_at' => $status === 'read' ? now()->subMinutes(30) : null,
                ]);
            }

            DeliveryLog::create([
                'organization_id' => $organization->id,
                'template_id' => $approvedTemplate->id,
                'opportunity_id' => $opportunities->first()->id,
                'application_id' => null,
                'channel' => 'phone',
                'recipient' => $opportunities->first()->phone ?: '0550001111',
                'direction' => 'in',
                'status' => 'failed',
                'sent_at' => now()->subDay(),
                'error' => 'فشل الاتصال — أعيدت المكالمة لاحقاً',
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* M06 ملف المؤسسة                                                       */
    /* ------------------------------------------------------------------ */

    private function seedOrgProfile(Organization $organization): void
    {
        $org = $organization->fresh();

        $org->update([
            'tagline' => $org->tagline ?? 'مدرسة توضيحية لدليل اللوحة — فرع رئيسي.',
            'license_no' => $org->license_no ?? 'SF-2026-0011',
            'founded_year' => $org->founded_year ?? 2012,
            'accreditation' => $org->accreditation ?? 'وزارة التعليم — رخصة تشغيل سارية',
            'about' => $org->about ?: 'مؤسسة تعليمية توضيحية ضمن دليل اللوحة؛ تُعرض بياناتها ومرافقها وبرامجها من ملف المؤسسة.',
            'address' => $org->address ?? 'شارع الملك فهد، حي العليا، الرياض',
            'website' => $org->website ?? 'https://school-finder.example',
            'phone' => $org->phone ?? '+966 11 000 0000',
            'email' => $org->email ?? 'info@school-finder.example',
        ]);

        foreach (['initial', 'middle', 'secondary'] as $i => $stage) {
            OrganizationProgram::firstOrCreate(
                ['organization_id' => $organization->id, 'stage' => $stage],
                [
                    'name' => __('messages.org.stages.' . $stage) . ' — البرنامج الأساسي',
                    'description' => 'برنامج توضيحي لمرحلة ' . __('messages.org.stages.' . $stage) . ' يغطي المنهج والأنشطة.',
                    'is_active' => true,
                    'sort' => $i + 1,
                ],
            );
        }

        $facilityRows = [
            ['name' => 'مكتبة المدرسة', 'type' => 'library', 'capacity' => 60, 'status' => 'active', 'notes' => 'مصادر مطبوعة ورقمية.'],
            ['name' => 'معمل الحاسب', 'type' => 'lab', 'capacity' => 30, 'status' => 'active', 'notes' => 'ثلاثون جهازاً حديثاً.'],
            ['name' => 'صالة الأنشطة', 'type' => 'gym', 'capacity' => 150, 'status' => 'active', 'notes' => 'أنشطة رياضية داخلية.'],
            ['name' => 'ملعب كرة القدم', 'type' => 'playground', 'capacity' => 0, 'status' => 'maintenance', 'notes' => 'أعمال صيانة العشب.'],
        ];

        foreach ($facilityRows as $row) {
            OrganizationFacility::firstOrCreate(
                ['organization_id' => $organization->id, 'name' => $row['name']],
                $row,
            );
        }

        $mediaRows = [
            ['title' => 'شعار المؤسسة', 'type' => 'logo', 'url' => 'https://school-finder.example/logo.png', 'is_featured' => true, 'sort' => 1],
            ['title' => 'المبنى الرئيسي', 'type' => 'photo', 'url' => 'https://school-finder.example/main-building.jpg', 'is_featured' => false, 'sort' => 2],
            ['title' => 'النشرة التعريفية', 'type' => 'brochure', 'url' => 'https://school-finder.example/brochure.pdf', 'is_featured' => false, 'sort' => 3],
        ];

        foreach ($mediaRows as $row) {
            OrganizationMedia::firstOrCreate(
                ['organization_id' => $organization->id, 'url' => $row['url']],
                $row,
            );
        }

        $reviewRows = [
            ['reviewer_name' => 'وليد الشهراني', 'rating' => 5, 'status' => 'approved', 'comment' => 'تجربة ممتازة في مرحلة التسجيل والردود سريعة.'],
            ['reviewer_name' => 'أمل الحمدان', 'rating' => 4, 'status' => 'approved', 'comment' => 'مبانٍ مجهزة وطاقم متعاون.'],
            ['reviewer_name' => 'راشد المهيري', 'rating' => 3, 'status' => 'pending', 'comment' => 'المرافق جيدة لكن تنتظر الصيانة.'],
            ['reviewer_name' => 'منى السالم', 'rating' => 2, 'status' => 'hidden', 'comment' => 'مراجعة مخالفة — أُخفيت للتدقيق.'],
        ];

        foreach ($reviewRows as $row) {
            OrganizationReview::firstOrCreate(
                ['organization_id' => $organization->id, 'reviewer_name' => $row['reviewer_name']],
                $row,
            );
        }

        $followerRows = [
            ['name' => 'هند العتيبي', 'contact' => '+966 55 123 4567', 'source' => 'social'],
            ['name' => 'سامي القحطاني', 'contact' => 'sami@example.test', 'source' => 'website'],
            ['name' => 'الأفق للتطوير', 'contact' => '+966 11 234 5678', 'source' => 'referral'],
            ['name' => 'لجنة أولياء الأمور', 'contact' => 'parents@example.test', 'source' => 'event'],
        ];

        foreach ($followerRows as $row) {
            OrganizationFollower::firstOrCreate(
                ['organization_id' => $organization->id, 'name' => $row['name']],
                [...$row, 'followed_at' => now()->subDays(rand(1, 30))],
            );
        }

        if (! $org->is_published) {
            $admin = User::where('organization_id', $organization->id)
                ->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))
                ->first();

            $org->update([
                'is_published' => true,
                'published_at' => now(),
                'published_rev' => 1,
            ]);

            OrganizationPublishLog::create([
                'organization_id' => $organization->id,
                'action' => 'published',
                'rev' => 1,
                'note' => 'نشر النسخة التجريبية الأولى من ملف المؤسسة.',
                'created_by' => $admin?->id,
                'created_at' => now(),
            ]);

            if ($admin) {
                app(\App\Services\AuditLogService::class)->log(
                    'org.published',
                    'M06',
                    $organization->getMorphClass(),
                    $organization->id,
                    ['is_published' => false],
                    ['is_published' => true, 'rev' => 1],
                    $admin->id,
                    $organization->id,
                );
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* M06 لوحة التصميم (ص 28–37): الصفحة العامة، الفروع، البرامج، الخدمات،   */
    /* الوسائط، الردود، المتابعون، الشهادات، ولقطة الإصدار المنشور              */
    /* ------------------------------------------------------------------ */

    private function seedOrgPublicProfileM06(Organization $organization): void
    {
        $orgId = $organization->id;
        $admin = User::where('organization_id', $orgId)->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->first();
        $branches = Branch::where('organization_id', $orgId)->orderBy('id')->get();
        if ($branches->isEmpty()) {
            return;
        }

        \App\Models\OrganizationPublicProfile::firstOrCreate(['organization_id' => $orgId], [
            'legal_name' => 'شركة المدارس التوضيحية للتعليم',
            'city' => 'الرياض',
            'display_languages' => 'ar_en',
            'social_links' => ['https://x.com/school-finder-demo'],
            'description_en' => 'An illustrative school used to demonstrate the organization dashboard.',
            'admission_policy' => 'يُقبل الطلاب وفق الطاقة الاستيعابية المعتمدة لكل صف، مع أولوية للأشقاء. تفاصيل المستندات والمقابلة تُرسل بعد بدء التقديم.',
        ]);

        // الصفحة العامة للفروع: الأول مكتمل، الثاني بلا وصف (اختياري افتراضيًا: «لا وصف بعد»؛ إلزامي: «مسودة — الوصف ناقص»).
        foreach ($branches as $i => $branch) {
            if ($branch->address === null && $branch->phone === null) {
                $branch->update(['address' => $i === 0 ? 'الرياض — حي العليا — شارع الملك فهد' : 'الرياض — حي النخيل — طريق الأمير تركي', 'phone' => '+966 11 000 000' . ($i + 1)]);
            }
            \App\Models\BranchPublicProfile::firstOrCreate(['branch_id' => $branch->id], [
                'organization_id' => $orgId,
                'public_description' => $i === 0 ? 'المبنى الرئيسي للمؤسسة، يضم المراحل الثلاث ومرافق الأنشطة.' : null,
                'reception_hours' => 'الأحد إلى الخميس · 08:00 – 14:00',
            ]);
        }
        $ids = $branches->pluck('id')->all();
        $first = [$ids[0]];

        // فروع كل برنامج تطابق فروع المقاعد المعتمدة لمرحلته (seedCapacities يعتمد الثانوي في كل الفروع).
        $programDetails = [
            'initial' => ['curriculum' => 'وطني', 'languages' => 'عربي · إنجليزي', 'grades' => ['الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس'], 'branch_ids' => $ids],
            'middle' => ['curriculum' => 'وطني', 'languages' => 'عربي · إنجليزي', 'grades' => ['الأول المتوسط', 'الثاني المتوسط', 'الثالث المتوسط'], 'branch_ids' => $ids],
            'secondary' => ['curriculum' => 'وطني', 'languages' => 'عربي', 'grades' => ['الأول الثانوي', 'الثاني الثانوي', 'الثالث الثانوي'], 'branch_ids' => $ids],
        ];
        foreach ($programDetails as $stage => $fields) {
            OrganizationProgram::where('organization_id', $orgId)->where('stage', $stage)->whereNull('curriculum')
                ->get()->each(fn ($p) => $p->update($fields + ['admission_status' => 'open']));
        }
        OrganizationProgram::firstOrCreate(['organization_id' => $orgId, 'name' => 'البرنامج الدولي — مقترح'], [
            'stage' => 'secondary', 'languages' => 'إنجليزي', 'admission_status' => 'future', 'grades' => ['الأول الثانوي'],
            'branch_ids' => [end($ids)], 'description' => 'برنامج مستقبلي موصوف دون فتح تقديم.', 'is_active' => true, 'sort' => 9,
        ]);

        $facilityBranches = ['library' => $ids, 'lab' => $first, 'gym' => $ids, 'playground' => [end($ids)]];
        OrganizationFacility::where('organization_id', $orgId)->whereNull('branch_ids')->get()
            ->each(fn ($f) => $f->update(['kind' => 'facility', 'branch_ids' => $facilityBranches[$f->type] ?? $first]));
        foreach ([
            ['name' => 'النقل المدرسي', 'type' => 'transport', 'kind' => 'service', 'status' => 'active', 'status_note' => 'حسب الخط', 'branch_ids' => $ids, 'notes' => '4 خطوط', 'sort' => 10],
            ['name' => 'الأنشطة بعد اليوم الدراسي', 'type' => 'activities', 'kind' => 'service', 'status' => 'active', 'branch_ids' => $first, 'sort' => 11],
            ['name' => 'الجولة الافتراضية', 'type' => 'virtual_tour', 'kind' => 'digital', 'status' => 'unavailable', 'branch_ids' => [], 'sort' => 12],
        ] as $row) {
            OrganizationFacility::firstOrCreate(['organization_id' => $orgId, 'name' => $row['name']], $row);
        }

        OrganizationMedia::where('organization_id', $orgId)->whereIn('type', ['logo', 'photo'])->whereNull('alt_text')
            ->get()->each(fn ($m) => $m->update(['alt_text' => 'صورة ' . ($m->title ?? $m->type)]));
        $building = OrganizationMedia::where('organization_id', $orgId)->where('type', 'photo')->first();
        if ($building) {
            \App\Models\BranchPublicProfile::where('branch_id', $ids[0])->whereNull('cover_media_id')->update(['cover_media_id' => $building->id]);
        }

        // المراجعات: فرع لكل مراجعة، وردّان علنيّان.
        OrganizationReview::where('organization_id', $orgId)->whereNull('branch_id')->orderBy('id')->get()
            ->each(function ($r, $i) use ($ids, $admin) {
                $r->update(['branch_id' => $ids[$i % count($ids)]] + ($i < 2 ? [
                    'reply_text' => $i === 0 ? 'شكرًا لكم. سعدنا باستقبالكم، ونتمنى لأبنائكم عامًا موفقًا.' : 'شكرًا لملاحظتكم، ونعمل على تحسين تجربة الزيارة.',
                    'replied_at' => now()->subDays(3 - $i), 'replied_by' => $admin?->id,
                ] : []));
            });

        // المتابعون: إشارات اهتمام مشاركة (مرحلة/فرع) ونمو موزع على الأشهر الستة الأخيرة.
        $stages = ['initial', 'initial', 'middle', 'secondary'];
        OrganizationFollower::where('organization_id', $orgId)->whereNull('interest_stage')->orderBy('id')->get()
            ->each(fn ($f, $i) => $f->update(['interest_stage' => $stages[$i % 4], 'branch_id' => $ids[$i % count($ids)]]));
        if (OrganizationFollower::where('organization_id', $orgId)->count() < 12) {
            foreach (range(1, 14) as $n) {
                OrganizationFollower::create([
                    'organization_id' => $orgId, 'name' => 'متابع ' . $n, 'contact' => 'follower' . $n . '@example.test',
                    'source' => ['website', 'social', 'referral', 'event'][$n % 4], 'interest_stage' => $stages[$n % 4],
                    'branch_id' => $ids[$n % count($ids)], 'followed_at' => now()->subDays(12 * $n + 3),
                ]);
            }
        }

        \App\Models\OrganizationCredential::firstOrCreate(['organization_id' => $orgId, 'title' => 'اعتماد هيئة تقويم التعليم'], [
            'issuer' => 'هيئة تقويم التعليم والتدريب', 'expires_at' => now()->addDays(45)->toDateString(), 'created_by' => $admin?->id,
        ]);

        // لقطة الإصدار المنشور (لشارات «منشورة/مسودة» والمقارنة والاستعادة).
        $log = OrganizationPublishLog::where('organization_id', $orgId)->where('action', 'published')->latest('id')->first();
        if ($log && empty($log->snapshot)) {
            $log->update(['snapshot' => app(\App\Services\OrgVersionService::class)->capture($organization), 'changes_summary' => 'النسخة الأولى من الملف العام']);
        }
    }

    /* ------------------------------------------------------------------ */
    /* M07 الإعلانات الذكية                                                  */
    /* ------------------------------------------------------------------ */

    private function seedCampaigns(Organization $organization): void
    {
        if (AdsCampaign::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $admin = User::where('organization_id', $organization->id)
            ->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))
            ->first();

        $branchIds = Branch::where('organization_id', $organization->id)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        // حملات بصيغة المعالج: غير المسودة لها باقة (ومنها مواضع الظهور) وفترة ≤ max_days واستهداف ومحتوى.
        // لا دفع مُدّعى: الأسعار قرار معلّق، فالحالة الصادقة «طُلب الدفع للموافقة» (payment_requested_at) بلا مبلغ ولا فاتورة.
        $year = \App\Models\AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->first();
        $geo = \App\Services\CampaignService::geography($organization);
        $branches = Branch::where('organization_id', $organization->id)->orderBy('sort')->orderBy('id')->get()->keyBy('id');
        $place = function (int $branchId) use ($geo, $branches): array {
            $address = (string) $branches->get($branchId)?->address;
            $gov = collect(array_keys($geo))->first(fn ($g) => $address !== '' && mb_strpos($address, (string) $g) !== false) ?? array_key_first($geo);
            $areas = $gov !== null ? ($geo[$gov] ?? []) : [];
            $area = collect($areas)->keys()->first(fn ($a) => collect($areas[$a])->contains(fn ($n) => mb_strpos($address, (string) $n) !== false))
                ?? array_key_first($areas);

            return ['governorate' => $gov, 'area' => $area, 'neighborhoods' => []];
        };
        $live = fn (int $branchId, string $outcome, array $stages, string $package, int $from, int $to) => [
            ...$place($branchId), 'branch_id' => $branchId, 'academic_year_id' => $year?->id, 'outcome' => $outcome,
            'cta' => config('schoolfinder.campaigns.outcomes.'.$outcome.'.cta'), 'stages' => $stages, 'curricula' => [],
            'package' => $package, 'start_at' => now()->addDays($from)->toDateString(), 'end_at' => now()->addDays($to)->toDateString(),
            'payment_requested_at' => now()->addDays($from - 1), 'payment_requested_by' => $admin?->id, 'budget' => null,
        ];

        $rows = [
            [
                'name' => 'التسجيل المبكر 2027',
                'objective' => 'enrollment',
                'status' => 'active',
                'channels' => ['schoolfinder'],
                'target_grades' => ['الأول الابتدائي', 'الأول المتوسط'],
                'target_branches' => $branchIds,
                'currency' => 'SAR',
                'goal_leads' => 120,
                'launched_at' => now()->subDays(3),
                'headline' => 'التسجيل المبكر مفتوح الآن',
                'body' => 'ابدأ طلب التقديم للعام الدراسي الجديد واحجز مقعدًا مبكرًا.',
                'notes' => 'فترة التسجيل المبكر للعام الدراسي الجديد — باقات خصم للأخوة.',
                ...$live($branchIds[0], 'application', ['primary', 'prep'], 'growth', -3, 3),
            ],
            [
                'name' => 'جولة أولياء الأمور',
                'objective' => 'events',
                'status' => 'paused',
                'channels' => ['schoolfinder'],
                'target_grades' => ['الثالث المتوسط', 'الأول الثانوي'],
                'target_branches' => [$branchIds[0]],
                'currency' => 'SAR',
                'goal_leads' => 40,
                'launched_at' => now()->subDays(2),
                'headline' => 'جولة أولياء الأمور في المدرسة',
                'body' => 'سجّل حضورك في جولة التعريف بالمرافق والبرامج.',
                'notes' => 'دعوات لزيارة المدرسة خلال أيام الجولة — أُوقفت مؤقتاً بانتظار تأكيد المواعيد.',
                ...$live($branchIds[0], 'event', ['prep', 'secondary'], 'starter', -2, 4),
            ],
            [
                'name' => 'حملة المعرض التعليمي',
                'objective' => 'awareness',
                'status' => 'draft',
                'channels' => [],
                'target_grades' => ['الأول الابتدائي', 'الثاني الابتدائي', 'الثالث المتوسط'],
                'target_branches' => $branchIds,
                'currency' => 'SAR',
                'goal_leads' => 60,
                'notes' => 'مسودة — تكتمل بعد اعتماد موعد المعرض.',
            ],
            [
                'name' => 'تكثيف الحجوزات 2026',
                'objective' => 'leads',
                'status' => 'ended',
                'channels' => ['schoolfinder'],
                'target_grades' => ['الأول الابتدائي'],
                'target_branches' => [$branchIds[1] ?? $branchIds[0]],
                'currency' => 'SAR',
                'goal_leads' => 80,
                'launched_at' => now()->subDays(45),
                'ended_at' => now()->subDays(38),
                'headline' => 'احجز زيارة للفرع',
                'body' => 'تعرّف على الفرع والبرامج قبل بدء التقديم.',
                'notes' => 'انتهت — النتائج تنعكس في التقارير عبر الإسناد اليدوي.',
                ...$live($branchIds[1] ?? $branchIds[0], 'visit', ['primary'], 'starter', -45, -39),
            ],
        ];

        foreach ($rows as $i => $row) {
            $campaign = AdsCampaign::create([...$row, 'organization_id' => $organization->id, 'created_by' => $admin?->id, 'sort' => $i + 1]);

            if ($admin) {
                $audit = app(\App\Services\AuditLogService::class);
                $audit->log(
                    'campaign.created',
                    'M07',
                    $campaign->getMorphClass(),
                    $campaign->id,
                    null,
                    ['name' => $campaign->name, 'objective' => $campaign->objective],
                    $admin->id,
                    $organization->id,
                );

                if ($campaign->status === 'active' || $campaign->status === 'paused' || $campaign->status === 'ended') {
                    $audit->log(
                        'campaign.launched',
                        'M07',
                        $campaign->getMorphClass(),
                        $campaign->id,
                        ['status' => 'draft'],
                        ['status' => $campaign->status === 'ended' ? 'active' : $campaign->status],
                        $admin->id,
                        $organization->id,
                    );
                }
            }
        }

        // الإسناد اليدوي — يُنسب بعض العملاء الحقيقيين إلى الحملات.
        $active = AdsCampaign::where('organization_id', $organization->id)->where('status', 'active')->first();
        $paused = AdsCampaign::where('organization_id', $organization->id)->where('status', 'paused')->first();

        $attributions = [
            [$active, 4],
            [$paused, 1],
        ];

        foreach ($attributions as [$campaign, $count]) {
            if ($campaign === null) {
                continue;
            }

            $leads = Opportunity::where('organization_id', $organization->id)
                ->whereNull('campaign_id')
                ->limit($count)
                ->get();

            foreach ($leads as $lead) {
                $lead->update(['campaign_id' => $campaign->id, 'updated_by' => $admin?->id]);
            }

            if ($admin && $leads->isNotEmpty()) {
                app(\App\Services\AuditLogService::class)->log(
                    'campaign.attributed',
                    'M07',
                    $campaign->getMorphClass(),
                    $campaign->id,
                    null,
                    ['count' => $leads->count(), 'opportunity_ids' => $leads->pluck('id')->all()],
                    $admin->id,
                    $organization->id,
                );
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* الفريق والصلاحيات M09                                                 */
    /* ------------------------------------------------------------------ */

    /**
     * M07 (تصاميم 38–44) — حملات بصيغة المعالج (باقة · فترة · استهداف · محتوى) للعرض المحلي فقط.
     * لا تُزرع في الاختبارات حتى لا تغيّر حسابات السعة والعدّادات فيها. لا مبالغ: السعر قرار معلّق.
     */
    private function seedM07WizardCampaigns(Organization $organization): void
    {
        if (app()->runningUnitTests() || AdsCampaign::where('organization_id', $organization->id)->where('name', 'أيام التسجيل المفتوحة')->exists()) {
            return;
        }

        $admin = User::where('organization_id', $organization->id)->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->first();
        $branch = Branch::where('organization_id', $organization->id)->orderBy('id')->first();
        $year = \App\Models\AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->first();
        if (! $branch || ! $year) {
            return;
        }

        // الموقع من جغرافيا دولة المؤسسة ومدينة الفرع (لا مدينة من دولة أخرى).
        $geoFor = function (Branch $branch) use ($organization): array {
            $geo = \App\Services\CampaignService::geography($organization);
            $address = (string) $branch->address;
            $gov = collect(array_keys($geo))->first(fn ($g) => $address !== '' && mb_strpos($address, (string) $g) !== false) ?? array_key_first($geo);
            $areas = $gov !== null ? ($geo[$gov] ?? []) : [];
            $area = collect($areas)->keys()->first(fn ($a) => collect($areas[$a])->contains(fn ($n) => mb_strpos($address, (string) $n) !== false))
                ?? array_key_first($areas);

            return ['governorate' => $gov, 'area' => $area, 'neighborhoods' => $area ? array_slice($areas[$area], 0, 3) : []];
        };
        $base = [
            'organization_id' => $organization->id, 'created_by' => $admin?->id, 'objective' => 'leads', 'outcome' => 'visit',
            'branch_id' => $branch->id, 'target_branches' => [$branch->id], 'academic_year_id' => $year->id,
            ...$geoFor($branch),
            'stages' => ['kg'], 'curricula' => ['languages'], 'cta' => 'book_visit', 'channels' => ['schoolfinder'], 'currency' => 'EGP',
            'headline' => 'احجز مكان طفلك في KG', 'body' => 'تعرف على الفرع والبرامج واحجز زيارة قبل بدء التقديم.',
        ];
        $d = fn (int $n) => now()->addDays($n)->toDateString();

        $rows = [
            ['name' => 'أيام التسجيل المفتوحة', 'status' => 'active', 'package' => 'pro', 'start_at' => $d(-5), 'end_at' => $d(1), 'launched_at' => now()->subDays(5), 'payment_requested_at' => now()->subDays(6), 'payment_requested_by' => $admin?->id],
            ['name' => 'رياض الأطفال — خريف '.now()->year, 'status' => 'active', 'package' => 'growth', 'start_at' => $d(-3), 'end_at' => $d(3), 'launched_at' => now()->subDays(3), 'payment_requested_at' => now()->subDays(4), 'payment_requested_by' => $admin?->id],
            ['name' => 'الانتقال من مدرسة أخرى', 'status' => 'paused', 'package' => 'starter', 'stages' => ['primary'], 'outcome' => 'inquiry', 'cta' => 'send_inquiry', 'start_at' => $d(-2), 'end_at' => $d(4), 'launched_at' => now()->subDays(2), 'payment_requested_at' => now()->subDays(3), 'payment_requested_by' => $admin?->id],
            ['name' => 'حملة الإعدادي — مسودة', 'status' => 'draft', 'stages' => ['prep'], 'headline' => null, 'body' => null],
            ['name' => 'عرض المقاعد الأخيرة', 'status' => 'ended', 'package' => 'starter', 'start_at' => $d(-30), 'end_at' => $d(-24), 'launched_at' => now()->subDays(30), 'ended_at' => now()->subDays(23), 'payment_requested_at' => now()->subDays(31), 'payment_requested_by' => $admin?->id],
        ];

        foreach ($rows as $row) {
            AdsCampaign::create([...$base, ...$row]);
        }
    }

    protected function seedTeam(Organization $organization): void
    {
        $service = app(\App\Services\TeamService::class);
        $admin = User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();

        // أدوار مخصصة داخل المؤسسة (استنساخ idempotent عبر TeamService).
        $roles = [
            ['name' => 'منسق القبول', 'key' => 'acceptance-coordinator', 'description' => 'إدارة طلبات القبول والمقابلات.'],
            ['name' => 'مشرف فرع', 'key' => 'branch-supervisor', 'description' => 'مراقبة نشاط فرع واحد فقط.'],
        ];

        $createdRoles = collect();
        foreach ($roles as $attrs) {
            if (Role::where('organization_id', $organization->id)->where('key', $attrs['key'])->exists()) {
                $createdRoles->put($attrs['key'], Role::where('organization_id', $organization->id)->where('key', $attrs['key'])->first());
                continue;
            }

            $createdRoles->put($attrs['key'], $service->createRole($admin, $attrs));
        }

        // صلاحيات مثال للدور «منسق القبول».
        $service->syncRolePermissions(
            $admin,
            $createdRoles->get('acceptance-coordinator'),
            ['m02.screen', 'm02.record', 'm04.screen', 'm04.record', 'm03.screen', 'm03.record', 'm01.screen', 'm09.screen']
        );

        // أعضاء إضافيون.
        $members = [
            ['name' => 'منسقة التسجيل', 'email' => 'registrar@example.test'],
            ['name' => 'مشرف الفرع — النخيل', 'email' => 'branch-nk@example.test'],
        ];

        $createdMembers = collect();
        foreach ($members as $attrs) {
            $existing = User::where('email', $attrs['email'])->first();
            if ($existing) {
                $createdMembers->put($attrs['email'], $existing);
                continue;
            }

            // `NewMember` لا `User`: كلمة المرور المولَّدة تُعاد مرة
            // واحدة ولا تُحفظ. البذور تحتاج الصفّ فقط، فتُؤخذ
            // وتُطرح الكلمة — لا تُسجَّل ولا تُطبع.
            $createdMembers->put($attrs['email'], $service->createMember($admin, $attrs)->user);
        }

        // تعيينات نطاق الوصول.
        $nk = Branch::where('organization_id', $organization->id)->where('code', 'NK')->value('id');

        $assignments = [
            // S-1: «كل الفروع» إشارة صريحة (all_branches)، لا قائمة فارغة.
            ['user' => $createdMembers->get('registrar@example.test'), 'role' => $createdRoles->get('acceptance-coordinator'), 'all_branches' => true, 'branches' => []],
            ['user' => $createdMembers->get('branch-nk@example.test'), 'role' => $createdRoles->get('branch-supervisor'), 'all_branches' => false, 'branches' => [$nk => 1]],
        ];

        foreach ($assignments as $attrs) {
            $exists = RoleUser::where('organization_id', $organization->id)
                ->where('user_id', $attrs['user']->id)
                ->where('role_id', $attrs['role']->id)
                ->exists();

            if (! $exists) {
                $service->storeScope($admin, [
                    'user_id' => $attrs['user']->id,
                    'role_id' => $attrs['role']->id,
                    'all_branches' => $attrs['all_branches'],
                    'branches' => $attrs['branches'],
                ]);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* الاشتراك والفوترة M10                                                */
    /* ------------------------------------------------------------------ */

    protected function seedSubscription(Organization $organization): void
    {
        $billing = app(\App\Services\BillingService::class);

        // خطط عامة (is_global) — للقراءة فقط من جميع المؤسسات.
        $globalPlans = [
            [
                'key' => 'starter', 'name' => 'البداية', 'sort' => 10,
                'description' => 'خطة البداية للمؤسسات الصغيرة.',
                'price_monthly' => 0, 'price_annual' => 0,
                'max_users' => 3, 'max_branches' => 1,
                'max_leads' => 500, 'max_visits' => 300,
                'max_applications' => 200, 'max_seats' => 100, 'max_campaigns' => 3,
                'storage_mb' => '1 GB',
                'features' => ['عضو واحد نشط', 'فرع واحد', 'تقارير أساسية'],
            ],
            [
                'key' => 'professional', 'name' => 'الاحترافية', 'sort' => 20,
                'description' => 'الخطة الأكثر استخداماً للمدارس النشطة.',
                'price_monthly' => 1499, 'price_annual' => 14990,
                'max_users' => 10, 'max_branches' => 5,
                'max_leads' => 5000, 'max_visits' => 3000,
                'max_applications' => 2000, 'max_seats' => 1000, 'max_campaigns' => 20,
                'storage_mb' => '10 GB',
                'features' => ['10 مستخدمين', 'خمسة فروع', 'إعلانات ذكية', 'تقارير متقدمة'],
            ],
            [
                'key' => 'enterprise', 'name' => 'المؤسسات', 'sort' => 30,
                'description' => 'سقوف غير محدودة لمجموعات التعليم الكبرى.',
                'price_monthly' => 3999, 'price_annual' => 39990,
                'max_users' => null, 'max_branches' => null,
                'max_leads' => null, 'max_visits' => null,
                'max_applications' => null, 'max_seats' => null, 'max_campaigns' => null,
                'storage_mb' => '50 GB',
                'features' => ['مستخدمون غير محدودين', 'فروع غير محدودة', 'خدمة أولوية', 'واجهة برمجية مخصصة'],
            ],
        ];

        foreach ($globalPlans as $attrs) {
            SubscriptionPlan::firstOrCreate(
                ['key' => $attrs['key'], 'is_global' => true],
                array_merge([
                    'name' => $attrs['name'],
                    'description' => $attrs['description'],
                    'price_monthly' => $attrs['price_monthly'],
                    'price_annual' => $attrs['price_annual'],
                    'currency' => 'EGP',
                    'is_active' => true,
                    'organization_id' => null,
                    'features' => $attrs['features'],
                ], collect($attrs)->only(['max_users', 'max_branches', 'max_leads', 'max_visits', 'max_applications', 'max_seats', 'max_campaigns'])->all(), ['storage_mb' => $attrs['storage_mb'], 'sort' => $attrs['sort']])
            );
        }

        if (Subscription::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $admin = User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
        $professional = SubscriptionPlan::where('key', 'professional')->firstOrFail();

        // اشتراك فعّال + فاتورة معلّقة (يُنشئهما BillingService مع توثيق تدقيق تلقائي).
        $billing->subscribe($admin, $professional, [
            'period' => 'monthly',
            'auto_renew' => true,
        ]);

        // فاتورة سابقة مسدَّدة للتاريخ.
        if (! Invoice::where('organization_id', $organization->id)->where('status', 'paid')->exists()) {
            Invoice::create([
                'organization_id' => $organization->id,
                'subscription_id' => Subscription::where('organization_id', $organization->id)->latest('id')->value('id'),
                'number' => 'INV-DEMO-0001',
                'status' => 'paid',
                'amount' => 1499,
                'currency' => 'EGP',
                'description' => $professional->name.' — '.($professional->name),
                'issued_at' => now()->subDays(35),
                'due_at' => now()->subDays(21),
                'paid_at' => now()->subDays(30),
            ]);
        }

        // وسائل دفع للتوضيح: افتراضية بالريال، وأخرى بالجنيه المصري لاختبار العملات.
        if (! PaymentMethod::where('organization_id', $organization->id)->exists()) {
            $billing->createMethod($admin, [
                'provider' => 'card',
                'label' => 'البنك الأهلي',
                'holder_name' => 'SF School Finder',
                'masked' => '•••• 1234',
                'is_default' => true,
            ]);

            $billing->createMethod($admin, [
                'provider' => 'bank',
                'label' => 'بنك مصر',
                'currency' => 'EGP',
                'holder_name' => 'SF School Finder',
                'masked' => '•••• 5678',
                'is_default' => false,
            ]);
        }
    }

    /* ------------------------------------------------------------------ */
    /* الإعدادات M11                                                        */
    /* ------------------------------------------------------------------ */

    protected function seedSettings(Organization $organization): void
    {
        // قيم توضيحية معتمدة للتجربة — باقي القيم تبقى على الافتراضية المعلّقة للاعتماد.
        $custom = [
            's01' => ['working_hours' => '06:30-14:30'],
            's02' => ['channel_inapp' => true, 'daily_digest' => true],
            's03' => ['lead_hold_max_hours' => 480, 'first_response_hours' => 2],
            's06' => ['late_payment_grace_days' => 10],
            's10' => ['retain_audit_months' => 18],
            's11' => ['session_timeout_min' => 45],
        ];

        $defaults = [
            's01' => ['working_hours' => '07:00-15:00'],
            's02' => ['channel_inapp' => false, 'daily_digest' => false],
            's03' => ['lead_hold_max_hours' => 720, 'first_response_hours' => 4],
            's06' => ['late_payment_grace_days' => 7],
            's10' => ['retain_audit_months' => 12],
            's11' => ['session_timeout_min' => 30],
        ];

        foreach ($custom as $group => $rows) {
            foreach ($rows as $key => $value) {
                OrganizationSetting::firstOrCreate(
                    ['organization_id' => $organization->id, 'key' => $key],
                    [
                        'group' => $group,
                        'value' => $value,
                        'is_default' => $value === ($defaults[$group][$key] ?? null),
                    ]
                );
            }
        }

        // خطوط الجاهزية S12 — الشاشة لا تُفرغ أبداً حتى قبل التشغيل.
        if (ReadinessStep::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $steps = [
            ['code' => 'R01', 'category' => 'technical', 'sort' => 1, 'title' => 'تهيئة بيئة الاستضافة والنطاق', 'description' => 'DOMAIN/ENV — إعداد الخادم والإصدارات.', 'status' => 'done', 'done_at' => now()->subDays(6)],
            ['code' => 'R02', 'category' => 'technical', 'sort' => 2, 'title' => 'تفعيل النطاق وشهادة SSL', 'description' => 'ربط النطاق الرئيسي وتمكين HTTPS.', 'status' => 'pending'],
            ['code' => 'R03', 'category' => 'technical', 'sort' => 3, 'title' => 'إعداد خادم البريد والإرسال', 'description' => 'إعداد SMTP/API وقوالب الإرسال.', 'status' => 'pending'],
            ['code' => 'R04', 'category' => 'accreditation', 'sort' => 4, 'title' => 'تدوين رقم الترخيص في الملف المؤسسي', 'description' => 'إدخال رقم الترخيص وبيانات الاعتماد الأساسية.', 'status' => 'in_progress'],
            ['code' => 'R05', 'category' => 'accreditation', 'sort' => 5, 'title' => 'رفع الاعتماديات والوثائق الرسمية', 'description' => 'رفع شهادات الترخيص والاعتمادات.', 'status' => 'pending'],
            ['code' => 'R06', 'category' => 'accreditation', 'sort' => 6, 'title' => 'مراجعة سياسة الخصوصية والموافقات', 'description' => 'الموافقة على سياسة البيانات قبل التشغيل.', 'status' => 'pending'],
            ['code' => 'R07', 'category' => 'operations', 'sort' => 7, 'title' => 'مراجعة قواعد التشغيل في الإعدادات', 'description' => 'مراجعة مجموعات S01–S11 واعتماد القيم.', 'status' => 'in_progress'],
            ['code' => 'R08', 'category' => 'operations', 'sort' => 8, 'title' => 'دعوة فريق العمل وتعيين الأدوار', 'description' => 'إضافة الأعضاء ونطاقات الوصول.', 'status' => 'pending'],
            ['code' => 'R09', 'category' => 'operations', 'sort' => 9, 'title' => 'نقل بيانات المؤسسة التاريخية', 'description' => 'استيراد المسارات والطلبات السابقة.', 'status' => 'pending'],
            ['code' => 'R10', 'category' => 'operations', 'sort' => 10, 'title' => 'اختبار خريطة التشغيل بالمستخدم الفعلي', 'description' => 'تسجيل أول سيناريو تشغيل فعلي.', 'status' => 'pending'],
        ];

        foreach ($steps as $attrs) {
            ReadinessStep::create([
                'organization_id' => $organization->id,
                'code' => $attrs['code'],
                'category' => $attrs['category'],
                'title' => $attrs['title'],
                'description' => $attrs['description'],
                'status' => $attrs['status'],
                'done_at' => $attrs['done_at'] ?? null,
                'sort' => $attrs['sort'],
            ]);
        }
    }

    /**
     * m01m02 — بيانات عرض محلية لشاشات المهام والمكالمات والملاحظات (لوحة التصميم ص 1–2، 7–11، 69).
     * لا تعمل داخل الاختبارات حتى لا تغيّر أساس أعدادها. تُكتب مباشرة كسجلات عادية (لا تدقيق مخترَع).
     */
    private function seedM01M02Demo(Organization $organization): void
    {
        if (app()->runningUnitTests() || \App\Models\OpportunityTask::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $leads = Opportunity::where('organization_id', $organization->id)->where('outcome', 'open')
            ->whereNotNull('assigned_to')->orderBy('id')->get();
        $titles = ['مكالمة متابعة', 'إرسال دليل الرسوم', 'تأكيد موعد الزيارة', 'متابعة المستندات', 'الرد على استفسار'];
        $dues = [now()->subDays(2), now()->subHours(5), now()->addHours(3), now()->addDays(3), now()->addDays(12)];

        foreach ($leads->take(5)->values() as $i => $lead) {
            \App\Models\OpportunityTask::create([
                'organization_id' => $organization->id, 'opportunity_id' => $lead->id, 'title' => $titles[$i],
                'due_at' => $dues[$i], 'status' => $i === 2 ? 'in_progress' : 'open',
                'started_at' => $i === 2 ? now()->subHour() : null,
                'assigned_to' => $lead->assigned_to, 'created_by' => $lead->assigned_to,
            ]);
            if ($i < 2) {
                \App\Models\OpportunityTask::create([
                    'organization_id' => $organization->id, 'opportunity_id' => $lead->id, 'title' => 'حجز موعد الزيارة',
                    'due_at' => now()->subDays(4), 'status' => 'done', 'completed_at' => now()->subDays(4),
                    'result' => 'حُجزت زيارة مدرسية', 'assigned_to' => $lead->assigned_to, 'created_by' => $lead->assigned_to,
                ]);
            }
        }

        foreach ($leads->take(3) as $i => $lead) {
            \App\Models\OpportunityCall::create([
                'organization_id' => $organization->id, 'opportunity_id' => $lead->id, 'direction' => 'out',
                'connected' => $i !== 1, 'duration_minutes' => $i !== 1 ? 4 + $i : null,
                'summary' => $i !== 1 ? 'طلبت زيارة للتعرف على المرافق' : null,
                'called_at' => now()->subDays($i + 1)->setTime(14, 10), 'created_by' => $lead->assigned_to,
            ]);
            \App\Models\OpportunityNote::create([
                'organization_id' => $organization->id, 'opportunity_id' => $lead->id,
                'body' => 'تسأل عن المواصلات ورسوم الأخوة.', 'created_by' => $lead->assigned_to,
            ]);
        }
    }

    private function seedM05Design(Organization $organization): void
    {
        (new M05DemoSeeder)->run($organization);
    }

    /**
     * M08 — تقريران محفوظان توضيحيان (إعداد لا نتائج): واحد خاص وآخر مشترك مع الفريق.
     */
    private function seedM08SavedReports(Organization $organization, User $admin): void
    {
        foreach ([
            ['name' => 'أداء المصادر — آخر 30 يومًا', 'tab' => 'sources', 'visibility' => 'team', 'filters' => ['branch' => null, 'campaign' => null, 'year' => null, 'period' => 'last_30', 'from' => null, 'to' => null]],
            ['name' => 'مسار التحويل — هذا العام', 'tab' => 'funnel', 'visibility' => 'private', 'filters' => ['branch' => null, 'campaign' => null, 'year' => null, 'period' => 'this_year', 'from' => null, 'to' => null]],
        ] as $report) {
            \App\Models\SavedReport::firstOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $admin->id, 'name' => $report['name']],
                $report,
            );
        }
    }

    /**
     * حالات تظهر في الشاشات محلياً: دعوة معلقة، عضو معلق بقي له عمل مفتوح، ومعاملة سداد مسجّلة بمرجعها
     * للفاتورة التوضيحية المدفوعة. كل شيء عبر الخدمات (قواعدها وتدقيقها)، وبمعرّفات «تجريبية» صريحة.
     */
    protected function seedM09M10Demo(Organization $organization): void
    {
        // حالات توضيحية للتشغيل المحلي فقط: اختبارات المشروع تبني على البذرة الأساسية كما هي.
        if (app()->environment('testing')) {
            return;
        }

        $admin = User::where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->firstOrFail();
        $nk = Branch::where('organization_id', $organization->id)->where('code', 'NK')->value('id');
        $coordinator = Role::where('organization_id', $organization->id)->where('key', 'acceptance-coordinator')->first();
        $supervisor = Role::where('organization_id', $organization->id)->where('key', 'branch-supervisor')->first();

        if ($coordinator && ! \App\Models\TeamInvitation::where('organization_id', $organization->id)->exists()) {
            app(\App\Services\Team\InvitationService::class)->invite($admin, [
                'name' => 'عضو مدعو (تجريبي)',
                'email' => 'invited.demo@example.test',
                'role_id' => $coordinator->id,
                'all_branches' => false,
                'branches' => [$nk],
            ]); // الرابط لا يُحفظ ولا يُطبع: الدعوة التوضيحية لا تُقبل محلياً إلا بإعادة الإرسال.
        }

        if ($supervisor && ! User::where('email', 'suspended.demo@example.test')->exists()) {
            $member = app(\App\Services\TeamService::class)->createMember($admin, ['name' => 'عضو معلق (تجريبي)', 'email' => 'suspended.demo@example.test'])->user;
            app(\App\Services\TeamService::class)->storeScope($admin, ['user_id' => $member->id, 'role_id' => $supervisor->id, 'all_branches' => false, 'branches' => [$nk => 1]]);

            app(\App\Services\Team\MemberLifecycleService::class)->suspend($admin, $member, 'إجازة طويلة (تجريبي)');
        }

        $paid = Invoice::where('organization_id', $organization->id)->where('number', 'INV-DEMO-0001')->first();
        if ($paid && ! \App\Models\PaymentTransaction::where('invoice_id', $paid->id)->exists()) {
            \App\Models\PaymentTransaction::create([
                'organization_id' => $organization->id,
                'invoice_id' => $paid->id,
                'provider' => 'manual',
                'external_id' => 'DEMO-BANK-0001',
                'status' => 'confirmed',
                'amount' => $paid->amount,
                'currency' => $paid->currency,
                'description' => 'سداد تحويل بنكي (تجريبي)',
                'recorded_by' => $admin->id,
                'occurred_at' => $paid->paid_at,
                'confirmed_at' => $paid->paid_at,
            ]);
        }
    }

    /**
     * M12 (ص 80): تشغيل فحص واحد محفوظ حتى لا تبدأ الشاشة فارغة محليًا. النتيجة محسوبة فعليًا من
     * إعدادات المؤسسة التجريبية عبر ReadinessService (لا أرقام مكتوبة يدويًا). يُتخطى في الاختبارات.
     */
    private function seedM12PreflightDemo(Organization $organization): void
    {
        if (app()->runningUnitTests() || \App\Models\ReadinessPreflightRun::where('organization_id', $organization->id)->exists()) {
            return;
        }
        $admin = User::where('organization_id', $organization->id)->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->first();
        if ($admin) {
            app(\App\Services\Readiness\ReadinessService::class)->run($admin);
        }
    }

    private function seedM12CommsDemo(Organization $organization): void
    {
        if (MessageTemplate::where('organization_id', $organization->id)->where('name', 'تأكيد حجز زيارة')->exists()) {
            return;
        }

        $admin = User::where('organization_id', $organization->id)->where('email', env('SF_ADMIN_EMAIL', 'admin@example.test'))->first();

        $created = [];
        foreach ([
            ['name' => 'تأكيد حجز زيارة', 'scenario' => 'general', 'channel' => 'whatsapp', 'subject' => null,
                'body' => 'أهلًا {{اسم_ولي_الأمر}}، تم تأكيد زيارتكم لفرع {{الفرع}} يوم {{تاريخ_الزيارة}} الساعة {{وقت_الزيارة}}. للتعديل أو الإلغاء يمكنكم الرد على هذه الرسالة.'],
            ['name' => 'تأكيد حجز زيارة', 'scenario' => 'general', 'channel' => 'email', 'subject' => 'تأكيد زيارة {{اسم_المؤسسة}}',
                'body' => 'أهلًا {{اسم_ولي_الأمر}}، تم تأكيد زيارتكم لفرع {{الفرع}} يوم {{تاريخ_الزيارة}} الساعة {{وقت_الزيارة}}.'],
            ['name' => 'تذكير قبل الموعد', 'scenario' => 'visit_reminder', 'channel' => 'whatsapp', 'subject' => null,
                'body' => 'تذكير: موعد زيارة {{اسم_الطفل}} اليوم الساعة {{وقت_الزيارة}}.'],
        ] as $tpl) {
            $created[] = MessageTemplate::create($tpl + [
                'organization_id' => $organization->id,
                'is_active' => true,
                'is_approved' => true,
                'approved_by' => $admin?->id,
                'approved_at' => now()->subDays(3),
                'created_by' => $admin?->name,
            ]);
        }

        // سجلات مسجَّلة يدويًا (لا موفر متصل) — حالات وأسباب فشل مختلفة لإظهار الملخص.
        $opportunities = Opportunity::where('organization_id', $organization->id)->orderBy('id')->take(4)->get();
        foreach ($opportunities as $i => $opportunity) {
            $status = ['delivered', 'accepted', 'failed', 'failed'][$i];
            DeliveryLog::create([
                'organization_id' => $organization->id,
                'template_id' => $created[$i % 3]->id,
                'opportunity_id' => $opportunity->id,
                'channel' => $created[$i % 3]->channel,
                'recipient' => $opportunity->phone ?: ($opportunity->email ?: '—'),
                'direction' => 'out',
                'sent_by' => $admin?->id,
                'transport' => 'manual',
                'status' => $status,
                'sent_at' => now()->subMinutes(40 * ($i + 1)),
                'delivered_at' => $status === 'delivered' ? now()->subMinutes(35 * ($i + 1)) : null,
                'error' => $status === 'failed' ? 'سُجّل الفشل يدويًا' : null,
                'failure_reason' => $status === 'failed' ? ($i === 2 ? 'channel_disabled' : 'outside_window') : null,
            ]);
        }
    }
}
