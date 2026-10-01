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