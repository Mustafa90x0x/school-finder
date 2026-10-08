<?php

namespace App\Observers;

use App\Models\Application;
use App\Services\FeeScheduleService;

/**
 * M05 S03: «الطلب يحفظ البند الساري على فرعه وصفه عند الإرسال، لا أحدث بند».
 * لحظة الإرسال = خروج الطلب من «مسودة» (أو إنشاؤه مُرسلاً). لا يُختم طلب قديم بأثر رجعي.
 */
class ApplicationFeeScheduleObserver
{
    public function saving(Application $application): void
    {
        if ($application->status === null || $application->status === 'draft' || $application->fee_schedule_id !== null) {
            return;
        }

        $leavingDraft = $application->exists
            ? ($application->isDirty('status') && $application->getOriginal('status') === 'draft')
            : true;

        if ($leavingDraft) {
            FeeScheduleService::stampApplication($application);
        }
    }
}
