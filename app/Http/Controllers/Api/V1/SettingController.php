<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\SettingGroup;
use App\Models\Organization;
use App\Models\ReadinessStep;
use App\Services\PermissionScopeService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M11 — الإعدادات: 11 مجموعة (S01…S11) + الجاهزية (S12).
 *
 * ثلاث قواعد هنا، اثنتان منها لا تظهران في التوقيع:
 *
 * 1. الصلاحية ليست m11.record بل m11.settings.manage — مستوى مستقل
 *    لا يشتقه permissionKey(module, level). لذلك assertKey لا
 *    assertLevel. الشاشة تُقرأ بـ m11.screen.
 *
 * 2. updateGroup يستبدل المجموعة كاملة: أي حقل لا يُرسل يعود إلى
 *    قيمته الافتراضية لا يبقى على حاله. لذلك PUT لا PATCH — الذي
 *    يَعِد بدمج جزئي. عميل يرسل حقلاً واحداً فيمسح بقية المجموعة
 *    دون أن يعرف، و PUT يجعل ذلك في العقد نفسه.
 *
 * 3. حالة خطوة الجاهزية تُدار بحركات (start/done/reopen) لا بحقل
 *    status حر، فالخدمة هي التي تقرر الحالة و تختم done_at. كتابة
 *    status مباشرة تترك done_at متعارضاً مع الحقل.
 */
class SettingController extends ApiController
{
    /**
     * PUT لتعديل، POST لتغيير حالة خطوة.
     *
     * قيمة مختلفة عن 'readiness' بلا نتيجة صامتة: المجموعات الأحد عشر
     * هي s01…s11، و PUT /settings/readiness كان سينتهي في
     * updateGroup ليكتب مجموعة باسم غير موجود.
     */
    private const READINESS = 'readiness';

    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * GET /settings
     *
     * tab غير معروف (بما فيه 'readiness' في هذا المسار) خطأ تصفية
     * صريح: العميل يختار التبويب، ويردّ الخطأ بدل شاشة مجموعة
     * أخرى تربكه.
     */
    public function index(Request $request): JsonResponse
    {
        $group = $request->query('group', $this->settings->groups()[0]);

        if (! in_array($group, $this->settings->groups(), true)) {
            $this->failFilter('group');
        }

        $organization = $this->organization($request);

        $payload = SettingGroup::toArray($organization, $group);

        return ApiEnvelope::item($payload, [
            'group' => $group,
            'groups' => $this->settings->groups(),
            // gate ثمرة: العميل يعرض تحكماً معطّلاً بدل أن يكتشف
            // الرفض بعد الكتابة.
            'can_manage' => $this->canManage($request),
        ]);
    }

    /**
     * GET /settings/groups
     *
     * المخطط كاملاً: أنواع الحقول وخياراتها وافتراضياتها. عميل
     * بلا واجهة يبني النموذج من هذا ولا يحتاج معرفة قواعد M11.
     */
    public function groups(Request $request): JsonResponse
    {
        $this->authorize($request);

        return ApiEnvelope::item([
            'groups' => collect($this->settings->groups())->map(function (string $group) {
                return [
                    'key' => $group,
                    // نفس مفاتيح الواجهة: tabs.{group} و fields.{group}.{key}.
                    // invokeless __() يعيد المفتاح كما هو إن غاب، فنمرّ
                    // التسمية لا المفتاح: عميل بلا i18n يعرض مفاتيح
                    // م11.s04.quiet_hours_start.
                    'title' => __('messages.settings.tabs.' . $group),
                    'hint' => __('messages.settings.hints.' . $group),
                    'fields' => collect($this->settings->fieldsOf($group))->map(fn (array $field) => [
                        'key' => $field['key'],
                        'label' => __('messages.settings.fields.' . $group . '.' . $field['key']),
                        'type' => $field['type'],
                        // الحقول غير الاختيارية بلا مفتاح options أصلاً في
                        // المخطط، و $field['options'] يرمي Undefined array
                        // key عليها. الوصول بـ ?? هو الصحيح لا تهيئة
                        // المخطط.
                        'options' => ($field['options'] ?? null) === null
                            ? null
                            : collect($field['options'])->map(fn ($option) => [
                                'value' => $option,
                                'label' => $this->optionLabel($field['key'], $option),
                            ])->values()->all(),
                        'default' => $field['default'],
                    ])->values()->all(),
                ];
            })->values()->all(),
            'readiness' => [
                'key' => self::READINESS,
                'title' => __('messages.settings.tabs.readiness'),
                'hint' => __('messages.settings.hints.readiness'),
                'actions' => ['start', 'done', 'reopen'],
            ],
            'document_types' => collect($this->settings->documentTypes())->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.settings.doc_types.' . $key),
            ])->values()->all(),
        ]);
    }

    /**
     * مجموعة تسميات الخيارات التي توفّرها الواجهة في
     * messages.settings.options. من حقّ الحقل أن يسأل عن
     * مجموعة واحدة بعينها — option_sets أدناه هو التوصيف لا
     * الاستنتاج: نفس القيمة (مثلاً ar) تعني لغة في s01 شيئاً
     * آخر في غيره.
     */
    private const OPTION_SETS = [
        'org_locale' => 'locales',
        'week_start' => 'weeks',
        'currency' => 'currencies',
        'assignment_model' => 'models',
        'cohort_basis' => 'cohorts',
        'report_default_range' => 'ranges',
        'report_timezone' => 'report_tz',
    ];

    /**
     * تسمية خيار: مجموعة معروفة تُترجم، والخارج عنها (مناطق
     * الوقت مثل Asia/Riyadh) يرجع قيمته كما هي. أبلغ عن
     * الترجمة لا عن المفتاح الغائب.
     */
    private function optionLabel(string $key, $option): string
    {
        $set = self::OPTION_SETS[$key] ?? null;

        if ($set === null) {
            return (string) $option;
        }

        $candidate = "messages.settings.options.{$set}.{$option}";
        $label = __($candidate);

        return $label === $candidate ? (string) $option : $label;
    }

    /**
     * PUT /settings/{group}
     *
     * PUT لأن العقد استبدال كامل — انظر ملاحظة الصنف.
     */
    public function update(Request $request, string $group): JsonResponse
    {
        $this->authorize($request);

        if (! in_array($group, $this->settings->groups(), true)) {
            // 404 لا 422: لا شيء بهذا الاسم. updateGroup كان سيرمي
            // خطأ تحقق على 'settings_form' وهو حقل لا وجود له في
            // جسم طلب REST.
            throw ApiException::notFound(ErrorCode::NOT_FOUND, [
                'resource' => 'settings_group',
                'module' => 'M11',
                'group' => $group,
            ]);
        }

        $organization = $this->organization($request);

        $this->settings->updateGroup($request->user(), $organization, $group, $request->all());

        return ApiEnvelope::item(SettingGroup::toArray($organization, $group), [
            'group' => $group,
            'replaced_whole_group' => true,
        ]);
    }

    /**
     * GET /settings/readiness
     *
     * شاشة الجاهزية لا تُفرغ أبداً: إن لم توجد خطوات تُرجع بنية
     * كاملة بأصفار، لا قائمة فارغة بلا سياق.
     */
    public function readiness(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $summary = $this->settings->readiness($organization);

        return ApiEnvelope::item([
            'categories' => $summary['categories'],
            'done' => $summary['done'],
            'total' => $summary['total'],
            'progress' => $summary['progress'],
            'steps' => $summary['steps'],
        ], [
            'can_manage' => $this->canManage($request),
            'actions' => ['start', 'done', 'reopen'],
        ]);
    }

    /**
     * POST /settings/readiness/{id}
     */
    public function toggleReadiness(Request $request, int $id): JsonResponse
    {
        $this->authorize($request);

        $step = ReadinessStep::find($id);
        $this->authorizeRecord($request, $step, 'M11', 'readiness_step');

        $data = $request->validate([
            'action' => ['nullable', 'string', 'in:start,done,reopen'],
        ]);

        $updated = $this->settings->toggleReadiness(
            $request->user(),
            $step,
            $data['action'] ?? 'done',
        );

        return ApiEnvelope::item($updated);
    }

    /* ------------------------------------------------------------------ */

    private function authorize(Request $request): void
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');
    }

    private function canManage(Request $request): bool
    {
        return PermissionScopeService::canKey($request->user(), 'm11.settings.manage');
    }

    private function organization(Request $request): Organization
    {
        return Organization::findOrFail($this->organizationId($request));
    }
}
