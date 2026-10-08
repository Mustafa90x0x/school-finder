<?php

namespace App\Http\Resources;

use App\Services\OrgService;

/**
 * وسيط في ملف المؤسسة (M06 media).
 *
 * هذا سجل مرجعي (عنوان/رابط) لا مرفوع فعلي: لا يوجد رفع ملف
 * في هذه المرحلة، والعميل لا يفترض وجود bytes مخزّنة.
 */
class OrganizationMediaResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'title' => $this->title ?? null,
            'type' => $this->type,
            'type_label' => OrgService::mediaTypes()[$this->type] ?? $this->type,
            'url' => $this->url,
            'is_featured' => (bool) $this->is_featured,
            'sort' => (int) $this->sort,
            // M06 S06: الوصف البديل والملف المرفوع.
            'alt_text' => $this->alt_text ?? null,
            'mime' => $this->mime ?? null,
            'size_kb' => $this->size_kb !== null ? (int) $this->size_kb : null,
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
