<?php

namespace App\Services\Reports;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\SavedReport;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\ReportScreen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * التقارير المحفوظة (M08 S08).
 *
 * - يُحفظ الإعداد لا النتائج: الشاشة + المرشحات المطبَّعة (الفترة النسبية تبقى نسبية).
 * - الظهور: «private» لمالكه وحده، «team» لكل أعضاء المؤسسة الذين يملكون m08.screen.
 * - التعديل (الاسم/المشاركة) والحذف للمالك وحده.
 * - الفتح يعيد الحساب بصلاحيات من يفتح: الفرع المحفوظ خارج نطاقه لا يوسّع شيئًا.
 * - كل كتابة تُقيّد في سجل التدقيق (M08).
 */
class SavedReportService
{
    public function __construct(private readonly AuditLogService $audit) {}

    /** @return Builder<SavedReport> */
    public function visibleTo(User $user): Builder
    {
        return SavedReport::query()
            ->where('organization_id', $user->organization_id)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('visibility', 'team'));
    }

    /**
     * القائمة حسب المقطع: mine (تقاريري) · team (مشتركة مع فريقي من غيري).
     *
     * @return Collection<int, SavedReport>
     */
    public function list(User $user, string $segment = 'mine'): Collection
    {
        return $this->visibleTo($user)
            ->when($segment === 'mine', fn ($q) => $q->where('user_id', $user->id))
            ->when($segment === 'team', fn ($q) => $q->where('visibility', 'team')->where('user_id', '!=', $user->id))
            ->with('owner:id,name')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->get();
    }

    /** @return array{mine: int, team: int} */
    public function counts(User $user): array
    {
        return [
            'mine' => SavedReport::where('organization_id', $user->organization_id)->where('user_id', $user->id)->count(),
            'team' => SavedReport::where('organization_id', $user->organization_id)
                ->where('visibility', 'team')->where('user_id', '!=', $user->id)->count(),
        ];
    }

    /** يجد تقريرًا يراه المستخدم أو null (لا يُكشف وجود تقرير خاص بغيره). */
    public function find(User $user, int $id): ?SavedReport
    {
        return $this->visibleTo($user)->whereKey($id)->first();
    }

    /**
     * @param  array<string, mixed>  $filters  مدخلات ترشيح خام (تُطبَّع وتُتحقق هنا).
     */
    public function create(User $user, string $name, string $tab, array $filters, string $visibility = 'private'): SavedReport
    {
        $name = trim($name);
        $this->assertUniqueName($user, $name);

        $normalized = ReportScreen::normalize($user, $tab, $filters);

        $report = SavedReport::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'name' => $name,
            'tab' => $tab,
            'filters' => $normalized,
            'visibility' => $visibility,
        ]);

        $this->audit->log('report.saved', 'M08', $report->getMorphClass(), $report->id, null, [
            'name' => $name, 'tab' => $tab, 'filters' => $normalized, 'visibility' => $visibility,
        ], $user->id, $user->organization_id);

        return $report;
    }

    /**
     * إعادة التسمية و/أو تغيير المشاركة — للمالك وحده.
     *
     * @param  array{name?: string, visibility?: string}  $changes
     */
    public function update(User $user, SavedReport $report, array $changes): SavedReport
    {
        $this->assertOwner($user, $report);

        $old = $report->only(['name', 'visibility']);
        $data = [];

        if (array_key_exists('name', $changes)) {
            $name = trim((string) $changes['name']);
            if ($name !== $report->name) {
                $this->assertUniqueName($user, $name, $report->id);
            }
            $data['name'] = $name;
        }

        if (array_key_exists('visibility', $changes)) {
            $data['visibility'] = $changes['visibility'];
        }

        $report->update($data);

        $this->audit->log('report.updated', 'M08', $report->getMorphClass(), $report->id, $old,
            $report->only(['name', 'visibility']), $user->id, $user->organization_id);

        return $report->fresh();
    }

    public function delete(User $user, SavedReport $report): void
    {
        $this->assertOwner($user, $report);

        $this->audit->log('report.deleted', 'M08', $report->getMorphClass(), $report->id,
            $report->only(['name', 'tab', 'visibility']), null, $user->id, $user->organization_id);

        $report->delete();
    }

    /**
     * فتح التقرير: يسجّل آخر تشغيل ويعيد المرشحات المطبَّعة كما حُفظت، مع إسقاط
     * المراجع التي لم تعد موجودة (عام أو حملة حُذفا). الفرع يبقى كما حُفظ؛ تقييده
     * بنطاق من يفتح يجري في ReportScreen::filter.
     *
     * @return array<string, mixed>
     */
    public function open(User $user, SavedReport $report): array
    {
        $report->forceFill(['last_run_at' => now(), 'last_run_by' => $user->id])->save();

        return $this->restore($report);
    }

    /** @return array<string, mixed> */
    public function restore(SavedReport $report): array
    {
        $f = array_merge(['branch' => null, 'campaign' => null, 'year' => null, 'period' => 'all', 'from' => null, 'to' => null],
            (array) $report->filters);

        if ($f['year'] !== null && ! AcademicYear::where('organization_id', $report->organization_id)->whereKey($f['year'])->exists()) {
            $f['year'] = null;
        }

        if ($f['campaign'] !== null && ! AdsCampaign::where('organization_id', $report->organization_id)->whereKey($f['campaign'])->exists()) {
            $f['campaign'] = null;
        }

        foreach (['branch', 'campaign', 'year'] as $k) {
            $f[$k] = $f[$k] === null ? null : (int) $f[$k];
        }

        if (! in_array($f['period'], ReportScreen::PERIODS, true)) {
            $f['period'] = 'all';
        }

        return $f;
    }

    private function assertOwner(User $user, SavedReport $report): void
    {
        if ((int) $report->user_id !== (int) $user->id || (int) $report->organization_id !== (int) $user->organization_id) {
            throw DomainRuleViolation::make(ErrorCode::FORBIDDEN, [
                'report' => __('m08.saved.owner_only'),
            ], 403);
        }
    }

    private function assertUniqueName(User $user, string $name, ?int $exceptId = null): void
    {
        $exists = SavedReport::where('organization_id', $user->organization_id)
            ->where('user_id', $user->id)
            ->where('name', $name)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw DomainRuleViolation::make(ErrorCode::DUPLICATE, [
                'name' => __('m08.saved.duplicate_name'),
            ], 422);
        }
    }
}
