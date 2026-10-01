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
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * بيانات توضيحية (Demo) للوحة المؤسسة.
 * لا تمثّل أرقاماً من الإنتاج؛ الأرقام في المرجع بيان توضيحي.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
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
        $this->seedVisits($organization);
        $this->seedCapacities($organization);
        $this->seedFees($organization);
        $this->seedComms($organization);
        $this->seedOrgProfile($organization);
        $this->seedCampaigns($organization);
        $this->seedTeam($organization);
        $this->seedSubscription($organization);
        $this->seedSettings($organization);

        $this->command?->info(sprintf(
            'حساب تجريبي: %s (كلمة المرور من .env: SF_ADMIN_PASSWORD)',
            env('SF_ADMIN_EMAIL', 'admin@example.test')
        ));
        $this->command?->info(sprintf(
            'حساب محدود الصلاحية: %s',
            env('SF_LIMITED_EMAIL', 'admissions@example.test')
        ));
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

            $conversations = random_int(1, 3);
            foreach (range(1, $conversations) as $c) {
                Inquiry::create([
                    'organization_id' => $organization->id,
                    'opportunity_id' => $opportunity->id,
                    'channel' => collect(config('schoolfinder.opportunity.channels'))->random(),
                    'direction' => $c % 2 === 0 ? 'out' : 'in',
                    'status' => collect(config('schoolfinder.opportunity.inquiry_statuses'))->random(),
                    'content' => $c === 1
                        ? 'استفسار عن التسجيل للعام ' . $year->name . ' ورسوم القبول والتسجيل.'
                        : ($c === 2
                            ? 'تم الرد على الاستفسار وتأكيد موعد الزيارة للتعرف على المرافق.'
                            : 'متابعة بعد الزيارة: هل اتخذتم قرار التسجيل؟'),
                    'sent_by' => $c % 2 === 0 ? $users[array_rand($users)] : null,
                    'sent_at' => $now->addDays($c),
                    'created_at' => $now->addDays($c),
                    'updated_at' => $now->addDays($c),
                ]);
            }
        }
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

            ApplicationDocument::create([
                'organization_id' => $organization->id,
                'application_id' => $application->id,
                'key' => $doc['key'],
                'name' => $doc['name'],
                'required' => $doc['required'],
                'status' => $status,
                'submitted_at' => in_array($status, ['submitted', 'approved'], true) ? now()->subDays(rand(1, 20)) : null,
                'approved_at' => $status === 'approved' ? now()->subDays(rand(1, 10)) : null,
            ]);
        }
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
                    ? $today->copy()->setTime($index + 9, 0)
                    : $today->copy()->addDays(rand(1, 6))->setTime(rand(9, 15), 0),
                default => $today->copy()->addDays(rand(1, 6))->setTime(rand(9, 15), 0),
            };

            Visit::create([
                'organization_id' => $organization->id,
                'opportunity_id' => $opportunity->id,
                'branch_id' => $opportunity->branch_id,
                'scheduled_at' => $scheduledAt,
                'duration_minutes' => (int) config('schoolfinder.admissions.visit_duration_minutes', 45),
                'location' => collect(['مبنى الإدارة', 'مبنى الروضة والابتدائي', 'القاعة الرئيسية'])->random(),
                'responsible_id' => $users[array_rand($users)],
                'status' => $status,
                'result' => $status === 'completed' ? (rand(0, 3) === 0 ? 'no_show' : 'attended') : 'pending',
                'cancel_reason' => $status === 'cancelled' ? 'اعتذار ولي الأمر عن الموعد' : null,
                'notes' => $status === 'completed' ? 'انطباع إيجابي؛ تمت جولة على المرافق وعرض الأقسام.' : null,
            ]);
        }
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

        $rows = [
            [
                'name' => 'التسجيل المبكر 2027',
                'objective' => 'enrollment',
                'status' => 'active',
                'channels' => ['google', 'meta', 'whatsapp'],
                'target_grades' => ['الأول الابتدائي', 'الأول المتوسط'],
                'target_branches' => $branchIds,
                'budget' => 45000.00,
                'currency' => 'SAR',
                'start_at' => now()->subDays(10)->toDateString(),
                'end_at' => now()->addDays(20)->toDateString(),
                'goal_leads' => 120,
                'launched_at' => now()->subDays(10),
                'notes' => 'فترة التسجيل المبكر للعام الدراسي الجديد — باقات خصم للأخوة.',
            ],
            [
                'name' => 'جولة أولياء الأمور',
                'objective' => 'events',
                'status' => 'paused',
                'channels' => ['whatsapp', 'sms'],
                'target_grades' => ['الثالث المتوسط', 'الأول الثانوي'],
                'target_branches' => [$branchIds[0]],
                'budget' => 8000.00,
                'currency' => 'SAR',
                'start_at' => now()->toDateString(),
                'end_at' => now()->addDays(14)->toDateString(),
                'goal_leads' => 40,
                'launched_at' => now()->subDays(2),
                'notes' => 'دعوات لزيارة المدرسة خلال أيام الجولة — أُوقفت مؤقتاً بانتظار تأكيد المواعيد.',
            ],
            [
                'name' => 'حملة المعرض التعليمي',
                'objective' => 'awareness',
                'status' => 'draft',
                'channels' => ['radio', 'billboard', 'google'],
                'target_grades' => ['الأول الابتدائي', 'الثاني الابتدائي', 'الثالث المتوسط'],
                'target_branches' => $branchIds,
                'budget' => 20000.00,
                'currency' => 'SAR',
                'goal_leads' => 60,
                'notes' => 'مسودة — تكتمل بعد اعتماد موعد المعرض.',
            ],
            [
                'name' => 'تكثيف الحجوزات 2026',
                'objective' => 'leads',
                'status' => 'ended',
                'channels' => ['meta', 'google'],
                'target_grades' => ['الأول الابتدائي'],
                'target_branches' => [$branchIds[1]],
                'budget' => 15000.00,
                'currency' => 'SAR',
                'start_at' => now()->subDays(45)->toDateString(),
                'end_at' => now()->subDays(3)->toDateString(),
                'goal_leads' => 80,
                'launched_at' => now()->subDays(45),
                'ended_at' => now()->subDays(3),
                'notes' => 'انتهت — النتائج تنعكس في التقارير عبر الإسناد اليدوي.',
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
            ['user' => $createdMembers->get('registrar@example.test'), 'role' => $createdRoles->get('acceptance-coordinator'), 'branches' => []],
            ['user' => $createdMembers->get('branch-nk@example.test'), 'role' => $createdRoles->get('branch-supervisor'), 'branches' => [$nk => 1]],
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
                'key' => 'starter', 'name' => 'لينة Starter', 'sort' => 10,
                'description' => 'خطة البداية للمؤسسات الصغيرة.',
                'price_monthly' => 0, 'price_annual' => 0,
                'max_users' => 3, 'max_branches' => 1,
                'max_leads' => 500, 'max_visits' => 300,
                'max_applications' => 200, 'max_seats' => 100, 'max_campaigns' => 3,
                'storage_mb' => '1 GB',
                'features' => ['عضو واحد نشط', 'فرع واحد', 'تقارير أساسية'],
            ],
            [
                'key' => 'professional', 'name' => 'احترافية Professional', 'sort' => 20,
                'description' => 'الخطة الأكثر استخداماً للمدارس النشطة.',
                'price_monthly' => 1499, 'price_annual' => 14990,
                'max_users' => 10, 'max_branches' => 5,
                'max_leads' => 5000, 'max_visits' => 3000,
                'max_applications' => 2000, 'max_seats' => 1000, 'max_campaigns' => 20,
                'storage_mb' => '10 GB',
                'features' => ['10 مستخدمين', 'خمسة فروع', 'إعلانات ذكية', 'تقارير متقدمة'],
            ],
            [
                'key' => 'enterprise', 'name' => 'المؤسسات Enterprise', 'sort' => 30,
                'description' => 'سقوف غير محدودة لمجموعات التعليم الكبرى.',
                'price_monthly' => 3999, 'price_annual' => 39990,
                'max_users' => null, 'max_branches' => null,
                'max_leads' => null, 'max_visits' => null,
                'max_applications' => null, 'max_seats' => null, 'max_campaigns' => null,
                'storage_mb' => '50 GB',
                'features' => ['مستخدمون غير محدودين', 'فروع غير محدودة', 'خدمة أولوية', 'API مخصصة'],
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
}