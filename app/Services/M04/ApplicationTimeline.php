<?php

namespace App\Services\M04;

use App\Models\Application;
use App\Models\AuditLog;

/**
 * «مسار الطلب» (لوحة التصميم ص 16): كل خطوة حدث مستقل بوقته ومنفذه — من السجلّات
 * الفعلية (سجل التدقيق، المستندات، سجلّات التقييم، القرار، التسجيل)، لا من نص ثابت.
 */
class ApplicationTimeline
{
    /** @return array<int, array{label: string, value: string, done: bool}> */
    public static function build(Application $a): array
    {
        $fmt = fn ($at) => $at?->translatedFormat('j F H:i');
        $statusLogs = AuditLog::query()
            ->where('entity_type', $a->getMorphClass())
            ->where('entity_id', (string) $a->id)
            ->where('action', 'application.status')
            ->with('user:id,name')
            ->orderBy('id')
            ->get();
        $firstTo = fn (array $statuses) => $statusLogs->first(fn ($l) => in_array($l->old_values['new'] ?? null, $statuses, true));

        $rows = [];

        // أُرسل
        $sent = $firstTo(['submitted', 'docs_review', 'evaluation', 'interview', 'decision', 'enrolled']);
        $sentAt = $sent?->created_at ?? ($a->status !== 'draft' ? $a->created_at : null);
        $rows[] = ['label' => __('m04.file.p_sent'), 'value' => $sentAt ? $fmt($sentAt) : __('m04.file.p_pending'), 'done' => $sentAt !== null];

        // المستندات المطلوبة
        $required = AdmissionState::requiredDocs($a);
        $pending = $required->filter(fn ($d) => $d->status !== 'approved');
        $rows[] = [
            'label' => __('m04.file.p_docs'),
            'value' => $pending->isEmpty()
                ? __('m04.file.p_docs_approved', ['date' => $fmt($required->max('approved_at')) ?? '—'])
                : __('m04.file.p_docs_pending', ['count' => $pending->count()]),
            'done' => $pending->isEmpty(),
        ];

        // خطوات التقييم: كل مكوّن مُفعَّل للمؤسسة (config/m04.php + إعدادها) خطوةٌ بحالتها الفعلية،
        // وكل سجلّ تقييم فعّال لمكوّن غير مُفعَّل الآن يبقى ظاهرًا كما حدث.
        $records = AdmissionState::activeAssessments($a)->sortBy('scheduled_at')->groupBy('kind');
        $kinds = collect(AdmissionState::enabledComponents($a->organization))->merge($records->keys())->unique()->values();
        $pastEval = in_array($a->status, ['decision', 'enrolled', 'withdrawn'], true);
        foreach ($kinds as $kind) {
            $list = $records->get($kind, collect());
            if ($list->isEmpty()) {
                $rows[] = [
                    'label' => AdmissionState::componentLabel($kind),
                    'value' => $pastEval ? __('m04.file.p_no_assessment') : __('m04.appointment.awaiting'),
                    'done' => false,
                ];

                continue;
            }
            foreach ($list as $i) {
                $value = __('m04.appointment.'.AdmissionState::appointmentState($i));
                if ($i->outcome) {
                    $value .= ' · '.$i->outcome;
                } elseif ($i->scheduled_at && AdmissionState::assessmentState($i) === 'scheduled') {
                    $value .= ' · '.$fmt($i->scheduled_at);
                }
                $rows[] = ['label' => AdmissionState::componentLabel($kind), 'value' => $value, 'done' => AdmissionState::assessmentState($i) === 'done'];
            }
        }

        // اكتمال المعالجة = بلوغ «القرار»
        $processed = $firstTo(['decision']);
        $rows[] = [
            'label' => __('m04.file.p_processing'),
            'value' => $processed
                ? trim($fmt($processed->created_at).($processed->user ? ' · '.$processed->user->name : ''))
                : (in_array($a->status, ['decision', 'enrolled'], true) ? '—' : __('m04.file.p_pending')),
            'done' => in_array($a->status, ['decision', 'enrolled'], true),
        ];

        // القرار
        $rows[] = [
            'label' => __('m04.file.p_decision'),
            'value' => $a->decision_type
                ? __('m04.decision.'.$a->decision_type).' · '.$a->decided_at?->translatedFormat('j F Y · H:i')
                : __('m04.decision.none'),
            'done' => $a->decision_type !== null,
        ];

        // التسجيل
        $enr = AdmissionState::enrollmentState($a);
        $rows[] = [
            'label' => __('m04.file.p_enrollment'),
            'value' => $enr === 'enrolled' && $a->registration_number
                ? __('m04.enrollment.enrolled').' · '.$a->registration_number
                : __('m04.enrollment.'.$enr),
            'done' => $enr === 'enrolled',
        ];

        return $rows;
    }
}
