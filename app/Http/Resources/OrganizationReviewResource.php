<?php

namespace App\Http\Resources;

use App\Services\OrgService;

/**
 * مراجعة ملف المؤسسة (M06 review).
 */
class OrganizationReviewResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'reviewer_name' => $this->reviewer_name,
            'rating' => (int) $this->rating,
            'comment' => $this->comment ?? null,
            'status' => $this->status,
            'status_label' => OrgService::reviewStatuses()[$this->status] ?? $this->status,
            // reviewed_by لا reviewer_id: moderateReview يكتب العمود
            // الأول، والقراءة من الثاني كانت تُرجع null دائماً.
            // reviewer_name اسم كاتب نص المراجعة لا المشرف.
            'reviewed_by' => $this->reviewed_by !== null ? (int) $this->reviewed_by : null,
            'reviewed_at' => $this->iso($this->reviewed_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
