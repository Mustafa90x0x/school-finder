<?php

/* fx-leads — تصحيحات المراجعة البصرية لشاشات العملاء المحتملين والزيارات (ص 1–15، 68–70). */
return [
    'units' => [
        'conversations' => '{0} لا محادثات|{1} محادثة واحدة|{2} محادثتان|[3,10] :count محادثات|[11,*] :count محادثة',
    ],
    'when' => [
        'days_ago_at' => '{2} منذ يومين :time|[3,10] منذ :count أيام :time|[11,*] منذ :count يومًا :time',
    ],
    'inquiry' => [
        'reply' => 'الرد',
        'close' => 'إغلاق الاستفسار',
    ],
    'task' => [
        'actions_col' => 'الإجراء',
        'open' => 'فتح',
        'open_aria' => 'فتح المهمة :title',
        'details' => 'تفاصيل المهمة',
        'due_at' => 'موعد الاستحقاق',
        'notes' => 'ملاحظات',
        'result' => 'النتيجة',
        'actions_hint' => 'إجراءات المهمة — كلٌّ منها يُسجَّل باسم منفّذه ووقته.',
    ],
    'attribution' => [
        'details_in_reports' => 'التفصيل في التقارير والتحليلات',
        'version_pending' => '[تعريف الإسناد — لم يُعتمد بعد]',
        'version' => 'تعريف الإسناد v:version',
        'model_pending' => '[النموذج المختار] — آخر تفاعل معروف قبل التحويل',
        'window_pending' => '[النافذة الزمنية تُضبط من المؤسسة]',
        'open_settings' => 'فتح المصادر والإسناد',
    ],
    'overview' => [
        'section_empty' => 'لا عناصر في هذا القسم الآن.',
    ],
    'form' => [
        'dob_placeholder' => 'يوم / شهر / سنة',
        'choose_year' => 'اختر العام الدراسي',
    ],
    'activity' => [
        'entry' => 'دخول الفرصة — المصدر :source',
        'entry_sub' => 'نقطة التحويل غير مسجلة · تلقائي',
        'entry_note' => 'المصدر محفوظ والفعل الذي أنشأ الفرصة غير محفوظ، فلا يُستنتج.',
        'visit_booked' => 'حجز :type — :when',
        'visit_confirmed' => 'تأكيد :type — :when',
        'visit_rescheduled' => 'إعادة جدولة :type — :when',
        'visit_attended' => 'حضر :type',
        'visit_no_show' => 'لم يحضر :type',
        'visit_done' => 'تمت :type',
        'visit_cancelled' => 'إلغاء :type',
        'visit_outcome' => 'تسجيل ملاحظات نتيجة :type',
        'visit_updated' => 'تعديل بيانات :type',
    ],
    'visits' => [
        'off_availability' => 'مواعيد في يوم مغلق أو فترة مستثناة',
        'off_availability_hint' => 'تُعاد جدولتها من قائمة الزيارات',
        'conflict_day_closed' => 'تعارض: يوم مغلق',
        'conflict_outside_hours' => 'تعارض: خارج ساعات العمل',
        'conflict_exception' => 'تعارض: فترة مستثناة',
    ],
];
