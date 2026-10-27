<?php

namespace App\Http\Resources;

/**
 * برنامج تعليمي (M06).
 */
class OrganizationProgramResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'stage' => $this->stage,
            'description' => $this->description ?? null,
            'is_active' => (bool) $this->is_active,
            'sort' => (int) $this->sort,
            // M06 S04 (لوحة التصميم): حقول العرض العام — إضافة لا تغيّر الحقول القائمة.
            'curriculum' => $this->curriculum ?? null,
            'languages' => $this->languages ?? null,
            'admission_status' => $this->admission_status ?? 'open',
            // نشر عام: null = لم يُنشر — العميل لا يصلح قيمة أبدًا من مجهول (§5.4).
            'online_application_enabled' => $this->online_application_enabled,
            'grades' => array_values((array) ($this->grades ?? [])),
            'branch_ids' => array_map('intval', (array) ($this->branch_ids ?? [])),
            'description_en' => $this->description_en ?? null,
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
