<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\DataRequest;
use App\Models\Inquiry;
use App\Models\Opportunity;
use App\Models\OpportunityNote;
use App\Models\OpportunityTask;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Validation\ValidationException;

/**
 * M11 S11 — طلبات التصحيح والحذف. مسار موثق: إنشاء ← مراجعة الأثر ← اعتماد/رفض ← إغلاق.
 *
 * تنفيذ الحذف نفسه غير مفعّل: يحتاج سياسة احتفاظ معتمدة ([مدة تحددها السياسة]) ومراجعة لما يُحذف
 * وما يُخفى، ولا يُنفذ حذف صامت. الاعتماد يوثّق القرار فقط، ولا يمس السجلات.
 */
class DataRequestService
{
    public function __construct(private AuditLogService $audit)
    {
    }

    /**
     * السجلات المرتبطة بفرصة (أسرة واحدة) وأثر حذفها.
     *
     * @return array<string, int|bool>
     */
    public function impact(Opportunity $opportunity): array
    {
        $applicationIds = Application::where('opportunity_id', $opportunity->id)->pluck('id');

        return [
            'opportunities' => 1,
            'applications' => $applicationIds->count(),
            'visits' => Visit::where('opportunity_id', $opportunity->id)->count(),
            'documents' => ApplicationDocument::whereIn('application_id', $applicationIds)->count(),
            'inquiries' => Inquiry::where('opportunity_id', $opportunity->id)->count(),
            'tasks' => OpportunityTask::where('opportunity_id', $opportunity->id)->count(),
            'notes' => OpportunityNote::where('opportunity_id', $opportunity->id)->count(),
            'held_seats' => Application::whereIn('id', $applicationIds)->whereNotNull('seat_hold_until')->where('seat_hold_until', '>', now())->count(),
            'enrolled' => Application::whereIn('id', $applicationIds)->where('status', 'enrolled')->count(),
        ];
    }

    public function create(User $user, array $data): DataRequest
    {
        $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($data['opportunity_id'] ?? 0);
        if (! $opportunity) {
            throw ValidationException::withMessages(['opportunity_id' => __('m11.data.lead_unknown')]);
        }
        if (! in_array($opportunity->branch_id, StructureService::allowedBranchIds($user), true)) {
            throw ValidationException::withMessages(['opportunity_id' => __('m11.data.lead_out_of_scope')]);
        }

        $request = DataRequest::create([
            'organization_id' => $user->organization_id,
            'branch_id' => $opportunity->branch_id,
            'opportunity_id' => $opportunity->id,
            'type' => $data['type'],
            'status' => 'open',
            'reason' => $data['reason'],
            'impact' => $data['type'] === 'deletion' ? $this->impact($opportunity) : null,
            'requested_by' => $user->id,
        ]);

        $this->audit->log('settings.data_request_created', 'M11', $request->getMorphClass(), $request->id, null,
            ['type' => $request->type, 'opportunity_id' => $opportunity->id, 'branch_id' => $opportunity->branch_id], $user->id, $user->organization_id);

        return $request;
    }

    /** approve/reject (حذف) أو resolve/reject (تصحيح) — بسبب مكتوب. */
    public function review(User $user, DataRequest $request, string $action, ?string $note): DataRequest
    {
        if ($request->organization_id !== $user->organization_id) {
            abort(404);
        }
        if ($request->branch_id && ! in_array($request->branch_id, StructureService::allowedBranchIds($user), true)) {
            throw ValidationException::withMessages(['data_request' => __('m11.data.lead_out_of_scope')]);
        }
        if ($request->status !== 'open') {
            throw ValidationException::withMessages(['data_request' => __('m11.data.not_open')]);
        }
        $allowed = $request->type === 'deletion' ? ['approve', 'reject'] : ['resolve', 'reject'];
        if (! in_array($action, $allowed, true)) {
            throw ValidationException::withMessages(['data_request' => __('m11.data.bad_action')]);
        }
        if (trim((string) $note) === '') {
            throw ValidationException::withMessages(['review_note' => __('m11.data.note_required')]);
        }
        $old = ['status' => $request->status];
        $request->update([
            'status' => match ($action) {
                'approve' => 'approved',
                'resolve' => 'resolved',
                default => 'rejected',
            },
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'review_note' => $note,
            // لقطة أثر محدثة وقت القرار.
            'impact' => $request->type === 'deletion' && $request->opportunity ? $this->impact($request->opportunity) : $request->impact,
        ]);

        $this->audit->log('settings.data_request_reviewed', 'M11', $request->getMorphClass(), $request->id, $old,
            ['status' => $request->status, 'type' => $request->type], $user->id, $user->organization_id);

        return $request;
    }
}
