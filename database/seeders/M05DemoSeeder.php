<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\DiscountRule;
use App\Models\FeeSchedule;
use App\Models\Organization;
use App\Models\User;
use App\Services\DiscountService;

/**
 * بيانات عرض M05 (لوحة التصميم ص 24–27) — محلية فقط حتى لا تكون الشاشات فارغة.
 * تُستدعى من DemoDataSeeder::seedM05Design(). لا تعمل مرتين (حارس على وجود إصدار رسوم).
 */
class M05DemoSeeder
{
    public function run(Organization $organization): void
    {
        if (FeeSchedule::where('organization_id', $organization->id)->exists()) {
            return;
        }

        $admin = User::where('organization_id', $organization->id)->orderBy('id')->first();
        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->first();
        $prevYear = AcademicYear::where('organization_id', $organization->id)->where('is_current', false)->orderByDesc('sort')->first();

        if (! $year || ! $admin) {
            return;
        }

        // تعديل سجلات قائمة (القائمون، قرارات القبول، أرقام التسجيل) للعرض المحلي فقط:
        // الاختبارات تزرع البيانات نفسها وتفترض أرقامها الأصلية (المعادلة والقرارات).
        $mutateExisting = ! app()->runningUnitTests();

        // المرحلة والقائمون على أسطر السعة القائمة.
        foreach (Capacity::where('organization_id', $organization->id)->get() as $i => $capacity) {
            $stage = match (true) {
                str_contains($capacity->grade, 'الابتدائي') => 'primary',
                str_contains($capacity->grade, 'المتوسط'), str_contains($capacity->grade, 'الإعدادي') => 'prep',
                str_contains($capacity->grade, 'الثانوي') => 'secondary',
                str_starts_with($capacity->grade, 'KG') || str_contains($capacity->grade, 'روضة') => 'kg',
                default => null,
            };
            $capacity->update([
                'stage' => $stage,
                'continuing' => $mutateExisting ? (int) floor($capacity->approved * (0.55 + 0.05 * ($i % 6))) : 0,
            ]);
        }

        // دليل الرسوم: إصدار معتمد ومتاح للنشر للعام الحالي + إصدار العام السابق.
        $branches = Branch::where('organization_id', $organization->id)->orderBy('sort')->get();
        foreach (array_filter([$prevYear, $year]) as $y) {
            $schedule = FeeSchedule::create([
                'organization_id' => $organization->id,
                'academic_year_id' => $y->id,
                'version' => 1,
                'status' => 'approved',
                'effective_from' => now()->subMonths(2)->startOfMonth()->toDateString(),
                'approved_at' => now()->subMonths(2)->subDays(12),
                'approved_by' => $admin->id,
                'published_at' => $y->is($year) ? now()->subMonths(2)->subDays(11) : null,
                'published_by' => $y->is($year) ? $admin->id : null,
                'created_by' => $admin->id,
            ]);

            $items = [
                ['name' => 'رسوم التقديم', 'amount' => 500, 'periodicity' => 'once', 'mandatory' => true, 'scope' => 'all_grades', 'collect_online' => true],
                ['name' => 'رسوم حجز المقعد', 'amount' => 2000, 'periodicity' => 'once', 'mandatory' => true, 'scope' => 'all_grades', 'collect_online' => true],
                ['name' => 'المصروفات الدراسية', 'amount' => null, 'periodicity' => 'annual', 'mandatory' => true, 'scope' => 'per_branch_grade', 'collect_online' => false],
                ['name' => 'المواصلات', 'amount' => 12000, 'periodicity' => 'annual', 'mandatory' => false, 'scope' => 'by_route', 'collect_online' => false],
                ['name' => 'الزي المدرسي', 'amount' => 1800, 'periodicity' => 'once', 'mandatory' => false, 'scope' => 'all_grades', 'collect_online' => false],
            ];

            foreach ($items as $sort => $data) {
                $item = $schedule->items()->create($data + ['organization_id' => $organization->id, 'sort' => $sort]);

                if ($item->variesByGrade()) {
                    $caps = Capacity::where('organization_id', $organization->id)->where('academic_year_id', $year->id)->get();
                    foreach ($caps as $i => $cap) {
                        $item->amounts()->create([
                            'branch_id' => $cap->branch_id,
                            'grade' => $cap->grade,
                            'amount' => 42000 + 2000 * ($i % 6) + ($branches->search(fn ($b) => $b->id === $cap->branch_id) ?: 0) * 6000,
                        ]);
                    }
                }
            }
        }

        // ربط الطلبات المُرسلة بالإصدار الساري (الطلبات المزروعة أُنشئت قبل وجوده).
        $current = FeeSchedule::where('organization_id', $organization->id)->where('academic_year_id', $year->id)->first();
        Application::where('organization_id', $organization->id)->where('academic_year_id', $year->id)
            ->where('status', '!=', 'draft')->whereNull('fee_schedule_id')->pluck('id')
            ->each(fn ($id) => Application::whereKey($id)->update(['fee_schedule_id' => $current->id]));

        // الخصومات والمنح.
        $rules = [
            ['name' => 'خصم الأخوة', 'kind' => 'percentage', 'value' => 10, 'eligibility' => 'siblings', 'eligibility_min_children' => 2, 'usage_limit' => 'per_family', 'usage_limit_count' => 2, 'status' => 'approved'],
            ['name' => 'السداد المبكر', 'kind' => 'percentage', 'value' => 5, 'eligibility' => 'early_payment', 'eligibility_deadline' => now()->subMonths(1)->startOfMonth()->addDays(14)->toDateString(), 'usage_limit' => 'per_application', 'status' => 'approved'],
            ['name' => 'منحة التفوق', 'kind' => 'grant', 'value' => null, 'eligibility' => 'other', 'usage_limit' => 'per_year', 'usage_limit_count' => null, 'status' => 'draft'],
            ['name' => 'خصم موظفي المؤسسة', 'kind' => 'percentage', 'value' => 25, 'eligibility' => 'staff', 'eligibility_text' => 'ولي أمر موظف بدوام كامل', 'usage_limit' => 'unlimited', 'status' => 'approved'],
        ];

        $created = [];
        foreach ($rules as $data) {
            $created[] = DiscountRule::create($data + [
                'organization_id' => $organization->id,
                'academic_year_id' => $year->id,
                'approved_at' => $data['status'] === 'approved' ? now()->subMonths(2) : null,
                'approved_by' => $data['status'] === 'approved' ? $admin->id : null,
                'created_by' => $admin->id,
            ]);
        }

        // حجوزات متنوعة (فعال · يقارب الانتهاء · منتهٍ) على طلبات في مرحلة القرار.
        $decisionApps = ! $mutateExisting ? collect() : Application::where('organization_id', $organization->id)->where('academic_year_id', $year->id)
            // fx-adm: فقط طلبات صدر لها قرار قبول — لا يُختلق قرارٌ لطلب «جاهز للقرار» (ص 22 يبقى فيه صفوف).
            ->where('status', 'decision')->where('decision_type', 'accept')->orderBy('id')->take(3)->get();
        $holdPlans = [
            ['decided' => now()->subDays(3), 'until' => now()->addDays(7), 'expired' => null],
            ['decided' => now()->subDays(8), 'until' => now()->addDays(2), 'expired' => null],
            ['decided' => now()->subDays(15), 'until' => now()->subDays(5), 'expired' => now()->subDays(5)],
        ];
        foreach ($decisionApps as $i => $app) {
            $app->update([
                'decision_type' => 'accept',
                'decided_at' => $holdPlans[$i]['decided'],
                'decided_by' => $admin->id,
                'seat_hold_until' => $holdPlans[$i]['until'],
                'hold_expired_at' => $holdPlans[$i]['expired'],
            ]);
        }

        Application::where('organization_id', $organization->id)->where('status', 'enrolled')->whereNull('registration_number')
            ->when(! $mutateExisting, fn ($q) => $q->whereRaw('1 = 0'))->pluck('id')->each(fn ($id) => Application::whereKey($id)->update([
                'registration_number' => 'SF-'.now()->year.'-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT),
                'registered_at' => now()->subDays(6),
            ]));

        $service = app(DiscountService::class);
        $offers = Application::where('organization_id', $organization->id)->where('academic_year_id', $year->id)
            ->where('decision_type', 'accept')->orderBy('id')->take(2)->get();

        if ($offers->count() >= 2) {
            $service->link($admin, $created[3], $offers[0]);
            $service->link($admin, $created[1], $offers[1]);
        }
    }
}
