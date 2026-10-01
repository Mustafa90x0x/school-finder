# Permissions — School Finder لوحة المؤسسة

الصلاحيات تعمل على 4 مستويات (المرجع M09 "نطاق الوصول"):
1. **الشاشة** `screen` — يحدد المرور لشاشات الموديول (Middleware `module:{CODE}`).
2. **السجل والحقل** `record` — الوصول لسجلات/حقول نطاق الفروع.
3. **الروابط** `link` — فتح السجلات من الروابط.
4. **التصدير والمستندات** `export` / `document` — تصدير وإدارة المستندات.

## صيغة المفاتيح (كانونية)

`m{code}.{level}` بأحرف منخفضة — مثال `m02.screen`. فئة التوليد:
`App\Services\PermissionScopeService::permissionKey('M02') === 'm02.screen'`.

## كتالوج الموديولات

لكل موديول M01..M12 المفاتيح الخمسة: `m0X.screen / record / link / export / document`
(سميت حسب موديول المرجع، مثال: `m04.screen` = عرض موديول التقديم والقبول).

صلاحيات إدارية إضافية:
- `m09.roles.manage` · `m09.members.manage` · `m09.scope.manage` · `m09.audit.view`
- `m11.settings.manage`

## الأدوار

| الدور | المفتاح | الحالة | النطاق |
|---|---|---|---|
| مدير عام | `super-admin` | ثابت (نظام) | كل الموديولات، كل المستويات |
| مدير القبول | `admissions-manager` | ثابت (تجريبي) | m01.screen، m02/m03/m04 (screen+record)، m05.screen |

`super-admin` يعبر عنه في الخدمة مباشرة (لا حاجة لقراءة الأدوار).

## التحقق

- `PermissionScopeService::canViewModule($user, $code)` → مستوى الشاشة.
- `PermissionScopeService::can($user, $code, $level)` → مستوى مستقل.
- `branchScope()` / `coversAllBranches()` → نطاق الفروع من `role_user.branch_scope` (null = كل الفروع).
- بوابات `Gate` لكل المفتاح في `AppServiceProvider` (تعريف `schoolfinder`).

## سياسة نقص الصلاحية

حالة "نقص صلاحية" تُعرض بدل حجب الموديول من القائمة: `resources/views/errors/permission.blade.php`
(مستدعاة من `EnsureModuleAccess` — تستقبل `module` و `requiredPermission` وتفصّل الزر للـ super-admin).