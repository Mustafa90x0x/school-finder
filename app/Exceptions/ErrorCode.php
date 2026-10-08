<?php

namespace App\Exceptions;

/**
 * كتالوج أخطاء الـ API — عقد-machine قابل للقراءة آلياً.
 *
 * كل خطأ يعيد للعميل: code (ثابت) + message (نصّ معروض) + field إن كان خاصاً بحقل.
 * العميل ي branching على code، ولا يتركّب على النصوص العربية.
 */
final class ErrorCode
{
    /* ---------------------------------------------------------------- */
    /* عام */
    /* ---------------------------------------------------------------- */

    public const VALIDATION_FAILED = 'validation_failed';

    public const BUSINESS_CONFLICT = 'business_conflict';

    public const NOT_FOUND = 'not_found';

    public const UNAUTHENTICATED = 'unauthenticated';

    public const FORBIDDEN = 'forbidden';

    public const RATE_LIMITED = 'rate_limited';

    public const SERVER_ERROR = 'server_error';

    public const MALFORMED_BODY = 'malformed_body';

    public const UNSUPPORTED_MEDIA_TYPE = 'unsupported_media_type';

    public const METHOD_NOT_ALLOWED = 'method_not_allowed';

    /* ---------------------------------------------------------------- */
    /* المصادقة (P1.2) */
    /* ---------------------------------------------------------------- */

    public const INVALID_CREDENTIALS = 'invalid_credentials';

    public const EMAIL_UNVERIFIED = 'email_unverified';

    public const ACCOUNT_INACTIVE = 'account_inactive';

    public const ACCOUNT_UNSCOPED = 'account_unscoped';

    public const TOKEN_EXPIRED = 'token_expired';

    public const TOKEN_REVOKED = 'token_revoked';

    public const TOKEN_MISMATCH = 'token_mismatch';

    public const REFRESH_INVALID = 'refresh_token_invalid';

    /**
     * رمز access مرر إلى مسار التمديد.
     *
     * كود مستقل عن token_mismatch عمداً: الخطأ هنا خاطئ من
     * العميل (استدعاء مسار غير صحيح) لا تزوير، فيميّزه العميل
     * ليستدعي تسجيل دخول جديد بدل أن يظن الرمز مزوّراً.
     */
    public const TOKEN_NOT_REFRESH = 'token_not_refresh';

    /* ---------------------------------------------------------------- */
    /* الصلاحيات والنطاق (P1.4) */
    /* ---------------------------------------------------------------- */

    /** لا يملك صلاحية شاشة الموديول (m{nn}.screen). */
    public const NO_SCREEN_PERMISSION = 'no_screen_permission';

    /** السجل داخل مؤسسة أخرى (عابر للمستأجر). */
    public const CROSS_TENANT = 'cross_tenant';

    /** فرع السجل خارج نطاق فروع المستخدم. */
    public const BRANCH_OUT_OF_SCOPE = 'branch_out_of_scope';

    /** مستوى صلاحية الموديول غير متاح (record/link/export/document). */
    public const NO_MODULE_PERMISSION = 'no_module_permission';

    /** دور نظامي محمي من التعديل/الحذف. */
    public const PROTECTED_ROLE = 'protected_role';

    /* ---------------------------------------------------------------- */
    /* أخطاء قواعد العمل — تعارضات M04/M05 */
    /* ---------------------------------------------------------------- */

    public const CAPACITY_BELOW_COMMITTED = 'capacity_below_committed';

    public const NO_AVAILABLE_SEAT = 'no_available_seat';

    public const REGISTRATION_REQUIRES_ACCEPT = 'registration_requires_accept';

    public const INVALID_TRANSITION = 'invalid_transition';

    public const ONE_APPLICATION_PER_YEAR = 'one_application_per_opportunity_per_year';

    public const CHOOSE_YEAR_FIRST = 'choose_academic_year_first';

    public const INVALID_DECISION = 'invalid_decision';

    /** S04 interview_decision_required: قرار بلا مقابلة تحصل. */
    public const INTERVIEW_REQUIRED = 'interview_required';

    public const INVALID_DOCUMENT_STATUS = 'invalid_document_status';

    /* ---------------------------------------------------------------- */
    /* أخطاء الملفات — P1.7 */
    /* ---------------------------------------------------------------- */

    /**
     * نوع المحتوى خارج البيضاء المسموحة.
     *
     * يُقاس بالمحتوى لا بالترويسة المرسلة: الاسم والـContent-Type
     * يكتبهما المرسل، والبايتات وحدها لا تكذب.
     */
    public const INVALID_FILE_TYPE = 'invalid_file_type';

    /** لا ملف على هذا المستند، فلا رابط يُعطى أصلاً. */
    public const MISSING_FILE = 'missing_file';

    /** الملف في الحجر: مرفوعٌ وغير مفحوص بعد. */
    public const FILE_QUARANTINED = 'file_quarantined';

    /**
     * الصف يقول إن هناك ملفاً والقرص لا يحتويه.
     *
     * كود مستقل عن MISSING_FILE: الأول «لم يُرفع أصلاً» والثاني
     * «رُفع ثم ضاع». فرقٌ تشغيلي لا لفظي — الأول عادي والثاني
     * عطل مخزون يستحق تنبيهاً.
     */
    public const FILE_MISSING_ON_DISK = 'file_missing_on_disk';

    /** مستند معتمد لا يُلمس ملفه. */
    public const FILE_LOCKED = 'file_locked';

    /**
     * فحص الأداة رأت برمجية.
     *
     * كود مستقل عن INVALID_FILE_TYPE: الملف من نوع مسموح لكن محتواه
     * ضار. النظرة التي تعطي الأولوية للنوع تعطي الأولوية للأنواع
     * الخمسة المسموحة، وهذا أعمى لما بداخلها.
     */
    public const FILE_INFECTED = 'file_infected';

    /**
     * انتهى الحجر ولم يُفحص الملف.
     *
     * هذا هو الكود الذي يمنع تعطّل أداة الفحص من أن يكون باب
     * تجاوز: `unavailable` ليست `clean`، والملف يبقى محبوساً.
     */
    public const FILE_NOT_SCANNED = 'file_not_scanned';

    public const INVALID_CAMPAIGN_TRANSITION = 'invalid_campaign_transition';

    public const CAMPAIGN_LAUNCH_INCOMPLETE = 'campaign_launch_incomplete';

    public const ORG_NOT_READY_TO_PUBLISH = 'organization_not_ready_to_publish';

    public const TEMPLATE_NOT_APPROVED = 'template_not_approved';

    public const CHANNEL_DISABLED = 'channel_disabled';

    public const LAST_ADMIN = 'last_admin_cannot_be_removed';

    public const PLAN_IN_USE = 'plan_in_use';

    public const ALREADY_SUBSCRIBED = 'already_subscribed';

    public const IMMUTABLE_STATE = 'immutable_state';

    /* ---------------------------------------------------------------- */
    /* أخطاء قواعد العمل — M09 الفريق */
    /* ---------------------------------------------------------------- */

    /**
     * المستخدم حاول تعديل حالة حسابه هو.
     *
     * كود مستقل عن IMMUTABLE_STATE: ليس في السجل حالة نهائية، بل
     * فعل محظور على الفاعل نفسه. دمجهما يجعل العميل يعرض «الحالة
     * نهائية» لخطأ سببه هو من أرسل الطلب.
     */
    public const CANNOT_MODIFY_SELF = 'cannot_modify_self';

    /** الدور مُسنَد لأعضاء، فحذفه يقطع عنهم صلاحياتهم بلا سبب. */
    public const ROLE_IN_USE = 'role_in_use';

    /** مفتاح دور مكرر داخل المؤسسة نفسها. */
    public const ROLE_KEY_EXISTS = 'role_key_exists';

    /* ---------------------------------------------------------------- */
    /* أخطاء قواعد العمل — M10 الاشتراك والفوترة */
    /* ---------------------------------------------------------------- */

    /** خطة عامة (is_global) للقراءة فقط، لا تُعدَّل ولا تُحذف. */
    public const PLAN_PROTECTED = 'plan_protected';

    /** الخطة معطّلة، فلا تقبل اشتراكاً جديداً. */
    public const PLAN_INACTIVE = 'plan_inactive';

    /**
     * مفتاح خطة مكرر على مستوى قاعدة البيانات كله لا المؤسسة.
     *
     * القيد عام عمداً: مفتاح الخطة معرّف عام (fallback 'starter'
     * يُقرأ بلا مؤسسة)، فلو كان خاصاً بكل مؤسسة لتصدّق مفتاحان
     * على 'starter' ويصبح اختيار الخطة الاحتياطية تحكماً من
     * مستأجر.
     */
    public const PLAN_KEY_EXISTS = 'plan_key_exists';

    /**
     * لا اشتراك حيّ لإلغائه.
     *
     * كود مستقل عن ALREADY_SUBSCRIBED: ذاك يمنع الاشتراك الثاني،
     * وهذا يمنع إلغاءً بلا هدف. رفع الإلغاء على صفّ منتهٍ صامتُ
     * الردّ يوهم المرسل بأنه أوقف شيئاً قائماً.
     */
    public const NO_ACTIVE_SUBSCRIPTION = 'no_active_subscription';

    /**
     * القالب غير معتمد، فليس ثمّة اعتمادٌ يُسحب.
     *
     * ليس IMMUTABLE_STATE: القالب نفسه قابل للتعديل دائماً،
     * والاعتماد له رجعة واحدة سُمّيت. الردّ 200 هنا يجعل زرّ
     * «سحب الاعتماد» يبدو أنه نجح وهو لم يغيّر شيئاً.
     */
    public const APPROVAL_NOT_PRESENT = 'approval_not_present';

    /* ---------------------------------------------------------------- */
    /* أخطاء الحقول (P1.3) — من قواعد التحقق المضمّنة */
    /* ---------------------------------------------------------------- */

    /* M02 — Phase 2 (docs/PHASE_2_M02_IMPLEMENTATION.md §10). كل كود يقابل قاعدة مطبّقة في خدمة. */

    /** تغيير مرحلة CRM غير مسموح (للخلف، أو إلى ready/converted يدوياً، أو من converted). */
    public const INVALID_STAGE_TRANSITION = 'invalid_stage_transition';

    /** إجراء يتطلب فرصة مفتوحة على فرصة مغلقة. */
    public const OPPORTUNITY_CLOSED = 'opportunity_closed';

    /** إعادة فتح فرصة غير مغلقة. */
    public const OPPORTUNITY_NOT_CLOSED = 'opportunity_not_closed';

    /** الإغلاق يتطلب سبباً مكتوباً. */
    public const CLOSE_REASON_REQUIRED = 'close_reason_required';

    /** لا تُغلق فرصة ولا يُلغى إسنادها وعليها مهام مفتوحة. */
    public const OPPORTUNITY_HAS_OPEN_TASKS = 'opportunity_has_open_tasks';

    /** «جاهز للتقديم» يتطلب عاماً دراسياً. */
    public const READY_REQUIRES_ACADEMIC_YEAR = 'ready_requires_academic_year';

    /** «جاهز للتقديم» يتطلب بيانات ناقصة أخرى (الصف). */
    public const READY_REQUIREMENTS_MISSING = 'ready_requirements_missing';

    /** «بدء طلب» من M02 يتطلب مرحلة «جاهز للتقديم» (PDF ص 4 و9) — إجراء M02 وحده؛ ApplicationService لم تتغير. */
    public const APPLICATION_REQUIRES_READY = 'application_requires_ready';

    /** «إسناد لي» على فرصة أو استفسار مُسند لغيرك. */
    public const ALREADY_ASSIGNED = 'already_assigned';

    /** مهمة على فرصة غير مُسندة — مسؤول المهمة هو مسؤول فرصتها. */
    public const OPPORTUNITY_UNASSIGNED = 'opportunity_unassigned';

    /** تسجيل رد على استفسار غير مُسند. */
    public const INQUIRY_ASSIGNMENT_REQUIRED = 'inquiry_assignment_required';

    /** إغلاق استفسار بلا رد مسجَّل لم يفشل تسليمه. */
    public const INQUIRY_REPLY_REQUIRED = 'inquiry_reply_required';

    /** انتقال حالة معالجة استفسار غير مسموح. */
    public const INVALID_INQUIRY_TRANSITION = 'invalid_inquiry_transition';

    /** إتمام مهمة بلا نتيجة مكتوبة. */
    public const TASK_RESULT_REQUIRED = 'task_result_required';

    /** تأجيل مهمة بلا سبب. */
    public const TASK_POSTPONE_REASON_REQUIRED = 'task_postpone_reason_required';

    /** إلغاء مهمة بلا سبب. */
    public const TASK_CANCEL_REASON_REQUIRED = 'task_cancel_reason_required';

    /** انتقال حالة مهمة غير مسموح (مثلاً: إجراء على منجزة أو ملغاة). */
    public const INVALID_TASK_TRANSITION = 'invalid_task_transition';

    public const REQUIRED = 'required';

    public const INVALID_FIELD = 'invalid_field';

    public const INVALID_REFERENCE = 'invalid_reference';

    public const DUPLICATE = 'duplicate';

    public const OUT_OF_RANGE = 'out_of_range';

    public const INVALID_FILTER = 'invalid_filter';

    /**
     * البُعد صحيح بذاته لكنه لا ينطبق على المورد المطلوب.
     *
     * التمييز عن INVALID_FILTER مقصود: القيمة هنا موجودة وضمن
     * المؤسسة (سنة دراسية حقيقية)، لكن جدول التبويب لا يحمل هذا
     * البُعد أصلاً — `visits` بلا `academic_year_id`. رفضُها بلا
     * تمييز يجعل العميل يظنّ أن مُعرّفه معطوب فيعيد الطلب للأبد.
     */
    public const FILTER_NOT_APPLICABLE = 'filter_not_applicable';

    public const INVALID_SORT = 'invalid_sort';

    public const UNKNOWN_RESOURCE = 'unknown_resource';

    public const INVALID_ACTION = 'invalid_action';

    /**
     * أكواد تُعدّ تعارضاً في حالة المستأجر (409) لا خطأ صياغة (422).
     *
     * القاعدة: القيمة المُدخلة صحيحة الصياغة لكنها تخالف حالة العمل —
     * انتقال غير قانوني، سعة محجوزة بالكامل، قرار غير مقبول… إلخ.
     */
    public const CONFLICT_CODES = [
        self::CAPACITY_BELOW_COMMITTED,
        self::NO_AVAILABLE_SEAT,
        self::REGISTRATION_REQUIRES_ACCEPT,
        self::INVALID_TRANSITION,
        self::ONE_APPLICATION_PER_YEAR,
        self::CHOOSE_YEAR_FIRST,
        self::INVALID_DECISION,
        self::INTERVIEW_REQUIRED,
        self::INVALID_DOCUMENT_STATUS,
        self::INVALID_CAMPAIGN_TRANSITION,
        self::CAMPAIGN_LAUNCH_INCOMPLETE,
        self::ORG_NOT_READY_TO_PUBLISH,
        self::TEMPLATE_NOT_APPROVED,
        self::CHANNEL_DISABLED,
        self::LAST_ADMIN,
        self::PLAN_IN_USE,
        self::ALREADY_SUBSCRIBED,
        self::IMMUTABLE_STATE,
        self::PROTECTED_ROLE,
        self::CANNOT_MODIFY_SELF,
        self::ROLE_IN_USE,
        self::ROLE_KEY_EXISTS,
        self::PLAN_PROTECTED,
        self::PLAN_INACTIVE,
        self::PLAN_KEY_EXISTS,
        self::NO_ACTIVE_SUBSCRIPTION,
        self::APPROVAL_NOT_PRESENT,
        self::INVALID_STAGE_TRANSITION,
        self::OPPORTUNITY_CLOSED,
        self::OPPORTUNITY_NOT_CLOSED,
        self::OPPORTUNITY_HAS_OPEN_TASKS,
        self::READY_REQUIRES_ACADEMIC_YEAR,
        self::READY_REQUIREMENTS_MISSING,
        self::APPLICATION_REQUIRES_READY,
        self::ALREADY_ASSIGNED,
        self::OPPORTUNITY_UNASSIGNED,
        self::INQUIRY_ASSIGNMENT_REQUIRED,
        self::INQUIRY_REPLY_REQUIRED,
        self::INVALID_INQUIRY_TRANSITION,
        self::INVALID_TASK_TRANSITION,
    ];

    /**
     * خريطة بادئة نص قاعدة التحقق ⇒ كود ثابت.
     *
     * تعتمد على شكل نص قاعدة التحقق كما تنتجها Laravel (الإنجليزية) أو lang/ar/validation.php؛
     * أي تعديل لصياغة in/exists في الملف العربي يحتاج تحديث البادئة العربية هنا.
     */
    public const RULE_PREFIX_MAP = [
        'The selected' => self::INVALID_REFERENCE,
        // lang/ar/validation.php: in / exists / not_in تبدأ كلها بهذه العبارة — الكود نفسه بالعربية.
        'القيمة المختارة' => self::INVALID_REFERENCE,
        'The provided' => self::INVALID_FIELD,
        'The ' => self::INVALID_FIELD,
        'This field' => self::INVALID_FIELD,
        'Another record' => self::DUPLICATE,
    ];

    /**
     * رموز صلاحية الوصول موحّدة — 401/403/404/409/422/429.
     * يستخدمها معالج الاستثناءات لتثبيت الحالة لكل نوع.
     */
    public const STATUS_BY_CODE = [
        self::UNAUTHENTICATED => 401,
        self::INVALID_CREDENTIALS => 401,
        self::TOKEN_EXPIRED => 401,
        self::TOKEN_REVOKED => 401,
        self::REFRESH_INVALID => 401,
        self::TOKEN_MISMATCH => 401,
        self::TOKEN_NOT_REFRESH => 400,
        self::EMAIL_UNVERIFIED => 403,
        self::ACCOUNT_INACTIVE => 403,
        self::ACCOUNT_UNSCOPED => 403,
    ];
}
