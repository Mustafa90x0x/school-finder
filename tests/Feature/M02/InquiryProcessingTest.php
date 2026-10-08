<?php

namespace Tests\Feature\M02;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Inquiry;
use App\Services\InquiryService;
use App\Services\OpportunityService;
use Tests\Feature\Api\ApiTestCase;

/** C-3 — معالجة الاستفسارات. */
class InquiryProcessingTest extends ApiTestCase
{
    private function svc(): InquiryService
    {
        return app(InquiryService::class);
    }

    private function root(): Inquiry
    {
        $lead = $this->freshOpportunity();

        return app(OpportunityService::class)->addInquiry($this->primaryAdmin(), $lead, [
            'channel' => 'whatsapp', 'direction' => 'in', 'content' => 'هل يوجد نقل؟',
        ]);
    }

    private function assertRule(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected {$code}");
        } catch (DomainRuleViolation $e) {
            $this->assertSame($code, $e->ruleCode);
        }
    }

    public function test_incoming_root_starts_new_and_waits_on_us(): void
    {
        $root = $this->root();

        $this->assertSame('new', $root->processing_status);
        $this->assertTrue($root->isThread());
        $this->assertSame('us', InquiryService::waiting($root)['waiting']);
        $this->assertSame(1, InquiryService::whereWaiting(Inquiry::query()->whereKey($root->id), 'us')->count());
    }

    public function test_reply_requires_assignment_and_close_requires_successful_reply(): void
    {
        $admin = $this->primaryAdmin();
        $root = $this->root();

        $this->assertRule(ErrorCode::INQUIRY_ASSIGNMENT_REQUIRED, fn () => $this->svc()->recordReply($admin, $root, ['content' => 'نعم']));
        $this->assertRule(ErrorCode::INQUIRY_REPLY_REQUIRED, fn () => $this->svc()->close($admin, $root));

        $root = $this->svc()->assign($admin, $root, $admin->id);
        $root = $this->svc()->start($admin, $root);
        $this->assertSame('in_progress', $root->processing_status);

        // رد فاشل التسليم لا يُحتسب ردّاً.
        $this->svc()->recordReply($admin, $root, ['content' => 'نعم', 'status' => 'failed']);
        $root->refresh();
        $this->assertSame('in_progress', $root->processing_status);
        $w = InquiryService::waiting($root);
        $this->assertSame('us', $w['waiting']);
        $this->assertTrue($w['delivery_failed']);
        $this->assertRule(ErrorCode::INQUIRY_REPLY_REQUIRED, fn () => $this->svc()->close($admin, $root));

        $this->svc()->recordReply($admin, $root, ['content' => 'نعم، يوجد نقل']);
        $root->refresh();
        $this->assertSame('replied', $root->processing_status);
        $this->assertSame('guardian', InquiryService::waiting($root)['waiting']);
        $this->assertSame(1, InquiryService::whereWaiting(Inquiry::query()->whereKey($root->id), 'guardian')->count());

        $root = $this->svc()->close($admin, $root);
        $this->assertSame('closed', $root->processing_status);
        $this->assertNull(InquiryService::waiting($root)['waiting']);

        $count = Inquiry::count();
        $root = $this->svc()->reopen($admin, $root);
        $this->assertSame('in_progress', $root->processing_status);
        $this->assertSame($count, Inquiry::count(), 'reopen does not duplicate');

        foreach (['inquiry.assigned', 'inquiry.started', 'inquiry.replied', 'inquiry.closed', 'inquiry.reopened'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => $action, 'entity_id' => (string) $root->id]);
        }
    }

    public function test_guardian_follow_up_puts_thread_back_on_us(): void
    {
        $admin = $this->primaryAdmin();
        $root = $this->svc()->assign($admin, $this->root(), $admin->id);
        $this->svc()->recordReply($admin, $root, ['content' => 'رد']);

        $this->svc()->addMessage($admin, $root->opportunity, [
            'channel' => 'whatsapp', 'direction' => 'in', 'content' => 'سؤال آخر', 'parent_id' => $root->id,
        ]);

        $this->assertSame('us', InquiryService::waiting($root->fresh())['waiting']);
        $this->assertSame(1, Inquiry::threads()->where('opportunity_id', $root->opportunity_id)->count(), 'follow-up is not a new inquiry');
    }

    public function test_parent_must_belong_to_the_same_opportunity(): void
    {
        $admin = $this->primaryAdmin();
        $root = $this->root();
        $other = $this->freshOpportunity();

        $this->assertRule(ErrorCode::INVALID_REFERENCE, fn () => $this->svc()->addMessage($admin, $other, [
            'channel' => 'whatsapp', 'direction' => 'out', 'content' => 'x', 'parent_id' => $root->id,
        ]));
    }

    public function test_action_states_explain_disabled_actions(): void
    {
        $admin = $this->primaryAdmin();
        $root = $this->root();
        $states = InquiryService::actionStates($root, $admin);

        $this->assertTrue($states['assign_self']['allowed']);
        $this->assertFalse($states['reply']['allowed']);
        $this->assertNotEmpty($states['reply']['reason']);
        $this->assertFalse($states['close']['allowed']);
        $this->assertFalse($states['reopen']['allowed']);
    }
}
