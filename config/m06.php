<?php

/*
 * M06 — ملف المؤسسة (لوحة التصميم ص 28–37).
 *
 * كل قيمة هنا قرار عمل قابل للضبط لا ثابت في الشيفرة. ما يحمل «NEEDS_DECISION» لم يحسمه
 * المرجع بعد (يظهر في الواجهة بين أقواس مربعة)، والقيمة الافتراضية تقنية فقط لا تُعد قراراً.
 */
return [

    /*
     * اكتمال الملف — «قواعد معلنة وموزونة» (S01).
     * NEEDS_DECISION: الأوزان نفسها. الافتراضي: الإلزامي 3 والاختياري 1.
     * NEEDS_DECISION: هل وصف الفرع العام وصورة غلافه إلزاميان للنشر؟ التصميم يعرضهما «إلزامي للنشر»
     * لكن عقد النشر القائم (ومسارات الـ API واختباراتها) لا يشترطهما؛ 'required' يجعلهما يمنعان النشر.
     */
    'completeness' => [
        'weights' => ['required' => 3, 'optional' => 1],
        'branch_description' => env('M06_BRANCH_DESCRIPTION_RULE', 'optional'),
        'branch_cover' => env('M06_BRANCH_COVER_RULE', 'optional'),
    ],

    /* الجولة الافتراضية: خاصية منصة غير متاحة؛ غيابها لا يمنع النشر ولا يُنقص الاكتمال. */
    'virtual_tour_supported' => false,

    /* لغات العرض العامة (S02). */
    'display_languages' => ['ar', 'ar_en'],

    /* حالة التقديم للبرنامج (S04): متاح للتقديم · برنامج مستقبلي لا يفتح تقديماً · مغلق. */
    'admission_statuses' => [
        'open' => 'green',
        'future' => 'gray',
        'closed' => 'amber',
    ],

    /* تصنيفات إضافية للخدمات (S05)؛ تُدمج مع schoolfinder.org.facility_types. */
    'extra_facility_types' => [
        'transport' => 'نقل مدرسي',
        'activities' => 'أنشطة بعد اليوم الدراسي',
        'virtual_tour' => 'جولة افتراضية',
    ],

    /* نوع عنصر المرافق والخدمات (S05). */
    'facility_kinds' => ['facility', 'service', 'digital'],

    /*
     * الوسائط (S06). NEEDS_DECISION: الحد الأقصى لحجم الملف «من سياسة المنصة».
     * القيم أدناه سقف تقني مؤقت فقط حتى يُحسم القرار، ويُعرض للمستخدم كـ «[الحد الأقصى من سياسة المنصة]».
     */
    'media' => [
        'disk' => 'public',
        'image_mimes' => ['jpg', 'jpeg', 'png'],
        'logo_mimes' => ['png', 'svg'],
        'video_mimes' => ['mp4'],
        'max_image_kb' => 5120,
        'max_video_kb' => 51200,
    ],

    /* الشهادات والاعتمادات: تُعرض «عناصر تحتاج مراجعة» قبل انتهائها بهذه المدة (أيام). NEEDS_DECISION. */
    'credentials' => [
        'expiry_warning_days' => 60,
    ],

    /* المتابعون (S09): عدد الأشهر في الرسم، ونافذة «+N خلال 30 يوماً». */
    'followers' => [
        'months' => 6,
        'recent_days' => 30,
    ],
];
