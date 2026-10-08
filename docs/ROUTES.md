# Routes — School Finder لوحة المؤسسة

كل مسارات اللوحة تحت مصادقة `auth` + `verified`.

| الطريقة | URI | الاسم | الوسيط/الصلاحية | الوجهة |
|---|---|---|---|---|
| GET | `/` | — | ضيف | إعادة توجيه → `/dashboard` |
| GET | `/dashboard` | `dashboard` | auth, verified | لوحة M01 |
| GET | `/leads` | `leads.index` | auth, verified, **module:M02** | placeholder M02 |
| GET | `/visits` | `visits.index` | auth, verified, **module:M03** | placeholder M03 |
| GET | `/applications` | `applications.index` | auth, verified, **module:M04** | placeholder M04 |
| GET | `/seats` | `seats.index` | auth, verified, **module:M05** | placeholder M05 |
| GET | `/communications` | `communications.index` | auth, verified, **module:M12** | placeholder M12 |
| GET | `/organization` | `organization.index` | auth, verified, **module:M06** | placeholder M06 |
| GET | `/campaigns` | `campaigns.index` | auth, verified, **module:M07** | placeholder M07 |
| GET | `/reports` | `reports.index` | auth, verified, **module:M08** | placeholder M08 |
| GET | `/team` | `team.index` | auth, verified, **module:M09** | placeholder M09 |
| GET | `/subscription` | `subscription.index` | auth, verified, **module:M10** | placeholder M10 |
| GET | `/settings` | `settings.index` | auth, verified, **module:M11** | placeholder M11 |
| GET | `/profile` | `profile.edit` | auth | تعديل الملف الشخصي (Breeze) |
| PATCH | `/profile` | `profile.update` | auth | تحديث الملف |
| DELETE | `/profile` | `profile.destroy` | auth | حذف الحساب |

## مسارات Breeze للمصادقة (في `routes/auth.php`)

`/login` (get/post) · `/register` (get/post) · `/logout` (post) ·
`/forgot-password` · `/reset-password/{token}` · `/verify-email` ... ·
`/confirm-password` + تعديل/إعادة تعيين كلمة المرور + `/up` (صحية).
## تحديث 2026-10-04 — مطابقة المرجع

| الطريقة | URI | الاسم | الوسيط | ملاحظة |
|---|---|---|---|---|
| POST | `/applications/{application}/register` | `applications.register` | **module:M04** | يحل محل `seats.register` (M05): التسجيل داخل M04 |

تبويبات الشاشات عبر `?tab=` كما في `docs/REFERENCE_CONFORMANCE.md` (الروابط القديمة تُحوَّل إلى مقابلاتها).
`?year=` يقرؤه مُبدّل العام في الرأس وشاشات M02/M04/M05.

## /api/v1 — إضافات 2026-10-04 (مراجعة المسارات بعد تعديلات لوحة الويب)

العقد الكامل في `public/openapi.json` (`php artisan api:openapi --check`). كل الإضافات تراكمية: لا مسار حُذف ولا حقل تغيّر.

| الطريقة | URI | الاسم | الوسيط | ملاحظة |
|---|---|---|---|---|
| GET | `/api/v1/dashboard/overview` | `api.v1.dashboard.overview` | api.token, api.module:M01 | أقسام الرئيسية (العمل المطلوب اليوم · ملخص الفرص · زيارات اليوم · التقديم · المقاعد · الحملات) — `?academic_year_id=` و`?days=7|30|90`. تُضمَّن أيضاً في `GET /dashboard` تحت `overview` |
| POST | `/api/v1/leads/bulk` | `api.v1.leads.bulk` | api.module:M02 | إجراء جماعي: `action=assign` مع `assigned_to`، أو `followup` مع `follow_up_at`؛ ما خارج نطاق الفروع يُتجاهل |
| PATCH | `/api/v1/visits/{id}/confirm` | `api.v1.visits.confirm` | api.module:M03 | تأكيد موعد محجوز؛ 409 إن كان مؤكداً أو منتهياً. `POST /visits` يقبل `type` والمورد يحمل `type`/`confirmed_at`/`display_status` |
| GET | `/api/v1/applications?status=…` | — | api.module:M04 | يقبل الحالات المشتقة (`needs_completion` · `awaiting_eval` · `awaiting_decision` · `accepted` · `waitlist` · `rejected`)؛ المورد يحمل `reference` و`source_label` و`list_state` (المعالجة · الخطوة التالية · القرار · التسجيل · النواقص)؛ `filters` يعرض `list_statuses` بأعدادها |
| PATCH | `/api/v1/communications/channels/{id}` | — | api.module:M12 | يقبل `sender` و`notes` إلى جانب `enabled`؛ المورد يحمل `sender` |
| POST | `/api/v1/organization/submit-review` | `api.v1.organization.submit_review` | api.module:M06 | إرسال الملف للمراجعة قبل الاعتماد (`publish`)؛ المورد يحمل `publish_state` و`review_requested_at/by` |
| GET | `/api/v1/campaigns/filters` | — | api.module:M07 | `wizard`: النتائج وأزرارها، القوالب، الباقات، المواضع، ميزات الإدارة، الحد الأقصى للأيام، مضيف الوجهة، قيود الصورة |
| POST/PATCH | `/api/v1/campaigns`, `/{id}` | — | api.module:M07 | تقبل حقول المعالج: `outcome` `branch_id` `academic_year_id` `governorate` `area` `neighborhoods` `stages` `curricula` `headline`(60) `body`(150) `cta` `landing_url`؛ `objective` يُشتق من `outcome` إن غاب |
| PUT | `/api/v1/campaigns/{id}/package` | `api.v1.campaigns.package` | api.module:M07 | الباقة والجدولة والدفع؛ `commit=false` يحفظ بلا دفع. يدفع لمن يملك `m10.pay`/M10 سجل (meta.action=`paid`) أو يسجّل طلباً (`payment_requested`)؛ بعد الدفع `locked` |
| GET | `/api/v1/campaigns/{id}/booked-days` | `api.v1.campaigns.booked_days` | api.module:M07 | الأيام المحجوزة بالكامل لكل باقة (`?package=&from=&to=`) |
| GET | `/api/v1/campaigns/{id}/launch-checks` | `api.v1.campaigns.launch_checks` | api.module:M07 | شروط الإطلاق الأربعة + الخطوات الناقصة + `can_launch`. `PATCH /{id}/status=active` يرفض بـ 409 إن لم تُستوفَ لحملة لها `outcome` |
| GET/POST/DELETE | `/api/v1/campaigns/{id}/image` | `api.v1.campaigns.image*` | api.module:M07 | صورة الإعلان (multipart `image`، JPG/PNG حتى 5 م.ب، 1.91:1) |
