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
- `OpportunityBriefResource` — `reference`، `phone`، `guardian_name`، `guardian_relation`، `contact_name`، `guardian_role_label`، `assignee`.
- `VisitResource` — `actions` (من `VisitService::actionStates`) و`can_remind`.
- `VisitController` — تبويبا `tomorrow` و`day_after` وعدّاداهما.
- `LeadController::activity` — `label` و`change` لكل حدث تدقيق.
- `M01M02\LeadMessagingController` (جديد) ومساراته في `routes/modules/api/m01m02.php`.
  الصلاحية مزدوجة: صلاحية السجل (`m02.record` / `m03.record`) **و** صلاحية التواصل كما في `POST /communications/send` —
  عرض القوالب `m12.screen`، والإرسال والتذكير `m12.record`.
- اختبار: `tests/Feature/M03/MobileAppApiTest.php`.

بعد سحب التغييرات في الخادم:

```bash
php artisan api:openapi --pretty   # العقد المكتوب يجب أن يطابق المسارات الجديدة
php artisan test --filter=MobileAppApiTest
php artisan test
```
