<?php

/*
 * إعدادات واجهة البرمجة /api/v1.
 *
 * الرموز هنا first-party (جدول api_tokens) وليست Sanctum:
 * لا يحتاج المشروع أي حزمة إضافية، ويُدار تدويرها وإبطالها داخل الكود.
 */
return [

    /*
     * مدد صلاحية الرموز بالدقائق. null يعني بدون انتهاء.
     * access قصير العمر، وrefresh أطول منه بوضوح (قاعدة 15 دقيقة : 30 يوماً).
     */
    'token_ttl' => (int) env('SF_API_ACCESS_TTL', 15),
    'refresh_ttl' => (int) env('SF_API_REFRESH_TTL', 60 * 24 * 30),

    /*
     * حدود المعدّل: [العدد، الدقيقة].
     * 'api' هو المحدّد الافتراضي لمجموعة api middleware.
     */
    'rate_limits' => [
        'api' => (int) env('SF_API_RATE_LIMIT', 90),
        'auth' => (int) env('SF_API_AUTH_RATE_LIMIT', 10),
    ],

    /*
     * الترقيم الموحّد لكل نقاط النهاية التي تُرجع قائمة.
     */
    'pagination' => [
        'per_page' => (int) env('SF_API_PER_PAGE', 25),
        'max_per_page' => (int) env('SF_API_MAX_PER_PAGE', 100),
    ],

    /*
     * النسخة النشطة من الواجهة. تُستخدم في ترويسة Accept-Version وفي استجابة /me.
     */
    'version' => 'v1',

    /*
     * هل يُطلب تأكيد البريد الإلكتروني للتوكن؟ التوكن يعكس حالة الطلب على الويب،
     * لذا نتركها true افتراضياً كما في مسارات الويب.
     */
    'require_verified_email' => (bool) env('SF_API_REQUIRE_VERIFIED', true),
];
