<?php

/*
 * M12 — حدود موفري الإرسال (adapter boundary).
 *
 * اللوحة لا ترسل رسالة فعلية إلا عبر موفر موصول لكل قناة (WhatsApp Business / بوابة SMS / خادم بريد).
 * لا يوجد في هذا الإصدار أي مشغّل (driver) منفّذ، فكل القنوات «الموفر غير متصل» مهما ضُبط هنا:
 * ما يُسجَّل في سجل التسليم هو «إرسال مسجَّل يدويًا» من العضو الذي أرسله بنفسه، ولا يُدّعى وصوله.
 *
 * لربط موفر لاحقًا: نفّذ App\Services\Comms\Contracts\CommsProvider، وأضف اسمه إلى implemented،
 * واضبط متغير البيئة للقناة (مثال SF_COMMS_WHATSAPP_DRIVER=meta_cloud) مع بيانات اعتماده في .env.
 */
return [
    'providers' => [
        'whatsapp' => env('SF_COMMS_WHATSAPP_DRIVER'),
        'sms' => env('SF_COMMS_SMS_DRIVER'),
        'email' => env('SF_COMMS_EMAIL_DRIVER'),
        'phone' => null,
    ],

    // المشغّلات المنفّذة فعلاً (اسم => صنف يطبّق CommsProvider). فارغة عمدًا: لا ادعاء اتصال.
    'implemented' => [],

    // قنوات يشترط موفرها اعتماد القالب قبل الإرسال خارج نافذة الرد (WhatsApp Business).
    'provider_approval_channels' => ['whatsapp'],
];
