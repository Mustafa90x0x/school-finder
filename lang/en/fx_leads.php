<?php

/* fx-leads — visual review fixes for leads & visits screens. */
return [
    'units' => [
        'conversations' => '{0} No conversations|{1} One conversation|[2,*] :count conversations',
    ],
    'when' => [
        'days_ago_at' => '{2} 2 days ago :time|[3,*] :count days ago :time',
    ],
    'inquiry' => [
        'reply' => 'Reply',
        'close' => 'Close inquiry',
    ],
    'task' => [
        'actions_col' => 'Action',
        'open' => 'Open',
        'open_aria' => 'Open task :title',
        'details' => 'Task details',
        'due_at' => 'Due at',
        'notes' => 'Notes',
        'result' => 'Result',
        'actions_hint' => 'Task actions — each is logged with its actor and time.',
    ],
    'attribution' => [
        'details_in_reports' => 'Details in Reports & analytics',
        'version_pending' => '[Attribution definition — not adopted yet]',
        'version' => 'Attribution definition v:version',
        'model_pending' => '[Selected model] — last known touch before conversion',
        'window_pending' => '[Time window set by the organization]',
        'open_settings' => 'Open sources & attribution',
    ],
    'overview' => [
        'section_empty' => 'Nothing in this section right now.',
    ],
    'form' => [
        'dob_placeholder' => 'DD / MM / YYYY',
        'choose_year' => 'Choose the academic year',
    ],
    'activity' => [
        'entry' => 'Lead entered — source :source',
        'entry_sub' => 'Conversion point not recorded · automatic',
        'entry_note' => 'The source is stored; the action that created the lead is not, so it is not inferred.',
        'visit_booked' => 'Booked :type — :when',
        'visit_confirmed' => 'Confirmed :type — :when',
        'visit_rescheduled' => 'Rescheduled :type — :when',
        'visit_attended' => 'Attended :type',
        'visit_no_show' => 'No-show for :type',
        'visit_done' => ':type done',
        'visit_cancelled' => 'Cancelled :type',
        'visit_outcome' => 'Recorded outcome notes for :type',
        'visit_updated' => 'Updated :type details',
    ],
    'visits' => [
        'off_availability' => 'Appointments on a closed day or exception period',
        'off_availability_hint' => 'reschedule them from the visits list',
        'conflict_day_closed' => 'Conflict: closed day',
        'conflict_outside_hours' => 'Conflict: outside working hours',
        'conflict_exception' => 'Conflict: exception period',
    ],
];
