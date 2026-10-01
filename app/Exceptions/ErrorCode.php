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

    /* ---------------------------------------------------------------- */
    /* أخطاء الحقول (P1.3) — من قواعد التحقق المضمّنة */
    /* ---------------------------------------------------------------- */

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
    ];

    /**
     * خريطة بادئة نص قاعدة التحقق ⇒ كود ثابت.
     *
     * تعتمد على شكل نص قاعدة التحقق بالإنجليزية كما تنتجها Laravel؛
     * إن تغيّرت لغة التحقق مرّرت هذه الخريطة تحتاج تحديثاً.
     */
    public const RULE_PREFIX_MAP = [
        'The selected' => self::INVALID_REFERENCE,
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
