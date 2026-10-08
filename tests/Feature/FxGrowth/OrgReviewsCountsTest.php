<?php

namespace Tests\Feature\FxGrowth;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationReview;
use Tests\Feature\Api\ApiTestCase;

/** ص 35 المراجعات: الرقائق والقائمة والملخص تُحسب من نفس الصفوف ونفس نطاق الفروع. */
class OrgReviewsCountsTest extends ApiTestCase
{
    private const PERMS = [['module' => 'M06', 'key' => 'm06.screen'], ['module' => 'M06', 'key' => 'm06.record']];

    private function review(Organization $org, int $rating, string $status, array $extra = []): OrganizationReview
    {
        return OrganizationReview::create(['organization_id' => $org->id, 'reviewer_name' => 'ولي أمر', 'rating' => $rating, 'status' => $status, 'comment' => 'تعليق '.$rating] + $extra);
    }

    public function test_chips_list_and_summary_agree_and_under_review_includes_pending_moderation(): void
    {
        $user = $this->userWithPermissions(self::PERMS);
        $org = $user->organization;
        $this->review($org, 2, 'hidden');
        $this->review($org, 3, 'pending');
        $this->review($org, 4, 'approved', ['reply_text' => 'شكرًا', 'replied_at' => now()]);
        $this->review($org, 5, 'approved', ['reply_text' => 'شكرًا', 'replied_at' => now(), 'flagged_at' => now(), 'flag_reason' => 'x']);

        $res = $this->actingAs($user)->get(route('organization.index', ['tab' => 'reviews']))->assertOk();
        $counts = $res->viewData('reviewCounts');
        $summary = $res->viewData('reviewSummary');

        $this->assertSame(['all' => 4, 'unanswered' => 2, 'flagged' => 2], $counts);
        $this->assertSame(4, $summary['total']);
        $this->assertSame($counts['unanswered'], $summary['unanswered']);
        $this->assertSame(2, $summary['shown']);
        $this->assertEqualsWithDelta(4.5, (float) $summary['avg'], 0.001); // المعتمدة الظاهرة فقط
        $res->assertSee(__('m06.reviews.avg_basis', ['shown' => 2, 'total' => 4]));
        // المعلّقة لدى إشراف المنصة تحمل نفس شارة «تحت المراجعة» التي تعدّها الرقاقة
        $res->assertSee('title="'.e(__('m06.reviews.under_review_pending')).'">'.e(__('m06.reviews.under_review')), false);

        $flagged = $this->actingAs($user)->get(route('organization.index', ['tab' => 'reviews', 'show' => 'flagged']))->assertOk();
        $this->assertCount($counts['flagged'], $flagged->viewData('reviewList'));
        $this->assertEqualsCanonicalizing([3, 5], $flagged->viewData('reviewList')->pluck('rating')->all());
    }

    public function test_summary_respects_branch_scope_like_the_list(): void
    {
        $owner = $this->userWithPermissions(self::PERMS);
        $org = $owner->organization;
        $in = Branch::create(['organization_id' => $org->id, 'name' => 'فرع داخل النطاق', 'code' => 'IN']);
        $out = Branch::create(['organization_id' => $org->id, 'name' => 'فرع خارج النطاق', 'code' => 'OUT']);
        $this->review($org, 4, 'approved', ['branch_id' => $in->id]);
        $this->review($org, 1, 'approved', ['branch_id' => $out->id]);
        $this->review($org, 2, 'approved'); // على مستوى المؤسسة

        $scoped = $this->branchScopedUser([$in->id], ['m06.screen'], $org);
        $res = $this->actingAs($scoped)->get(route('organization.index', ['tab' => 'reviews']))->assertOk();

        $this->assertCount(2, $res->viewData('reviewList'));
        $this->assertSame(2, $res->viewData('reviewCounts')['all']);
        $this->assertSame(2, $res->viewData('reviewSummary')['total']);
        $this->assertEqualsWithDelta(3.0, (float) $res->viewData('reviewSummary')['avg'], 0.001);
    }
}
