<?php

namespace App\Services\M04;

use App\Exceptions\DomainRuleViolation;

/**
 * أكواد قواعد M04 الثابتة (تظهر في errors[].code بالـ API). الرسالة هي سبب المنع نفسه
 * المعروض بجانب الزر المعطّل — مصدر واحد للنص.
 */
final class M04Rule
{
    public const ACTION_BLOCKED = 'm04_action_blocked';

    public const DOCUMENT_NOT_PENDING = 'm04_document_not_pending';

    public const DOCUMENT_NOT_MISSING = 'm04_document_not_missing';

    public const NOT_READY_FOR_EVALUATION = 'm04_not_ready_for_evaluation';

    public const ASSESSMENT_STATE = 'm04_assessment_state';

    public const ASSESSMENTS_INCOMPLETE = 'm04_assessments_incomplete';

    public const DECISION_BLOCKED = 'm04_decision_blocked';

    public const HOLD_BLOCKED = 'm04_hold_blocked';

    public const ENROLL_BLOCKED = 'm04_enroll_blocked';

    public const EXCEPTION_BLOCKED = 'm04_exception_blocked';

    public static function fail(string $code, string $field, string $message, int $status = 409): DomainRuleViolation
    {
        return DomainRuleViolation::make($code, [$field => $message], $status);
    }

    /** يرمي إن كان الإجراء ممنوعاً بحسب مصفوفة الإجراءات المشتقة. */
    public static function assertAllowed(array $action, string $code, string $field = 'action'): void
    {
        if (! $action['ok']) {
            throw self::fail($code, $field, $action['why']);
        }
    }
}
