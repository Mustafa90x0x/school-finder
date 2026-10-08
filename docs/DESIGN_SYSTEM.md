# Design System — School Finder لوحة المؤسسة

مصدر القيم: "لوحة المؤسسة — ملف التسليم للمطوّر.pdf" (صفحة 9-10).

## التوكينات (resources/css/app.css → `@theme`)

| الغرض | القيمة | ملاحظة |
|---|---|---|
| خلفية اللوحة | `#F5F3EE` (background) | — |
| نص أساسي | `#1D1C1A` (ink) | — |
| نص ثانوي | `#5F5B53` (muted) | — |
| بطاقة/سطح | `#FFFFFF` (surface) | — |
| الحدود | `#E3DFD6` (line) | — |
| **اللون المميز** | `#13233B` كحلي (primary-600 = لون الحبر) | 2026-10-07: وُحِّد على الكحلي بطلب المالك بدل التركوازي السابق `#0F5E5A`؛ تدرّج primary-50…800 كحلي |
| سلم primary | 50 `#EDF5F4` … 800 `#083D3A` | مشتق من اللون المميز |

شارات دلالية 6 ألوان (خلفية فاتحة + نص داكن): teal، green، amber، red، blue، gray — كل منها `*-100` و`*-500` و`*-700`. منذ 2026-10-07 صار `teal` (لون الهوية) كحلياً؛ الأخضر `green` يبقى للنجاح والحالات المكتملة فقط.

- خط النص: **IBM Plex Sans Arabic** (400..700)
- خط العناوين والأرقام: **Readex Pro** (400..700) — محلي عبر `@fontsource`
- زوايا: بطاقات `0.75rem`، شارات دائرية؛ ظلال: `card` خفيفة و`pop` للقوائم
- **قاعدة إلزامية**: أي شريط تقدم يعرض رقمه بجانبه.

## مكوّنات Blade (resources/views/components)

| المكوّن | الهدف |
|---|---|
| `icon` | مكتبة SVG مقصوصة بالخط الحالي (home/users/calendar/document/grid/chat/building/megaphone/chart/card/cog/search/bell/…) |
| `sidebar` + `sidebar-nav` | شريط جانبي 3 مجموعات (التشغيل / الحضور والنمو / الإدارة) مع Drawer موبايل |
| `topbar` | Breadcrumb + بحث + إشعار + قائمة مستخدم |
| `breadcrumbs` | فتات تنقل RTL (الفاصل chevron-left) |
| `page-header` | عنوان الصفحة + وصف + أزرار |
| `tabs` | تبويبات (role=tab) مع عدّادات وشريط num beside progress |
| `card` | بطاقة مع رأس وأفعال |
| `stat-card` | KPI مع رقم + شارة حالة + progress + رقم الشرائط |
| `badge` | شارة 6 ألوان مع نقطة |
| `skeleton` / `state-loading` | هيكل تحميل (شيمر 1.4s, aria-busy) |
| `state-empty` | "لا توجد بيانات" (منفصلة عن الترشيح) |
| `state-filtered-empty` | "لا توجد نتائج للمرشحات" + زر مسح |
| `state-permission` | "لا تملك صلاحية الوصول" |
| `state-error` | فشل التحميل + إعادة المحاولة + آخر محاولة |
| `unsaved-bar` | شريط "تغييرات غير محفوظة" (يوقف التحديث التلقائي؛ أحداث `sf:save`/`sf:discard`) |
| `state-conflict` | تعارض تحرير متزامن (خياران لا يُكتب فوق الآخر) |
| `toast` | تنبيهات عبر حدث `sf-toast` (Alpine store, 4 ثوانٍ) |

## كلاسات SF الأساسية

`.sf-card` · `.sf-btn(-primary/-secondary/-ghost/-danger/-sm/-lg)` · `.sf-label / .sf-hint / .sf-error-text` ·
`.sf-input` · `.sf-badge(+badge-{color})` · `.sf-dot` · `.sf-table` · `.sf-tabs/.sf-tab(-active)` ·
`.sf-nav-link(-active)` · `.sf-search` · `.sf-skeleton` · `.sf-topbar` · `.sf-sidebar` · `.sf-section-label` ·
`.bidi-ltr` (عزل LTR بين النصوص العربية) · `.line-clamp-1r`.

## صفحات المصادقة

`layouts/guest.blade.php` (RTL، شعار SF معتمد) + صفحات auth ببطاقات SF:
login، register، forgot/reset password، verify-email، confirm-password — نصوصها من `lang/ar`.
## تحديث 2026-10-04 — الإطار حسب المرجع البصري

| المكوّن | التغيير |
|---|---|
| `sidebar-nav` | العلامة + بطاقة المؤسسة/نطاق الفروع + المجموعات الثلاث، الاسم يميناً والرمز `.sf-nav-code` يساراً (`aria-hidden`)، بلا أيقونات، «المساعدة والدعم» |
| `topbar` | مسار التنقل يميناً؛ بحث عريض + مُبدّل العام + الإشعارات + الحساب يساراً |
| `breadcrumbs` | فاصل «/»، والطبقة الأخيرة من التبويب النشط (`App\Support\Screen`) |
| `page-header` | `h1` بخط العرض 32px، وفتحة `tabs` تحت العنوان |
| `tabs` | `crumb` (افتراضي true)، `disabled` + `hint` لتبويب ظاهر معطّل، `.sf-tab-count` |
| `mobile-nav` | جديد: شريط سفلي 4 + «المزيد» تحت `lg` |
| `.sf-chip` / `.sf-chip-active` | مقاطع ترشيح داخل الشاشة (الحبة الداكنة = النشط) |
| `label-link.js` | يربط كل `.sf-label` بحقله التالي (فحص الوصولية) |
