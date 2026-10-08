<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\ApplicationCompletionRequest;
use App\Models\ApplicationDocument;
use App\Models\ApplicationDocumentVersion;
use App\Models\User;
use App\Services\ApplicationService;
use App\Services\AuditLogService;

/**
 * مراجعة المستندات (لوحة التصميم ص 17 و20): اعتماد · رفض مع سبب · طلب استكمال.
 * «اكتمال الرفع لا يعني الاعتماد» و«رفض نسخة لا يساوي رفض الطلب».
 */
class DocumentReviewService
{
    public function __construct(
        private AuditLogService $audit,
        private ApplicationService $applications,
    ) {}

    private function actions(ApplicationDocument $document): array
    {
        return AdmissionState::documentActions($document, true, true);
    }

    public function approve(User $user, Application $application, ApplicationDocument $document): ApplicationDocument
    {
        M04Rule::assertAllowed($this->actions($document)['approve'], M04Rule::DOCUMENT_NOT_PENDING, 'status');

        $document = $this->applications->setDocumentStatus($user, $application, $document, 'approved');
        $document->forceFill(['reviewed_by' => $user->id, 'reviewed_at' => now(), 'rejection_reason' => null])->save();
        $this->closeVersion($document, 'approved', $user, null);

        return $document->fresh();
    }

    public function reject(User $user, Application $application, ApplicationDocument $document, string $reason): ApplicationDocument
    {
        M04Rule::assertAllowed($this->actions($document)['reject'], M04Rule::DOCUMENT_NOT_PENDING, 'status');

        $old = $document->status;
        $document->forceFill([
            'status' => 'rejected',
            'approved_at' => null,
            'rejection_reason' => $reason,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ])->save();
        $this->closeVersion($document, 'rejected', $user, $reason);

        $application->update(['last_activity_at' => now()]);

        $this->audit->log(
            'application.document_rejected', 'M04', $document->getMorphClass(), $document->id,
            ['application_id' => $application->id, 'old' => $old],
            ['new' => 'rejected', 'reason' => $reason],
            $user->id, $user->organization_id,
        );

        return $document->fresh();
    }

    public function requestCompletion(User $user, Application $application, ApplicationDocument $document, ?string $note): ApplicationCompletionRequest
    {
        M04Rule::assertAllowed($this->actions($document)['ask'], M04Rule::DOCUMENT_NOT_MISSING, 'status');

        $request = ApplicationCompletionRequest::create([
            'organization_id' => $application->organization_id,
            'application_id' => $application->id,
            'application_document_id' => $document->id,
            'note' => $note,
            'requested_by' => $user->id,
            'requested_at' => now(),
        ]);

        $application->update(['last_activity_at' => now()]);

        $this->audit->log(
            'application.completion_requested', 'M04', $application->getMorphClass(), $application->id,
            null,
            ['document_id' => $document->id, 'document' => $document->name, 'note' => $note],
            $user->id, $user->organization_id,
        );

        return $request;
    }

    /** يختم نتيجة المراجعة على الإصدار الأخير قيد المراجعة (إن وُجد إصدار مسجَّل). */
    private function closeVersion(ApplicationDocument $document, string $status, User $user, ?string $reason): void
    {
        $version = ApplicationDocumentVersion::where('application_document_id', $document->id)
            ->where('review_status', 'pending')->orderByDesc('version')->first();

        $version?->update([
            'review_status' => $status,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);
    }
}
