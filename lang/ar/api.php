<?php

/*
 * نصوص أخطاء الواجهة البرمجية.
 *
 * هذه النصوص للعرض فقط. العقد الآلي هو "code" لا النص.
 * أي نص غير مترجم هنا يُعاد كما هو (انظر ApiEnvelope::messageFor).
 */
return [

    'errors' => [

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
