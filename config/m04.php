<?php

/*
 * M04 — التقديم والقبول (لوحة التصميم ص 6، 16–23). إعدادات الموديول الإضافية.
 * ملف مستقل عن config/schoolfinder.php لتجنّب التعارض بين الموديولات.
 */
return [
    /*
     * مكوّنات التقييم المتاحة (ص 21 «مكوّنات التقييم المُفعَّلة»). المؤسسة تُفعّل
     * ما يناسب سياستها؛ القائمة المُفعَّلة تُقرأ من إعداد المؤسسة
     * `assessment_components` (M11 · سياسة القبول) حين يُعتمد، وإلا من enabled_default.
     * NEEDS_DECISION: الافتراض أدناه يطابق مثال التصميم فقط إلى أن تعتمد المؤسسة قائمتها.
     */
    'assessment' => [
        'components' => ['readiness', 'parent_interview', 'language', 'student_interview', 'class_observation', 'placement_test', 'documents_review', 'internal_form'],
        'enabled_default' => ['readiness', 'parent_interview'],
        'recommendations' => ['recommended', 'not_recommended', 'needs_review'],
    ],

    /* صفوف كل صفحة في قوائم M04 (كل الطلبات والطوابير). */
    'per_page' => 6,
];
