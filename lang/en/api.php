<?php

/*
 * API error strings.
 *
 * Display only — the machine contract is "code", not the message.
 * An untranslated key is returned as-is (see ApiEnvelope::messageFor).
 */
return [

    'errors' => [

        /* تطبيق الهاتف — التذكير والقوالب */
        'no_reminder_template' => 'No approved, active visit-reminder template for an enabled channel. Approve one in Communications.',
        'template_not_sendable' => 'The template is not approved or not active.',
        'remind_not_live' => 'Reminders are only for an upcoming, active appointment.',

        /* M02 — Phase 2 */
        'invalid_stage_transition' => 'The opportunity cannot move to this stage from its current stage.',
        'opportunity_closed' => 'The opportunity is closed; reopen it first.',
        'opportunity_not_closed' => 'The opportunity is not closed.',
        'close_reason_required' => 'Closing an opportunity requires a written reason.',
        'opportunity_has_open_tasks' => 'The opportunity has open tasks; complete or cancel them first.',
        'ready_requires_academic_year' => 'Marking ready requires an academic year.',
        'ready_requirements_missing' => 'Marking ready requires the missing data to be completed.',
        'application_requires_ready' => 'Starting an application from the opportunity requires the "Ready to apply" stage.',
        'already_assigned' => 'The record is already assigned to another member.',
        'opportunity_unassigned' => 'A task cannot be created on an unassigned opportunity.',
        'inquiry_assignment_required' => 'Assign the inquiry first; a reply is recorded under its author.',
        'inquiry_reply_required' => 'An inquiry cannot be closed without a delivered recorded reply.',
        'invalid_inquiry_transition' => 'The current inquiry state does not allow this action.',
        'task_result_required' => 'Completing a task requires a written result.',
        'task_postpone_reason_required' => 'Postponing a task requires a reason.',
        'task_cancel_reason_required' => 'Cancelling a task requires a reason.',
        'invalid_task_transition' => 'The current task state does not allow this action.',

        /* Generic */
        'validation_failed' => 'The submitted data is invalid.',
        'business_conflict' => 'The request conflicts with the current state of the data.',
        'not_found' => 'The requested record does not exist.',
        'unauthenticated' => 'A valid token is required.',
        'forbidden' => 'You do not have permission for this action.',
        'rate_limited' => 'Too many requests. Try again later.',
        'server_error' => 'An unexpected server error occurred.',
        'malformed_body' => 'The request body is not valid JSON.',
        'unsupported_media_type' => 'Content type must be application/json.',
        'method_not_allowed' => 'This HTTP method is not supported for the resource.',

        /* Authentication */
        'invalid_credentials' => 'The email or password is incorrect.',
        'email_unverified' => 'Verify your email address before using the API.',
        'account_inactive' => 'This account is disabled.',
        'account_unscoped' => 'This account is not linked to an organization.',
        'token_expired' => 'The session has expired. Sign in again.',
        'token_revoked' => 'This token has been revoked.',
        'token_mismatch' => 'The token does not match the session.',
        'refresh_token_invalid' => 'The refresh token is invalid or was already used.',
        'token_not_refresh' => 'This endpoint requires a refresh token, not an access token.',

        /* Authorization and scope */
        'no_screen_permission' => 'You cannot open this module.',
        'cross_tenant' => 'The record is not available.',
        'branch_out_of_scope' => 'The record is outside your branch scope.',
        'no_module_permission' => 'The required permission level is not granted.',
        'protected_role' => 'This system role is protected from editing or deletion.',

        /* Business rules */
        'capacity_below_committed' => 'Approved capacity is below the number already committed.',
        'no_available_seat' => 'No seats are available in this capacity.',
        'registration_requires_accept' => 'Enrollment requires an accept decision first.',
        'invalid_transition' => 'This status transition is not allowed from the current status.',
        'one_application_per_opportunity_per_year' => 'An application already exists for this opportunity and academic year.',
        'choose_academic_year_first' => 'An academic year must be selected first.',
        'invalid_decision' => 'The decision type is invalid.',
        'invalid_document_status' => 'The document status is invalid.',
        'invalid_campaign_transition' => 'This campaign status transition is not allowed.',
        'campaign_launch_incomplete' => 'The campaign is missing launch requirements.',
        'organization_not_ready_to_publish' => 'The organization profile is not complete enough to publish.',
        'template_not_approved' => 'The template has not been approved.',
        'channel_disabled' => 'The channel is disabled.',
        'last_admin_cannot_be_removed' => 'The last administrator cannot be removed.',
        'plan_in_use' => 'The plan is used by an active subscription.',
        'already_subscribed' => 'The organization is already subscribed to this plan.',
        'immutable_state' => 'A record in a terminal state cannot be modified.',
        'cannot_modify_self' => 'You cannot change the state of your own account.',
        'role_in_use' => 'This role is still assigned to members.',
        'role_key_exists' => 'A role with this key already exists.',
        'plan_protected' => 'This is a system plan and cannot be edited or deleted.',
        'plan_inactive' => 'This plan is no longer available.',
        'plan_key_exists' => 'A plan with this key already exists.',
        'no_active_subscription' => 'There is no active subscription to cancel.',
        'approval_not_present' => 'The template is not approved, so there is no approval to revoke.',

        /* Field errors */
        'required' => 'This field is required.',
        'invalid_field' => 'The value is invalid.',
        'invalid_reference' => 'The selected value is not available.',
        'duplicate' => 'The value is already in use.',
        'out_of_range' => 'The value is outside the allowed range.',
        'invalid_filter' => 'The filter value is invalid.',
        'invalid_sort' => 'The sort key is not supported.',
        'unknown_resource' => 'The requested resource is unknown.',
        'invalid_action' => 'The requested action is not supported.',

        /* Pagination */
        'invalid_page' => 'The page number is invalid.',
        'invalid_per_page' => 'The page size is outside the allowed range.',

    ],

];
