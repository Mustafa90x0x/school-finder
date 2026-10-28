# ربط شاشات الهاتف بواجهة Laravel `/api/v1`

كل الشاشات الخمس في تصميم الهاتف تقرأ وتكتب عبر `lib/features/mobile/data/mobile_api.dart`.
الإضافات في الخادم **إضافية فقط**: لا حقل قائم تغيّر، ولا مسار قائم تغيّر سلوكه.

## الشاشات والنقاط

| الشاشة | النقطة | ما تستعمله |
|---|---|---|
| الرئيسية | `GET /dashboard` | `kpis.visits.today` · `overview.work.{inquiries,unassigned,overdue}` · `overview.visits` · `overview.academic_year` · `overview.generated_at` |
| الاستفسارات | `GET /leads?tab=inquiries&inquiry_view=open\|waiting_us\|new\|replied` | محادثة واحدة لكل صف + `meta.inquiry_counters` للرقائق |
| المحادثة | `GET /leads/{id}` | الرسائل (`inquiries`)، `actions` على الجذر، `notes` |
| | `POST /leads/{id}/inquiries/{root}/assign-me` ثم `/reply` | الرد يتطلب إسناداً — يُسند للمستخدم تلقائياً إن كانت المحادثة بلا مسؤول |
| | `POST /leads/{id}/inquiries` | رسالة صادرة على فرصة بلا محادثة قائمة |
| | `POST /leads/{id}/notes` | «ملاحظة داخلية» |
| | `GET /leads/{id}/templates` · `POST /leads/{id}/templates/{t}/send` | القوالب المعتمدة (جديد) |
| الزيارات | `GET /visits?tab=today\|tomorrow\|day_after` | `actions` و`can_remind` لكل صف (جديد) |
| | `PATCH /visits/{id}/confirm` · `POST /visits/{id}/attend` | تأكيد · تسجيل الحضور (قواعد `VisitService`) |
| | `POST /visits/{id}/remind` | تذكير بقالب «تذكير بالزيارة» المعتمد (جديد) |
| ملف العميل | `GET /leads/{id}` | `crm_stage_label`، `reference`، `next_action`، `activity[].label/change` (جديد) |

## ما أُضيف في الخادم (`School Finder`)

- `DashboardService::work` — `inquiries.{open, waiting_us, needs_first_reply, unassigned, oldest_open_at}`،
  `unassigned.{oldest_created_at, oldest_idle_at, oldest_idle_days}`، `overdue.by_member[]`.
- `InquiryResource` — `assignee`، `last_message`، `last_inbound_at`، `reply_window_hours`.
- `OpportunityBriefResource` — `reference`، `phone`، `guardian_name`، `guardian_relation`، `contact_name`، `guardian_role_label`، `assigned_to`، `assignee`.
- `VisitResource` — `actions` (من `VisitService::actionStates`) و`can_remind`.
- `VisitController` — تبويبا `tomorrow` و`day_after` وعدّاداهما.
- `LeadController::activity` — `label` و`change` لكل حدث تدقيق.
- `M01M02\LeadMessagingController` (جديد) ومساراته في `routes/modules/api/m01m02.php`.
  الصلاحية مزدوجة: صلاحية السجل (`m02.record` / `m03.record`) **و** صلاحية التواصل كما في `POST /communications/send` —
  عرض القوالب `m12.screen`، والإرسال والتذكير `m12.record`.
- اختبار: `tests/Feature/M03/MobileAppApiTest.php`.

## حقول النشر العام (migration `0122_01_00_000000_add_public_cta_fields`)

ثلاثة أعمدة أُضيفت لخدمة «الموقع العام» (`docs/SITE_PUBLIC.md`) وكل حقل
مالكه شاشة في اللوحة، و`null` فيها يعني دائمًا «لم تُنشر» — لا قيمة
مشتقة ولا افتراض:

| الحقل | المالك | القيم | واجهة الكتابة الحالية | واجهة القراءة في API |
|---|---|---|---|---|
| `capacities.availability` | M05 — سجل الفرع + العام + الصف | `available\|limited\|full\|waitlist`، `null` = لم تُنشر | **اللوحة web فقط**: `PATCH /seats/matrix/{capacity}/availability` (`SeatActionController@updateAvailability` → `SeatService::updateAvailability`) — سحب النشر بإرسال قيمة فارغة | **غير متاحة بعد**: `GET /seats/matrix` في M05 API لا يُعيدها حتى الآن (يلمّ إن لزم للهاتف) |
| `organization_programs.online_application_enabled` | M06 S04 — تفاصيل البرنامج | boolean، `null` = لم يُنشر | **مقبولة في API عند الإنشاء**: `POST /organization/programs` (`OrganizationController@storeProgram` — `routes/api.php:395`)؛ أما `PATCH /organization/programs/{id}` في API فيقبل `is_active` فقط | تُعاد في `OrganizationProgramResource` |
| `ads_campaigns.campaign_type` | M07 — استهداف مواضع الرئيسية | نوع الحملة، `null` = حملة مجهولة النوع (لا تُعرض في الموقع العام) | **لا واجهة تُسنده بعد**: `CampaignController` في API لا يقبل الحقل — **نقطة مفتوحة** | يُقرأ داخليًا في `SchoolsPublic` فقط (بوابة عرض حملات M07) |

ملاحظات:

- مفتاحا «قائمة الانتظار» و«تاريخ فتح التسجيل» (M11 S04) إعدادات مجموعة
  `admissions` في جدول الإعدادات، فلا عمودين لهما في هذا الـ migration.
- فجوة العقد سُدّت: `public/openapi.json` يغطي مسارات الموبايل الجديدة
  (`/leads/{id}/templates` · `/templates/{template}/send` · `/visits/{id}/remind`)
  ويصف `online_application_enabled` في جسم طلب `POST /organization/programs`
  (`php artisan api:openapi --pretty` — أُعيد التوليد بعد أن كان العقد
  على القرص سابقًا لتعديل المتحكم).
- الحقول الثلاثة تخدم واجهات ولي الأمر (الموقع العام الآن، ومنصة ولي
  الأمر لاحقًا — `docs/GUARDIAN_PLATFORM.md`)؛ قراءتها في API للهاتف
  تُضاف عند أول شاشة هاتف تحتاجها، لا استباقًا.

## وثائق ذات صلة

- `docs/SITE_PUBLIC.md` — قواعد المنشور العام الذي تقرأه الموقع العام (وواقي نقطة التبديل).
- `docs/GUARDIAN_PLATFORM.md` — مرجع بدء منصة ولي الأمر داخل المشروع نفسه (تستهلك نفس `/api/v1`).

بعد سحب التغييرات في الخادم:

```bash
php artisan api:openapi --pretty   # العقد المكتوب يجب أن يطابق المسارات الجديدة
php artisan test --filter=MobileAppApiTest
php artisan test
```
