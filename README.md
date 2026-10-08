# School Finder — لوحة المؤسسة (Phase 1: Foundation)

لوحة تحكم مؤسسة تعليمية (81 شاشة Desktop + 6 Mobile، 12 موديول M01–M12) وفق مرجعَي التصميم:
"لوحة المؤسسة — ملف التسليم للمطوّر.pdf" (مرجع وظيفي) و"School Finder — لوحة المؤسسة.pdf" (مرجع بصري).

## المتطلبات

- PHP **8.2+** (الممتحَن: 8.3) مع امتدادات: **intl** (إلزامي — تنسيق الأرقام)، mbstring، pdo_mysql، openssl، fileinfo، ctype، tokenizer، xml، dom، xmlwriter، iconv، session
  (`composer check-platform-reqs` يتحقق منها)
- Composer 2.x
- MySQL 8.x (الممتحَن: 8.4.7 عبر WAMP) أو SQLite للتطوير
- Node.js 20+ (الممتحَن: 24)

## التشغيل

```bash
composer install
npm install

# إعداد البيئة
copy .env.example .env
php artisan key:generate
# اضبط قيم DB_* و SF_ADMIN_EMAIL و SF_ADMIN_PASSWORD في .env

php artisan migrate --seed      # DatabaseSeeder: الصلاحيات + بيانات تجريبية
npm run build                   # أو npm run dev
php artisan serve               # http://127.0.0.1:8000
```

حسابات تجريبية — **للتطوير المحلي فقط** (القيم من `.env`؛ كلمة المرور من `SF_ADMIN_PASSWORD`، وإن تُركت فارغة استُخدمت قيمة افتراضية ضعيفة، فاضبطها). البيانات التجريبية **لا تُزرع في الإنتاج** (`APP_ENV=production`):
- `admin@example.test` — مدير عام (كل الصلاحيات)
- `admissions@example.test` — مدير القبول (صلاحيات M01–M05 جزئية، لغرض إظهار حالة "نقص صلاحية")

## النشر للإنتاج

الإنتاج على مسار فرعي: `https://syntrix-eg.com/schoolfinder` (الـ API: `/schoolfinder/api/v1`).
القالب: `.env.production.example` — والخطوات كاملة (الامتدادات، Apache، الكاش، cron، البريد، ClamAV،
أول مؤسسة ومدير عبر `php artisan app:bootstrap`، الاسترجاع، فحوص ما بعد النشر) في **`docs/DEPLOYMENT.md`**.

## الاختبارات

```bash
php artisan test        # Feature + Unit على SQLite :memory: (phpunit.xml)
```

## البنية الحالية

- **Laravel 12** + Blade + Livewire 4 (جاهز الاستخدام) + Alpine.js + **Tailwind CSS v4** (عبر `@tailwindcss/vite`) + Vite
- RTL كامل عربي (`lang/ar` أساسية، `lang/en` للطوارئ)
- نظام صلاحيات من 4 مستويات: `screen / record / link / export / document` (M09)
- سجل تدقيق مركزي (`App\Services\AuditLogService`)
- كتالوج موديولات من `config/schoolfinder.php` (الأكواد M01..M12 ثابتة من المرجع)

انظر `docs/` للتفاصيل:
- `ARCHITECTURE.md` — القرارات المعمارية
- `DATABASE.md` — نموذج البيانات
- `PERMISSIONS.md` — كتالوج الصلاحيات والأدوار
- `ROUTES.md` — المسارات
- `DESIGN_SYSTEM.md` — الرموز والمكوّنات
- `REPORT.md` — تقرير التحقق (Phase 1)
- `DEPLOYMENT.md` — دليل النشر للإنتاج (Repair Phase 0)
- `REFERENCE_CONFORMANCE.md` — مطابقة الإطار والتبويبات مع المرجع المعماري، والانحرافات الباقية