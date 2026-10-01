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
        ],
        'M02' => [
            'key' => 'leads',
            'icon' => 'users',
            'name' => 'العملاء المحتملون',
            'group' => 'operations',
            'route' => 'leads.index',
            'screens' => 12,
        ],
        'M03' => [
            'key' => 'visits',
            'icon' => 'calendar',
            'name' => 'الزيارات والمواعيد',
            'group' => 'operations',
            'route' => 'visits.index',
            'screens' => 4,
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
            'group' => 'growth',
            'route' => 'communications.index',
            'screens' => 3,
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
            'sent' => ['color' => 'blue', 'order' => 1, 'terminal' => false],
            'delivered' => ['color' => 'teal', 'order' => 2, 'terminal' => false],
            'read' => ['color' => 'green', 'order' => 3, 'terminal' => true],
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
        ],
        'statuses' => [
            'draft' => ['color' => 'gray'],
            'active' => ['color' => 'green'],
            'paused' => ['color' => 'amber'],
            'ended' => ['color' => 'blue'],
            'archived' => ['color' => 'gray'],
        ],
        'currencies' => $currencies,
        'terminals' => ['ended', 'archived'],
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
