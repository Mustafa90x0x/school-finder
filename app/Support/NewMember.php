<?php

namespace App\Support;

/**
 * عضو جديد وكلمة مروره الابتدائية.
 *
 * كائن قيمة لا استدعاء، لسبب واحد: كلمة المرور الابتدائية تُولَّد
 * ولا تُحفظ. ليعيدها `createMember` لا بدّ من حزمها مع الصفّ، وإلا
 * صار إمّا مخبّأة في خاصية على النموذج (تُحفظ خطأً) أو مخبّأة في
 * مولّد مشترك بين الطلبات (تسريب بين مستأجرَين).
 *
 * `initialPassword` null يعني أن المدير حدّد كلمة مروره بنفسه، فلا
 * شيء يُعرض ولا يُطلب تغييره.
 */
final readonly class NewMember
{
    public function __construct(
        public \App\Models\User $user,
        public ?string $initialPassword = null,
    ) {}

    /**
     * هل كلمتُه مولَّدة وتُعرض لمرة واحدة؟
     */
    public function hasGeneratedPassword(): bool
    {
        return $this->initialPassword !== null;
    }
}
