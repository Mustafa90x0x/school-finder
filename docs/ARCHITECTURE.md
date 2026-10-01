# Architecture — School Finder لوحة المؤسسة

القرارات المعمارية المعتمدة في Phase 1 (Foundation) والمقصودة للمراحل اللاحقة.

## مكدس

- Laravel 12 (Laravel Framework)، Blade templates (نمط Breeze blade المنقّح)، Livewire 4 (مثبّت وجاهز)، Alpine.js 3، Tailwind CSS v4 عبر `@tailwindcss/vite`، Vite 6، Fonts محلية (IBM Plex Sans Arabic للنص، Readex Pro للعناوين والأرقام).
- RTL: `dir="rtl" lang="ar"` في التخطيطين (`layouts/app.blade.php`، `layouts/guest.blade.php`)، مع عزل الاتجاه للقيم اللاتينية عبر utility `.bidi-ltr`.

## المجلدات الموجهة للمراحل اللاحقة

- `app/Actions` — إجراءات الغرض الواحد (قرار قبول، حجز مقعد، تسجيل…) تُبنى في المراحل اللاحقة.
- `app/Enums` — حالة واحدة ثابتة لكل دورة حياة (يُمنع دمج الحالات بين الكيانات).
- `app/Http/Livewire` — مكوّنات Livewire لكل شاشة.
- `app/Policies` — سياسات الحقول/السجلات (تتعاون مع `PermissionScopeService`).
- `app/Repositories` — بيانات المقاعد والتقارير (استعلامات معقدة تُعزل هنا).
- `app/Support` — موجود الآن: `ModuleCatalog` (كتالوج من `config/schoolfinder.php`).

## كيانات مستقلة (لا خلط بينها)

`Opportunity` (فرصة) · `Inquiry` (استفسار) · `Visit` (زيارة) · `Application` (طلب) · `Decision` (قرار) ·
`SeatReservation` (حجز مقعد) · `Enrollment` (تسجيل) · `Conversation` (محادثة)

قواعد المرجع المُلزمة:
- فرصة واحدة قد تحوي عدة استفسارات.
- Application واحد لكل زوج (Opportunity, AcademicYear) — يُختار العام قبل أول حفظ.
- السعة المتاحة: `Available = Approved − Enrolled − Active Reservations`.
- `Decision / SeatReservation / Enrollment` كيانات منفصلة — القرار لا يُدمج بالطلب.

## الصلاحيات (M09)

- 4 مستويات مفاتيح: `screen / record / link / export / document` + صلاحيات إدارية (أدوار/أعضاء/نطاق/تدقيق/إعدادات).
- صيغة المفتاح الكنسي: `m02.screen` (محارف منخفضة، بلا تكرار M) — تولّدها `PermissionScopeService::permissionKey()`.
- Middewre `module:{CODE}` يفحص مستوى `screen` ويرد `errors.permission` (403) بدل إخفاء الموديول.
- بوابات `Gate` لكل موديول/مستوى في `AppServiceProvider::registerModuleGates()`.
- نطاق الفروع: `branch_scope` على `role_user` (null = كل الفروع).

## تسجيل التدقيق

`App\Services\AuditLogService` — يسجّل على الأقل: القرار، تغيير السعة، حجز المقعد،
تغيير السياسات، التصدير، إجراءات المستندات، الإعدادات، إجراءات الاشتراك.

## قرارات معلقة = إعدادات

كل `[ ]` في المرجع (مدة حجز، مهلة رد أول، مدة موعد، إلخ.) موجود في `config/schoolfinder.php`
بقيم قابلة للضبط وليس hardcoded. نموذج الإسناد (`attribution`) مؤجل (`model_codified=false`).

## معانٍ مُلزمة من المرجع

- حالة "لا توجد نتائج" منفصلة عن حالة "لا توجد بيانات".
- شريط "تغييرات غير محفوظة" يوقف التحديث التلقائي.
- تعارض التحرير المتزامن يُعرض "اختيار" لا يُكتب فوقه تلقائياً (Optimistic Concurrency).
- أي progress bar يعرض رقمه بجانبه.