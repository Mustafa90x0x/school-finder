<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\OrganizationSetting;
use App\Models\SettingVersion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M11 — صفحات الإعدادات كما في لوحة التصميم (11 شاشة: بيانات المؤسسة … الوصول والأمان).
 *
 * طبقة فوق SettingService لا تستبدلها:
 * - المفاتيح القديمة (مجموعات s01…s11) تبقى بأسمائها ومجموعاتها، ويظل PATCH /settings/{group}
 *   و PUT /api/v1/settings/{group} يعملان كما هما (استبدال المجموعة كاملة).
 * - المفاتيح الجديدة تُخزَّن في مجموعات p_<page> خارج groups() القديمة، فلا يتغير عقد /settings/groups.
 * - حفظ الصفحة جزئي: يكتب الحقول المرسلة فقط (لا يعيد غيرها لافتراضه)، ويرفض الكتابة فوق
 *   تعديل أحدث من وقت فتح الشاشة (تعارض التحرير المتزامن).
 * - قيم المفاتيح الجديدة افتراضها null: «لا تُفترض قيم دون اعتماد».
 */
class SettingsPageService
{
    /** ترتيب الشاشات في شريط التبويب (دون comms/readiness اللذين يملكهما غير M11 هنا). */
    public const PAGES = ['org', 'structure', 'leads', 'admissions', 'visits', 'enrollment', 'attribution', 'integrations', 'import', 'data', 'security'];

    /** روابط ?tab=s01…s11 القديمة ← الشاشة الجديدة (s02 قنوات التواصل تبقى على النموذج القديم). */
    public const LEGACY_TABS = [
        's01' => 'org',
        's02' => 'comms',
        's03' => 'leads',
        's04' => 'admissions',
        's05' => 'visits',
        's06' => 'enrollment',
        's07' => 'leads',
        's08' => 'org',
        's09' => 'attribution',
        's10' => 'data',
        's11' => 'security',
    ];

    /** الصفحات التي يُنشئ تعديلها إصداراً جديداً بتاريخ سريان. */
    public const VERSIONED = ['admissions'];

    public function __construct(private SettingService $settings)
    {
    }

    /**
     * المفاتيح الجديدة (خارج s01…s11). الافتراض null دائماً.
     *
     * @return array<string, array<string, mixed>>
     */
    public function newFields(): array
    {
        $stages = config('schoolfinder.campaigns.stages', ['kg', 'primary', 'prep', 'secondary']);

        return [
            'operating_name' => ['group' => 'p_org', 'type' => 'text', 'max' => 120],

            'close_reasons' => ['group' => 'p_leads', 'type' => 'list', 'max_items' => 20, 'max' => 80],

            'application_periods' => ['group' => 'p_admissions', 'type' => 'periods'],
            'assessment_stages' => ['group' => 'p_admissions', 'type' => 'json', 'options' => $stages],
            // M11 S04 — «سياسة القبول»: مفتاحان لمحرك زر التقديم العام (§6.2).
            // null = لم يُنشر بعد؛ true = مفعّلة؛ false = معطّلة.
            'waitlist_enabled' => ['group' => 'p_admissions', 'type' => 'toggle'],
            'registration_open_at' => ['group' => 'p_admissions', 'type' => 'date'],

            'appointment_gap_min' => ['group' => 'p_visits', 'type' => 'number', 'min' => 0, 'max' => 240],
            'concurrent_capacity' => ['group' => 'p_visits', 'type' => 'number', 'min' => 1, 'max' => 50],
            'max_advance_days' => ['group' => 'p_visits', 'type' => 'number', 'min' => 1, 'max' => 365],

            'seat_required_before_offer' => ['group' => 'p_enrollment', 'type' => 'toggle'],
            'seat_hold_extension_max' => ['group' => 'p_enrollment', 'type' => 'number', 'min' => 0, 'max' => 10],
            'seat_hold_extension_days' => ['group' => 'p_enrollment', 'type' => 'number', 'min' => 1, 'max' => 90],
            'enrollment_requirements' => ['group' => 'p_enrollment', 'type' => 'json', 'options' => ['guardian_consent', 'file_complete', 'regulations_ack']],

            'archive_closed_after_months' => ['group' => 'p_data', 'type' => 'number', 'min' => 1, 'max' => 240],
            'retain_documents_months' => ['group' => 'p_data', 'type' => 'number', 'min' => 1, 'max' => 240],

            'allowed_email_domains' => ['group' => 'p_security', 'type' => 'list', 'max_items' => 20, 'max' => 120, 'pattern' => '/^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$/i'],
        ];
    }

    /**
     * صفوف كل شاشة: كل صف له حقول يحررها حوار «تعديل»، أو لا حقول (عرض/قاعدة ثابتة).
     * enforced: true = تقرؤه اللوحة فعلاً اليوم؛ false = يُحفظ ويُعرض ولا يُطبَّق آلياً بعد.
     * bracket: يُعرض [نص معلّق] ما لم يعتمد أي حقل من الصف.
     * locked: سبب تعطيل التعديل (قرار معلق/غير متاح في المنصة).
     * extra: مفاتيح قديمة (s01…s11) موطنها الدلالي هذا الصف؛ تُحرَّر في حوار الصف نفسه وتُلحق بملخصه،
     *        ولا تدخل في «معتمد/[قرار معلق]» للصف (يبقى ذلك للحقول الأساسية).
     * readonly: قيمة قديمة مخزّنة لصف معطَّل بقرار معلق — تُعرض للقراءة فقط ولا تُحرَّر هنا (لا تُغيَّر بصمت).
     * unenforced: حقول أساسية في صف مطبَّق لا تقرؤها اللوحة بعد.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function rows(): array
    {
        return [
            'org' => [
                'operating_name' => ['fields' => ['operating_name'], 'enforced' => false],
                'locale' => ['fields' => ['org_locale'], 'enforced' => true],
                'timezone' => ['fields' => ['org_timezone'], 'enforced' => true],
                'currency' => ['fields' => ['currency'], 'enforced' => true],
                'week_start' => ['fields' => ['week_start'], 'extra' => ['work_days', 'working_hours'], 'enforced' => true],
                'date_format' => ['fields' => ['date_format'], 'enforced' => false],
                'contact_phone' => ['fields' => ['admin_contact_phone'], 'enforced' => true],
            ],
            'leads' => [
                'manual_stages' => ['fields' => [], 'locked' => 'stages_fixed'],
                'system_stages' => ['fields' => []],
                'not_stages' => ['fields' => []],
                'close_reasons' => ['fields' => ['close_reasons'], 'enforced' => false, 'bracket' => true],
                'sources' => ['fields' => [], 'locked' => 'sources_fixed'],
                'assignment' => ['fields' => ['assignment_auto', 'assignment_model'], 'extra' => ['lead_hold_max_hours', 'reminder_hours', 'cancel_hours'], 'enforced' => false],
                'followup' => ['fields' => ['first_response_hours', 'followup_reminder_days'], 'extra' => ['support_window'], 'enforced' => false],
                'dedupe' => ['fields' => ['dedupe_merge_on_contact'], 'extra' => ['idle_days_merge'], 'enforced' => false],
            ],
            'admissions' => [
                'periods' => ['fields' => ['application_periods'], 'enforced' => false, 'bracket' => true],
                'required_fields' => ['fields' => [], 'locked' => 'base_fields_fixed'],
                'documents' => ['fields' => ['docs_required', 'docs_optional'], 'enforced' => true],
                'assessment' => ['fields' => ['assessment_stages'], 'enforced' => false, 'bracket' => true],
                'interview' => ['fields' => ['interview_decision_required'], 'enforced' => true],
                'authority' => ['fields' => [], 'link' => 'team'],
                'proxy' => ['fields' => ['guardianship_proxy_allowed'], 'enforced' => true, 'bracket' => true],
                'decision_statuses' => ['fields' => [], 'locked' => 'needs_decision'],
                'reapply' => ['fields' => [], 'locked' => 'needs_decision'],
                'consent' => ['fields' => [], 'locked' => 'needs_decision'],
                // قواعد زرّ التقديم العام — المحرك العام يقرؤها لحظة العرض (المرجع §6.2).
                'publication' => ['fields' => ['waitlist_enabled', 'registration_open_at'], 'enforced' => false, 'bracket' => true],
            ],
            'visits' => [
                'types' => ['fields' => [], 'locked' => 'types_fixed'],
                'duration' => ['fields' => ['appointment_duration_min', 'appointment_gap_min'], 'enforced' => true],
                'concurrency' => ['fields' => ['concurrent_capacity'], 'enforced' => false, 'bracket' => true],
                'advance' => ['fields' => ['max_advance_days'], 'extra' => ['visit_request_days', 'closed_dates'], 'enforced' => false, 'bracket' => true],
                'cancel' => ['fields' => ['appointment_cancel_hours'], 'enforced' => false],
                'reminder' => ['fields' => ['reminder_lead_min'], 'enforced' => true],
                'attendance' => ['fields' => [], 'extra' => ['visit_followup_hours']],
            ],
            'enrollment' => [
                'seat_before_offer' => ['fields' => ['seat_required_before_offer'], 'enforced' => false, 'bracket' => true],
                'hold_days' => ['fields' => ['seat_hold_days'], 'extra' => ['late_payment_grace_days'], 'enforced' => true],
                'extension' => ['fields' => ['seat_hold_extension_max', 'seat_hold_extension_days'], 'enforced' => false, 'bracket' => true],
                'release' => ['fields' => ['seat_hold_auto_release'], 'enforced' => true],
                'requirements' => ['fields' => ['enrollment_requirements'], 'enforced' => false, 'bracket' => true],
                'withdrawal' => ['fields' => [], 'locked' => 'withdrawal_fixed'],
                'refunds' => ['fields' => ['withdrawal_refund_mid', 'withdrawal_refund_late'], 'enforced' => false, 'bracket' => true],
            ],
            'attribution' => [
                'model' => ['fields' => [], 'locked' => 'needs_decision'],
                'window' => ['fields' => [], 'locked' => 'needs_decision'],
                'cohort' => ['fields' => [], 'locked' => 'needs_decision', 'readonly' => ['cohort_basis']],
                'channels' => ['fields' => [], 'locked' => 'sources_fixed'],
                'campaign_tags' => ['fields' => []],
                'missing_source' => ['fields' => []],
            ],
            'data' => [
                'archive' => ['fields' => ['archive_closed_after_months'], 'enforced' => false, 'bracket' => true],
                'audit_retention' => ['fields' => ['retain_audit_months'], 'enforced' => false, 'bracket' => true],
                'documents_retention' => ['fields' => ['retain_documents_months'], 'enforced' => false, 'bracket' => true],
                'records_retention' => ['fields' => ['retain_conversations_months', 'retain_activities_months', 'retain_visits_months', 'retain_inquiries_months'], 'enforced' => false],
                'corrections' => ['fields' => [], 'anchor' => 'data-requests'],
                'deletion' => ['fields' => [], 'anchor' => 'data-requests'],
            ],
            'security' => [
                'login_method' => ['fields' => [], 'locked' => 'login_methods'],
                'password' => ['fields' => ['password_min_length', 'password_expiry_days'], 'enforced' => true, 'unenforced' => ['password_expiry_days']],
                'two_factor' => ['fields' => ['two_factor_required'], 'locked' => 'two_factor_unavailable'],
                'session' => ['fields' => ['session_timeout_min'], 'enforced' => false],
                'lockout' => ['fields' => ['ip_lockout_attempts'], 'extra' => ['login_alerts'], 'enforced' => true],
                'domains' => ['fields' => ['allowed_email_domains'], 'enforced' => false, 'bracket' => true],
            ],
            'structure' => [],
            'integrations' => [],
            'import' => [],
        ];
    }

    /**
     * المفاتيح القديمة التي لا موطن لها في أي صف من صفوف التصميم (ولا في شاشة أخرى من شاشات M11).
     * تبقى محررة في قسم ثانوي مطويّ «قيم أخرى» بالشاشة نفسها؛ كل ما له موطن دلالي نُقل إلى صفه (extra).
     *
     * @return array<string, array<int, string>>
     */
    public function otherFields(): array
    {
        return [
            // نشر ملف المؤسسة والمراجعات (M06) — لا تحكم لها في ملف المؤسسة بعد.
            'org' => ['review_moderation_required', 'publish_auto_default', 'listing_claimed_badge'],
            // افتراضات التقارير وتنبيهات البريد/الاشتراك — لا صف لها في «المصادر والإسناد» ولا في شاشة أخرى هنا.
            'attribution' => ['report_default_range', 'report_timezone', 'digest_weekly', 'alert_on_limit'],
        ];
    }

    /** المفاتيح القديمة التي تقرؤها اللوحة فعلاً (لشارة «مطبَّق»)؛ غير المذكور = محفوظ لا يُطبَّق بعد. */
    public const ENFORCED_LEGACY = ['date_format' => false, 'admin_contact_phone' => true, 'working_hours' => true, 'work_days' => true, 'closed_dates' => true, 'password_min_length' => true];

    /** عرض عربي لقيمة حقل (للملخصات وقسم «قيم أخرى») — لا رموز خام. */
    public function displayValue(string $key, mixed $value): string
    {
        if ($value === null || $value === [] || $value === '') {
            return '—';
        }
        $def = $this->field($key) ?? ['type' => 'text'];

        return match (true) {
            $key === 'date_format' => self::dateFormatLabel((string) $value),
            $def['type'] === 'toggle' => $value ? __('m11.yes') : __('m11.no'),
            $key === 'work_days' => collect((array) $value)->map(fn ($d) => __('messages.settings.options.days.'.$d))->implode('، '),
            in_array($key, ['working_hours', 'support_window'], true) => "\u{2066}".str_replace('-', '–', (string) $value)."\u{2069}",
            $key === 'closed_dates' => collect(preg_split('/\s*,\s*/', (string) $value))->filter()->implode('، '),
            $def['type'] === 'json' => collect((array) $value)->implode('، '),
            $key === 'cohort_basis' => __('messages.settings.options.cohorts.'.$value),
            $key === 'report_default_range' => __('messages.settings.options.ranges.'.$value),
            $key === 'report_timezone' => __('m11.report_tz.'.$value),
            $key === 'assignment_model' => __('messages.settings.options.models.'.$value),
            default => is_array($value) ? implode('، ', $value) : (string) $value,
        };
    }

    /** صيغ التاريخ المعروضة في الشاشة (القيمة المخزّنة رمز PHP كما في العقد القديم). */
    public const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'm/d/Y', 'd.m.Y'];

    /** «2026-10-07 (سنة-شهر-يوم)» — مثال بتاريخ اليوم ونمط عربي، بدل رمز PHP الخام. */
    public static function dateFormatLabel(?string $format): string
    {
        $format = (string) ($format ?: 'Y-m-d');
        if (! preg_match(self::DATE_FORMAT_PATTERN, $format)) {
            return $format;
        }
        $parts = strtr($format, [
            'Y' => '{y}', 'y' => '{y}', 'm' => '{m}', 'n' => '{m}', 'M' => '{m}', 'd' => '{d}', 'j' => '{d}', 'D' => '{d}',
        ]);
        $pattern = strtr($parts, ['{y}' => __('m11.date_parts.year'), '{m}' => __('m11.date_parts.month'), '{d}' => __('m11.date_parts.day')]);

        return Carbon::today()->format($format).' ('.$pattern.')';
    }

    /** صيغة آمنة: ثلاثة أجزاء (سنة/شهر/يوم) بفاصل واحد. */
    public const DATE_FORMAT_PATTERN = '/^[YymndjDM]([\/\-. ][YymndjDM]){2}$/';

    /** حقول الصف الأساسية + الملحقة (ما يحرره حوار «تعديل» الصف). */
    public function rowEditFields(array $row): array
    {
        return array_values(array_unique(array_merge($row['fields'] ?? [], $row['extra'] ?? [])));
    }

    /** هل تقرأ اللوحة هذا الحقل فعلاً؟ (للتنبيه داخل الحوار) */
    public function fieldEnforced(array $row, string $key): bool
    {
        if (in_array($key, $row['extra'] ?? [], true)) {
            return (bool) (self::ENFORCED_LEGACY[$key] ?? false);
        }
        if (in_array($key, $row['unenforced'] ?? [], true)) {
            return false;
        }

        return ($row['enforced'] ?? true) !== false;
    }

    /* ------------------------------------------------------------------ */
    /* تعريف الحقل                                                          */
    /* ------------------------------------------------------------------ */

    /** @return array<string, mixed>|null */
    public function field(string $key): ?array
    {
        $new = $this->newFields();
        if (isset($new[$key])) {
            return ['key' => $key, 'default' => null, 'legacy' => false] + $new[$key];
        }

        foreach ($this->settings->schema() as $group => $fields) {
            foreach ($fields as $field) {
                if ($field['key'] === $key) {
                    $def = ['group' => $group, 'legacy' => true] + $field;
                    if ($def['type'] === 'number') {
                        $def += ['min' => 0, 'max' => 100000];
                    }
                    if ($def['type'] === 'json' && ! isset($def['options'])) {
                        $def['options'] = $this->settings->documentTypes();
                    }
                    if ($key === 'date_format') {
                        // نص حر في العقد القديم (PUT /settings/s01)؛ في الشاشة اختيار بأمثلة عربية لا رمز PHP خام.
                        $def['type'] = 'select';
                        $def['options'] = self::DATE_FORMATS;
                    }

                    return $def;
                }
            }
        }

        return null;
    }

    public function label(string $key): string
    {
        $def = $this->field($key);
        if ($def && $def['legacy']) {
            return SettingService::fieldLabel($def['group'], $key);
        }

        return __('m11.fields.'.$key);
    }

    /** كل المفاتيح القابلة للتحرير في شاشة. */
    public function editableKeys(string $page): array
    {
        $keys = [];
        foreach ($this->rows()[$page] ?? [] as $row) {
            if (! isset($row['locked'])) {
                $keys = array_merge($keys, $this->rowEditFields($row));
            }
        }

        return array_values(array_unique(array_merge($keys, $this->otherFields()[$page] ?? [])));
    }

    public function isPage(string $page): bool
    {
        return in_array($page, self::PAGES, true);
    }

    /* ------------------------------------------------------------------ */
    /* القراءة                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * القيم المخزّنة لكل مفاتيح الشاشة مع علم «معتمد» ووقت آخر تعديل.
     *
     * @return array<string, array{value:mixed, adopted:bool, updated_at:?string}>
     */
    public function values(Organization $organization, string $page): array
    {
        $keys = [];
        foreach ($this->rows()[$page] ?? [] as $row) {
            $keys = array_merge($keys, $this->rowEditFields($row), $row['readonly'] ?? []);
        }
        $keys = array_values(array_unique(array_merge($keys, $this->otherFields()[$page] ?? [])));

        $stored = OrganizationSetting::where('organization_id', $organization->id)
            ->whereIn('key', $keys)
            ->get()
            ->keyBy('key');

        $out = [];
        foreach ($keys as $key) {
            $row = $stored->get($key);
            $def = $this->field($key);
            $out[$key] = [
                'value' => $row ? $row->value : ($def['default'] ?? null),
                'adopted' => (bool) $row,
                'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        }

        return $out;
    }

    /** هل اعتُمد أي حقل من الصف؟ */
    public function rowAdopted(array $values, array $row): bool
    {
        foreach ($row['fields'] as $key) {
            if ($values[$key]['adopted'] ?? false) {
                return true;
            }
        }

        return false;
    }

    public function currentVersion(Organization $organization, string $page): ?SettingVersion
    {
        return SettingVersion::where('organization_id', $organization->id)
            ->where('page', $page)
            ->orderByDesc('version')
            ->with('author:id,name')
            ->first();
    }

    /* ------------------------------------------------------------------ */
    /* الكتابة                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * حفظ جزئي لحقول شاشة. $loadedAt = وقت فتح الشاشة (ثوانٍ)؛ إن عُدّل أحد الحقول المرسلة
     * بعده بقيمة مختلفة يُرفض الحفظ بتعارض ولا يُكتب فوقه.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> القيم المحفوظة
     *
     * @throws ValidationException
     * @throws SettingsConflictException
     */
    public function update(User $actor, Organization $organization, string $page, array $input, ?int $loadedAt = null): array
    {
        if (! $this->isPage($page)) {
            throw ValidationException::withMessages(['settings_form' => __('messages.settings.group_unknown')]);
        }

        $editable = $this->editableKeys($page);
        $submitted = array_values(array_intersect(array_keys($input), $editable));

        $unknown = array_diff(array_keys($input), $editable, ['_token', '_method', 'loaded_at', 'force', 'row']);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'settings_form' => __('m11.errors.unknown_fields', ['fields' => implode(', ', $unknown)]),
            ]);
        }

        if ($submitted === []) {
            throw ValidationException::withMessages(['settings_form' => __('m11.errors.nothing_to_save')]);
        }

        $normalized = [];
        $errors = [];
        foreach ($submitted as $key) {
            try {
                $normalized[$key] = $this->normalize($this->field($key), $input[$key], $organization);
            } catch (ValidationException $e) {
                $errors = array_merge($errors, $e->errors());
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors + ['settings_form' => collect($errors)->flatten()->implode(' • ')]);
        }

        return DB::transaction(function () use ($actor, $organization, $page, $normalized, $loadedAt) {
            $existing = OrganizationSetting::where('organization_id', $organization->id)
                ->whereIn('key', array_keys($normalized))
                ->lockForUpdate()
                ->get()
                ->keyBy('key');

            if ($loadedAt !== null) {
                $conflicts = [];
                foreach ($normalized as $key => $value) {
                    $row = $existing->get($key);
                    if ($row && $row->updated_at && $row->updated_at->timestamp > $loadedAt && $row->value != $value) {
                        $conflicts[$key] = ['theirs' => $row->value, 'mine' => $value];
                    }
                }
                if ($conflicts !== []) {
                    throw new SettingsConflictException($conflicts);
                }
            }

            $old = [];
            $changed = [];
            foreach ($normalized as $key => $value) {
                $def = $this->field($key);
                $row = $existing->get($key);
                $old[$key] = $row?->value;
                if (! $row || $row->value != $value) {
                    $changed[] = $key;
                }

                OrganizationSetting::updateOrCreate(
                    ['organization_id' => $organization->id, 'key' => $key],
                    ['group' => $def['group'], 'value' => $value, 'is_default' => $value === $def['default']]
                );
            }

            if ($changed !== []) {
                // نفس فعل التدقيق القائم settings.updated (يظهر في سجل الفريق)، مع اسم الشاشة.
                app(AuditLogService::class)->log(
                    'settings.updated',
                    'M11',
                    $organization->getMorphClass(),
                    $organization->getKey(),
                    ['page' => $page, 'values' => array_intersect_key($old, array_flip($changed))],
                    ['page' => $page, 'fields' => $changed],
                    $actor->id,
                    $organization->id,
                );

                if (in_array($page, self::VERSIONED, true)) {
                    $this->bumpVersion($actor, $organization, $page, $changed);
                }
            }

            return $normalized;
        });
    }

    /** إصدار جديد بتاريخ سريان اليوم ولقطة قيم الشاشة الحالية (بعد الحفظ). */
    public function bumpVersion(User $actor, Organization $organization, string $page, array $changedKeys): SettingVersion
    {
        $next = (int) SettingVersion::where('organization_id', $organization->id)->where('page', $page)->max('version') + 1;

        $snapshot = collect($this->values($organization, $page))
            ->filter(fn ($v) => $v['adopted'])
            ->map(fn ($v) => $v['value'])
            ->all();

        if ($page === 'admissions') {
            $snapshot['extra_fields'] = \App\Models\AdmissionFormField::where('organization_id', $organization->id)
                ->orderBy('sort')->orderBy('id')
                ->get(['name', 'kind', 'is_required', 'branch_id', 'visible_to_guardian'])
                ->toArray();
        }

        $version = SettingVersion::create([
            'organization_id' => $organization->id,
            'page' => $page,
            'version' => $next,
            'effective_from' => Carbon::today(),
            'snapshot' => $snapshot,
            'changed_keys' => array_values($changedKeys),
            'created_by' => $actor->id,
        ]);

        app(AuditLogService::class)->log(
            'settings.version_created',
            'M11',
            $version->getMorphClass(),
            $version->id,
            null,
            ['page' => $page, 'version' => $next, 'changed' => array_values($changedKeys)],
            $actor->id,
            $organization->id,
        );

        return $version;
    }

    /* ------------------------------------------------------------------ */
    /* التطبيع والتحقق                                                      */
    /* ------------------------------------------------------------------ */

    private function fail(string $key, string $message): never
    {
        throw ValidationException::withMessages([$key => $message]);
    }

    /** @param  array<string, mixed>  $def */
    private function normalize(array $def, mixed $raw, Organization $organization): mixed
    {
        $key = $def['key'];
        $label = $this->label($key);

        switch ($def['type']) {
            case 'date':
                // {Y-m-d أو فارغ = سحب النشر} — تاريخ فتح التسجيل المخطَّط للمحرك العام.
                $value = trim((string) $raw);
                if ($value === '') {
                    return null;
                }
                $d = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $value);
                if ($d === false || $d->format('Y-m-d') !== $value) {
                    $this->fail($key, __('validation.date', ['attribute' => $label]));
                }

                return $value;

            case 'toggle':
                if (! in_array($raw, [0, 1, '0', '1', true, false, 'true', 'false', 'on'], true)) {
                    $this->fail($key, __('validation.boolean', ['attribute' => $label]));
                }

                return in_array($raw, [1, '1', true, 'true', 'on'], true);

            case 'number':
                if ($raw === '' || $raw === null) {
                    return null;
                }                if (! is_numeric($raw) || (int) $raw != $raw) {
                    $this->fail($key, __('validation.integer', ['attribute' => $label]));
                }
                $n = (int) $raw;
                if ($n < ($def['min'] ?? 0) || $n > ($def['max'] ?? 100000)) {
                    $this->fail($key, __('validation.between.numeric', ['attribute' => $label, 'min' => $def['min'] ?? 0, 'max' => $def['max'] ?? 100000]));
                }

                return $n;

            case 'select':
                $value = (string) $raw;
                if ($key === 'date_format' && preg_match(self::DATE_FORMAT_PATTERN, $value)) {
                    return $value; // صيغة محفوظة سابقًا خارج القائمة تبقى صالحة
                }
                if (! in_array($value, array_map('strval', $def['options'] ?? []), true)) {
                    $this->fail($key, __('messages.settings.invalid_option', ['key' => $key, 'allowed' => implode(', ', $def['options'] ?? [])]));
                }

                return $value;

            case 'json':
                $items = is_array($raw) ? $raw : [];
                $items = array_values(array_filter($items, fn ($v) => is_string($v) && $v !== '' && $v !== '__none__'));
                foreach ($items as $item) {
                    if (! in_array($item, $def['options'] ?? [], true)) {
                        $this->fail($key, __('validation.in', ['attribute' => $label]));
                    }
                }

                return array_values(array_unique($items));

            case 'list':
                $items = is_array($raw) ? $raw : preg_split('/[\r\n,،]+/u', (string) $raw);
                $items = array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), $items), fn ($v) => $v !== '')));
                if (count($items) > ($def['max_items'] ?? 20)) {
                    $this->fail($key, __('validation.max.array', ['attribute' => $label, 'max' => $def['max_items'] ?? 20]));
                }
                foreach ($items as $item) {
                    if (mb_strlen($item) > ($def['max'] ?? 120)) {
                        $this->fail($key, __('validation.max.string', ['attribute' => $label, 'max' => $def['max'] ?? 120]));
                    }
                    if (isset($def['pattern']) && ! preg_match($def['pattern'], $item)) {
                        $this->fail($key, __('m11.errors.invalid_item', ['attribute' => $label, 'item' => $item]));
                    }
                }

                return $items === [] ? null : $items;

            case 'periods':
                // {branch_id: {from: Y-m-d, to: Y-m-d}} — فروع المؤسسة فقط، ومن ≤ إلى.
                $raw = is_array($raw) ? $raw : [];
                $branchIds = \App\Models\Branch::where('organization_id', $organization->id)->pluck('id')->map(fn ($id) => (string) $id)->all();
                $out = [];
                foreach ($raw as $branchId => $period) {
                    if (! in_array((string) $branchId, $branchIds, true)) {
                        $this->fail($key, __('m11.errors.foreign_branch'));
                    }
                    $from = trim((string) ($period['from'] ?? ''));
                    $to = trim((string) ($period['to'] ?? ''));
                    if ($from === '' && $to === '') {
                        continue;
                    }
                    $fromDate = $this->parseDate($from);
                    $toDate = $this->parseDate($to);
                    if (! $fromDate || ! $toDate) {
                        $this->fail($key, __('m11.errors.period_dates'));
                    }
                    if ($fromDate->gt($toDate)) {
                        $this->fail($key, __('m11.errors.period_order'));
                    }
                    $out[(string) $branchId] = ['from' => $fromDate->toDateString(), 'to' => $toDate->toDateString()];
                }

                return $out === [] ? null : $out;

            default: // text
                if (is_array($raw)) {
                    $this->fail($key, __('validation.string', ['attribute' => $label]));
                }
                $value = trim((string) $raw);
                if ($value === '') {
                    return null;
                }
                if (mb_strlen($value) > ($def['max'] ?? 255)) {
                    $this->fail($key, __('validation.max.string', ['attribute' => $label, 'max' => $def['max'] ?? 255]));
                }

                return $value;
        }
    }

    private function parseDate(string $value): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
