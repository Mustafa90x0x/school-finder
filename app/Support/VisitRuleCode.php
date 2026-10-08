<?php

namespace App\Support;

/**
 * أكواد قواعد M03 (الزيارات والتوافر) في أخطاء /api/v1 — ثابتة لا تتغير بتغير نص الرسالة.
 * مستقلة عن App\Exceptions\ErrorCode حتى لا يتشارك الموديول ملفاً عاماً.
 */
final class VisitRuleCode
{
    public const ATTENDANCE_TOO_EARLY = 'visit_attendance_before_start';

    public const NO_SHOW_TOO_EARLY = 'visit_no_show_before_end';

    public const NOT_LIVE = 'visit_not_live';

    public const OUTCOME_REQUIRES_DONE = 'visit_outcome_requires_attendance';

    public const CANCEL_REASON_REQUIRED = 'visit_cancel_reason_required';

    public const RESCHEDULE_SAME_TIME = 'visit_reschedule_same_time';

    public const EDIT_CONFLICT = 'visit_edit_conflict';

    public const BOOKING_PAUSED = 'visit_booking_paused';

    public const OUTSIDE_HOURS = 'visit_outside_availability';

    public const EXCEPTION_PERIOD = 'visit_in_excepted_period';

    public const CAPACITY_REACHED = 'visit_capacity_reached';

    public const COORDINATOR_NOT_ACCEPTING = 'visit_coordinator_not_accepting';

    public const DAY_HAS_LIVE_VISITS = 'availability_day_has_live_visits';

    public const CAPACITY_BELOW_FLOOR = 'availability_capacity_below_floor';

    public const INVALID_PERIOD = 'availability_invalid_period';

    public const INVALID_DAY = 'availability_invalid_day';

    public const REASON_REQUIRED = 'availability_reason_required';
}
