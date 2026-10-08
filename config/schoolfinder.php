<?php

/*
 * School Finder — الإعدادات المركزية للوحة المؤسسة
 *
 * المصدر: "لوحة المؤسسة — ملف التسليم للمطوّر.pdf"
 * أي قيمة داخل أقواس [ ] في المرجع هي قرار معلق وتبقى هنا قابلة للضبط
 * ولا تُبنى كقيمة نهائية في الكود.
 */

/* رموز العملات المعتمدة في اللوحة (مصدر واحد) — توفرها M10/M11 وأدلة الرسوم. */
$currencies = ['SAR', 'EGP', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'JOD'];

return [

    'currencies' => $currencies,

    /*
     * موديولات اللوحة الاثنا عشر.
     * الأكواد M01..M12 واردة في المرجع ولا يجوز تغييرها.
     */
    'modules' => [
        'M01' => [
            'key' => 'dashboard',
            'icon' => 'home',
            'name' => 'الرئيسية',
            'group' => 'operations',
            'route' => 'dashboard',
            'screens' => 1,
            // له نسخة هاتف (ملف التسليم ص 3)
            'mobile' => true,
        ],
        'M02' => [
            'key' => 'leads',
            'icon' => 'users',
            'name' => 'العملاء المحتملون',
            'group' => 'operations',
            'route' => 'leads.index',
            'screens' => 12,
            // له نسخة هاتف (ملف التسليم ص 3)
            'mobile' => true,
        ],
        'M03' => [
            'key' => 'visits',
            'icon' => 'calendar',
            'name' => 'الزيارات والمواعيد',
            'group' => 'operations',
            'route' => 'visits.index',
            'screens' => 4,
            // له نسخة هاتف (ملف التسليم ص 3)
            'mobile' => true,
        ],
        'M04' => [
            'key' => 'applications',
            'icon' => 'document',
            'name' => 'التقديم والقبول',
            'group' => 'operations',
            'route' => 'applications.index',
            'screens' => 9,
        ],
        'M05' => [
            'key' => 'seats',
            'icon' => 'grid',
            'name' => 'المقاعد والرسوم',
            'group' => 'operations',
            'route' => 'seats.index',
            'screens' => 4,
        ],
        'M12' => [
            'key' => 'communications',
            'icon' => 'chat',
            'name' => 'التواصل والإشعارات',
            'group' => 'operations',
            'route' => 'communications.index',
            'screens' => 3,
            // لوحة التصميم: التواصل والإشعارات شاشة داخل الإعدادات (M11 S07) لا بند مستقل في القائمة.
            // الكود والصلاحيات والمسارات باقية؛ القائمة تُبرز M11 عند فتحها.
            'nav' => false,
            'nav_parent' => 'M11',
        ],
        'M06' => [
            'key' => 'organization',
            'icon' => 'building',
            'name' => 'ملف المؤسسة',
            'group' => 'growth',
            'route' => 'organization.index',
            'screens' => 10,
        ],
        'M07' => [
            'key' => 'campaigns',
            'icon' => 'megaphone',
            'name' => 'الإعلانات الذكية',
            'group' => 'growth',
            'route' => 'campaigns.index',
            'screens' => 7,
        ],
        'M08' => [
            'key' => 'reports',
            'icon' => 'chart',
            'name' => 'التقارير والتحليلات',
            'group' => 'growth',
            'route' => 'reports.index',
            'screens' => 8,
        ],
        'M09' => [
            'key' => 'team',
            'icon' => 'user-circle',
            'name' => 'الفريق والصلاحيات',
            'group' => 'administration',
            'route' => 'team.index',
            'screens' => 4,
        ],
        'M10' => [
            'key' => 'subscription',
            'icon' => 'card',
            'name' => 'الاشتراك والفوترة',
            'group' => 'administration',
            'route' => 'subscription.index',
            'screens' => 5,
        ],
        'M11' => [
            'key' => 'settings',
            'icon' => 'cog',
            'name' => 'الإعدادات',
            'group' => 'administration',
            'route' => 'settings.index',
            'screens' => 14,
        ],
    ],

    /*
     * رابط «المساعدة والدعم» أسفل القائمة الجانبية — [ ] قرار معلق: قناة الدعم لم تُحدد.
     */
    'support_url' => env('SF_SUPPORT_URL'),

    'module_groups' => [
        'operations' => 'التشغيل',
        'growth' => 'الحضور والنمو',
        'administration' => 'الإدارة',
    ],

    /*
     * شعار اللوحة كما يظهر في المرجع البصري.
     */
    'brand' => [
        'name_ar' => 'لوحة المؤسسة',
        'short' => 'SF',
        'fullname' => 'School Finder',
    ],

    /*
     * حسابات السعة — معادلة معتمدة من المرجع (M05 S01):
     * المتاح = السعة المعتمدة - المسجلون - الحجوزات الفعالة.
     */
    'admissions' => [
        /*
         * [ ] مدة حجز المقعد (أيام) — قرار معلق (M11 S06).
         * مثال توضيحي في المرجع: 30 يوماً، لم يُعتمد.
         */
        'reservation_duration' => env('SF_RESERVATION_DURATION', 30),

        /*
         * [ ] مهلة الرد الأول على الاستفسار (ساعات) — قرار معلق (M11 S03).
         */
        'first_response_hours' => env('SF_FIRST_RESPONSE_HOURS', 4),

        /*
         * [ ] توقيت تذكير الزيارة (ساعات قبل الموعد) — قرار معلق (M11 S05).
         */
        'visit_reminder_hours' => env('SF_VISIT_REMINDER_HOURS', 24),

        /*
         * [ ] مهلة إلغاء الزيارة (ساعات) — قرار معلق (M11 S05).
         */
        'visit_cancellation_hours' => env('SF_VISIT_CANCELLATION_HOURS', 24),

        /*
         * [ ] مدة الموعد الافتراضية للزيارة (دقيقة) — قرار معلق (M11 S05).
         */
        'visit_duration_minutes' => env('SF_VISIT_DURATION_MINUTES', 45),

        /*
         * [ ] مدة خمول الفرصة قبل اعتبارها غير نشطة (أيام) — قرار معلق (M11 S03).
         */
        'inactive_days' => env('SF_OPPORTUNITY_INACTIVE_DAYS', 30),
    ],

    /*
     * نموذج الإسناد للتقارير (M11 S07 / M08) — قرار معلق.
     */
    'attribution' => [
        'window_days' => env('SF_ATTRIBUTION_WINDOW_DAYS', 30),
        'unattributed_label' => 'غير منسوب',
        'model_codified' => false, // نسخ النموذج غير معتمد بعد
        // [ ] إصدار تعريف الإسناد — يُنشأ عند اعتماد النموذج (M11 S07)؛ null = لم يُعتمد.
        'definition_version' => env('SF_ATTRIBUTION_DEFINITION_VERSION'),
    ],

    /*
     * العملاء المحتملون M02 — رحلة العميل.
     * المراحل مبنية على مخطط التدفق في المرجع (صفحة 4):
     * فرصة → استفسار/مكالمة → زيارة (اختيارية) → طلب → قرار → حجز → تسجيل.
     * الألوان يجب أن تقع ضمن سلم شارات نظام التصميم.
     */
    'opportunity' => [
        'channels' => ['whatsapp', 'sms', 'phone', 'chat', 'email', 'form', 'other'],
        'has_selection_channel' => false,
        /* صلات القرابة في النموذج الموحد (الحقل 9)، والمؤنث منها لعرض «ولية أمر». */
        'relations' => ['أم', 'أب', 'جدة', 'جد', 'أخت', 'أخ', 'خالة', 'عمة', 'خال', 'عم', 'وصي'],
        'female_relations' => ['أم', 'جدة', 'أخت', 'خالة', 'عمة'],
        'stages' => [
            'new' => ['color' => 'gray', 'order' => 1, 'terminal' => false],
            'contacted' => ['color' => 'blue', 'order' => 2, 'terminal' => false],
            'visit' => ['color' => 'amber', 'order' => 3, 'terminal' => false],
            'applied' => ['color' => 'teal', 'order' => 4, 'terminal' => false],
            'decision' => ['color' => 'primary', 'order' => 5, 'terminal' => false],
            'enrolled' => ['color' => 'green', 'order' => 6, 'terminal' => true],
            'rejected' => ['color' => 'red', 'order' => 99, 'terminal' => true],
        ],
        /*
         * حالات تسليم الاستفسارات (M12/M02 S20):
         * أُرسل / سُلّم / قُرئ / فشل.
         */
        'inquiry_statuses' => ['submitted', 'delivered', 'read', 'failed'],

        /*
         * C-1 (Phase 2): مرحلة CRM — محور مستقل عن `status` القديم (الذي يبقى لعقد /api/v1).
         * المراحل الست من PDF ص 3: جديد · تم التواصل · مؤهل · زيارة محجوزة · جاهز للتقديم · تم التحويل للتقديم.
         * manual = يغيّرها الموظف بإجراء «تغيير المرحلة» (للأمام فقط)؛ ready بإجراء «وسم جاهزًا»
         * بعد التحقق؛ converted بإنشاء طلب فعليّ وحده.
         */
        'crm_stages' => [
            'new' => ['color' => 'gray', 'order' => 1, 'manual' => true],
            'contacted' => ['color' => 'blue', 'order' => 2, 'manual' => true],
            'qualified' => ['color' => 'indigo', 'order' => 3, 'manual' => true],
            'visit_booked' => ['color' => 'amber', 'order' => 4, 'manual' => true],
            'ready' => ['color' => 'teal', 'order' => 5, 'manual' => false],
            'converted' => ['color' => 'green', 'order' => 6, 'manual' => false],
        ],

        /*
         * نتيجة الفرصة: مفتوحة / مغلقة بسبب مكتوب. لا قائمة أسباب في PDF ولا في الإعدادات،
         * فالسبب نص حرّ إلزامي (قرار المفردات معلّق — docs/PHASE_2_M02_IMPLEMENTATION.md §16).
         */
        'outcomes' => ['open', 'closed'],

        /*
         * C-3: حالة معالجة الاستفسار (على الصف الجذر). الانتظار مشتق لا مخزَّن.
         */
        'inquiry_processing_statuses' => [
            'new' => ['color' => 'gray'],
            'in_progress' => ['color' => 'blue'],
            'replied' => ['color' => 'teal'],
            'closed' => ['color' => 'green'],
        ],
    ],

    /*
     * طلبات العرض القادمة من الموقع العام (EduHub landing).
     * الطلب يُنشأ كفرصة M02 دون مستخدم مسجّل، فلا بد من تحديد المنظمة والفرع
     * المستقبلين هنا. عند ترك الحقل فارغًا يُستخدم fallback: أول منظمة في
     * القاعدة + أول فرع لها + السنة الجارية.
     */
    'public_leads' => [
        'organization_id' => env('SF_PUBLIC_LEAD_ORG'),
        'branch_id' => env('SF_PUBLIC_LEAD_BRANCH'),
        'academic_year_id' => env('SF_PUBLIC_LEAD_YEAR'),
        /** مسؤول استقبال الطلب (nullable) — null = غير مُسنَد. */
        'assigned_to' => env('SF_PUBLIC_LEAD_ASSIGNED'),
        'source' => 'form',
        'label' => 'EduHub landing',
    ],

    /*
     * C-4: مهام المتابعة على الفرصة. أربع حالات فقط؛ الدلاء (متأخرة/اليوم/هذا الأسبوع/لاحقاً) مشتقة.
     */
    'tasks' => [
        'statuses' => [
            'open' => ['color' => 'blue', 'active' => true],
            'in_progress' => ['color' => 'teal', 'active' => true], // fx-leads: b-teal كما في لوحة التصميم ص 69
            'done' => ['color' => 'green', 'active' => false],
            'cancelled' => ['color' => 'gray', 'active' => false],
        ],
        'buckets' => ['overdue', 'today', 'this_week', 'later'],
    ],

    /*
     * التقديم والقبول M04 — الطلبات.
     * قاعدة المرجع: طلب واحد لكل فرصة في العام نفسه؛ العام يُختار قبل أول حفظ؛
     * القرار لا يُشتق من اكتمال المستندات ولا من التقييم؛
     * القرار ≠ الحجز ≠ التسجيل (القرار مشروع قائم بذاته).
     */
    'application' => [
        /*
         * حالات الطلب على مسار التحويل. «مسجّل» و«منسحب» نهائيتان.
         */
        'statuses' => [
            'draft' => ['color' => 'gray', 'order' => 0, 'terminal' => false],
            'submitted' => ['color' => 'blue', 'order' => 1, 'terminal' => false],
            'docs_review' => ['color' => 'amber', 'order' => 2, 'terminal' => false],
            'evaluation' => ['color' => 'teal', 'order' => 3, 'terminal' => false],
            'interview' => ['color' => 'indigo', 'order' => 4, 'terminal' => false],
            'decision' => ['color' => 'primary', 'order' => 5, 'terminal' => false],
            'enrolled' => ['color' => 'green', 'order' => 6, 'terminal' => true],
            'withdrawn' => ['color' => 'red', 'order' => 99, 'terminal' => true],
        ],
        /*
         * أنواع القرار (M04 S40): القبول / قائمة الانتظار / الرفض.
         */
        'decision_types' => ['accept', 'waitlist', 'reject'],
        /*
         * القائمة الافتراضية لمستندات الطلب — تُشتق من سياسة القبول
         * للفرع والصف والعام (M04 S20)؛ المستند تابع وليس كياناً مستقلاً.
         *
         * المفاتيح هنا هي نفسها في SettingService::documentTypes() وفي
         * افتراض S04، ولا يجوز أن تختلف: القائمة تُعرض للمدير ليختار
         * «مطلوب/اختياري» بمفاتيحها، وsyncDocuments() تبني السطور
         * بهذه المفاتيح. اختلاف Vocabulary يجعل اختيار المدير بلا أثر
         * على أي طلب، ويمنع التعليم على المستندات التي بُنيت فعلاً.
         *
         * القيم هنا هي الافتراض عند غياب إعداد للمؤسسة؛SettingService
         * هو المرجع عند وجوده.
         */
        'documents' => [
            ['key' => 'id_copy', 'name' => 'صورة الهوية', 'required' => true],
            ['key' => 'birth_cert', 'name' => 'شهادة الميلاد', 'required' => true],
            ['key' => 'transcript', 'name' => 'كشف الدرجات السابق', 'required' => true],
            ['key' => 'photo', 'name' => 'صور شخصية', 'required' => true],
            ['key' => 'medical_report', 'name' => 'الملف الطبي', 'required' => false],
            ['key' => 'guardian_id', 'name' => 'هوية ولي الأمر', 'required' => false],
            ['key' => 'consent', 'name' => 'تفويض/إقرار', 'required' => false],
            ['key' => 'transfer', 'name' => 'شهادة نقل', 'required' => false],
            ['key' => 'vaccination', 'name' => 'شهادة التحصين', 'required' => false],
        ],
    ],

    /*
     * الزيارات والمواعيد M03 — المسار.
     * قاعدة المرجع: الزيارة اختيارية في رحلة العميل («المسار يكتمل جزئاً من التوفر دونها»)
     * ولا تُخلط مع عدادات الفرص؛ الزيارة تحمل وقتاً ومكاناً ومسؤولاً (المسؤول اختياري).
     */
    'visit' => [
        /*
         * حالات الزيارة. «أُكملت» و«أُلغيت» نهائيتان.
         */
        'statuses' => [
            'scheduled' => ['color' => 'blue', 'order' => 1, 'terminal' => false],
            'completed' => ['color' => 'green', 'order' => 2, 'terminal' => true],
            'cancelled' => ['color' => 'red', 'order' => 3, 'terminal' => true],
        ],
        /*
         * نتائج الزيارة المكتملة: حضر / لم يحضر.
         */
        'results' => ['attended', 'no_show'],
        /*
         * نوع الموعد (تقويم M03).
         */
        'types' => ['school_visit', 'scheduled_call', 'video_call'],
        /*
         * حالة العرض في التقويم والقائمة — مشتقة من status + confirmed_at + result:
         * محجوزة · مؤكدة · تمت · لم يحضر · ملغاة. الحالة مكتوبة داخل كل موعد ولا تعتمد على اللون وحده.
         */
        'display_statuses' => [
            'booked' => 'blue',
            'confirmed' => 'teal',
            'done' => 'green',
            'no_show' => 'red',
            'cancelled' => 'gray',
        ],
    ],

    /*
     * المقاعد والرسوم M05.
     * المعادلة المعتمدة (S10): المتاح = السعة المعتمدة − المسجّلون − الحجوزات الفعّالة.
     * القبول يستهلك المقعد مرة واحدة؛ انتهاء الحجز يعيد المقعد تلقائياً دون إلغاء القرار
     * (تظهر الحجوزات المنتهية في سجل التدقيق).
     */
    'seats' => [
        'fee_kinds' => [
            'admission' => 'رسم القبول',
            'registration' => 'رسم التسجيل',
            'installment' => 'قسط دراسي',
        ],

        /*
         * لوحة التصميم M05 (ص 24–27). التسميات في lang/ar/m05.php (وlang/en).
         * المراحل لتجميع مصفوفة المقاعد (سطر سعة بلا مرحلة يُعرض «مرحلة غير محددة»).
         */
        'stages' => ['kg', 'primary', 'prep', 'secondary'],
        // تنبيه الإشغال: صفّ متاحه هذا العدد أو أقل يُعلَّم «منخفض» (S01).
        'low_available_threshold' => 4,
        // الحجز (S02): التمديد مرة واحدة بعدد أيام محدد، بسبب مكتوب وصلاحية.
        'hold_extension' => ['max' => 1, 'days' => 5],
        // «تقارب الانتهاء»: حجز فعّال ينتهي خلال هذه الأيام.
        'hold_expiring_days' => 3,
        // دليل الرسوم (S03).
        'fee_periodicities' => ['once', 'annual', 'term', 'monthly'],
        'fee_scopes' => ['all_grades', 'per_branch_grade', 'by_route', 'custom'],
        // الخصومات والمنح (S04).
        'discount_kinds' => ['percentage', 'fixed', 'grant'],
        'discount_eligibility' => ['siblings', 'early_payment', 'staff', 'other'],
        'discount_limits' => ['per_family', 'per_application', 'per_year', 'unlimited'],
    ],

    /*
     * التواصل والإشعارات M12 — القنوات والقوالب وسجل التسليم.
     * قاعدة المرجع: المحادثات تُسجَّل في نشاط العميل (M02) وحدها، ولا يُكرَّر نص الرسالة في السجل؛
     * سجل التسليم يحمل رابطاً للمحادثة/الطلب مع حالة تسليم (أُرسلت / سُلّمت / قُرئت / فشلت).
     */
    'comms' => [
        /*
         * قنوات التواصل المتاحة. مفاتيح القنوات نفسها في opportunity.channels.
         * الحقل disabled_if يوقف تفعيل القناة (رمز [ ] قرار معلق).
         */
        'channels' => [
            'whatsapp' => ['enabled' => true, 'color' => 'green'],
            'sms' => ['enabled' => true, 'color' => 'blue'],
            'email' => ['enabled' => true, 'color' => 'amber'],
            'phone' => ['enabled' => false, 'color' => 'gray'],
        ],
        /*
         * حالات التسليم. «قُرئت» و«فشلت» نهائيتان؛ الفاشلة قابلة لإعادة الإرسال.
         * المفاتيح نفسها في opportunity.inquiry_statuses.
         */
        'delivery_statuses' => [
            // أُرسلت = غادرت اللوحة · قُبلت = استلمها المزوّد · سُلّمت = حيث يوفر الموفر التأكيد · قُرئت = حيث تتوفر.
            'sent' => ['color' => 'blue', 'order' => 1, 'terminal' => false],
            'accepted' => ['color' => 'purple', 'order' => 2, 'terminal' => false],
            'delivered' => ['color' => 'teal', 'order' => 3, 'terminal' => false],
            'read' => ['color' => 'green', 'order' => 4, 'terminal' => true],
            'failed' => ['color' => 'red', 'order' => 99, 'terminal' => true],
        ],
        /*
         * سيناريوهات القوالب. القيم داخل [ ] قرارات معلقة تبقى قابلة للضبط.
         */
        'template_scenarios' => [
            'welcome',
            'followup',
            'visit_reminder',
            'acceptance',
            'registration',
            'general',
        ],
    ],

    /*
     * الفريق والصلاحيات M09 — الأعضاء والأدوار ونطاق الوصول وسجل التدقيق.
     * قواعد المرجع: الأدوار النظامية (super-admin / admissions-manager) للقراءة فقط ولا تُعدَّل ولا تُحذف؛
     * لا يُسمح بتعطيل المستخدم الحالي ولا بإزالة آخر تعيين يملك دور المدير العام (منع قفل النظام)؛
     * نطاق الوصول = كل الفروع (null) أو قائمة فروع محددة (branch_scope).
     */
    'team' => [
        'protected_role_keys' => ['super-admin', 'admissions-manager'],
        /*
         * مستويات الصلاحيات المعروضة في شاشة الأدوار — بنفس مفاتيح RolesAndPermissionsSeeder.
         */
        'levels' => ['screen', 'record', 'link', 'export', 'document'],
    ],

    /*
     * ملف المؤسسة M06 — البيانات الأساسية والفروع والبرامج والمرافق والوسائط،
     * والمعاينة والنشر والمراجعات والمتابعون وسجل النشر.
     * قواعد المرجع: النشر/سحب النشر أثر رسمي يُقيَّد في سجل النشر والتدقيق؛
     * «الشاشة التي تُنشر لا تُفرَّغ أبداً» (تظل خطواتها ثابتة بعد التشغيل).
     */
    'org' => [
        'facility_types' => [
            'classroom' => 'فصل دراسي',
            'lab' => 'معمل',
            'library' => 'مكتبة',
            'gym' => 'صالة رياضية',
            'mosque' => 'مصلى',
            'music' => 'استوديو موسيقى',
            'arts' => 'استوديو فنون',
            'clinic' => 'عيادة',
            'cafeteria' => 'مقصف',
            'playground' => 'ملعب',
            'other' => 'أخرى',
        ],
        'facility_statuses' => [
            'active' => ['color' => 'green'],
            'maintenance' => ['color' => 'amber'],
        ],
        'media_types' => [
            'logo' => ['color' => 'gray'],
            'photo' => ['color' => 'blue'],
            'video' => ['color' => 'teal'],
            'brochure' => ['color' => 'purple'],
        ],
        'review_statuses' => [
            'pending' => ['color' => 'amber'],
            'approved' => ['color' => 'green'],
            'hidden' => ['color' => 'gray'],
        ],
        'follower_sources' => [
            'website',
            'social',
            'referral',
            'event',
            'other',
        ],
        'stages' => [
            'initial' => 'ابتدائي',
            'middle' => 'متوسط',
            'secondary' => 'ثانوي',
        ],
        'publish' => [
            'required_fields' => ['name', 'description', 'phone', 'email', 'address', 'website'],
        ],
        /*
         * الصفوف المستهدفة لحملة (الجمهور — الخطوة 2). نقاط دخول لجميع الأعمار في الديمو.
         * أسماء العرض في messages.campaigns.target_grades.
         */
        'target_grades' => [
            'الأول الابتدائي',
            'الثاني الابتدائي',
            'الأول المتوسط',
            'الثالث المتوسط',
            'الأول الثانوي',
            'الثاني الثانوي',
        ],
    ],

    /*
     * الإعلانات الذكية M07 — الحملات وإنشاء الحملة (4 خطوات) وملف الحملة.
     * قواعد المرجع: أرقام الحملات لا تُعرض إلا بنموذج إسناد (M07 S03 / M08 S03)؛
     * ما لم يُنسب يبقى «غير منسوب» ظاهراً ولا يُوزع تلقائياً على الحملات؛
     * إصدار تعريف جديد يُنشئ نسخة تعريف جديدة ولا يعيد كتابة التاريخ.
     */
    'campaigns' => [
        'objectives' => [
            'awareness' => ['color' => 'blue'],
            'leads' => ['color' => 'teal'],
            'enrollment' => ['color' => 'green'],
            'events' => ['color' => 'purple'],
        ],
        'channels' => [
            'google' => ['color' => 'blue'],
            'meta' => ['color' => 'purple'],
            'whatsapp' => ['color' => 'green'],
            'sms' => ['color' => 'teal'],
            'radio' => ['color' => 'amber'],
            'billboard' => ['color' => 'gray'],
            'other' => ['color' => 'gray'],
            // مواضع الظهور داخل School Finder (باقات المعالج).
            'schoolfinder' => ['color' => 'teal'],
        ],
        'statuses' => [
            'draft' => ['color' => 'gray'],
            'active' => ['color' => 'green'],
            'paused' => ['color' => 'amber'],
            'ended' => ['color' => 'gray'], // fx-leads: b-gray في لوحة التصميم (ص 38، 70)
            'archived' => ['color' => 'gray'],
        ],
        'currencies' => $currencies,
        'terminals' => ['ended', 'archived'],
        /*
         * معالج الإنشاء حسب تصميم M07 S02 (الخطوة 1: الاستهداف والنتيجة).
         *
         * «النتيجة المطلوبة» غير الباقة وغير مصدر العميل: تحدد زر الإجراء في المحتوى الإبداعي،
         * وتُملأ منها objective القديمة حتى يبقى عقد /api/v1 والتقارير كما هي.
         */
        'outcomes' => [
            'visit' => ['objective' => 'leads', 'cta' => 'book_visit'],
            'inquiry' => ['objective' => 'leads', 'cta' => 'send_inquiry'],
            'application' => ['objective' => 'enrollment', 'cta' => 'start_application'],
            'event' => ['objective' => 'events', 'cta' => 'register_event'],
        ],
        'ctas' => ['book_visit', 'send_inquiry', 'start_application', 'register_event', 'learn_more'],

        /* المراحل مرتبة تصاعدياً كمراحل القبول في المؤسسة. التسميات في messages.campaigns.stages. */
        'stages' => ['kg', 'primary', 'prep', 'secondary'],

        /* نوع التعليم أو المنهج — اختياري؛ بلا اختيار = «كل المناهج». */
        'curricula' => ['international', 'languages', 'arabic', 'igcse', 'american', 'ib'],

        /*
         * جغرافيا الاستهداف حسب دولة المؤسسة (CampaignService::geography):
         * الدولة تُستنتج من منطقة المؤسسة الزمنية، ومدن فروعها النشطة تظهر أولاً.
         * المحافظة/المدينة ← المناطق ← الأحياء. مدينة بلا مناطق تُستهدف كاملة،
         * ومنطقة بلا أحياء محددة تُستهدف كاملة. قوائم قابلة للتعديل والتوسعة هنا.
         * دولة بلا قائمة: تُشتق المدن من عناوين الفروع فقط.
         */
        'timezone_country' => [
            'Asia/Riyadh' => 'SA',
            'Africa/Cairo' => 'EG',
            'Asia/Dubai' => 'AE',
            'Asia/Baghdad' => 'IQ',
        ],
        'geo_by_country' => [
          'SA' => [
            'الرياض' => [
                'وسط الرياض' => ['العليا', 'السليمانية', 'الورود', 'الملز', 'المربع', 'المروج'],
                'شمال الرياض' => ['النخيل', 'الملقا', 'الياسمين', 'النرجس', 'حطين', 'الصحافة', 'العقيق', 'الغدير'],
                'شرق الرياض' => ['الروضة', 'النسيم', 'الريان', 'القدس', 'الحمراء'],
                'غرب الرياض' => ['عرقة', 'ظهرة لبن', 'السويدي', 'لبن'],
                'جنوب الرياض' => ['الشفا', 'العزيزية', 'الدار البيضاء', 'بدر'],
            ],
            'جدة' => [
                'شمال جدة' => ['الشاطئ', 'الزهراء', 'المحمدية', 'أبحر الشمالية', 'النعيم'],
                'وسط جدة' => ['البلد', 'الرويس', 'مشرفة', 'الحمراء'],
                'جنوب جدة' => [],
            ],
            'الدمام' => [], 'الخبر' => [], 'الظهران' => [], 'مكة المكرمة' => [], 'المدينة المنورة' => [],
            'الطائف' => [], 'بريدة' => [], 'الأحساء' => [], 'الجبيل' => [], 'تبوك' => [], 'أبها' => [],
            'خميس مشيط' => [], 'حائل' => [], 'جازان' => [], 'نجران' => [], 'ينبع' => [],
          ],
          'EG' => [
            'القاهرة' => [
                'مدينة نصر' => ['الحي الأول', 'الحي السابع', 'الحي الثامن', 'الحي العاشر', 'المنطقة السادسة', 'عباس العقاد', 'مكرم عبيد', 'زهراء مدينة نصر'],
                'مصر الجديدة' => ['الكوربة', 'روكسي', 'الميرغني', 'النزهة', 'شيراتون', 'ألماظة'],
                'التجمع الخامس' => ['النرجس', 'اللوتس', 'البنفسج', 'الياسمين', 'جنوب الأكاديمية', 'الحي الأول'],
                'المعادي' => ['المعادي الجديدة', 'دجلة', 'سرايات المعادي', 'زهراء المعادي'],
                'الرحاب' => [],
                'مدينتي' => [],
                'الشروق' => [],
                'مدينة بدر' => [],
                'المقطم' => [],
                'الزمالك' => [],
                'شبرا' => [],
                'حلوان' => [],
            ],
            'الجيزة' => [
                'الشيخ زايد' => ['الحي الأول', 'الحي الثاني', 'الحي السادس', 'بيفرلي هيلز'],
                'السادس من أكتوبر' => ['الحي المتميز', 'الحصري', 'الحي السابع', 'حدائق أكتوبر'],
                'الدقي' => [],
                'المهندسين' => [],
                'الهرم' => [],
                'فيصل' => [],
                'حدائق الأهرام' => [],
            ],
            'الإسكندرية' => [
                'سموحة' => [],
                'ستانلي' => [],
                'المنتزه' => [],
                'سيدي جابر' => [],
                'العجمي' => [],
                'محرم بك' => [],
            ],
            'القليوبية' => [], 'الشرقية' => [], 'الدقهلية' => [], 'الغربية' => [], 'المنوفية' => [],
            'البحيرة' => [], 'كفر الشيخ' => [], 'دمياط' => [], 'بورسعيد' => [], 'الإسماعيلية' => [],
            'السويس' => [], 'الفيوم' => [], 'بني سويف' => [], 'المنيا' => [], 'أسيوط' => [],
            'سوهاج' => [], 'قنا' => [], 'الأقصر' => [], 'أسوان' => [], 'البحر الأحمر' => [],
            'الوادي الجديد' => [], 'مطروح' => [], 'شمال سيناء' => [], 'جنوب سيناء' => [],
          ],
        ],

        /*
         * زر الإجراء المتاح لكل نتيجة مطلوبة (الخطوة 2)، ومسار الوجهة داخل School Finder.
         */
        'outcome_ctas' => [
            'visit' => ['book_visit', 'learn_more'],
            'inquiry' => ['send_inquiry', 'learn_more'],
            'application' => ['start_application', 'learn_more'],
            'event' => ['register_event', 'learn_more'],
        ],
        'landing_paths' => [
            'visit' => 'booking', 'inquiry' => 'inquiry', 'application' => 'apply', 'event' => 'events',
        ],
        'landing_host' => env('SF_PUBLIC_HOST', 'schoolfinder.app'),

        /* صورة الإعلان: JPG/PNG حتى 5 ميغابايت بنسبة 1.91:1 (يُقبل هامش بسيط). */
        'image' => ['max_kb' => 5120, 'ratio' => 1.91, 'tolerance' => 0.12],

        /* قوالب جاهزة تملأ العنوان والنص (قابلة للتعديل بالكامل بعد الملء). */
        'creative_templates' => [
            'kg_2026' => ['label' => 'حملة KG 2026', 'headline' => 'احجز مكان طفلك في KG 2026', 'body' => 'تعرف على الفرع والبرامج واحجز زيارة قبل بدء التقديم للعام 2026–2027.'],
            'open_day' => ['label' => 'Open Day', 'headline' => 'يوم مفتوح لأولياء الأمور', 'body' => 'زُر المدرسة وتعرّف على الفصول والمعلمين والأنشطة، واسأل عن القبول مباشرة.'],
            'early_bird' => ['label' => 'خصومات التسجيل المبكر', 'headline' => 'خصم التسجيل المبكر متاح الآن', 'body' => 'سجّل مبكرًا واستفد من خصم الرسوم لفترة محدودة. المقاعد محدودة لكل مرحلة.'],
            'transfer' => ['label' => 'نقل طلاب', 'headline' => 'انقل طفلك إلينا بسهولة', 'body' => 'إجراءات نقل واضحة ومتابعة من فريق القبول خطوة بخطوة.'],
            'languages' => ['label' => 'قسم اللغات', 'headline' => 'قسم اللغات — التسجيل مفتوح', 'body' => 'تعليم بلغتين بمعلمين متخصصين وفصول صغيرة. احجز زيارة للتعرف على القسم.'],
            'american' => ['label' => 'قسم American', 'headline' => 'القسم الأمريكي — التسجيل مفتوح', 'body' => 'منهج أمريكي بأنشطة تفاعلية ومتابعة فردية. احجز زيارة للتعرف على القسم.'],
            'summer' => ['label' => 'Summer Camp', 'headline' => 'Summer Camp — سجّل الآن', 'body' => 'برنامج صيفي بأنشطة رياضية وفنية وتعليمية للأعمار من 4 إلى 12 سنة.'],
        ],

        /*
         * الباقات (الخطوة 3): السعر أسبوعي بالجنيه. null = سعر لم يُعتمد بعد ويظهر «[سعر الباقة]» ولا يُدفع.
         * capacity = عدد الحملات المتزامنة في اليوم لهذه الباقة؛ يوم بلغه «محجوز بالكامل».
         */
        'packages' => [
            'pro' => [
                'price' => env('SF_ADS_PRICE_PRO'), 'capacity' => 3,
                'placements' => ['side_banner', 'under_filter', 'between_cards', 'top_banner', 'search_priority'],
                'management' => ['unlimited_inquiries', 'full_lead_data', 'full_leads_page', 'all_statuses', 'comm_channels', 'advanced_reports'],
                'inquiries' => 'unlimited', 'leads' => 'full',
            ],
            'growth' => [
                'price' => env('SF_ADS_PRICE_GROWTH'), 'capacity' => 4,
                'placements' => ['side_banner', 'under_filter', 'between_cards'],
                'management' => ['more_inquiries', 'lead_source_data', 'change_status'],
                'inquiries' => 'more', 'leads' => 'limited',
            ],
            'starter' => [
                'price' => env('SF_ADS_PRICE_STARTER'), 'capacity' => 6,
                'placements' => ['side_banner', 'under_filter'],
                'management' => ['limited_inquiries', 'basic_guardian_data', 'views_reports'],
                'inquiries' => 'limited', 'leads' => 'none',
            ],
        ],
        'placements' => ['side_banner', 'under_filter', 'between_cards', 'top_banner', 'search_priority'],
        'management_features' => [
            'starter' => ['limited_inquiries', 'basic_guardian_data', 'views_reports', 'leads_page', 'change_status'],
            'growth' => ['more_inquiries', 'lead_source_data', 'change_status', 'comm_channels_tpl', 'journey_analysis'],
            'pro' => ['unlimited_inquiries', 'full_lead_data', 'full_leads_page', 'all_statuses', 'comm_channels', 'advanced_reports'],
        ],
        'max_days' => 7,

        /*
         * M07 (تصميم الصفحة 41): ما تقرؤه الحملة من موديولات أخرى لكل باقة — [مفتاح، متاح؟].
         * سقف الاستفسارات «[من تعريف الخطة]» قرار معلّق في الاشتراك والفوترة.
         */
        'package_reads' => [
            'pro' => [['inquiry_cap', true], ['full_lead_data', true], ['leads_screen', true], ['status_by_role', true], ['channels_from_settings', true], ['advanced_reports', true]],
            'growth' => [['inquiry_cap', true], ['lead_source_data', true], ['status_by_role', true], ['journey_analysis', false]],
            'starter' => [['inquiry_cap', true], ['basic_guardian_data', true], ['views_reports', true], ['status_by_role', false]],
        ],

        'wizard' => [
            'steps' => 4,
            'required_for_launch' => ['basics', 'audience', 'channels'],
        ],
    ],

    /*
     * ملفات مستندات الطلب (P1.7).
     *
     * القرص خاصّ افتراضياً. مستند Plasticity ليس عنواناً عاماً
     * يُخمَّن: `organization_id + application_id + key` أرقام
     * متسلسلة، فمن يعرفها يستطيع بناء مسار أي ملف. لذلك لا مسار
     * ثابت يُستنتج، بل معرّف عشوائي يُخزَّن، والوصول برابط موقّع
     * قصير العمر.
     *
     * والمسار يبني على مفتاح المستند لا اسمه: `transcript.pdf`
     * يكشف نوع الملف ويصعب تخمينه، بينما `guardian_id` مقروء.
     * الاسم الأصلي للعرض في قاعدة البيانات فقط ولا يدخل المسار.
     */
    'documents' => [
        'disk' => env('SF_DOCUMENTS_DISK', 'local'),

        'max_kb' => (int) env('SF_DOCUMENTS_MAX_KB', 10240),

        /*
         * أنواع مقبولة: بيضاء صريحة لا `mimetypes/*`. المتصفح
         * يرسل ما يشاء، والسماح العريض يفتح باب HTML أو SVG
         * يُنفَّذ في سياق أصل التطبيق.
         */
        'mimes' => [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ],

        /*
         * امتدادات مسموحة كطبقة ثانية قبل الفحص الحقيقي: refusal
         * مبكر يوفّر قراءة ملف مزيّف. jpeg و jpg اسمان لشيء واحد.
         */
        'extensions' => ['pdf', 'jpg', 'jpeg', 'png', 'webp'],

        /*
         * مدة الحجر. ملفٌ مرفوع لا يُفتح حتى تُفحص. الصفر يعني
         * «بلا حجر» وهو مقبول للتطوير لا للإنتاج: القابل للعزل
         * يُعزل افتراضاً، وتعطيله يفتح كل ما يُرفع بلا فحص.
         */
        'quarantine_minutes' => (int) env('SF_DOCUMENTS_QUARANTINE_MINUTES', 60),

        'signed_url_minutes' => (int) env('SF_DOCUMENTS_URL_MINUTES', 10),

        /*
         * clamd عبر INSTREAM على مقبس TCP.
         *
         * `host` المُعرِّف لا العنوان: نهاية PING قد تعطي عنواناً
         * داخلياً يعجز عنه العميل على شبكة منفصلة.
         *
         * clamd غير موجود ليس `clean`: يترجَم إلى `unavailable`،
         * والملف يبقى محبوساً. لهذا يمكن نشرُ التطبيق بلا ماسح
         * دون أن يُفتح ملف واحد. operational cost عوضه بوابة مفتوحة.
         */
        'clamav' => [
            'host' => env('SF_CLAMAV_HOST', '127.0.0.1:3310'),
            'timeout' => (int) env('SF_CLAMAV_TIMEOUT', 10),
        ],
    ],

];
