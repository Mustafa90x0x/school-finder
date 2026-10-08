<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\OrganizationProgram;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M11 S02 — الفروع والهيكل: القوائم المرجعية الموحدة (الفروع · الأعوام · البرامج) التي تقرؤها الموديولات.
 * التعطيل يمنع الجديد ولا يغيّر السجلات السابقة؛ لا حذف هنا.
 */
class StructureService
{
    public function __construct(private AuditLogService $audit, private OrgService $org)
    {
    }

    /** الفروع المسموح للمستخدم تعديلها (null-scope = كل فروع المؤسسة؛ [] لا يعني الكل). */
    public static function allowedBranchIds(User $user): array
    {
        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : array_values(array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []));
    }

    /**
     * صفوف الجدول بترتيب: الفروع ثم الأعوام ثم البرامج.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function items(User $user): Collection
    {
        $orgId = $user->organization_id;
        $allowed = self::allowedBranchIds($user);
        $currentYear = AcademicYear::where('organization_id', $orgId)->where('is_current', true)->first();

        $grades = Capacity::where('organization_id', $orgId)
            ->when($currentYear, fn ($q) => $q->where('academic_year_id', $currentYear->id))
            ->orderBy('id')
            ->get(['branch_id', 'grade'])
            ->groupBy('branch_id');

        $rows = collect();

        foreach (Branch::where('organization_id', $orgId)->orderBy('sort')->orderBy('id')->get() as $branch) {
            $list = ($grades[$branch->id] ?? collect())->pluck('grade')->unique()->values();
            $rows->push([
                'kind' => 'branch',
                'model' => $branch,
                'name' => $branch->name,
                'status' => $branch->is_active ? 'active' : 'inactive',
                'scope' => $list->isEmpty() ? null : ($list->count() === 1 ? $list[0] : $list->first().' → '.$list->last()),
                'grades_count' => $list->count(),
                'editable' => in_array($branch->id, $allowed, true),
            ]);
        }

        foreach (AcademicYear::where('organization_id', $orgId)->orderByDesc('starts_at')->orderByDesc('id')->get() as $year) {
            $rows->push([
                'kind' => 'year',
                'model' => $year,
                'name' => $year->name,
                'status' => $year->is_current ? 'default' : ($year->ends_at && $year->ends_at->isPast() ? 'ended' : 'active'),
                'scope' => $year->starts_at && $year->ends_at ? $year->starts_at->translatedFormat('j F Y').' – '.$year->ends_at->translatedFormat('j F Y') : null,
                'editable' => PermissionScopeService::coversAllBranches($user, $orgId),
            ]);
        }

        foreach (OrganizationProgram::where('organization_id', $orgId)->orderBy('sort')->orderBy('id')->get() as $program) {
            $rows->push([
                'kind' => 'program',
                'model' => $program,
                'name' => $program->name,
                'status' => $program->is_active ? 'published' : 'unpublished',
                'scope' => $program->stage,
                'editable' => false,
            ]);
        }

        return $rows;
    }

    public function updateBranch(User $user, Branch $branch, array $data): Branch
    {
        $this->guardBranch($user, $branch);

        if (Branch::where('organization_id', $user->organization_id)->where('id', '!=', $branch->id)->where('code', strtoupper($data['code']))->exists()) {
            throw ValidationException::withMessages(['code' => __('m11.structure.code_taken')]);
        }

        $old = $branch->only(['name', 'code', 'phone', 'email', 'address', 'is_active']);
        $branch->update([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        $this->audit->log('settings.structure_updated', 'M11', $branch->getMorphClass(), $branch->id, $old, $branch->only(array_keys($old)), $user->id, $user->organization_id);

        return $branch->fresh();
    }

    public function createBranch(User $user, array $data): Branch
    {
        if (! PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            throw ValidationException::withMessages(['structure_form' => __('m11.structure.needs_all_branches')]);
        }
        if (Branch::where('organization_id', $user->organization_id)->where('code', strtoupper($data['code']))->exists()) {
            throw ValidationException::withMessages(['code' => __('m11.structure.code_taken')]);
        }

        return $this->org->createBranch($user, $data + ['is_active' => true]);
    }

    public function saveYear(User $user, ?AcademicYear $year, array $data): AcademicYear
    {
        if (! PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            throw ValidationException::withMessages(['structure_form' => __('m11.structure.needs_all_branches')]);
        }
        if ($year && $year->organization_id !== $user->organization_id) {
            abort(404);
        }
        $codeTaken = AcademicYear::where('organization_id', $user->organization_id)
            ->when($year, fn ($q) => $q->where('id', '!=', $year->id))
            ->where('code', $data['code'])
            ->exists();
        if ($codeTaken) {
            throw ValidationException::withMessages(['code' => __('m11.structure.code_taken')]);
        }

        return DB::transaction(function () use ($user, $year, $data) {
            $old = $year?->only(['name', 'code', 'starts_at', 'ends_at', 'is_current']);
            $makeCurrent = (bool) ($data['is_current'] ?? false);

            if ($makeCurrent) {
                AcademicYear::where('organization_id', $user->organization_id)
                    ->when($year, fn ($q) => $q->where('id', '!=', $year->id))
                    ->update(['is_current' => false]);
            }

            $attributes = [
                'name' => $data['name'],
                'code' => $data['code'],
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                // لا يُلغى «الافتراضي» بإزالة العلامة وحدها: يبقى عام افتراضي واحد حتى يُختار غيره.
                'is_current' => $makeCurrent || ($year?->is_current ?? false),
            ];

            if ($year) {
                $year->update($attributes);
            } else {
                $year = AcademicYear::create($attributes + ['organization_id' => $user->organization_id, 'sort' => 0]);
            }

            $this->audit->log(
                $old ? 'settings.structure_updated' : 'settings.structure_created',
                'M11', $year->getMorphClass(), $year->id,
                $old ? array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v, $old) : null,
                ['name' => $year->name, 'code' => $year->code, 'is_current' => $year->is_current],
                $user->id, $user->organization_id,
            );

            return $year->fresh();
        });
    }

    private function guardBranch(User $user, Branch $branch): void
    {
        if ($branch->organization_id !== $user->organization_id) {
            abort(404);
        }
        if (! in_array($branch->id, self::allowedBranchIds($user), true)) {
            throw ValidationException::withMessages(['structure_form' => __('m11.structure.out_of_scope')]);
        }
    }
}
