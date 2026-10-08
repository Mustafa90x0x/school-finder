<?php

namespace Tests\Feature\M02;

use App\Services\InquiryService;
use App\Services\OpportunityService;
use App\Services\TaskService;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\ApiTestCase;

/** لا N+1 في صفحات M02: عدد الاستعلامات لا يكبر بعدد الصفوف المعروضة. */
class M02QueryCostTest extends ApiTestCase
{
    private function queriesFor(string $url): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    private function seedRows(int $n, string $marker): void
    {
        $admin = $this->primaryAdmin();
        foreach (range(1, $n) as $i) {
            $lead = $this->freshOpportunity(attrs: ['last_name' => $marker]);
            $lead = app(OpportunityService::class)->assign($admin, $lead, $admin->id);
            app(TaskService::class)->create($admin, $lead, ['title' => $marker.' مهمة', 'due_at' => now()->addDay()]);
            $root = app(OpportunityService::class)->addInquiry($admin, $lead, ['channel' => 'sms', 'direction' => 'in', 'content' => $marker.' سؤال']);
            app(InquiryService::class)->assign($admin, $root, $admin->id);
            app(InquiryService::class)->recordReply($admin, $root, ['content' => 'رد']);
        }
    }

    public function test_list_inquiries_and_tasks_tabs_do_not_grow_with_rows(): void
    {
        $this->actingAs($this->primaryAdmin());
        $this->seedRows(2, 'Few');
        $this->seedRows(7, 'Many');

        foreach ([['tab' => 'all'], ['tab' => 'all', 'cols' => 'all'], ['tab' => 'inquiries'], ['tab' => 'followups']] as $few) {
            $a = $this->queriesFor(route('leads.index', $few + ['search' => 'Few']));
            $b = $this->queriesFor(route('leads.index', $few + ['search' => 'Many']));
            $this->assertLessThanOrEqual($a + 2, $b, json_encode($few).": {$a} → {$b} queries");
        }
    }
}
