<?php

namespace App\Http\Resources;

/**
 * سجل نشر/إلغاء نشر ملف المؤسسة (M06 publish log).
 *
 * المؤسسة لها published_at، لكن هذا السجل هو تاريخ *من فعل ذلك ومتى
 * ولماذا* — العمود يعطي لحظة واحدة، والسجل يعطي التسلسل كاملاً.
 */
class OrganizationPublishLogResource extends Resource
{
    public function toArray($request): array
    {
        return [
            'id' => (int) $this->id,
            'action' => $this->action,
            // rev هو رقم النسخة التي تنحاها الحركة. بدونه السجل
            // يقول "نُشر" و"سُحب" بلا معرفة أي نسخة، و unpublish
            // يكتب نفس الرقم فلا يميّز بحدّ ذاته أيّهما.
            'rev' => (int) $this->rev,
            'note' => $this->note ?? null,
            // created_by لا author_id: العمود في الجدول اسمه
            // created_by والعلاقة author() تشير إليه. القراءة من
            // author_id كانت تُرجع null دائماً بصمت لأن Eloquent
            // لا يميّز عموداً غائباً عن قيمة null.
            'author_id' => $this->created_by !== null ? (int) $this->created_by : null,
            'author' => Refs::user($this->whenLoaded('author')),
            // M06 S10: ملخص الإصدار ووجود لقطة المحتوى (اللقطة نفسها من مسار versions/{id}).
            'changes_summary' => $this->changes_summary ?? null,
            'source_rev' => $this->source_rev !== null ? (int) $this->source_rev : null,
            'has_snapshot' => ! empty($this->snapshot),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
