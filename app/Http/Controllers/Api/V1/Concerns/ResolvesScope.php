<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Models\AcademicYear;
use App\Models\Branch;
use App\Services\PermissionScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * نطاق الوصول للمستأجر — تطبيق واحد لعمليتي العزل اللتين كانتا
 * مكتوبتين يدوياً في كل متحكم ويوانين:
 *   1. عزل المؤسسة (organization_id)
 *   2. نطاق الفروع (branch_scope عبر role_user)
 *
 * قاعدة التصميم: لا يُترك أي استعلام بلا تقييد.
 * كل قائمة تبدأ بـ scopedQuery()، وكل سجل يمر بـ authorizeRecord().
 */
trait ResolvesScope
{
    /**
     * كاش النطاق — على الطلب لا على المتحكم.
     *
     * هذا ليس تفصيلاً تجميلياً: الكاش على خاصية المتحكم يتسرّب بين
     * الطلبات عندما يُعاد استخدام نسخة المتحكم (اختبارات متعددة
     * الطلبات، أو Octane). عندها يخدم طلبُ مستأجرٍ ثانٍ قائمة فروع
     * المستأجر الأول، فيضيع كل استعلام لاحق بلا نتيجة — تسريب
     * نطاق صامت بين المستأجرين.
     *
     * الطلبات نفسها لا تُعاد، فالكاش عليها آمن بحكم عمره.
     */
    private const SCOPE_CACHE_KEY = 'sf_scope_branches';

    /** معرّف المؤسسة الحالية — لا تُقبل null (يرفضها EnsureApiToken). */
    protected function organizationId(Request $request): int
    {
        return (int) $request->user()->organization_id;
    }

    /**
     * معرّفات الفروع التي يغطيها المستخدم.
     *
     * @return array<int, int>
     */
    protected function scopedBranchIds(Request $request): array
    {
        if ($request->attributes->has(self::SCOPE_CACHE_KEY)) {
            return $request->attributes->get(self::SCOPE_CACHE_KEY);
        }

        $user = $request->user();
        $orgId = $this->organizationId($request);

        $ids = PermissionScopeService::coversAllBranches($user, $orgId)
            ? Branch::where('organization_id', $orgId)->pluck('id')->map('intval')->all()
            : array_map('intval', PermissionScopeService::branchScope($user, $orgId));

        $request->attributes->set(self::SCOPE_CACHE_KEY, $ids);

        return $ids;
    }

    /** هل يغطي المستخدم كل فروع مؤسسته؟ */
    protected function coversAllBranches(Request $request): bool
    {
        return PermissionScopeService::coversAllBranches($request->user(), $this->organizationId($request));
    }

    /**
     * استعلام مقيّد بالمؤسسة فقط — بلا تقييد الفروع.
     *
     * لجداول ليست للفرع أصلاً: المؤسسة، الأدوار، الخطط، القنوات،
     * القوالب، سجل النشر، خطوات الجاهزية. scopedQuery لا يصلح
     * لهذه لأنه whereIn على عمود branch_id غير موجود فينهار الاستعلام
     * بخطأ SQL، لا بخطأ صامت — لكن الإصلاح الوحيد القابل للخطأ هو
     * إسقاط شرط النطاق.
     *
     * الفارق عن تخطّي العزل: هو لا يلغي عزل المؤسسة. مستخدم نطاقه
     * فرع واحد يبقى يرى كل سجلات مؤسسة، لأن هذه السجلات ليست له.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    protected function orgScopedQuery(Request $request, string $model): Builder
    {
        return $model::query()
            ->where((new $model)->getTable() . '.organization_id', $this->organizationId($request));
    }

    /**
     * استعلام مقيّد بالمؤسسة + نطاق الفروع.
     *
     * ملاحظة أمنية: نطاق فارغ يعني «لا شيء» لا «كل شيء»، فيصير whereRaw('1 = 0').
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    protected function scopedQuery(Request $request, string $model): Builder
    {
        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);
        $table = (new $model)->getTable();

        return $model::query()
            ->where($table . '.organization_id', $orgId)
            ->where(function (Builder $q) use ($table, $branchIds) {
                return $branchIds
                    ? $q->whereIn($table . '.branch_id', $branchIds)
                    : $q->whereRaw('1 = 0');
            });
    }

    /**
     * فحص سجل واحد: عزل المؤسسة ثم نطاق الفرع.
     *
     * @return array{0: bool, 1: string} [مقبول؟، كود السبب]
     */
    protected function checkRecord(Request $request, ?object $record): array
    {
        if ($record === null) {
            return [false, ErrorCode::NOT_FOUND];
        }

        // سجل مؤسسة أخرى: 404 لا 403 — لا نكشف وجوده.
        if ((int) $record->organization_id !== $this->organizationId($request)) {
            return [false, ErrorCode::CROSS_TENANT];
        }

        if (isset($record->branch_id)
            && ! in_array((int) $record->branch_id, $this->scopedBranchIds($request), true)) {
            return [false, ErrorCode::BRANCH_OUT_OF_SCOPE];
        }

        return [true, ''];
    }

    /**
     * يرمي الاستثناء المناسب عند فشل فحص السجل.
     *
     * 404 لغياب السجل أوكونه عابراً للمستأجر، 403 لكونه خارج نطاق الفروع.
     */
    protected function authorizeRecord(Request $request, ?object $record, string $module, string $type = 'record'): void
    {
        [$ok, $code] = $this->checkRecord($request, $record);

        if ($ok) {
            return;
        }

        if ($code === ErrorCode::NOT_FOUND || $code === ErrorCode::CROSS_TENANT) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => $type, 'module' => $module]);
        }

        throw ApiException::forbidden($code, [
            'reason' => $code,
            'module' => $module,
            'resource' => $type,
        ]);
    }

    /** يفرض فرعاً داخل النطاق — يُستعمل عند إنشاء سجل جديد. */
    protected function assertBranchInScope(Request $request, int $branchId, string $field = 'branch_id'): void
    {
        if (! in_array($branchId, $this->scopedBranchIds($request), true)) {
            throw ApiException::field(ErrorCode::INVALID_REFERENCE, $field);
        }
    }

    /** يفرض سنة دراسية داخل المؤسسة. */
    protected function assertAcademicYear(Request $request, int $yearId, string $field = 'academic_year_id'): void
    {
        $exists = AcademicYear::where('organization_id', $this->organizationId($request))
            ->whereKey($yearId)
            ->exists();

        if (! $exists) {
            throw ApiException::field(ErrorCode::INVALID_REFERENCE, $field);
        }
    }

    /** فروع وسنوات مرجعية لتملأ قوائم الاختيار عند العميل. */
    protected function scopeReference(Request $request): array
    {
        $orgId = $this->organizationId($request);
        $branchIds = $this->scopedBranchIds($request);

        return [
            'branches' => Branch::where('organization_id', $orgId)
                ->when($branchIds !== [], fn (Builder $q) => $q->whereIn('id', $branchIds))
                ->orderBy('sort')
                ->orderBy('id')
                ->get(['id', 'name', 'code', 'is_active']),
            'academic_years' => AcademicYear::where('organization_id', $orgId)
                ->orderByDesc('sort')
                ->get(['id', 'name', 'starts_at', 'ends_at', 'is_current']),
        ];
    }

    /** خطأ تصفية موحّد (تصفية صامتة محرّمة في الـ API). */
    protected function failFilter(string $field, string $code = ErrorCode::INVALID_FILTER): never
    {
        throw ApiException::field($code, $field);
    }

    /**
     * قاعدة «مستخدم نشط داخل المؤسسة» — للمسؤول عن زيارة، محاوِّل
     * مقابلة، ومُسند طلب.
     *
     * التحقق بـ exists مع organization_id ضروري لا تجميلي: بدونه
     * يُقبل مُعرّف مستخدم من مؤسسة أخرى، فيتسرّب اسمٌ أو سجلّ
     *etches إلى مستأجر. و is_active يمنع إسناد عمل لموظف موقوف.
     */
    protected function orgUserRule(Request $request): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists('users', 'id')
            ->where('organization_id', $this->organizationId($request))
            ->where('is_active', true);
    }
}
