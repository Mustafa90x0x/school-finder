<?php

namespace App\Services;

use App\Models\AdmissionFormField;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M11 S04 — حقول المؤسسة الإضافية. الأساسية الأحد عشر من المنصة لا تُحذف ولا تُعاد تسميتها؛
 * كل تغيير في هذه القائمة يُنشئ إصداراً جديداً من سياسة القبول.
 */
class AdmissionFieldService
{
    /** حقول النموذج الأساسية من المنصة (ثابتة لكل المؤسسات): [المجموعة، الحقل، النوع، القاعدة]. */
    public const BASE_FIELDS = [
        ['setup', 'branch', 'list', 'before_submit'],
        ['setup', 'grade', 'list', 'before_submit'],
        ['setup', 'academic_year', 'list', 'before_first_save'],
        ['student', 'first_name', 'text', 'before_submit'],
        ['student', 'last_name', 'text', 'before_submit'],
        ['student', 'birth_date', 'date', 'before_submit'],
        ['student', 'english_name', 'text', 'optional'],
        ['guardian', 'guardian_name', 'text', 'before_submit'],
        ['guardian', 'guardian_relation', 'list', 'before_submit'],
        ['guardian', 'phone', 'phone', 'before_submit'],
        ['guardian', 'email', 'email', 'optional'],
    ];

    public function __construct(private SettingsPageService $pages, private AuditLogService $audit)
    {
    }

    /** الحد الأقصى للحقول الإضافية: قرار معلق — null = لم يُعتمد حد. */
    public function cap(): ?int
    {
        $cap = config('settings_pages.extra_fields_cap');

        return $cap === null || $cap === '' ? null : (int) $cap;
    }

    public function create(User $user, array $data): AdmissionFormField
    {
        $count = AdmissionFormField::where('organization_id', $user->organization_id)->count();
        $cap = $this->cap() ?? (int) config('settings_pages.extra_fields_hard_limit', 50);
        if ($count >= $cap) {
            throw ValidationException::withMessages(['admission_field' => __('m11.admissions.at_cap', ['cap' => $cap])]);
        }

        return DB::transaction(function () use ($user, $data, $count) {
            $field = AdmissionFormField::create([
                'organization_id' => $user->organization_id,
                'branch_id' => $this->branchId($user, $data['branch_id'] ?? null),
                'name' => $data['name'],
                'kind' => $data['kind'],
                'is_required' => (bool) ($data['is_required'] ?? false),
                'visible_to_guardian' => (bool) ($data['visible_to_guardian'] ?? true),
                'note' => $data['note'] ?? null,
                'sort' => $count + 1,
                'created_by' => $user->id,
            ]);
            $this->audit->log('settings.admission_field_created', 'M11', $field->getMorphClass(), $field->id, null, $field->only(['name', 'kind', 'is_required', 'branch_id', 'visible_to_guardian']), $user->id, $user->organization_id);
            $this->pages->bumpVersion($user, $user->organization, 'admissions', ['extra_fields']);

            return $field;
        });
    }

    public function update(User $user, AdmissionFormField $field, array $data): AdmissionFormField
    {
        $this->guard($user, $field);

        return DB::transaction(function () use ($user, $field, $data) {
            $old = $field->only(['name', 'kind', 'is_required', 'branch_id', 'visible_to_guardian', 'note']);
            $attributes = [];
            foreach (['name', 'kind', 'note'] as $k) {
                if (array_key_exists($k, $data)) {
                    $attributes[$k] = $data[$k];
                }
            }
            foreach (['is_required', 'visible_to_guardian'] as $k) {
                if (array_key_exists($k, $data)) {
                    $attributes[$k] = (bool) $data[$k];
                }
            }
            if (array_key_exists('branch_id', $data)) {
                $attributes['branch_id'] = $this->branchId($user, $data['branch_id']);
            }
            $field->update($attributes);
            if ($field->wasChanged()) {
                $this->audit->log('settings.admission_field_updated', 'M11', $field->getMorphClass(), $field->id, $old, $field->only(array_keys($old)), $user->id, $user->organization_id);
                $this->pages->bumpVersion($user, $user->organization, 'admissions', ['extra_fields']);
            }

            return $field->fresh();
        });
    }

    public function delete(User $user, AdmissionFormField $field): void
    {
        $this->guard($user, $field);

        DB::transaction(function () use ($user, $field) {
            $old = $field->only(['name', 'kind', 'is_required', 'branch_id']);
            $id = $field->id;
            $field->delete();
            $this->audit->log('settings.admission_field_deleted', 'M11', (new AdmissionFormField)->getMorphClass(), $id, $old, null, $user->id, $user->organization_id);
            $this->pages->bumpVersion($user, $user->organization, 'admissions', ['extra_fields']);
        });
    }

    private function branchId(User $user, $branchId): ?int
    {
        if ($branchId === null || $branchId === '' || $branchId === 'all') {
            return null;
        }
        if (! Branch::where('organization_id', $user->organization_id)->whereKey($branchId)->exists()) {
            throw ValidationException::withMessages(['branch_id' => __('m11.errors.foreign_branch')]);
        }

        return (int) $branchId;
    }

    private function guard(User $user, AdmissionFormField $field): void
    {
        if ($field->organization_id !== $user->organization_id) {
            abort(404);
        }
    }
}
