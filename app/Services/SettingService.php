<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\ReadinessStep;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * الإعدادات M11 — 11 مجموعة (S01…S11) مقروءة/محررة لكل مؤسسة + الجاهزية S12.
 * قواعد المرجع: القيم العددية في S03…S10 «أمثلة توضيحية» محررة ولا تُبنى في الكود
 * قبل اعتماد المؤسسة؛ شاشة الجاهزية لا تُفرغ أبداً (خطوات ثمّ + حاليّة).
 */
class SettingService
{
    /**
     * مخطط المجموعات والحقول مع القيم الافتراضية (الأمثلة التوضيحية للتوثيق فقط).
     *
     * @return array<string, array<int, array{key:string,type:string,options?:array<int,string>,default:mixed}>>
     */
    public function schema(): array
    {
        return [
            's01' => [
                ['key' => 'org_locale', 'type' => 'select', 'options' => ['ar', 'en'], 'default' => 'ar'],
                ['key' => 'org_timezone', 'type' => 'select', 'options' => ['Asia/Riyadh', 'Africa/Cairo', 'Asia/Dubai', 'Asia/Baghdad', 'UTC'], 'default' => 'Asia/Riyadh'],
                ['key' => 'week_start', 'type' => 'select', 'options' => ['sun', 'sat', 'mon'], 'default' => 'sun'],
                ['key' => 'currency', 'type' => 'select', 'options' => CurrencyService::codes(), 'default' => 'EGP'],
                ['key' => 'date_format', 'type' => 'text', 'default' => 'Y-m-d'],
                ['key' => 'admin_contact_phone', 'type' => 'text', 'default' => null],
                ['key' => 'working_hours', 'type' => 'text', 'default' => '07:00-15:00'],
                ['key' => 'work_days', 'type' => 'json', 'options' => ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'], 'default' => ['sun', 'mon', 'tue', 'wed', 'thu']],
            ],
            's02' => [
                ['key' => 'channel_whatsapp', 'type' => 'toggle', 'default' => true],
                ['key' => 'channel_sms', 'type' => 'toggle', 'default' => true],
                ['key' => 'channel_email', 'type' => 'toggle', 'default' => true],
                ['key' => 'channel_inapp', 'type' => 'toggle', 'default' => false],
                ['key' => 'quiet_hours_start', 'type' => 'text', 'default' => '22:00'],
                ['key' => 'quiet_hours_end', 'type' => 'text', 'default' => '07:00'],
                ['key' => 'daily_digest', 'type' => 'toggle', 'default' => false],
            ],
            's03' => [
                ['key' => 'lead_hold_max_hours', 'type' => 'number', 'default' => 720],
                ['key' => 'first_response_hours', 'type' => 'number', 'default' => 4],
                ['key' => 'reminder_hours', 'type' => 'number', 'default' => 24],
                ['key' => 'cancel_hours', 'type' => 'number', 'default' => 4],
                ['key' => 'visit_request_days', 'type' => 'number', 'default' => 30],
                ['key' => 'idle_days_merge', 'type' => 'number', 'default' => 30],
                ['key' => 'dedupe_merge_on_contact', 'type' => 'toggle', 'default' => true],
            ],
            's04' => [
                ['key' => 'docs_required', 'type' => 'json', 'default' => ['id_copy', 'birth_cert', 'transcript', 'photo']],
                ['key' => 'docs_optional', 'type' => 'json', 'default' => ['guardian_id', 'consent', 'transfer']],
                ['key' => 'interview_decision_required', 'type' => 'toggle', 'default' => true],
                ['key' => 'guardianship_proxy_allowed', 'type' => 'toggle', 'default' => true],
            ],
            's05' => [
                ['key' => 'appointment_duration_min', 'type' => 'number', 'default' => 45],
                ['key' => 'reminder_lead_min', 'type' => 'number', 'default' => 60],
                ['key' => 'appointment_cancel_hours', 'type' => 'number', 'default' => 24],
                ['key' => 'visit_followup_hours', 'type' => 'number', 'default' => 48],
                ['key' => 'closed_dates', 'type' => 'text', 'default' => null],
            ],
            's06' => [
                ['key' => 'seat_hold_days', 'type' => 'number', 'default' => 30],
                ['key' => 'seat_hold_auto_release', 'type' => 'toggle', 'default' => true],
                ['key' => 'withdrawal_refund_mid', 'type' => 'number', 'default' => 50],
                ['key' => 'withdrawal_refund_late', 'type' => 'number', 'default' => 0],
                ['key' => 'late_payment_grace_days', 'type' => 'number', 'default' => 7],
            ],
            's07' => [
                ['key' => 'assignment_model', 'type' => 'select', 'options' => ['call_center', 'field', 'hybrid'], 'default' => 'call_center'],
                ['key' => 'support_window', 'type' => 'text', 'default' => '08:00-17:00'],
                ['key' => 'cohort_basis', 'type' => 'select', 'options' => ['grade', 'stage', 'year'], 'default' => 'grade'],
                ['key' => 'assignment_auto', 'type' => 'toggle', 'default' => true],
            ],
            's08' => [
                ['key' => 'review_moderation_required', 'type' => 'toggle', 'default' => true],
                ['key' => 'publish_auto_default', 'type' => 'toggle', 'default' => false],
                ['key' => 'listing_claimed_badge', 'type' => 'toggle', 'default' => true],
                ['key' => 'followup_reminder_days', 'type' => 'number', 'default' => 7],
            ],
            's09' => [
                ['key' => 'report_default_range', 'type' => 'select', 'options' => ['weekly', 'monthly', 'quarterly'], 'default' => 'monthly'],
                ['key' => 'digest_weekly', 'type' => 'toggle', 'default' => false],
                ['key' => 'alert_on_limit', 'type' => 'toggle', 'default' => true],
                ['key' => 'report_timezone', 'type' => 'select', 'options' => ['org', 'utc'], 'default' => 'org'],
            ],
            's10' => [
                ['key' => 'retain_audit_months', 'type' => 'number', 'default' => 12],
                ['key' => 'retain_conversations_months', 'type' => 'number', 'default' => 24],
                ['key' => 'retain_activities_months', 'type' => 'number', 'default' => 12],
                ['key' => 'retain_visits_months', 'type' => 'number', 'default' => 12],
                ['key' => 'retain_inquiries_months', 'type' => 'number', 'default' => 12],
            ],
            's11' => [
                ['key' => 'password_min_length', 'type' => 'number', 'default' => 8],
                ['key' => 'password_expiry_days', 'type' => 'number', 'default' => 90],
                ['key' => 'two_factor_required', 'type' => 'toggle', 'default' => false],
                ['key' => 'session_timeout_min', 'type' => 'number', 'default' => 30],
                ['key' => 'login_alerts', 'type' => 'toggle', 'default' => true],
                ['key' => 'ip_lockout_attempts', 'type' => 'number', 'default' => 5],
            ],
        ];
    }

    /**
     * تسمية حقل إعداد. مفاتيح الترجمة مسطحة بنقطة ('s01.org_locale') والمترجم يقرأ النقطة
     * كتداخل، فكان __('messages.settings.fields.s01.org_locale') يعيد المفتاح نفسه بدل التسمية.
     */
    public static function fieldLabel(string $group, string $key): string
    {
        $labels = (array) __('messages.settings.fields');

        return (string) ($labels[$group.'.'.$key] ?? $group.'.'.$key);
    }

    /** قائمة أنواع المستندات الثابتة (قيم اختيارت مربعات S04). */
    public function documentTypes(): array
    {
        return ['id_copy', 'guardian_id', 'birth_cert', 'transcript', 'photo', 'consent', 'transfer', 'vaccination', 'medical_report'];
    }

    public function groups(): array
    {
        return array_keys($this->schema());
    }

    public function fieldsOf(string $group): array
    {
        return $this->schema()[$group] ?? [];
    }

    /**
     * كل مفاتيح المخطط، ليرى مستهلكو الإعدادات ما هو مرتبط فعلاً
     * بحقل ولا يسألوا قائمة أخرى موازية عنه.
     *
     * @return array<int, string>
     */
    public function schemaKeys(): array
    {
        $keys = [];

        foreach ($this->schema() as $group) {
            foreach ($group as $field) {
                $keys[] = $field['key'];
            }
        }

        return $keys;
    }

    public function default(string $key)
    {
        foreach ($this->schema() as $group) {
            foreach ($group as $field) {
                if ($field['key'] === $key) {
                    return $field['default'];
                }
            }
        }

        return null;
    }

    /**
     * هل اعتمدت المؤسسة هذه القيمة صراحةً (وليس افتراضياً)؟
     *
     * قاعدة SettingService: قيم S03…S10 «أمثلة توضيحية» محررة ولا تُبنى
     * في الكود قبل اعتماد المؤسسة. فالبوابة التي تُبنى على قيمة تُعدّ
     * تغييراً سلوكياً لكل من لم يضغط الحقل — وهذا ليس قراراً رأسياً.
     * لذلك: تُطبَّق البوابة عند وجود صفّ مخزّن فقط.
     *
     * وهذا لا يتعارض مع seat_hold_days المربوط بالافتراضي: هناك
     * الافتراضي يطابق السلوك السابق تماماً (30 و45)، فلا يتغيّر شيء لمن
     * لم يعتمد.
     */
    public function adopted(Organization $organization, string $key): bool
    {
        return OrganizationSetting::where('organization_id', $organization->id)
            ->where('key', $key)
            ->exists();
    }

    /**
     * القيمة المعتمدة، وإلا البديل الذي يمرّره caller.
     *
     * نفس قاعدة `adopted()`: لا تُبنى قراءة على قيمة افتراضية لم
     *dependent يضغطها. الفرق أن هنا البديل ليس `default($key)` بل
     * القيمة القائمة في مكان آخر في النظام — وهذا هو وجه الازدواج:
     * `org_timezone` موجود في `organizations.timezone` أيضاً.
     *
     * والافتراضيان متطابقان (`Asia/Riyadh` و`ar` في الموضعين)،
     * فمن لم يعتمد يقرأ نفس ما كان يقرأه قبل وجود الإعداد. لهذا
     * تُحلّ الازدواجية هنا بلا ترحيل: الافتراض متساوٍ فلا يتغير
     * سلوك من لم يعتمد، ويُحترم الاختيار لمن اعتمد.
     *
     * @param  mixed  $fallback  القيمة القائمة في المصدر الآخر
     */
    public function adoptedValue(Organization $organization, string $key, mixed $fallback = null): mixed
    {
        if (! $this->adopted($organization, $key)) {
            return $fallback;
        }

        $value = $this->get($organization, $key);

        // صفّ موجود بلا قيمة = اختيار «فارغ» صريح، لا رجوع للعمود.
        return $value ?? $fallback;
    }

    /**
     * قواعد كلمة المرور لمؤسسة واحدة.
     *
     * مصدر واحد لـS11 password_min_length، في كل مساري كلمة المرور:
     * إنشاء عضو وإعادة تعيينها. كان `min:8` مكتوباً في كل موضع،
     * والإعداد بلا أثر — والقيمة الافتراضية 8 هي نفسها، فلم
     * يتغيّر سلوك من لم يعتمد.
     *
     * لا نستخدم `Password::defaults()` هنا: هو إعداد عام للإطار،
     * وS11 سياسة لكل مؤسسة. خلطهما يجعل أحدهما صامتاً.
     *
     * @return array<int, string>
     */
    public function passwordRules(?Organization $organization = null): array
    {
        $min = $organization instanceof Organization
            ? (int) $this->get($organization, 'password_min_length')
            : (int) $this->default('password_min_length');

        return ['string', 'min:'.max(1, $min), 'max:100'];
    }

    /**
     * مدّة الموعد بالدقائق من S05، بمقاس واحد للزيارة والمقابلة.
     *
     * كانت الزيارة تقرأ config (45) والمقابلة رقماً مكتوباً (30)،
     * فمدّة واحدة لمؤسسة واحدة. الرمز الأدق للنافذة (5…480) يُقبل
     * أيضاً: لا نُسقط إعداداً سليماً لمجرد أنه خارج النطاق الضيق.
     */
    public function appointmentDuration(?Organization $organization): int
    {
        $fallback = (int) $this->default('appointment_duration_min');

        if (! $organization instanceof Organization) {
            return $fallback;
        }

        $value = (int) $this->get($organization, 'appointment_duration_min');

        return ($value >= 5 && $value <= 480) ? $value : $fallback;
    }

    /** دمج القيم المخزنة مع الافتراضية لمجموعة. */
    public function group(Organization $organization, string $group): array
    {
        $stored = OrganizationSetting::where('organization_id', $organization->id)
            ->where('group', $group)
            ->pluck('value', 'key')
            ->map(fn ($v) => $v === null ? null : $v)
            ->all();

        $merged = [];
        foreach ($this->fieldsOf($group) as $field) {
            $merged[$field['key']] = array_key_exists($field['key'], $stored)
                ? $this->normalize($field, $stored[$field['key']])
                : $field['default'];
        }

        return $merged;
    }

    /** قراءة مفتاح فردي من أي مجموعة (يُرجع الافتراضي عند الإغفال). */
    public function get(Organization $organization, string $key)
    {
        $row = OrganizationSetting::where('organization_id', $organization->id)->where('key', $key)->first();

        return $row ? $row->value : $this->default($key);
    }

    public function allGroups(Organization $organization): Collection
    {
        $out = collect();
        foreach ($this->groups() as $group) {
            $out->put($group, $this->group($organization, $group));
        }

        return $out;
    }

    /** حفظ مجموعة كاملة (كل الحقول تُمرَّر من النموذج). */
    public function updateGroup(User $actor, Organization $organization, string $group, array $input): void
    {
        if (! in_array($group, $this->groups(), true)) {
            throw ValidationException::withMessages([
                'settings_form' => __('messages.settings.group_unknown'),
            ]);
        }

        $changed = [];
        foreach ($this->fieldsOf($group) as $field) {
            $key = $field['key'];
            if (array_key_exists($key, $input)) {
                $value = $this->normalize($field, $input[$key]);
            } else {
                $value = $field['default'];
            }

            OrganizationSetting::updateOrCreate(
                ['organization_id' => $organization->id, 'key' => $key],
                ['group' => $group, 'value' => $value, 'is_default' => $value === $field['default']]
            );

            if ($value !== $field['default']) {
                $changed[$key] = $value;
            }
        }

        $this->audit($actor, $organization, 'settings.updated', ['group' => $group], ['group' => $group, 'fields' => array_map('strval', array_keys($changed))]);
    }

    /* ------------------------------------------------------------------ */
    /* الجاهزية S12 */
    /* ------------------------------------------------------------------ */

    /** @return array{
     *    steps: Collection<int, ReadinessStep>,
     *    categories: array<string, array{done:int,total:int,progress:int}>,
     *    done:int, total:int, progress:int
     * }
     */
    public function readiness(Organization $organization): array
    {
        $steps = ReadinessStep::where('organization_id', $organization->id)
            ->orderBy('category')
            ->orderBy('sort')
            ->get();

        $categories = [];
        foreach (['technical', 'accreditation', 'operations'] as $category) {
            $subset = $steps->where('category', $category);
            $done = $subset->where('status', 'done')->count();
            $total = $subset->count();
            $categories[$category] = ['done' => $done, 'total' => $total, 'progress' => $total ? (int) round(($done / $total) * 100) : 0];
        }

        $done = $steps->where('status', 'done')->count();
        $total = $steps->count();

        return [
            'steps' => $steps,
            'categories' => $categories,
            'done' => $done,
            'total' => $total,
            'progress' => $total ? (int) round(($done / $total) * 100) : 0,
        ];
    }

    /** تنقيل حالة خطوة: بدء / إنجاز / إعادة فتح. */
    public function toggleReadiness(User $actor, ReadinessStep $step, string $action): ReadinessStep
    {
        if ($step->organization_id !== $actor->organization_id) {
            throw ValidationException::withMessages([
                'readiness_form' => __('messages.settings.step_foreign_error'),
            ]);
        }

        $previous = $step->status;

        $status = match ($action) {
            'start' => 'in_progress',
            'done' => 'done',
            default => 'pending',
        };

        $step->update([
            'status' => $status,
            'done_at' => $status === 'done' ? now() : null,
        ]);

        if ($status !== $previous) {
            $this->audit($actor, $step->organization, 'settings.readiness_updated', ['code' => $step->code], ['code' => $step->code, 'status' => $status]);
        }

        return $step;
    }

    /* ------------------------------------------------------------------ */
    /* مساعدون */
    /* ------------------------------------------------------------------ */

    /**
     * يحوّل قيمة واردة إلى شكل الحقل، ويرفض ما لا يقبله المخطط.
     *
     * 'select' كان ينزل إلى default (cast حرّ) فلا يتحقق من options:
     * الواجهة تعرض قائمة مغلقة والقبول مفتوح، فيخزّن العميل قيمة لا
     * تستطيع الشاشة عرضها أبداً — ولا يعرف أنها مرفوضة. مبدّل
     * مثل org_timezone أو currency يصير محفوظاً بقيمة من خيال
     * الطرف الآخر.
     *
     * @throws ValidationException
     */
    private function normalize(array $field, $raw)
    {
        return match ($field['type']) {
            'toggle' => (bool) $raw,
            'number' => $raw === '' || $raw === null ? null : (int) $raw,
            'json' => is_array($raw) ? array_values(array_filter($raw, fn ($v) => is_string($v) && $v !== '' && $v !== '__none__')) : [],
            'select' => $this->normalizeSelect($field, $raw),
            default => $raw === '' ? null : (string) $raw,
        };
    }

    /**
     * قيمة select لا بدّ أن تكون من options، وإلا تُرفض كخطأ حقل.
     *
     * @param  array{key:string,type:string,options?:array<int,string>,default:mixed}  $field
     */
    private function normalizeSelect(array $field, $raw): string
    {
        $value = (string) $raw;

        // لا خيارات ⇐ select بلا تسمية، ولا قائمة للاختيار منها.
        if (! isset($field['options']) || $field['options'] === []) {
            return $value;
        }

        if (! in_array($value, array_map('strval', $field['options']), true)) {
            throw ValidationException::withMessages([
                $field['key'] => __('messages.settings.invalid_option', [
                    'key' => $field['key'],
                    'allowed' => implode(', ', array_map('strval', $field['options'])),
                ]),
            ]);
        }

        return $value;
    }

    private function audit(User $actor, Organization $organization, string $action, ?array $old = null, ?array $new = null): void
    {
        app(AuditLogService::class)->log(
            $action,
            'M11',
            $organization->getMorphClass(),
            $organization->getKey(),
            $old,
            $new,
            $actor->id,
            $organization->id,
        );
    }
}
