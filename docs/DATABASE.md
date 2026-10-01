# Database — School Finder لوحة المؤسسة

قاعدة البيانات: `school_finder` — MySQL 8 (utf8mb4_unicode_ci). الاختبارات تعمل على SQLite `:memory:`.

## مخطط Phase 1 (مُهاجَر فعلياً)

### `users`
`id, name, email (unique), email_verified_at, password, remember_token,
locale (default ar), is_active (bool), organization_id (nullable FK→organizations), timestamps`

### `organizations` و `branches` (M06/M11)
- `organizations`: `id, name, slug (unique), logo_path, description, status, timezone (Asia/Riyadh), locale, settings (json), timestamps, deleted_at`
- `branches`: `id, organization_id (FK cascade), name, code, phone, email, address, is_active, sort, timestamps, unique(organization_id, code)`

### RBAC (M09)
- `roles`: `id, organization_id (nullable=نظام), name, key, description, is_system`
- `permissions`: `id, module (M01..M12 | null), key (unique), name, level (screen/record/link/export/document)`
- `role_permission` pivot
- `role_user` pivot (نموذج `RoleUser`): `organization_id, user_id, role_id, branch_scope (json nullable)`

### `audit_logs` (M09 سجل التدقيق)
`id, organization_id, user_id, action, module(3), entity_type, entity_id(string), old_values(json), new_values(json), ip(45), user_agent, created_at` + فهارس (entity_type, entity_id) و action.

## مخططات المراحل اللاحقة (تُبنى عند Phase 2+)

قيّم بالقراءة فقط — أُعينت في Architecture:
- `academic_years` — مطلوب قبل أول حفظ Application (اختيار العام إلزامي).
- `opportunities`, `inquiries`, `visits`, `applications`, `decisions`, `seat_reservations`, `enrollments`, `conversations`
- `campaigns` + نتائج النشر (M07)، `channels/conversation_logs` (M12)، `reports` (M08).

ديAGRAM ملخص:

```
organizations 1—* branches
organizations 1—* users (organization_id)
users *—* roles  (role_user + branch_scope)
roles *—* permissions (role_permission)
organizations 1—* audit_logs
```

## نماذج Eloquent الموجودة

`User` (organization, roles عبر role_user مع scope، hasRole، isSuperAdmin) · `Organization` · `Branch` ·
`Role` (permissions) · `Permission` (roles) · `RoleUser` (coversAllBranches) · `AuditLog` (casts array).