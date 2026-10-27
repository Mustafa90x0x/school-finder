<?php

/*
 * نصوص أخطاء الواجهة البرمجية.
 *
 * هذه النصوص للعرض فقط. العقد الآلي هو "code" لا النص.
 * أي نص غير مترجم هنا يُعاد كما هو (انظر ApiEnvelope::messageFor).
 */
return [

    'errors' => [

        /* تطبيق الهاتف — التذكير والقوالب */
        'no_reminder_template' => 'لا يوجد قالب «تذكير بالزيارة» معتمد ومفعّل لقناة مفعّلة. اعتمد قالباً من «التواصل والإشعارات».',
        'template_not_sendable' => 'القالب غير معتمد أو غير مفعّل.',
        'remind_not_live' => 'التذكير متاح لموعد قائم لم يبدأ بعد.',

        /* M02 — Phase 2 */
        'invalid_stage_transition' => 'لا يمكن نقل الفرصة إلى هذه المرحلة من مرحلتها الحالية.',
        'opportunity_closed' => 'الفرصة مغلقة؛ أعد فتحها أولاً.',
        'opportunity_not_closed' => 'الفرصة ليست مغلقة.',
        'close_reason_required' => 'إغلاق الفرصة يتطلب سبباً مكتوباً.',
        'opportunity_has_open_tasks' => 'على الفرصة مهام مفتوحة؛ أنجزها أو ألغها أولاً.',
        'ready_requires_academic_year' => '«جاهز للتقديم» يتطلب تحديد العام الدراسي.',
        'ready_requirements_missing' => '«جاهز للتقديم» يتطلب استكمال البيانات الناقصة.',
        'application_requires_ready' => 'بدء الطلب من الفرصة يبدأ من مرحلة «جاهز للتقديم».',
        'already_assigned' => 'السجل مُسند بالفعل لعضو آخر.',
        'opportunity_unassigned' => 'لا تُنشأ مهمة على فرصة غير مُسندة.',
        'inquiry_assignment_required' => 'أسند الاستفسار أولاً؛ الرد يُسجَّل باسم من كتبه.',
        'inquiry_reply_required' => 'لا يُغلق استفسار بلا رد مسجَّل وصل.',
        'invalid_inquiry_transition' => 'لا يسمح وضع الاستفسار الحالي بهذا الإجراء.',
        'task_result_required' => 'إتمام المهمة يتطلب نتيجة مكتوبة.',
        'task_postpone_reason_required' => 'تأجيل المهمة يتطلب سبباً.',
        'task_cancel_reason_required' => 'إلغاء المهمة يتطلب سبباً.',
        'invalid_task_transition' => 'لا يسمح وضع المهمة الحالي بهذا الإجراء.',

        /* عام */
        'validation_failed' => 'البيانات المُرسلة غير صالحة.',
        'business_conflict' => 'الطلب يتعارض مع الحالة الحالية للبيانات.',
        'not_found' => 'السجل المطلوب غير موجود.',
        'unauthenticated' => 'مطلوب توكن صالح للوصول.',
        'forbidden' => 'لا تملك صلاحية تنفيذ هذا الإجراء.',
        'rate_limited' => 'تم تجاوز عدد الطلبات المسموح. حاول لاحقاً.',
        'server_error' => 'حدث خطأ غير متوقع في الخادم.',
        'malformed_body' => 'جسم الطلب ليس JSON صالحاً.',
        'unsupported_media_type' => 'نوع المحتوى يجب أن يكون application/json.',
        'method_not_allowed' => 'طريقة HTTP غير مدعومة لهذا المورد.',

        /* المصادقة */
        'invalid_credentials' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
        'email_unverified' => 'يجب تأكيد البريد الإلكتروني قبل استخدام الواجهة.',
        'account_inactive' => 'هذا الحساب معطّل.',
        'account_unscoped' => 'الحساب غير مرتبط بمؤسسة.',
        'token_expired' => 'انتهت صلاحية الجلسة. سجّل الدخول من جديد.',
        'token_revoked' => 'أُلغي هذا الرمز.',
        'token_mismatch' => 'الرمز لا يطابق الجلسة.',
        'token_not_refresh' => 'هذا المسار يطلب رمز تجديد وليس رمز وصول.',
        'refresh_token_invalid' => 'رمز التجديد غير صالح أو استُخدم مسبقاً.',

        /* الصلاحيات والنطاق */
        'no_screen_permission' => 'لا تملك صلاحية فتح شاشة هذا الموديول.',
        'cross_tenant' => 'السجل غير متاح.',
        'branch_out_of_scope' => 'السجل يقع خارج نطاق فروعك.',
        'no_module_permission' => 'مستوى الصلاحية المطلوب غير ممنوح.',
        'protected_role' => 'هذا دور نظامي محمي من التعديل أو الحذف.',

        /* قواعد العمل */
        'capacity_below_committed' => 'المعتمد أقل من المحجوز/المسجّل بالفعل.',
        'no_available_seat' => 'لا توجد مقاعد متاحة في هذه السعة.',
        'registration_requires_accept' => 'التسجيل يتطلب قرار قبول أولاً.',
        'invalid_transition' => 'الانتقال إلى هذه الحالة غير مسموح من الحالة الحالية.',
        'one_application_per_opportunity_per_year' => 'يوجد طلب واحد للفرصة في نفس السنة الدراسية.',
        'choose_academic_year_first' => 'يجب اختيار السنة الدراسية أولاً.',
        'invalid_decision' => 'نوع القرار غير صالح.',
        'invalid_document_status' => 'حالة المستند غير صالحة.',
        'invalid_campaign_transition' => 'انتقال حالة الحملة غير مسموح.',
        'campaign_launch_incomplete' => 'الحملة ناقصة متطلبات الإطلاق.',
        'organization_not_ready_to_publish' => 'ملف المؤسسة غير مكتمل للنشر.',
        'template_not_approved' => 'القالب غير معتمد بعد.',
        'channel_disabled' => 'القناة معطلة.',
        'last_admin_cannot_be_removed' => 'لا يمكن إلغاء صلاحية آخر مدير في المؤسسة.',
        'plan_in_use' => 'الخطة مستخدمة في اشتراك حالي.',
        'already_subscribed' => 'المؤسسة مشتركة في هذه الخطة بالفعل.',
        'immutable_state' => 'لا يمكن تعديل سجل في حالة نهائية.',
        'cannot_modify_self' => 'لا يمكنك تغيير حالة حسابك أنت.',
        'role_in_use' => 'هذا الدور ما زال مسنَداً إلى أعضاء.',
        'role_key_exists' => 'يوجد دور بهذا المفتاح بالفعل.',
        'plan_protected' => 'هذه خطة نظام ولا يمكن تعديلها ولا حذفها.',
        'plan_inactive' => 'هذه الخطة لم تعد متاحة.',
        'plan_key_exists' => 'يوجد خطة بهذا المفتاح بالفعل.',
        'no_active_subscription' => 'لا يوجد اشتراك حي لإلغائه.',
        'approval_not_present' => 'القالب غير معتمد، فلا اعتماد يُسحب.',

        /* أخطاء الحقول */
        'required' => 'هذا الحقل مطلوب.',
        'invalid_field' => 'قيمة الحقل غير صالحة.',
        'invalid_reference' => 'القيمة المختارة غير متاحة.',
        'duplicate' => 'القيمة مستخدمة مسبقاً.',
        'out_of_range' => 'القيمة خارج النطاق المسموح.',
        'invalid_filter' => 'قيمة التصفية غير صالحة.',
        'invalid_sort' => 'مفتاح الترتيب غير مدعوم.',
        'unknown_resource' => 'المورد المطلوب غير معروف.',
        'invalid_action' => 'الإجراء المطلوب غير مدعوم.',

        /* ترقيم */
        'invalid_page' => 'رقم الصفحة غير صالح.',
        'invalid_per_page' => 'حجم الصفحة خارج النطاق المسموح.',

    ],

];
