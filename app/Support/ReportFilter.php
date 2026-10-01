<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Carbon;

/**
 * مُرشِّح تقرير M08.
 *
 * كائن قيمة لا حالة: يحمل أبعاد التصفية ويُطبّقها على جدول بعينه.
 * سببه أن الأبعاد نفسها لا تسري على كل الجداول — `visits` بلا
 * `academic_year_id`، و`inquiries` بلا `branch_id`، و`capacities` بلا
 * تاريخ محتوى — فتمريرها كوسائط منفصلة يجعل كل استعلام يكرر
 * «إن كان هذا البُعد منطبقا عليه» ثمانية مرّات.
 *
 * قاعدة لا تُكسر: المُرشِّح يضيق ولا يوسّع أبداً. `branchIds` هو
 * تقاطع بين نطاق المستخدم والمطلوب، فلا يستطيع تقرير أن يخرج عن
 * ما يملكه صاحبه مهما أرسل في المعاملات.
 */
final class ReportFilter
{
    /**
     * @param  array<int, int>|null  $branchIds  null = كل فروع المؤسسة.
     * @param  Carbon|null  $from  حدّ «من» شاملاً.
     * @param  Carbon|null  $to  حدّ «إلى» شاملاً حتى آخر ثانية من اليوم.
     */
    private function __construct(
        public readonly int $organizationId,
        public readonly ?array $branchIds,
        public readonly ?Carbon $from,
        public readonly ?Carbon $to,
        public readonly ?int $academicYearId,
        public readonly ?int $campaignId,
    ) {}

    /**
     * كل فروع المؤسسة وبلا تصفية — ما يطلبه لوحة الويب.
     */
    public static function everything(int $organizationId): self
    {
        return new self($organizationId, null, null, null, null, null);
    }

    /**
     * @param  array<int, int>|null  $branchIds
     */
    public static function make(
        int $organizationId,
        ?array $branchIds = null,
        ?Carbon $from = null,
        ?Carbon $to = null,
        ?int $academicYearId = null,
        ?int $campaignId = null,
    ): self {
        if ($from !== null && $to !== null && $from->gt($to)) {
            throw ApiException::fieldWithMeta(ErrorCode::INVALID_FILTER, 'from', [
                'reason' => 'from_after_to',
            ]);
        }

        return new self($organizationId, $branchIds, $from, $to, $academicYearId, $campaignId);
    }

    /**
     * هل كُيّف بأي بُعد عدا نطاق الفروع؟
     */
    public function hasDimensions(): bool
    {
        return $this->from !== null
            || $this->to !== null
            || $this->academicYearId !== null
            || $this->campaignId !== null;
    }

    /**
     * الأبعاد غير منطبقة على جدول، بأسمائها كما يطلبها العميل.
     *
     * الغرض خطأ صريح لا لا شيء: العميل الذي يرسل year= إلى تبويب
     * الزيارات يستحق 422 يقول له «هذا التبويب بلا سنة دراسية» لا
     * تقريراً يبدو مفلتراً وهو ليس كذلك.
     *
     * @return array<int, string>
     */
    public function unsupportedFor(string $dimension): array
    {
        return match ($dimension) {
            'academic_year_id' => $this->academicYearId !== null ? ['year'] : [],
            'campaign_id' => $this->campaignId !== null ? ['campaign'] : [],
            'range' => ($this->from !== null || $this->to !== null) ? ['from', 'to'] : [],
            default => [],
        };
    }

    /**
     * يطبّق كل ما ينطبق على هذا الجدول.
     *
     * يُقبل Relation لا Builder وحده: عدّادات الحملة تمرّ على
     * attributed() وهي علاقة لا استعلام مستقل.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|Relation<covariant \Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, *>  $query
     * @param  string|null  $branchColumn  اسم عمود الفرع، أو null لجدول بلا فرع.
     * @param  string|null  $rangeColumn  عمود التاريخ الذي يقيس عليه المدى.
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>|Relation<covariant \Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, *>
     */
    public function applyTo(
        Builder|Relation $query,
        ?string $branchColumn = 'branch_id',
        ?string $rangeColumn = 'created_at',
        bool $hasAcademicYear = true,
        bool $hasCampaign = false,
    ): Builder|Relation {
        if ($branchColumn !== null) {
            $query = $this->applyBranches($query, $branchColumn);
        }

        if ($this->from !== null || $this->to !== null) {
            // عمود null = جدول بلا تاريخ محتوى. الحدّان المفتوحان
            // يبقيان المدى بلا أثر على هذا الجدول بدل أن يُقاس على
            // created_at بالصدفة.
            if ($rangeColumn !== null) {
                $query = $query->whereBetween($rangeColumn, [
                    $this->from?->copy()->startOfDay() ?? '0000-01-01 00:00:00',
                    $this->to?->copy()->endOfDay() ?? '9999-12-31 23:59:59',
                ]);
            }
        }

        if ($hasAcademicYear && $this->academicYearId !== null) {
            $query = $query->where('academic_year_id', $this->academicYearId);
        }

        if ($hasCampaign && $this->campaignId !== null) {
            $query = $query->where('campaign_id', $this->campaignId);
        }

        return $query;
    }

    /**
     * تقاطع نطاق المستخدم مع الفروع المطلوبة.
     *
     * لا استبدال: `null` يعني كل ما يملكه المستخدم، ومصفوفة تعني
     * تضييقاً داخلها. لو استُبدل النطاق بالمدخل لأمكن بتطبيق واحد
     * أن يوسّع تقرير ما فوق نطاق صاحبه.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|Relation<covariant \Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, *>  $query
     * @return Builder<covariant \Illuminate\Database\Eloquent\Model>|Relation<covariant \Illuminate\Database\Eloquent\Model, \Illuminate\Database\Eloquent\Model, *>
     */
    private function applyBranches(Builder|Relation $query, string $column): Builder|Relation
    {
        if ($this->branchIds === null) {
            return $query;
        }

        return $this->branchIds
            ? $query->whereIn($column, $this->branchIds)
            : $query->whereRaw('1 = 0');
    }

    /**
     * وصف قابل للنشر في meta — يخبر العميل بما طُبِّق فعلاً.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'branches' => $this->branchIds,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'year' => $this->academicYearId,
            'campaign' => $this->campaignId,
        ];
    }
}
