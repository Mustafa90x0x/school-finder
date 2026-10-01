# Verification Report — Phases 1–6 + Phase 7 (M06–M11) + Phase 8 (المراجعة النهائية)

> الإصدار: Phase 1+2+3+4+5+6 + Phase 7 (M06 + M07 + M08 + M09 + M10 + M11) + Phase 8 (المراجعة النهائية) · التاريخ: 2026-09-26 · البيئة: Windows + WAMP (PHP 8.2.29, MySQL/MariaDB) + Node 24

## الهدف

تأسيس اللوحة (خطة × 8 مراحل) بحيث تُبنى عليها 81 شاشة + 6 شاشات موبايل
للموديولات M01–M12 وفق المرجعين المرفقين. المرجع البصري ("School Finder — لوحة المؤسسة.pdf") ملف PNG واحد
غير قابل للعرض برمجياً، لذا بُني التصميم من التوكينات التوثيقية في المرجع الوظيفي؛ هذا قيد موثق أدناه.

## Files Created (Phase 1)

### البنية (Laravel 12 + Breeze blade + Livewire)
`composer.json` (livewire ^4.4 / breeze ^2.4 dev) · `package.json` (tailwind ^4 / @tailwindcss/vite ^4 / fontsource) ·
`vite.config.js` (أُضيف `@tailwindcss/vite`) · `bootstrap/app.php` (alias `module`).
حُذف: `postcss.config.js` و `tailwind.config.js` (قَدمتا v3 بلا GAP مع app.css v4).

### الإعداد والتوكينات
- `config/schoolfinder.php` — كتالوج M01–M12 (key/icon/group/route/screens)، module_groups، brand،
  `admissions.*` (قرارات معلقة [ ] بقيم قابلة للضبط)، `attribution` (مؤجل).
- `resources/css/app.css` — نظام توكينات + مكوّنات SF كاملة (Tailwind v4 `@theme`/`@layer`).

### الخلفية
- Migrations (7): `0001_01_01_000000_create_users_table.php` (معدّل: locale, is_active) →
  `0002_01_01_*` (orgs+branches) · `0002_01_02_*` (org→users) · `0002_02_00_*` (roles/permissions/pivots) ·
  `0002_03_00_*` (audit_logs).
- Models (7): User، Organization، Branch، Role، Permission، RoleUser، AuditLog.
- Services (2): `AuditLogService`، `PermissionScopeService`.
- Support (1): `ModuleCatalog`. Middleware (1): `EnsureModuleAccess`. Gates في `AppServiceProvider`.
- Seeders (3): `RolesAndPermissionsSeeder` (65 صلاحية)، `DemoDataSeeder` (مؤسسة + فرعان + admin + limited)،
  `DatabaseSeeder` (يدعو الاثنين).

### الواجهة
- Localization: `lang/ar/messages.php` + `lang/en/messages.php`.
- Layouts (2): `app` (RTL، sidebar، topbar، toasts، @stack scripts)، `guest` (RTL).
- Components (32 blade): icon (SVG map) · sidebar + sidebar-nav · topbar · breadcrumbs · page-header ·
  tabs · card · stat-card · badge · skeleton · state-loading · state-empty · state-filtered-empty ·
  state-permission · state-error · unsaved-bar · state-conflict · toast · + مكوّنات Breeze معاد تنسيقها
  (text-input، input-label، input-error، primary/secondary/danger-button، auth-session-status، modal مُحسّن).
- Views: `dashboard` · `modules/placeholder` · `errors/permission` · auth (login/register/forgot/reset/
  verify/confirm — عربية RTL).

### المستندات
`README.md` + `docs/ARCHITECTURE.md` + `docs/DATABASE.md` + `docs/PERMISSIONS.md` + `docs/ROUTES.md` +
`docs/DESIGN_SYSTEM.md` + `docs/REPORT.md` (هذا الملف).

## Files Modified
- `.env`: APP_NAME، APP_TIMEZONE=Asia/Riyadh، APP_LOCALE=ar، DB MySQL `school_finder`، SF_* demo creds.
- `.env.example`: نفس القيم (كلمة المرور SF_* فارغة).
- `resources/views/components/*` لـ Breeze (توافق نظام التصميم) · `bootstrap/app.php` · `vite.config.js` ·
  `package.json` · `phpunit.xml` (sqlite :memory: للاختبار) · `routes/web.php` (استُبدل بالكامل).

## Routes (43 مضمونة في route:list)

لوحة: `/` → redirect · `/dashboard` · `/leads` (module:M02) · `/visits` (M03) · `/applications` (M04) ·
`/seats` (M05) · `/communications` (M12) · `/organization` (M06) · `/campaigns` (M07) · `/reports` (M08) ·
`/team` (M09) · `/subscription` (M10) · `/settings` (M11) · `/profile` (edit/update/destroy) · + Breeze auth.

## Models (7)

كما في "Models" أعلاه — انظر `docs/DATABASE.md` للعلاقات.

## Migrations (7)

انظر أعلاه. `migrate:fresh --seed` نجح على MySQL (2026-09-24).

## Components (32 blade)

انظر "Components" أعلاه — انظر `docs/DESIGN_SYSTEM.md`.

## Tests Passed

`php artisan test` → **45 passed / 177 assertions** (SQLite :memory:).
- Feature: PanelAccessTest (وصول ضيف، وصول super-admin لكل الموديولات، 403 للمحدود على M09/M11/M08+
  وM06، إظهار التنقل والـM02)، AuditLogServiceTest (إنشاء + تجاهل الحقول)، Auth/Profile (Breeze).
- Unit: ModuleCatalogTest، PermissionScopeServiceTest (صيغة المفاتيح، مستويات مستقلة، نطاق فروع).

## Build & Serve

- `npm run build` → نجح (CSS 56KB + JS 107KB + خطوط woff/woff2 محلية).
- `php artisan serve` smoke: `/login` 200 بالشعار و RTL، `/dashboard` و `/` 302 للضيف.

## Known Issues

1. **المرجع البصري غير قابل للقراءة برمجياً** (صورة واحدة كبيرة) — التصميم مبني على التوكينات الموثقة؛
   أي فروق بصرية دقيقة تتطلب مراجعة بشرية للـ PNG. (معلّق أيضاً في التخطيط والمستخدم.)
2. **تعارض اللون المميز**: المهمة `#0F5E5F` ضد المرجع `#0F5E5A` — اعتُمِد المرجع ووثّقنا المعارضة.
3. `npm` من PowerShell يتطلب `npm.cmd` (سياسة تنفيذ) — استخدمه في الأوامر.
4. تشغيل MySQL تلقائياً بعد إعادة الإقلاع غير مضمون (خادم WAMP متوقف افتراضياً).
5. `placeholders` للموديولات لا تعدّ عدّادات حية (لا توجد بيانات بعد) — متعمد لتجنب أرقام وهمية.

## Pending Decisions ([ ] في المرجع)

مجدولة في `config/schoolfinder.php::admissions` (قيم قابلة للضبط، غير حاسمة):
مدة حجز المقعد (30 يوم)، مهلة الرد الأول (4 س)، تذكير الزيارة (24 س)، مهلة إلغاء الزيارة (24 س)،
مدة الموعد (45 دقيقة)، مدة الخمول (30 يوم). نموذج الإسناد `attribution.model_codified=false`.

## الخلاصة

المرحلة الأولى اكتملت: Laravel 12 RTL عربي بتصميم النظام الكامل، هيكلة موديولات، RBAC بـ4+ مستويات مع
بوابات وmiddleware `module:`، سجل تدقيق، 45 اختباراً ناجحاً، بناء Vite سليم. المرحلة التالية المقترحة:
Phase 2 — إنشاء كيانات القبول (academic_years/opportunities/inquiries/applications) وشاشات M02 الشاشات.

---

# Phase 2 — M02 العملاء المحتملون (Leads)

> قارئ المرجع: فُكّت شاشات M02 من `spec_reversed.txt` (12 شاشة، تبويبات داخلية، ملف العميل بستة تبويبات).

## كيانات القبول (كيانات فرصة مستقلة)
- Migrations (3 جديدة، الإجمالي 10): `academic_years` (unique org+code، is_current، sort)،
  `opportunities` (الحالة الواحدة status من `config::stages`؛ فرع/عام/grade؛ ملف موحد؛ source أول تواصل؛
  assigned/created/updated + last_activity_at + next_follow_up_at)، `inquiries`
  (thread مسجّل على نفس سجل الفرصة — لا يُخلط مع عداد الفرص).
- Models (3 جديدة، الإجمالي 10): `AcademicYear`، `Opportunity` (moduleCode M02، fullName، stageLabel/
  stageColor، scopeForUser بنطاق فروع)، `Inquiry` (channel/status labels عربية، sender).
- `User::assignedOpportunities()` علاقة المتابعة.

## الخدمة `OpportunityService`
- `stages()`/`stageOrder()`/`stageIsTerminal()`/`stageLabel()`/`stageColor()`/`validStages()`
  + الجديدة `terminalStages()` و`stagesOrdered()` (ترتيب التدفق) و`pipelineStatuses()` (dissected).
- `canTransition()`: قاعدة المرجع — «مسجّل» لا يعود، القرار لا يكون إلا بعد طلب، التسجيل لا يكون إلا بعد
  قرار، «منسحب/مرفوض» من أي حالة نشطة ولا يعود، تُرك «التراجع قبل » غير مسموح؛ الخط المتقطع مقبول (تجاوز الخطوة).
- `create/update/transition/addInquiry` كلها تُدوّن في `audit_logs` (entityType = getMorphClass + id).

## الشاشات
- `LeadController`: index (تبويبات الستة + KPIs + تصفية/بحث/عام + لوحة المراحل + الاستفسارات)، store
  (فرصة جديدة بالحالة new)، show (ستة تبويبات فقط: عامة/نشاط/استفسارات/زيارات/مهام/تقديم — M02 S06)،
  update (ملف موحد + إسناد)، status (انتقال مقيد بالتدفق)، storeInquiry (سجل محادثة). رفض السجل خارج النطاق = 403.
- ٱراء `leads/index` (منظم: badge M02 + 12 شاشة، KPIs، tabs بعدادات، جدول، لوحة، حوار إضافة) ·
  `leads/show` (ستة تبويبات دقيقة، محادثة، نشاط زمني من audit_logs، حوارات تعديل+رد).
- Toast من الخادم: flash `sf_toast` → DOM event `sf-toast` في `layouts/app` (تم إضافته).
- icons جديدة: inbox، target، kanban، send، user-plus، list-check، edit، activity، visit.

## الإعدادات والترجمة
- `config/schoolfinder.php::opportunity`: **stages** (جديد رمادي، تواصل أزرق، زيارة كهرماني، طلب تركوازي،
  قرار أساسي، مسجّل أخضر نهائي، منسحب/مرفوض أحمر نهائي) و **channels** و **inquiry_statuses**
  (أُرسل/سُلّم/قُرئ/فشل). order للحالات 1..6 + رفض 99 (يظهر آخراً في اللوحة).
- `lang/ar|en/messages.php`: مجموعة `leads` كاملة (أُصلح `];` الناقص سابقاً في ar).

## Seed
- `DemoDataSeeder`: 3 سنوات دراسية (التيار `2026-27`)، 10 عملاء موزعين على كل الحالات، قنوات ومحاورات،
  استفسارات 1–3 لكل فرصة بحالات متنوعة — idempotent (الـ seeds لا تتكرر على run ثانٍ).
- `System` كلمة مرور switchables — تستمر من .env.

## اختبارات (Phase 2)
- `LeadsTest` (11 اختباراً جديداً): ضيف → redirect؛ وصول القائمة والملف؛ إنشاء + تدقيق؛ تحقق من الحقول
  المطلوبة والفرع خارج النطاق؛ انتقال pipeline قانوني + منع (جديد→مسجّل، مسجّل→جديد لا تعود)؛ رفض ملف
  لمستخدم مؤسسة أخرى (403)؛ استفسار يحدّث المحادثة والنشاط؛ قناة غير صالحة.
- `PanelAccessTest` استمر (الشاشة الآن حقيقية والتأكيد M02 لا يزال صحيحاً).

## Build & Serve (Phase 2)
- `php artisan test` → **56 passed / 219 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL `school_finder`.
- serve smoke: `/login` 200، `/leads` للضيف 302 → login، الوصول الحقيقي مصدق بالاختبارات.

## Known Issues (إضافات Phase 2)
6. `نفّذ `transition` من لوحة المراحل مباشرة` — للانتقالات غير المسموح بها تُعرض رسالة خطأ فقط (لا modal)
   — مقبولة للمرحلة، يمكن لاحقاً عرض `state-conflict`.
7. تبويب «الزيارات» يظهر حالة فارغة مؤقتاً بعنوان منتظم (رابط M03). «المهام» و«التقديم» كذلك حتى مراحلهم.
8. المرجع البصري لـ M02 غير قابل للقراءة برمجياً (قيد معلّق منذ Phase 1) — بُني من التوكينات الموثقة.

---

# Phase 3 — M04 التقديم والقبول (Applications)

> قارئ المرجع: فُكّت قواعد M04 من `spec_reversed.txt` (9 شاشات؛ ملف الطلب S30 بخمسة تبويبات؛
> النموذج الموحد 11 حقلاً في 3 مجموعات؛ «العام يُختار قبل أول حفظ»؛ «القرار مشروع لا يُشتق من المستندات
> ولا من التقييم»؛ «القرار ≠ الحجز ≠ التسجيل»؛ «طلب واحد لكل فرصة في العام».

## كيانات (Migrations 3 جديدة — الإجمالي 13)
- `applications`: org · الفرصة · العام · الفرع · status (من `config::application.statuses`) · grade ·
  بيانات الطالب/ولي الأمر الموحدة (تُجلب المعروفة من ملف العميل) · decision_type + decided_at/by +
  seat_hold_until · notes · assigned · last_activity_at. قيّد `unique(opportunity_id, academic_year_id)`
  (طلب واحد لكل فرصة لكل عام) ونطاق index (org+status / branch+status+year).
- `application_documents`: قائمة المستندات (المستند تابع — تُشتق من سياسة القبول) بثلاث حالات.
- `interviews`: موعد/مدة/موقع/مقابل/نتيجة.

## الخدمة `ApplicationService`
- `statuses/statusOrder/statusIsTerminal/statusLabel/statusColor/validStatuses/terminalStatuses/
  pipelineStatuses/decisionLabel`.
- `canTransition`: القواعد ملزمة على مستوى الخادم — «مسجّل/منسحب» نهائية لا تعود، التسجيل لا يكون إلا بعد
  قرار، قرار يُرصد من أي حالة نشطة، القرار ≠ الحجز ≠ التسجيل. التدفق أمامي مع جواز تجاوز الخطوة.
- `createDraft` (رفض الحفظ قبل اختيار العام؛ منع التكرار؛ ملء الحقول المعروفة من ملف العميل + syncDocuments) ·
  `update` · `transition` · `recordDecision` (قبول → حجز مقعد مؤقت بمدة `admissions.reservation_duration`) ·
  `setDocumentStatus` · `scheduleInterview` (ينقل للحالة «مقابلة» من قبلها).
- مزامنة مرحلة الفرصة: طلب → قرار → تسجيل (لا رجوع، ولا قفز للتسجيل قبل قرار).
- «الحقوق المعروفة تُجلب من ملف العميل وتُعرض بمصدرها» — وسوم `من ملف العميل` في الواجهة.

## الشاشات
- `ApplicationController`: index (6 تبويبات بعدادات + KPIs + تصفية/بحث/عام/حالة)، store (بدء المسودة من
  تبويب التقديم للعميل)، show (5 تبويبات: البيانات/المستندات/التقييم/المقابلة/القرار والتسجيل + شريط
  النشاط)، update، status، decision، storeInterview، setDocument. رفض السجل خارج النطاق = 403.
- `applications/index` (badge M04 + 9 شاشات، KPIs، tabs، جدول، عداد مستندات ناقصة، شارة القرار) ·
  `applications/show` (حالات المستندات، جدولة مقابلة، تسجيل قرار، زر تسجيل الطالب بمصادقة، النشاط الزمني).
- `leads/show` تبويب «التقديم» أصبح حقيقي: يعرض طلبات العميل + زر «بدء طلب جديد» باختيار العام أولاً
  (نقطة الإنطلاق وفق المرجع M04 S20).
- icons جديدة: `document-text`.

## الإعدادات والترجمة
- `config/schoolfinder.php::application`: **statuses** (مسودة رمادي، أُرسل أزرق، مراجعة مستندات كهرماني،
  تقييم تركوازي، مقابلة نيلي، قرار أساسي، مسجّل أخضر نهائي، منسحب أحمر نهائي — order 0..6 + 99) ·
  **decision_types** (قبول/قائمة انتظار/رفض) · **documents** (شهادة ميلاد، هوية ولي الأمر، ملف طبي،
  كشف درجات، صور — 3 مطلوبة/2 اختيارية).
- `lang/ar|en/messages.php`: مجموعة `applications` كاملة (تبويبات، حالات، قرارات، مستندات، مقابلات).

## Seed
- `DemoDataSeeder::seedApplications`: طلبات لكل فرع (حسب مرحلة الفرصة: طلب→submitted/docs/eval/interview،
  قرار→decision بقرار عشوائي وحجز مقعد عند القبول، مسجّل→enrolled بقبول، مرفوض→withdrawn) + مستندات
  بثلاث حالات + مقابلات لبعض الطلبات — idempotent.

## اختبارات (Phase 3)
- `ApplicationsTest` (14 اختباراً): ضيف → redirect؛ قائمة وملف؛ رفض الحفظ قبل اختيار العام؛ إنشاء مسودة +
  مزامنة مستندات + تدقيق M04؛ طلب واحد للفرصة بالعام (منع التكرار)؛ انتقال pipeline + منع (تسجيل قبل قرار،
  عدم رجوع النهائية)؛ القرار مستقل ومتتبع (قبول يحجز المقعد وينقل الفرصة لقرار)؛ رفض نوع قرار غير صالح؛
  تحديث مستند + تدقيق؛ جدولة مقابلة (نقل للحالة)؛ تبويب «التقديم» في ملف العميل (عرض زر البدء + إنشاء)؛
  رفض ملف لمؤسسة أخرى (403).
- `PanelAccessTest` استمر (شاشة M04 الحقيقية لا تزال تؤكد M04/التبويبات).

## Build & Serve (Phase 3)
- `php artisan test` → **70 passed / 277 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL `school_finder` (13 migration).
- serve smoke: `/login` 200، `/applications` و`/leads` للضيف 302 → login؛ الوصول الحقيقي مصدق بالاختبارات.

## Known Issues (إضافات Phase 3)
9. تبويب «التقييم» يعرض ملاحظات اللجنة (notes) دون كيان تقييم مستقل — يكفي المرحلة؛ كيان التقييم كامل
   (نتائج مقابلة/معايير) عند إعادة visit M04.
10. حجز المقعد (seat_hold_until) يُسجَّل في الطلب ولا يُخصم من سعة المقاعد بعد (M05) — انتهاء الحجز سيعيد
   المقعد تلقائياً مع سجل تدقيق في M05.

---

# Phase 4 — M03 الزيارات والمواعيد

> قارئ المرجع: فُكّت قواعد M03 من `spec_reversed.txt` (4 شاشات؛ «وقت ومكان الزيارة ومسؤول، اختياري؛
> المسار يكتمل جزئاً من التوفر دونها»؛ المكالمة الصوتية تُسجَّل استفساراً في النشاط — M12).

## الكيان (Migration واحدة جديدة — الإجمالي 14)
- `visits`: org · الفرصة · الفرع · scheduled_at · duration_minutes · location · responsible_id (اختياري) ·
  status (من `config::visit.statuses`: مجدولة/أُكملت/أُلغيت — النهائية لا تعود) · result (حضر/لم يحضر) ·
  cancel_reason · notes. الزيارة اختيارية في الرحلة ولا تُحسب ضمن عدادات الفرص.

## الخدمة `VisitService`
- `statuses/statusLabel/statusColor/statusIsTerminal/validResults/resultLabel`.
- إنشاء الزيارة يسجّل حدث «زيارة مجدولة» في نشاط العميل ولا يحرّك مرحلة الفرصة.
- إكمال الزيارة (حضر/لم يحضر) يرفع مرحلة الفرصة إلى «زيارة» **إلى الأمام فقط** — لا رجوع لمن بعدها ولا قفز.
- إلغاء الزيارة مع سبب لا يحرّك المرحلة؛ «أُكملت/أُلغيت» نهائيتان لا تعودان. كل إجراء يُدوَّن M03 في
  `audit_logs` ويظهر في تبويب النشاط لملف العميل.

## الشاشات
- `VisitController`: index (4 تبويبات: اليوم/القادمة/المكتملة/الملغاة بعدادات + KPIs + بحث بالعميل/الهاتف +
  فلترة فرع)، store (جدولة من ملف العميل)، complete (إكمال بنتيجة)، cancel (سبب الإلغاء). 403 خارج النطاق.
- `visits/index` (badge M03 + 4 شاشات، KPIs، جدول بالعميل/الموعد/المكان/المسؤول، إكمال/إلغاء فوري).
- `leads/show` تبويب «الزيارات» أصبح حقيقياً: يعرض زيارات العميل لحالاتها + حوار «جدولة زيارة» (وقت/مدة/
  مكان/مسؤول اختياري) منسوباً عليها ونتيجتها.
- `LeadController::activityEvents` يدمج أحداث الزيارات في شريط نشاط العميل.
- icons جديدة: `ticket` (الملغاة).

## الإعدادات والترجمة
- `config/schoolfinder.php::visit`: statuses (مجدولة أزرق، أُكملت أخضر نهائي، أُلغيت أحمر نهائي) + results.
- `lang/ar|en/messages.php`: مجموعة `visits` كاملة (تبويبات، حالات، نتائج، حقول، أحداث النشاط).

## Seed
- `DemoDataSeeder::seedVisits`: زيارات للفرص الأولى (موزعة اليوم/قادمة/مكتملة بنتيجة حضر أو لم يحضر +
  مسؤول، وجولة على المرافق) مع مسار اختياري — idempotent.

## اختبارات (Phase 4)
- `VisitsTest` (11 اختباراً): ضيف → redirect؛ قائمة 200 + M03؛ اعتماد الجدولة على الفرصة والموعد؛ إنشاء
  الزيارة وتحقق M03؛ الجدولة لا تحرّك المرحلة؛ الإكمال يرفع «تواصل→زيارة» فقط؛ إكمال الزيارة لا يعيد من
  applied/decision/enrolled؛ الإلغاء بالسبب ولا يحرّك المرحلة؛ إكمال زيارة منتهية مرفوض؛ تبويب زيارة ملف
  العميل يعرض الجدولة؛ 403 لمؤسسة أخرى (إكمال/إلغاء).

## Build & Serve (Phase 4)
- `php artisan test` → **81 passed / 325 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL `school_finder` (14 migration).
- serve smoke: `/visits` للضيف 302 → login؛ الوصول الحقيقي مصدق بالاختبارات.

## Known Issues (إضافات Phase 4)
11. المهلة الفعلية لِ«مهلة إلغاء الزيارة» (24 ساعة) قرار معلّق [ ] — الإلغاء متاح في أي وقت مع تدوين السبب؛
    عند تفعيل القرار يُضاف التحقق كقاعدة ملزمة على مستوى الخادم.
12. حساب «فترات التوفرة» للموظف (وقت زيارة مسؤول) خارج النطاق منذ M02 (تبويب التوفر) — يبقى ضمن
    الأرشفة/الإعدادات المتقدمة.

---

# Phase 5 — M05 المقاعد والرسوم

> قارئ المرجع: فُكّت قواعد M05 من `spec_reversed.txt` — المعادلة المعتمدة S10:
> «المتاح = السعة المعتمدة − المسجّلون − الحجوزات الفعّالة»؛ القبول يستهلك المقعد **مرة واحدة**
> (لا يُخصم حجز وتسجيل معاً)؛ انتهاء الحجز يعيد المقعد تلقائياً مع سجل تدقيق دون إلغاء القرار؛
> خفض السعة تحت الاشتغال الحالي ممنوع إلا باستثناء موثق؛ التسجيل الفعلي حادث حقيقي برقم تسجيل؛
> الرسوم: رسم قبول / رسم تسجيل / قسط دراسي.

## الكيانات (3 Migrations جديدة — الإجمالي 17)
- `capacities`: org · فرع · عام · صف · approved · exception_note · status مع unique(branch, year, grade).
- `fees`: org · فرع · عام · name · kind (admission/registration/installment) · grade (اختياري) · amount · active.
- `applications+`: registration_number (unique) · registered_at · hold_expired_at.

## الخدمة `SeatService`
- المعادلة: `registeredFor` (مسجّلون) + `activeHoldsFor` (قرار قبول لم يُسجَّل وحجزه لم ينتهِ) =
  الاشتغال؛ `availableFor = approved − committed`. الحجز المنتهي لا يُحتسب في الجرد تلقائياً.
- `updateCapacity`: الخفض تحت الاشتغال يُرفض (`capacity_below_committed`) إلا بملاحظة استثناء
  (يُدوَّن `capacity.changed_exception` السجل؛ بدونه `capacity.changed`).
- `register`: يشترط قرار «قبول»؛ يمنع عند نفاد السعة إن وُجد سطر سعة؛ يحوّل `decision → enrolled`
  عبر قواعد M04؛ يصك رقم `SF-YYYY-XXXX`؛ يفرّغ الحجز؛ يُدوَّن `seat.registered`.
- `expireOverdueHolds`: يختم انتهاء الحجوزات المتجاوزة (`hold_expired_at`) مع تدقيق `seat.hold_expired`
  دون إلغاء القرار (أمر `seats:expire` في `routes/console.php`).
- `createFee` مع تدقيق `fee.created`.

## الشاشات
- `SeatController`: index (3 تبويبات: السعة / الرسوم / سجل المقاعد + KPIs للمعادلة + فلترة عام/فرع)،
  storeCapacity (firstOrCreate)، updateCapacity، storeFee، register (يعيد إلى `applications.show` تبويب القرار).
- `seats/index`: تبويب السعة (جدول المعادلة بالألوان + حوارا إنشاء/تعديل مع خانة ملاحظة الاستثناء)،
  الرسوم (جدول + حوار إضافة بند), السجل (تدقيق M05). icons جديدة: `lock` و badge-`purple`.
- `applications/show` تبويب القرار: زر «تأكيد التسجيل» برقم اختياري + شارة رقم التسجيل عند الإتمام.

## الإعدادات والترجمة
- `config/schoolfinder.php::seats`: fee_kinds.
- `lang/ar|en/messages.php`: مجموعة `seats` + مفاتيح ترجمة جديدة في `applications`
  (auto_generate / col_registration_number).
- `AppServiceProvider`: `Schema::defaultStringLength(191)` لتفادي حد مفتاح 1000 بايت (ويندوز/MariaDB).
- Migration `audit_logs`: أطوال مفهرسة مضبوطة (action 120 / entity_type 100 / entity_id 50).

## Seed
- `DemoDataSeeder::seedCapacities` (فرع × عام × 6 صفوف بسعات متدرجة) + `seedFees` (رسم قبول/تسجيل +
  رسم العام بقسطين) — idempotent.

## اختبارات (Phase 5)
- `SeatsTest` (13 اختباراً): ضيف → redirect؛ قائمة 200 + M05؛ صحة المعادلة (مسجّل + حجز فعّال)؛ انتهاء
  الحجز لا يُعدّ فعّالاً؛ تعديل السعة + تدقيق؛ رفض الخفض تحت الاشتغال بلا استثناء؛ السماح باستثناء موثق؛
  التسجيل يحوّل القرار لمسجّل برقم ويصرف الحجز وينقل الفرصة؛ التسجيل يتطلب قبولاً؛ منع التسجيل عند
  نفاد السعة؛ إنشاء رسم + تدقيق؛ انتهاء الحجوزات المتجاوزة (تعيد المقعد + تدقيق)؛ 403 لمؤسسة أخرى.

## Build & Serve (Phase 5)
- `php artisan test` → **94 passed / 380 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (17 migration) — مع `defaultStringLength(191)`
  وضبط أطوال فهارس `audit_logs` لحل «حد مفتاح MySQL 1000 بايت».
- serve smoke: `/seats` للضيف 302 → login؛ الوصول الحقيقي مصدق بالاختبارات.

## Known Issues (إضافات Phase 5)
13. صرف الحجز عند التسجيل يُفرِغ «انتهاء الحجز» في ملف الطلب دون كتابة `hold_expired_at` (الحجز انتهى
    بالاستهلاك لا بالتقادم) — قرار مقبول؛ يمكن تفصيله عند أرشفة M05 لاحقاً.
14. `seedCapacities` يضع سعات فعلية؛ تجاوز الاشتغال لن يظهر إلا عند تسجيل يدوي بعد امتلاء السطر
    (سلبية «المتاح» تُعرض بالأحمر وتعني حالة شاذة تتطلب معالجة).

---

# Phase 6 — M12 التواصل والإشعارات (CommsChannels — 3 شاشات)

## القواعد المطبقة من المرجع (M12)
- المحادثات تُسجَّل في نشاط العميل (M02/الاستفسارات) وحدها: «لا يُكرَّر السجل ولا نص الرسالة».
- كل رسالة سجلٌ واحد في مكان واحد؛ سجل التسليم يحمل رابطاً للمحادثة/الطلب (الفرصة/الطلب) مع حالة
  تسليم: أُرسلت / سُلّمت / قُرئت / فشلت — دون نسخة من النص (S03).
- القالب يُعتمد قبل الاستخدام (S02 + S01): «لا يُستخدم إلا بعد الاعتماد»؛ القنوات تُفعَّل/تُعلَّق
  (S01)؛ الإشعارات بروابط تعمل على الهاتف والموبايل.

## الكيانات (3 Migrations جديدة — الإجمالي 20)
- `comms_channels`: org · key · name · is_enabled · is_required · configured_at · adapter — مع
  index(org, key) و index(org, is_enabled).
- `message_templates`: org · name · scenario · channel · subject · body (≤1000) · is_active ·
  is_approved · approved_by/approved_at · last_used_at · created_by.
- `delivery_logs`: org · template · opportunity (رابط) · application (رابط) · channel · recipient ·
  direction · status · sent_at/delivered_at/read_at · error — «سجل واحد بلا نص».

## الخدمة `CommsService`
- `channels/enabledChannelsFor`: حالة التفعيل الفعلية لكل قناة (الافتراض في الإعدادات ثم سطر القناة).
- `setChannelEnabled`: إنشاء/تحديث + تدقيق `comms.channel_toggle`.
- `createTemplate` (تحقق السيناريو/القناة + تدقيق `comms.template_created`) ← `approveTemplate`
  (تدقيق `comms.template_approved`).
- `send`: يشترط اعتماد القالب + تفعيل القناة؛ يُسجَّل سجل برابط الطلب (آخر ملف للفرصة) بلا نص؛
  `last_used_at`؛ تدقيق `comms.delivery_sent`.
- `updateStatus`: أُرسلت→سُلّمت→قُرئت (أو فشلت)؛ «قُرئت/فشلت» نهائيتان؛ يمنع القفز sent→read؛
  إعادة محاولة الفاشلة (failed→sent) تدقيق `comms.delivery_retried`؛ تحديثات أخرى `comms.delivery_status`.

## الشاشات
- `CommsController`: index (3 تبويبات: القنوات والتفضيلات / قوالب الرسائل / سجل التسليم + KPIs +
  فلترة قناة/حالة + نطاق فروع)، toggleChannel، storeTemplate، approveTemplate، send، updateStatus.
- `communications/index`: تبويب القنوات (بطاقات بألوان الحالة + زر تفعيل/إيقاف)، القوالب (جدول +
  حوار قالب جديد + زر اعتماد/إرسال)، سجل التسليم (جدول بألوان الحالة + أزرار سُلّمت/قُرئت/فشلت/إعادة)
  روابط مباشرة إلى `leads.show` و `applications.show`. icon موجودة (chat/send/eye/refresh). أيقونة `alert`.
- مسارات `module:M12` بدل الـ placeholder مع إبقاء اسم `communications.index` (متوافق مع ModuleCatalog/PanelAccessTest).

## الإعدادات والترجمة
- `config/schoolfinder.php::comms`: القنوات (whatsapp/sms/email/phone مع ألوان وحالة افتراضية) ·
  حالات التسليم (ألوان + order + terminal) · سيناريوهات القوالب (6). مفاتيح الحالات/القنوات مشتركة مع
  `opportunity.inquiry_statuses/channels` لاتساق M02.
- `lang/ar|en/messages.php`: مجموعة `comms` كاملة.

## Seed
- `DemoDataSeeder::seedComms`: صف قناة لكل قناة من الإعدادات + 4 قوالب (أولها معتمد) + سجل تسليم
  موزع الحالات (sent/delivered/read + failed من مكالمة واردة) مربوطة بفرص/طلبات — idempotent.

## اختبارات (Phase 6)
- `CommsTest` (14 اختباراً): ضيف → redirect؛ قائمة 200 + M12 + التبويبات؛ تفعيل/إيقاف قناة + تدقيق؛
  رفض قناة غير معروفة؛ إنشاء قالب + تدقيق؛ اعتماد قالب + تدقيق؛ منع الإرسال بقالب غير معتمد؛ منع
  الإرسال بقناة موقوفة؛ الإرسال يسجّل سجلاً برابط الطلب والفرصة + تدقيق؛ تقدم الحالة أُرسلت←سُلّمت←قُرئت؛
  إعادة محاولة الفاشلة + تدقيق `comms.delivery_retried`؛ منع القفز sent→read؛ 403/خارج النطاق لمؤسسة
  أخرى (اعتماد · تحديث حالة · إرسال).

## Build & Serve (Phase 6)
- `php artisan test` → **108 passed / 448 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (20 migration).
- serve smoke: `/communications` للضيف 302 → login؛ الوصول الحقيقي مصدق بالاختبارات.

## Known Issues (إضافات Phase 6)
15. سجل التسليم يحفظ `recipient` وقناة وحالة ورابطاً دون نص — حسب القاعدة؛ أي حاجة لاحقة لعرض نص
    الرسالة المسجلة ستتطلب تمديداً مقصوداً خارج النطاق الحالي.
16. `direction` في seed يُسجَّل `in` لمكالمة فاشلة (سجل داخلي لمرجعية المحادثة) بينما الإرسال الخارجي
    بالقالب `out`؛ القالب لا يُستخدم لـ in — قرار مقبول.

---

# Phase 7 — ملف المؤسسة M06 (OrgOverview — 10 شاشات)

> المرحلة تُنفَّذ على دفعات: M06 (هذا القسم) ثم M07 الإعلانات الذكية ثم M08 التقارير والتحليلات ثم M09 الفريق والصلاحيات.
> هذه المرحلة اكتملت دفعاتها الأربع وموثقة في أقسام: M06 أعلاه، M07 ثم M08 ثم M09 في نهاية المرحلة.

## القواعد المطابقة للمرجعية (M06)
- النشر/سحب النشر أثر رسمي: يزيد رقم النسخة (`published_rev`) ويُقيَّد في `organization_publish_logs`
  وفي تدقيق M06 (`org.published` / `org.unpublished`)؛ «ما يُنشر لا يُحذف» تبقى الخطوات ثابتة بعد التشغيل.
- اكتمال بيانات النشر: حقول `org.publish.required_fields` (name · description · phone · email · address ·
  website) + فرع نشط واحد وبرنامج نشط واحد؛ تُعرض قائمة تحقق حية مع نسبة جاهزية في تبويب «المعاينة والنشر».
- 10 تبويبات (طبقة ثانية تحت عنوان الصفحة): نظرة عامة / البيانات الأساسية / الفروع / البرامج / المرافق /
  الوسائط / المعاينة والنشر / المراجعات / المتابعون / سجل النشر — لملف المؤسسة الوحيد (ملكية فردية).
- المراجعات تعتمد/تُخفى من إدارة المؤسسة؛ المميز في الوسائط فريد (إضافة مميز يلغي السابق).

## الكيانات (7 Migrations جديدة — الإجمالي 27)
- `0006_01_00_000000_add_profile_to_organizations_table`: tagline · license_no · about · address · website ·
  phone · email · accreditation · founded_year · is_published · published_at · published_rev.
- `organization_programs` (org · name · stage · description · is_active · sort).
- `organization_facilities` (org · name · type · capacity · status · notes).
- `organization_media` (org · title · type · url · is_featured · sort).
- `organization_reviews` (org · reviewer_name · rating 1–5 · comment · status · reviewed_by/at).
- `organization_followers` (org · name · contact · source · followed_at).
- `organization_publish_logs` (org · action · rev · note · created_by · created_at — بلا updated_at) مع
  `index(org, action, rev)`.

## النماذج
- `Organization` أُعيدت كتابته (fillable موسّع، casts، علاقات branches/users/programs/facilities/media/
  reviews/followers/publishLogs — علاقات `branches()`/`programs()` تُستخدمها شاشة النشر).
- 6 نماذج جديدة بأكْسِسر تسميات من `messages.org.*`: `OrganizationProgram` (stage_label) ·
  `OrganizationFacility` (type_label/status_label) · `OrganizationMedia` (type_label) ·
  `OrganizationReview` (status_label) · `OrganizationFollower` (source_label) ·
  `OrganizationPublishLog` (action_label عبر `publish_actions.{action}`).
- `OrganizationPublishLog::UPDATED_AT = null` (لا تحديث على سجل النشر).

## الخدمة `OrgService`
- `completeness(org)` (قائمة الحقول الناقصة بأسمائها) + `completenessPercent(org)` (نسبة 6 حقول + فرع/برنامج).
- `updateProfile` (old/new + تدقيق `org.profile_updated`)، `createBranch/toggleBranch`، `createProgram/
  toggleProgram`، `createFacility/toggleFacility`، `addMedia` (يلغي المميز السابق)/`removeMedia`،
  `createReview/moderateReview` (يسجل مراجع المراجعة)، `addFollower/removeFollower`.
- `publish` (يرفض عند النقص بـ `ValidationException`، يرصد rev++ + سجل + تدقيق) / `unpublish` (يرفض إذا
  غير منشور؛ سجل + تدقيق). `guardScope` يرفض سجلات خارج المؤسسة.
- Static helpers: `stages/facilityTypes/facilityStatuses/mediaTypes/reviewStatuses/followerSources`.

## الشاشات
- `OrgController`: index (10 تبويبات + KPI×4 + فلتر حالة المراجعات + مرور status خارج القائمة يُرجَع
  overview)، updateProfile، storeBranch/toggleBranch، storeProgram/toggleProgram، storeFacility/
  toggleFacility، storeMedia/destroyMedia، storeReview/updateReviewStatus، storeFollower/destroyFollower،
  publish/unpublish. أخطاء النماذج تُجمَّع بمفاتيح `*_form`؛ سجلات خارج النطاق → 403 `errors.permission`.
- `organization/index`: 10 تبويبات، بطاقات KPI، جداول الفروع/البرامج/المرافق/المراجعات/المتابعون/سجل
  النشر، شبكة وسائط بتمييز المميز، قائمة فحص النشر الحية + زر نشر/سحب معطَّل عند النقص، و6 حوارات Alpine.
- استُبدل placeholder M06 بـ 16 مساراً كلها `module:M06` مع إبقاء `organization.index` (متوافق مع
  ModuleCatalog/PanelAccessTest).
- إصلاح: `collect($e->errors())->implode(...)` يعيد نصاً فارغاً لقيم مصفوفية متداخلة → استُخدم
  `->flatten()->implode(...)` في معالجات ValidationException (branch_form/publish_form).

## الإعدادات والترجمة
- `config/schoolfinder.php::org`: facility_types · facility_statuses (ألوان) · media_types (ألوان) ·
  review_statuses (ألوان) · follower_sources · stages · publish.required_fields.
- `lang/ar|en/messages.php`: مجموعة `org` كاملة (تبويبات ×10، حقول، أعمدة، حالات، مصادر، إجراءات النشر،
  toasts) + إضافة `common.active`/`common.inactive`.

## Seed
- `DemoDataSeeder::seedOrgProfile`: يكمل بيانات المؤسسة، 3 برامج (حسب المراحل)، 4 مرافق (واحدة بصيانة)،
  3 وسائط (الشعار مميز)، 4 مراجعات (معتمدة/قيد المراجعة/مخفية)، 4 متابعين، ونشر النسخة الأولى (rev=1)
  بسجل نشر وتدقيق `org.published` — idempotent.

## اختبارات (Phase 7 — M06)
- `OrgM06Test` (21 اختباراً): ضيف → redirect؛ قائمة 200 + M06 + كل التبويبات + شارّة «منشور»؛ تبويب مجهول ←
  overview؛ فلترة المراجعات؛ تحديث البروفايل + تدقيق؛ التحقق (name/email صالح)؛ إنشاء فرع + تدقيق + رفض رمز
  خاطئ؛ تبديل فرع + تدقيق؛ إنشاء برنامج + تدقيق + رفض مرحلة مجهولة؛ مرفق + تبديل حالة + تدقيق؛ فريدية
  المميز في الوسائط؛ إزالة وسيط + تدقيق؛ مراجعة + اعتماد (يسجل المراجِع) + تدقيق؛ رفض تقييم خارج 1–5؛
  متابع + إضافة/حذف + تدقيق؛ منع النشر عند نقص البيانات ثم نجاح النشر (rev=2 + سجل + تدقيق)؛ إلغاء النشر
  (سجل + تدقيق)؛ 403 لسجلات مؤسسة أخرى (فرع/برنامج/مرفق/وسيط/مراجعة/متابع).

## Build & Serve (Phase 7 — M06)
- `php artisan test` → **129 passed / 556 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (27 migration).
- serve smoke: `/organization` للضيف 302 → login؛ بعد تسجيل الدخول (`admin@example.test`,
  `SF_ADMIN_PASSWORD`) 200 (تأكيد `dashboard` أيضاً 200).

---
## Phase 7 — M07 (الإعلانات الذكية / AdsCampaigns — 7 شاشات)

### الحقول
- Migrations (2 → الإجمالي **29**): `0007_01_00_000000_create_ads_campaigns_table.php`
  (name/objective/status/target_grades JSON/target_branches JSON/channels JSON/budget/currency/start_at/
  end_at/goal_leads/notes/created_by/launched_at/ended_at/sort + فهارس org+status و org+objective) ·
  `0007_01_01_000000_add_campaign_to_opportunities_table.php` (campaign_id FK ads_campaigns nullOnDelete
  + فهرس org+campaign_id).
- `config/schoolfinder.php`: قسم `campaigns` (objectives/channels/statuses/currencies/terminals/wizard)؛
  `target_grades` يُقرأ من `org.target_grades` كاحتياطي.

### قواعد النطاق والواجهة
- `routes/web.php`: استبدال placeholder M07 بـ **9 مسارات** module:M07 (index، GET/POST `/campaigns/new/{step}`،
  show، settings.update PATCH، status POST `/status/{action}`، destroy DELETE، attribute/unattribute POST) —
  بنمط M06 قبل placeholder M08.
- Views (3): `campaigns/index` (KPI×4: إجمالي/نشطة/مؤجلة/مسودات + منسوب، تبويبات، فلتر حالة، بطاقات الحملات
  مع عدد منسوب وحذف للمسودات)، `campaigns/create` (معالج 4 خطوات: أساسيات → جمهور → قنوات وميزانية → مراجعة
  (إطلاق/حفظ) مع شريط تقدم)، `campaigns/show` (تبويبا سجل: إعداد/أداء، أزرار دورة الحياة حسب الحالة،
  سجل الإعداد، KPI×5 + مسار مراحل + إسناد attach/detach).
- `lang/ar|en/messages.php`: مجموعة `campaigns` كاملة (تبويبات، خطوات، حقول، حالات، أهداف، قنوات، عملات،
  toasts) + أزرار دورة الحياة (launch/pause/resume/end/archive).
- نموذجان للخطأ `step_form/settings_form/status_form/attribution_form` عبر `flatten()->implode(' • ')`؛
  403 `errors.permission` مع `denyRecord()` للسجلات خارج نطاق المستخدم.

### دورة الحياة والإسناد
- `CampaignService` + `CampaignController`: مسودة → نشطة ⇄ متوقفة → منتهية → أرشيفية؛ الحذف للمسودات فقط؛
  الإطلاق يتطلب إكمال الأساسيات+الجمهور+القنوات (`missingForLaunch`)؛ الإسناد **يدوي جماعي** عبر
  `opportunities.campaign_id` (بدون توزيع تلقائي لـ«غير منسوب»)؛ الصفوف غير المنسوبة تبقى ظاهرة بلا حملة؛
  تدقيق M07: created/settings_updated/launched/paused/resumed/ended/archived/deleted/attributed/unattributed.
- `DemoDataSeeder::seedCampaigns` (idempotent): 4 حملات (نشطة بمنسوبين، متوقفة، مسودة، منتهية) مع تدقيقات
  الإنشاء/الإطلاق وإسناد يدوي لعملاء من المؤسسة.

### اختبارات (Phase 7 — M07)
- `CampaignM07Test` (24 اختباراً): ضيف → redirect؛ قائمة 200 + M07 + تبويبات + KPI؛ فلترة الحالة؛ step 9 ←
  redirect index؛ تمرير لخطوة >1 بلا مسودة ← redirect؛ مسار المعالج الكامل حتى الإطلاق (تدقيقًا
  created/launched)؛ حفظ مسودة بلا إطلاق؛ تحقق اسم/هدف خطوة 1؛ تحقق صفوف/فروع خطوة 2؛ تحقق قنوات/تواريخ/
  عملة خطوة 3؛ تجاهل فرع برقم خارج نطاق المؤسسة؛ منع الإطلاق ناقصاً؛ تبويبا ملف الحملة 200؛ تحديث الإعداد +
  تدقيق؛ تحقق تواريخ الإعداد؛ دورة الحياة كاملة مع التدقيقات + رفض عكسي من الأرشيفية؛ رفض إنهاء المسودة؛
  حذف المسودة فقط؛ إسناد/فك إسناد + تدقيق؛ اشتراط تحديد في الإسناد؛ فك الإسناد لسجلات خارج الحملة = خطأ؛
  عرض عدد المنسوبين في الأداء؛ 403 لسجلات مؤسسة أخرى عبر كل المسارات.

## Build & Serve (Phase 7 — M07)
- `php artisan test` → **153 passed / 687 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (**29 migration**).
- serve smoke بعد تسجيل الدخول: `/campaigns` 200، `/campaigns/new/1` 200، `/campaigns/new/2` 200،
  `dashboard` 200، `/organization` 200، `/reports` 200 (placeholder M08 قائم بنمط M07 المقبل).

---
## Phase 7 — M08 (التقارير والتحليلات / RepOverview — 8 شاشات)

### النطاق
- `routes/web.php`: استبدال placeholder M08 بمسار وحيد `reports.index` module:M08 — تنقّل التبويبات عبر
  `?tab=` بدل تعدد المسارات (المنظور موازٍ لقوائم التبويبات في M06/M07 ويبقى `reports.index` 200 في
  ModuleCatalog/PanelAccessTest).
- 8 تبويبات: نظرة عامة / مسار التحويل / المصادر / الفرص / الطلبات والقبول / الزيارات / المقاعد والسعة /
  الحملات؛ تبويب مجهول ← overview افتراضياً (whitelist في `ReportController::index`).
- أرقام الحملات تُعرض فقط في سياق الإسناد (`campaign_id` على الفرص) — قاعدة فصل التسويق عن القبول.

### الخدمة
- `app/Services/ReportService.php` — بيانات كل تبويب عبر منهج واحد `entity.statuses_labels()` من خوادم
  المراحل لتوحيد الألوان مع بقية الموديولات:
  - overview: KPI×8 (فرص، استفسارات، طلبات، مقابلات، زيارات، سعة معتمدة، مقاعد شاغرة، حملات نشطة) +
    التوزيع حسب المرحلة والمصادر.
  - funnel: مسار مراحل الفرص بنسب انتقال محسوبة (`max(0, min(100, pct))`)، مع خلايا خبرة البيان القابل
    للصفر بـ `$row['pct'] ?? 0`.
  - sources: جدول عدّ حسب نظام المصادر (قنوات الاستفسارات، أوجه الفرص، مصادر «قبل التسويق»، المتابعون).
  - opportunities: مصفوفة مرحلة×صف مع `basicGrades` وتحقق `stages()[$key]` (إصلاح: `stagesOrdered()`
    تُرجع Collection مفاتيح وليست مصفوفات إعدادات).
  - applications: عدّ حسب `application.statuses` وقرارات القبول (`decision_types`) مع الفرز المخصص.
  - visits: حالة الزيارة والنتيجة ومتوسط المدة (`duration_minutes`).
  - capacity: حالة/درجة وسعة معتمدة ومشغولة ومتبقية (سعة معتمدة − مسجَّلة − محجوزة).
  - campaigns: الحملات المنشورة مع عدد المنسوب وKPI الأهداف ومكدس «غير منسوب» (زر الانتقال لحملات M07).
- `CampaignService::unattributedLabel()` = `config('schoolfinder.attribution.unattributed_label')`.

### الشاشة والترجمة
- `resources/views/reports/index.blade.php` (عنوان + تبويبات `x-tabs` + مجاز تبويب) +
  `reports/tabs/{overview,funnel,sources,opportunities,applications,visits,capacity,campaigns}.blade.php`
  (حالات فارغة لكل تبويب، جداول بشارات حالة قياسية).
- `lang/ar|en/messages.php`: مجموعة `reports` (تبويبات ×8، عناوين KPI، أعمدة، تسميات funnel، تسميات فراغ).
- CSS: `.badge-primary` (primary-100/700) و`.badge-indigo` (purple-100/700) — إصلاح شارات stage
  «decision» (Opportunity) و«interview» (Application) غير الملونة مسبقاً.

### اختبارات (Phase 7 — M08)
- `ReportM08Test` (12 اختباراً / 62 assertion): ضيف → redirect؛ كل تبويب 200؛ تبويب مجهول ← overview؛
  منظومة البيانات (بعد seed) لكل تبويب (overview KPI/فunnel/مصادر/مصفوفة الفرص/طلبات/زيارات/سعة/حملات)؛
  `reports` خاص بـ 403 لمؤسسة أخرى؛ حملات فارغة تعرض «غير منسوب».

## Build & Serve (Phase 7 — M08)
- `php artisan test` → **165 passed / 749 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (**29 migration**، 35 جدولاً؛ تحقق `sessions`
  موجودة بعد fresh).
- serve smoke بعد تسجيل الدخول: `/reports` ثابت 200 لكل التبويبات (funnel/sources/opportunities/
  applications/visits/capacity/campaigns) + `?tab=zzz` 200 (overview fallback) و`/campaigns` و`/campaigns/1`
  و`/dashboard` كلها 200.

## Phase 7 — M09 (الفريق والصلاحيات / TeamMembers — 4 شاشات)

> شاشات المرجع (سطور 71–74): الأعضاء، الأدوار، نطاق الوصول، سجل التدقيق. بُنيت على الجداول الموجودة
> (roles/permissions/role_permission/role_user/audit_logs) — **لا مهاجرة جديدة** (الإجمالي يبقى 29).

### القواعد المطبقة من المرجع (M09)

- الأدوار النظامية/المحمية (`is_system` أو `key ∈ {super-admin, admissions-manager}`) للقراءة فقط — 403.
- لا تعطيل للحساب الحالي (`self_toggle_error`)؛ لا تعطيل/إزالة «آخر» تعيين مدير عام نشط (`last_admin_error`).
- لا حذف لدور معيّن (`role_assigned_error`)؛ مفتاح الدور فريد داخل المؤسسة، يُشتق slug إن لم يُمرَّر.
- نطاق الوصول = `null` (كل الفروع) عبر `branches[_all]` أو قائمة فارغة؛ وإلا قائمة فروع صالحة للمؤسسة فقط.
- أخطاء النماذج تُجمَّع في مفتاح واحد `*_form` عبر `collect(...)->implode(' • ')`.

### الخدمة `TeamService`

- أعضاء: `createMember`/`updateMember`/`toggleMember`/`resetPassword` (تقييد الدور الوصف السفلي، والتوكن
  الافتراضي من `config('schoolfinder.team.initial_password')` = env `SF_MEMBER_INITIAL_PASSWORD`).
- أدوار: `createRole`/`updateRole`/`syncRolePermissions`/`deleteRole` + `isProtectedRole` + `permissionCatalog`
  (تجميع الأذونات حسب الموديول) + `levels`.
- نطاق: `storeScope`/`updateScope`/`removeScope` مع `normalizeBranchScope` و`guardLastAdmin`.
- تدقيق: `auditLogs(org, module?, search?)` — فلتر الموديول محدد مقابل `config('schoolfinder.modules')`،
  بحث في action/entity_type/entity_id، مع `user`، آخر 200.
- أسماء الإجراءات: `team.member_created/updated/activated/deactivated/password_reset` ·
  `team.role_created/updated/permissions_updated/deleted` · `team.scope_created/updated/removed` (module M09).

### المسارات (10 جديدة — module:M09)

`team.members.store/update/toggle/password` · `team.roles.store/update/permissions/destroy` ·
`team.scopes.store/update/destroy` — مع بقاء `team.index` (استبدل placeholder) بنفس الاسم لاستقرار PanelAccessTest.

### الشاشة والترجمة

- `team/index.blade.php`: 4 بطاقات KPI (أعضاء/نشطون/أدوار مؤسسية/تعيينات + عدّاد تدقيق) + `x-tabs` مع عدادات.
- `team/tabs/members.blade.php`: بحث (`q`)، جدول بالنطاقات، نافذتا إضافة/تعديل، نافذة تصفير كلمة المرور،
  toggle مخفي عن المستخدم الحالي، شارات حالة/دور.
- `team/tabs/roles.blade.php`: بطاقات الأدوار (عدّاد أذونات وتعيينات)، نافذة إنشاء/تعديل، نافذة صلاحيات
  بشبكة checkboxes مجمعة بالموديول والمستوى مع حماية الأدوار النظامية (`sf-close-modal` إغلاق + `sf-btn-ghost-danger`).
- `team/tabs/scope.blade.php`: تحويلة منح (`branches[_all]` عبر Alpine + فروع تُعطَّل عند اختيار الكل)، جدول،
  نافذة تعديل بخط النطاق الحالي.
- `team/tabs/audit.blade.php`: فلتر موديول + بحث، تصنيف أفعال `team.*` بشارة teal، `<details>` لعرض `old/new` JSON.
- لغة `team` كاملة في `lang/{ar,en}/messages.php` + `common.ar/common.en`.

### Seed

- `seedTeam($organization)` في `DemoDataSeeder` (idempotent عبر TeamService بالفاعل admin فيسجل التدقيق تلقائياً):
  دورا «منسق القبول» `acceptance-coordinator` (بأذونات m01/m02/m03/m04/m09 screen+record) و«مشرف فرع»
  `branch-supervisor`؛ عضوان `registrar@example.test` و`branch-nk@example.test`؛ تعيينات: منسق بكل الفروع
  ومشرف بنطاق فرع `NK`.

### اختبارات (Phase 7 — M09)

- `TeamM09Test` (24 اختباراً / 107 assertions): ضيف → redirect؛ كل التبويبات 200 + تبويب مجهول ← members؛
  إنشاء/تحديث/تعطيل/تفعيل/تصفير بكلمات مرور مع تدقيق؛ منع تعطيل الذات وآخر مدير عام؛ أدوار (إنشاء/تحديث/
  حذف/صلاحيات) + حماية النظامية والمعيّنة؛ نطاق (كل الفروع iterator null، فروع محددة، تحديث، إزالة) + حارس
  آخر مدير عام؛ تدقيق: فلتر module والبحث وعزل المؤسسات؛ 403 لمؤسسة أخرى على كل تحويلات السجلات.

## Build & Serve (Phase 7 — M09)
- `php artisan test` → **189 passed / 856 assertions** (SQLite :memory:).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (**29 migration**، 35 جدولاً)؛ تحقق: أدوار مؤسسية
  2، أعضاء 4، تعيينات 4، تدقيقات M09 = 7.
- serve smoke بعد تسجيل الدخول: `/team` + كل التبويبات + `?tab=audit&module=M09` + `?tab=members&q=registrar`
  + `?tab=xyz` كلها 200؛ محتوى كل تبويب سليم (members/roles/scope/audit).

## Phase 7 — M10 (الاشتراك والفوترة / BillingSubscription — 5 شاشات)

> شاشات المرجع (سطر 75): الخطط، حدود الاستخدام، الاشتراك، الفواتير، وسائل الدفع. بدون ويرفرايم تفصيلي —
> بُنيت باتباع أنماط M06–M09. مهاجرة جديدة بجداول: `subscription_plans` ← `subscription_limits` ← `subscriptions`
> ← `invoices` ← `payment_methods` (الإجمالي 30 migration / 40 جدولاً).

### القواعد المطبقة من المرجع (M10)

- الخطط العامة (`is_global`) تُدار من البذرة وتُقرأ فقط (تعديل/حذفها → 403 `denyRecord`).
- خطط مخصصة لكل مؤسسة (CRUD)؛ مفتاح الخطة فريد عام ويُشتق slug إن لم يُمرَّر؛ خطة مستخدمة في اشتراك لا تُحذف.
- كل اشتراك/تغيير خطة ينشئ سجل اشتراك (الأحدث بالأولوية) وفاتورة معلّقة بسعر الدورة ورقم `INV-Y-XXXXXX` فريد
  لكل مؤسسة؛ الاشتراك بخطة معطَّلة أو بخطة مؤسسة أخرى → رفض؛ لا فاتورة مكررة لنفس الاشتراك.
- الاستخدام الفعلي يُحسب لحظياً (Opportunity/Visit/Application/registered_at/AdsCampaign/User) مقابل سقوف
  الخطة، مع لقطة `subscription_limits` (`reset_at` = `renews_at`).
- وسائل الدفع: أول وسيلة افتراضية تلقائياً، وحذف الافتراضية يرقّي الأحدث؛ الدفع/وسيلة الدفع خارج المؤسسة → 403.
- أخطاء النماذج تُجمَّع في `plan_form`/`invoice_form`/`method_form`.

### الخدمة `BillingService`

- خطط: `plans(actor)` (عامة + مؤسسية) · `storePlan`/`updatePlan`/`destroyPlan` (حماية عامة/مستخدمة).
- اشتراك: `currentSubscription` (`latest('id')`) · `subscribe` (يشترط تفعيل الخطة والملكية؛ updateOrCreate على
  المؤسسة+الخطة؛ توليد فاتورة؛ تحديث لقطة الحدود).
- فواتير: `invoices` · `markPaid` (سجل `paid_at`؛ لا تدقيق مكرر).
- وسائل دفع: `createMethod`/`setDefaultMethod`/`deleteMethod` (ترقية الافتراضية عند الحذف).
- تدقيق (module M10): `billing.plan_created/updated/deleted` · `billing.subscribed` ·
  `billing.invoice_marked_paid` · `billing.method_added/default/removed`.

### المسارات (10 جديدة + index — module:M10)

`subscription.index` (استبدل placeholder، الاسم ثابت لاستقرار PanelAccessTest) ·
`subscription.plans.store/update/destroy` · `subscription.change` · `subscription.invoices.pay` ·
`subscription.methods.store/default/destroy`.

### الشاشة والترجمة

- `subscription/index.blade.php`: 4 بطاقات KPI (خطط/حالة اشتراك/فواتير معلّقة/وسائل دفع) + `x-tabs` بعدادات
  للتبويبات الخمسة.
- `subscription/tabs/plans.blade.php`: بطاقات خطط (شارات عامة/مؤسسية + «اشتراكك الحالي»)، شرائح الحدود
  والمزايا، نافذة خطة جديدة، نافذة تعديل الخطط المخصصة، حذف مخصص.
- `subscription/tabs/limits.blade.php`: جدول استخدام/سقف مع أشرطة تقدم ملونة (teal/amber/red) وشارة
  «وصل الحد»، وخفض للحالة «بدون اشتراك».
- `subscription/tabs/subscribe.blade.php`: بطاقة الاشتراك الجاري (الحالة/الدورة/البداية/التجديد/التجديد التلقائي)
  + نموذج تغيير الخطة (أو اشتراك أولي).
- `subscription/tabs/invoices.blade.php`: جدول فواتير (رقم/وصف/مبلغ/استحقاق/حالة/سداد) مع زر «تسديد» للمعلّقة.
- `subscription/tabs/payments.blade.php`: بطاقات وسائل الدفع (شارة افتراضية + جعله افتراضياً + حذف) +
  نافذة إضافة وسيلة (card/bank/stcpay/applepay).
- لغة `subscription` كاملة في `lang/{ar,en}/messages.php`.

### Seed

- `seedSubscription($organization)` في `DemoDataSeeder` (idempotent عبر BillingService بالفاعل admin):
  الخطط العامة starter (مجرّان) / professional 499 / enterprise 1499 بقيم غير محدودة؛ اشتراك المؤسسة على
  professional (شهري) + فاتورة معلّقة + فاتورة سابقة مسدَّدة + وسيلة دفع افتراضية «البنك الأهلي».

### اختبارات (Phase 7 — M10)

- `SubscriptionM10Test` (28 اختباراً / 91 assertions): ضيف → redirect؛ كل التبويبات 200 + تبويب مجهول ← plans؛
  خطط (إنشاء/تحقق/كلفة مفتاح مكرر/تحديث/حذف X مستخدمة/حماية عامة)؛ اشتراك (إنشاء اشتراك+فاتورة+تدقيق، رفض
  الخطة المعطَّلة والدورة الخاطئة، الأحدث أولوية)؛ فواتير (تسديد + تدقيق، لا تدقيق مكرر للمدفوعة)؛ وسائل دفع
  (إضافة + تدقيق، جعله افتراضياً بوحيد، ترقية الأحدث عند حذف الافتراضية)؛ 403 لمؤسسة أخرى على كل السجلات
  (خطة/فاتورة/وسيلة).

## Build & Serve (Phase 7 — M10)
- `php artisan test` → **217 passed / 947 assertions** (SQLite :memory:) — 28 اختبار جديد (91 assertions).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (**30 migration**، 40 جدولاً)؛ تحقق: خطط 3، اشتراك 1،
  فواتير 2، وسائل دفع 1، تدقيقات M10 = 2.
- serve smoke بعد تسجيل الدخول: `/subscription` + كل التبويبات + `?tab=xyz` كلها 200؛ محتوى سليم
  (plans/limits/subscribe/invoices/payments).

### شاشات (Phase 7 — M11)

`/settings` (module:M11، صلاحية عرض `m11.screen` — 14 شاشة/تبويب): 11 مجموعة إعدادات S01–S11
(عامة/القنوات/العملاء M02/الطلبات M04/الاستقبال M03 S05/المقاعد M05/دعوة M07 P02+تذكير M02 S05/
المراجعات/الاحتفاظ لكل الموديولات M11 S10/الأمان) + **الجاهزية S12** (3 شاشات: فحص تقني، اعتماديات، خريطة
تشغيل — لا تُفرغ أبداً بخطوات R01–R10 عبر الفئات الثلاث). كل مجموعة على تبويب مستقل مع تلميحات، القيم
العددية S03–S10 «أمثلة توضيحية» محرَّرة (لا تُبنى في الكود) مع `number_rule_hint`، والمفتاح
`m11.settings.manage` للكتابة (المطّلع يرى `view_only_hint` فقط).

### نقاط حماية (M11)

- كتابة مقيدة بصلاحية مخصوصة: بلا `m11.settings.manage` → 403 على update وreadiness؛ العرض يكفي `m11.screen`.
- نطاق المؤسسة: خطوات/قيم مؤسسة أخرى → خطأ/رفض (لا تلمس مؤسسة المصدر).
- تطبيع: toggles (hidden 0)، أرقام فارغة → null، مستندات JSON تُفلتر من `__none__` ويُحتفظ بـ `is_default`.
- تدقيق (module M11): `settings.updated` (meta: group+fields) · `settings.readiness_updated` (meta: code+status)
  في سجل تتبع الموظفين (M09).

### اختبارات (Phase 7 — M11)

- `SettingsM11Test` (18 اختباراً / 65 assertions): ضيف → redirect؛ index بكل التبويبات s01..s11+readiness وتبويب
  مجهول ← s01 وقاعدة الأرقام؛ حفظ مجموعات (أرقام + Toggle مع false الصريح + مستندات JSON + تطبيع الفارغ إلى
  null) مع تدقيق `settings.updated` وظهوره في سجل الفريق؛ رفض مجموعة مجهولة؛ مطّلع `m11.screen` فقط يعرض
  ويتلقى 403 على الكتابة؛ جاهزية (بدء/إنجاز + done_at + تدقيق/إعادة فتح) ونطاق مؤسسة أخرى؛ حفظ مؤسسة أخرى
  لا يلمس إعدادات المصدر.

## Build & Serve (Phase 7 — M11)
- `php artisan test` → **235 passed / 1012 assertions** (SQLite :memory:) — 18 اختبار جديد (65 assertions).
- `php artisan migrate:fresh --seed --force` نجح على MySQL (**31 migration**، 42 جدولاً)؛ تحقق: إعدادات مخصصة 8،
  خطوات جاهزية 10 (منها 1 بـ done).
- serve smoke بعد تسجيل الدخول: `/settings` + كل التبويبات s01..s11 + readiness + `?tab=zzz` (→s01) كلها 200؛
  محتوى سليم (قيم مخصصة، حقول رقمية، مستندات، احتفاظ، جلسات، R01..R10).

---

# Phase 8 — المراجعة النهائية

## جرد الاكتمال

- **كل الموديولات الاثني عشر (M01–M12) بتطبيقات حقيقية**: dashboard + 11 موديولاً بمسارات
  `module:Mxx` (leads/visits/applications/seats/communications/organization/campaigns/reports/team/
  subscription/settings) — لا Placeholder متبقٍ (لا في المسارات، ولا في العرض، ولا في ModuleCatalog).
- **لا مخلفات تطوير**: صفر `dd/dump/TODO/FIXME` في `app/` و`routes/` و`resources/views`.
- **Build إنتاجي معاصر**: `npm run build` أعاد بناء `public/build` (بعد تعديلات M11) — app.css 64.5 KB
  (gzip 13.76) + app.js 107.4 KB (gzip 38.86) + خطوط Readex/IBM-Plex-Arabic.

## الاختبار النهائي

- `php artisan test` → **235 passed / 1012 assertions** (SQLite :memory:) — شاملة التغطية بكل الموديولات
  وعبر المنظمات والصلاحيات ومسارات الأعمال.

## التحقق الختامي على MySQL

- `php artisan migrate:fresh --seed --force` → **31 migration**، **42 جدولاً**.
- عيّنة البيانات بعد البذر: orgs=1 · users=4 · branches=2 · inquiries=18 · opportunities=10 · visits=6 ·
  applications=4 · capacity=12 · campaigns=4 · team=4 · plans=3 · settings=8 · readiness=10 ·
  templates=4 · deliveries=4.

## قبول التشغيل (smoke شامل — 127.0.0.1:8085)

تسجيل دخول admin عبر CSRF ثم تصفح **كل جذور الموديولات + الملف الشخصي**:
`/dashboard /leads /visits /applications /seats /communications /organization /campaigns /reports
/team /subscription /settings /profile` — **كلها 200** وشارات الموديول (M02..M12) ظهرت في صفحاتها
المقابلة → `ACCEPTANCE: ALL OK`.

## الملاحظات المتبقية (خارج النطاق/مؤجّلة — موثقة سابقاً)

- نسخة الهاتف (6 شاشات MobHome/MobInbox/MobVisit...) بجلستي T1–T4 معلقة على كشف المرجع البصري
  وليست ضمن سكوب لوحة المؤسسة 81 الثقيلة.
- قيم الإعدادات العددية S03–S10 «أمثلة توضيحية قابلة للتحرير» تُعتمد قبل التشغيل (M11 S03–S10).
- احتفاظ البيانات/السياسات تُستكمل عند الاعتماد (M11 S10) مع إعادة محاكمة الحجز النقدي مابعد الحدود
  للخطط (M10).
- إعادة الحيازة التلقائية للمقاعد عند انتهاء `seat_hold_until` مؤجّلة لتشغيل مجدول (M05).

---

# ملحق (2026-09-26) — دعم الجنيه المصري والعملات

- **`CurrencyService`** (جديد): `codes()` من مصدر واحد `config('schoolfinder.currencies')` (يتضمن
  `EGP`)، `name()` (محلي باللغتين)، `symbol()` (ج.م / ر.س / …) و`valid()`.
- **الإعدادات S01**: حقل `currency` أصبح قائمة `select` من العملات المعتمدة (افتراضي EGP) — تظهر
  «الجنيه المصري» في خياراتها.
- **وسائل الدفع M10**: عمود `currency` على `payment_methods` (5th migration جديد) — يُنشأ
  الرقم بالجنيه المصري مع تحقق `Rule::in(currencies)`؛ البذر جلب وسيلة توضيحية «بنك مصر» بالـ EGP
  بجانب الافتراضية بالريال.
- **الخطط المخصصة M10**: قائمة عملة في نموذج الإنشاء (افتراضيها عملة المؤسسة/EGP) مع نفس التحقق،
  والفاتورة تورث عملة الخطة (`$plan->currency`).
- **العرض**: العملة + الرمز في الفواتير والخطط وبطاقات وسائل الدفع؛ دليل الرسوم M05
  يعرض رمز عملة المؤسسة ديناميكياً بدل الثابت «ر.س».
- **الاختبارات**: +4 (`method EGP` + رفض `GBP` + `plan EGP` في SubscriptionM10Test، ووجود EGP في
  قائمة S01 في SettingsM11Test) → **239 passed / 1024 assertions**.
- **MySQL**: `migrate:fresh --seed` → **32 migration / 42 جدولاً**؛ 2 وسيلتا دفع (إحداهما EGP).
- **قبول تشغيل**: smoke 8085 → `CURRENCY ACCEPTANCE: ALL OK` (وسائل دفع 200 مع EGP/SAR، قائمة عملة
  الخطط، رموز الفواتير، خيار EGP في S01، جدول الرسوم).

# فرع (2026-09-26) — عرض أسعار الاشتراك والفوترة بالجنيه المصري

- **افتراضية العملة = EGP**: أصبحت EGP العملة الافتراضية للمؤسسة في `SettingService` (s01) ولمراكز
  `BillingService` (إنشاء خطة/وسيلة) واحتياطي `SubscriptionController` (كانت SAR).
- **أسعار البذر بالجنيه**: starter 0/0 أسبوعياً، professional **1499/14990 EGP**، enterprise
  **3999/39990 EGP** (كانت 499/4990 و1499/14990 SAR) — والفاتورة المسدَّدة التوضيحية
  `INV-DEMO-0001` أصبحت **1499 EGP**.
- **عرض EGP في كل تبويبات الاشتراك**: الخطط تعرض «1٬499 EGP» ونموذجا الإنشاء/التعديل يختاران EGP
  افتراضياً؛ تبويب «الاشتراك» يعرض الآن السعر + العملة في بطاقة الاشتراك الحالي وخيارات اختيار الخطة؛
  الفواتير تعرض المبلغ + EGP (+ رمز ج.م).
- **الاختبارات**: تأكيد عملة EGP على الفاتورة المعلَّقة بعد الاشتراك في `SubscriptionM10Test`، وتحديث
  توقّع العملة الافتراضية في `SettingsM11Test` (SAR→EGP) → **239 passed / 1024 assertions**.
- **MySQL**: `migrate:fresh --seed` → 32 migration / 42 جدولاً (خطط العملة كلها EGP، فاتورة معلقة
  ومسدَّدة EGP، عملة المؤسسة EGP).
- **قبول تشغيل**: smoke 8085 → `BILLING EGP ACCEPTANCE: ALL OK` (الخطط والفواتير والاشتراك تعرض EGP).