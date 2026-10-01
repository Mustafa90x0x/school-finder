<?php

namespace Tests\Feature\Api;

use App\Models\Application;
use App\Models\Opportunity;
use App\Support\ReportFilter;
use App\Services\ReportService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * تكلفة التقارير لا تنمو مع حجم البيانات (إغلاق نصف أداء P1.8).
 *
 * كل تبويب كان يجمّع في PHP: `->get()` ثم `count`/`groupBy` في الذاكرة.
 * على بيانات البذور يبدو فورياً، وعلى مؤسسة فيها آلاف الطلبات يصير
 * كل فتح للوحة المخ مسحاً كاملاً للجداول.
 *
 * وأهم ما في الفحص أنه **لا** يقين الأرقام. الأرقام صحيحة في
 * الحالتين — قبل التجميع وبعده — فاختبار عليها يمرّ علىensky في
 * الحالتين ولا يكتشف شيئاً. البطء لا يظهر في قيمة، بل في عدد
 * الصفوف التي تُحمَّل. لذلك الفحص علىonon الاستعلام نفسه:
 * كل استعلام على جدول ثقيل إمّا يجمّع في القاعدة أو يعدّ،
 * ولا يستمع إلى صفٍّ واحد بلا `group by`.
 *
 * هذا ما يميّز الاختبار عن صدى يمرّ: إعادة التجميع إلى الذاكرة
 * تُبقي عدد الاستعلامات كما هو، فاختبار «عدد الاستعلامات» يمرّ
 * على الانحدار. اختبار الشكل يفشل عليه.
 */
class ReportQueryCostTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    protected $seed = true;

    /** @var array<int, string> */
    private const HEAVY_TABLES = ['applications', 'visits', 'opportunities'];

    /* ------------------------------------------------------------------ */

    /**
     * لا استعلام يجلب صفوفاً بلا تجميع من جدول ثقيل.
     */
    public function test_no_heavy_query_materialises_rows_without_aggregating(): void
    {
        $this->seedApplications(80);

        $offenders = [];

        foreach (ReportService::tabs() as $tab) {
            foreach ($this->sqlFor($tab) as $sql) {
                $lower = strtolower($sql);

                if (! $this->readsHeavyTable($lower)) {
                    continue;
                }

                // `group by` أو `count(` أو `distinct` تعني أن القاعدة
                // تُرجع مجموعة صفوف لا صفاً لكل سجل. و`distinct` هنا
                // ليس استثناءً مناطقاً بل هو التجميع الصحيح: عدد
                // الصفوف فيه محدود بعدد القيم (ستة صفوف دراسية)، لا
                // بعدد الفرص.
                foreach (['group by', 'count(', 'distinct'] as $marker) {
                    if (str_contains($lower, $marker)) {
                        continue 2;
                    }
                }

                $offenders[] = "{$tab}: ".preg_replace('/\s+/', ' ', $sql);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "استعلامات تجلب صفوفاً بلا تجميع — عادت الحسبة إلى الذاكرة:\n".implode("\n", $offenders),
        );
    }

    /**
     * التبويبات الثقيلة ترسل `group by` فعلاً — لا مجرّد غياب `select *`.
     */
    public function test_the_heaviest_tabs_group_in_sql(): void
    {
        $this->seedApplications(40);

        foreach (['capacity', 'campaigns', 'applications', 'opportunities'] as $tab) {
            $sql = implode("\n", array_map('strtolower', $this->sqlFor($tab)));

            $this->assertStringContainsString(
                'group by',
                $sql,
                "تبويب {$tab} لا يجمّع في القاعدة إطلاقاً.",
            );
        }
    }

    /**
     * الأرقام تبقى صحيحة، والتكلفة ثابتة: الرقمان معاً.
     */
    public function test_the_aggregates_stay_correct_after_the_rows_multiply(): void
    {
        $reports = new ReportService;
        $filter = ReportFilter::everything($this->orgId());

        $before = $reports->applications($filter)['total'];

        $this->seedApplications(50);

        $after = $reports->applications($filter);

        $this->assertSame($before + 50, $after['total'], 'العدّاد لا يتبع عدد الصفوف');
    }

    /**
     * عدد الاستعلامات ثابت. guard إضافي: N+1 يعود تغيّراً لعدد
     * الحملات لا لعدد الصفوف.
     */
    public function test_query_count_is_flat_under_load(): void
    {
        $reports = new ReportService;
        $filter = ReportFilter::everything($this->orgId());

        $before = $this->countPerTab($reports, $filter);
        $this->seedApplications(100);
        $after = $this->countPerTab($reports, $filter);

        foreach ($before as $tab => $queries) {
            $this->assertSame($queries, $after[$tab] ?? null, "تبويب {$tab}: عدد الاستعلامات تغيّر.");
        }
    }

    /* ------------------------------------------------------------------ */

    /**
     * @return array<int, string>
     */
    private function sqlFor(string $tab): array
    {
        $captured = [];

        \Illuminate\Support\Facades\DB::listen(static function ($event) use (&$captured) {
            $captured[] = $event->sql;
        });

        (new ReportService)->{$tab}(ReportFilter::everything($this->orgId()));

        \Illuminate\Support\Facades\Event::forget(QueryExecuted::class);

        return $captured;
    }

    private function readsHeavyTable(string $lowerSql): bool
    {
        foreach (self::HEAVY_TABLES as $table) {
            if (str_contains($lowerSql, '"'.$table.'"') || str_contains($lowerSql, '`'.$table.'`')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, int>
     */
    private function countPerTab(ReportService $reports, ReportFilter $filter): array
    {
        $counts = [];

        foreach (ReportService::tabs() as $tab) {
            \Illuminate\Support\Facades\DB::flushQueryLog();
            \Illuminate\Support\Facades\DB::enableQueryLog();

            $reports->{$tab}($filter);

            $counts[$tab] = count(\Illuminate\Support\Facades\DB::getQueryLog());

            \Illuminate\Support\Facades\DB::disableQueryLog();
        }

        return $counts;
    }

    /**
     * طلبات جديدة، كلٌّ منها على فرصة جديدة.
     *
     * `applications` فريد على (opportunity_id, academic_year_id)،
     * فلا يمكن توليد مئة طلب على عشرة فرص.
     */
    private function seedApplications(int $count): void
    {
        $year = \App\Models\AcademicYear::where('organization_id', $this->orgId())->firstOrFail();
        $branchId = \App\Models\Branch::where('organization_id', $this->orgId())->value('id');

        $opportunities = [];

        foreach (range(1, $count) as $index) {
            $opportunities[] = Opportunity::create([
                'organization_id' => $this->orgId(),
                'branch_id' => $branchId,
                'academic_year_id' => $year->id,
                'status' => 'new',
                'grade' => 'grade-'.$index % 4,
                'first_name' => 'Bulk'.$index,
                'last_name' => 'Load',
                'phone' => '05'.str_pad((string) $index, 8, '0', STR_PAD_LEFT),
                'source' => 'form',
            ])->id;
        }

        $rows = [];

        foreach ($opportunities as $index => $opportunityId) {
            $rows[] = [
                'organization_id' => $this->orgId(),
                'opportunity_id' => $opportunityId,
                'academic_year_id' => $year->id,
                'branch_id' => $branchId,
                'status' => $index % 3 === 0 ? 'enrolled' : 'draft',
                'grade' => 'grade-'.$index % 4,
                'first_name' => 'Bulk'.$index,
                'last_name' => 'Load',
                'phone' => '05'.str_pad((string) $index, 8, '0', STR_PAD_LEFT),
            ];
        }

        foreach (array_chunk($rows, 50) as $chunk) {
            Application::insert($chunk);
        }
    }

    private function orgId(): int
    {
        return \App\Models\Organization::firstOrFail()->id;
    }
}
