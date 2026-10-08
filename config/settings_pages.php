<?php

/*
 * M11 — إعدادات شاشات «الإعدادات» (لوحة التصميم ص 62–75).
 * لا أسرار هنا: بيانات اعتماد الموفرين تُقرأ من متغيرات البيئة على الخادم فقط ولا تُعرض بعد حفظها.
 */
return [
    /*
     * [عدد] الحد الأقصى لحقول المؤسسة الإضافية في نموذج التقديم — قرار معلق (NEEDS_DECISION).
     * null = لم يُعتمد حد؛ يُطبَّق حينها حد تقني فقط (extra_fields_hard_limit).
     */
    'extra_fields_cap' => env('SF_ADMISSION_EXTRA_FIELDS_CAP'),
    'extra_fields_hard_limit' => 50,

    /*
     * حدود التكاملات الخارجية. «مُعدّ» يعني فقط أن بيانات الاعتماد موجودة على الخادم؛
     * لا يُدّعى «مربوط» دون تكامل فعلي يرسل ويستقبل.
     */
    'integrations' => [
        'school_sis' => [
            'configured' => (bool) env('SF_SIS_ENDPOINT'),
        ],
        'whatsapp' => [
            'configured' => (bool) env('SF_WHATSAPP_TOKEN'),
        ],
        'payment' => [
            'configured' => (bool) env('SF_PAYMENT_GATEWAY_KEY'),
        ],
    ],
];
