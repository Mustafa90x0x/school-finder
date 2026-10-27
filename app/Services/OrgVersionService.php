<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Organization;
use App\Models\OrganizationCredential;
use App\Models\OrganizationFacility;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublicProfile;
use App\Models\OrganizationPublishLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * M06 S07/S10 — إصدارات الملف العام.
 *
 * كل نشر يحفظ لقطة من المحتوى العام (نص وصور وبرامج وخدمات وصفحات الفروع والشهادات).
 * الأرقام المقروءة من M03/M05 ليست جزءاً من الإصدار. الاستعادة تكتب محتوى إصدار سابق في المسودة
 * وتُسجَّل، ولا تحذف إصداراً ولا عنصراً أُضيف بعده — ثم تمر المسودة بالمراجعة والنشر كالمعتاد.
 */
class OrgVersionService
{
    public const PROFILE_FIELDS = ['name', 'tagline', 'description', 'about', 'license_no', 'founded_year', 'accreditation', 'address', 'website', 'phone', 'email'];

    public const PUBLIC_FIELDS = ['legal_name', 'city', 'display_languages', 'social_links', 'description_en', 'about_en', 'admission_policy'];

    private const BRANCH_FIELDS = ['public_description', 'public_description_en', 'reception_hours', 'cover_media_id'];

    private const PROGRAM_FIELDS = ['name', 'stage', 'curriculum', 'languages', 'admission_status', 'online_application_enabled', 'grades', 'branch_ids', 'description', 'description_en', 'is_active', 'sort'];

    private const FACILITY_FIELDS = ['name', 'type', 'kind', 'branch_ids', 'capacity', 'status', 'status_note', 'notes', 'sort'];

    private const MEDIA_FIELDS = ['title', 'type', 'url', 'file_path', 'alt_text', 'is_featured', 'sort'];

    private const CREDENTIAL_FIELDS = ['title', 'issuer', 'expires_at', 'proof_url'];

    public function __construct(private AuditLogService $audit)
    {
    }

    /* ------------------------------------------------------------------ */
    /* اللقطة                                                               */
    /* ------------------------------------------------------------------ */

    public function capture(Organization $org): array
    {
        $org = $org->fresh();
        $public = OrganizationPublicProfile::for($org->id);
        $branchNames = Branch::where('organization_id', $org->id)->pluck('name', 'id');

        $rows = fn ($query, array $fields) => $query->get()->mapWithKeys(fn ($m) => [
            $m->id => collect($fields)->mapWithKeys(fn ($f) => [$f => $this->plain($m->{$f})])->all(),
        ])->all();

        return [
            'profile' => collect(self::PROFILE_FIELDS)->mapWithKeys(fn ($f) => [$f => $org->{$f}])->all(),
            'public' => collect(self::PUBLIC_FIELDS)->mapWithKeys(fn ($f) => [$f => $public->{$f}])->all(),
            'branches' => BranchPublicProfile::where('organization_id', $org->id)->get()->mapWithKeys(fn ($b) => [
                $b->branch_id => ['name' => $branchNames[$b->branch_id] ?? null] + collect(self::BRANCH_FIELDS)->mapWithKeys(fn ($f) => [$f => $b->{$f}])->all(),
            ])->all(),
            'programs' => $rows(OrganizationProgram::where('organization_id', $org->id)->orderBy('sort')->orderBy('id'), self::PROGRAM_FIELDS),
            'facilities' => $rows(OrganizationFacility::where('organization_id', $org->id)->orderBy('sort')->orderBy('id'), self::FACILITY_FIELDS),
            'media' => $rows(OrganizationMedia::where('organization_id', $org->id)->orderBy('sort')->orderBy('id'), self::MEDIA_FIELDS),
            'credentials' => $rows(OrganizationCredential::where('organization_id', $org->id)->orderBy('id'), self::CREDENTIAL_FIELDS),
        ];
    }

    private function plain($value)
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
    }

    /* ------------------------------------------------------------------ */
    /* المقارنة                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * الفروق النصية والوسائط بين لقطتين: [{section, label, change: added|removed|changed, from, to}].
     */
    public function diff(array $from, array $to): array
    {
        $out = [];

        foreach (['profile', 'public'] as $section) {
            foreach (array_unique([...array_keys($from[$section] ?? []), ...array_keys($to[$section] ?? [])]) as $field) {
                $a = $from[$section][$field] ?? null;
                $b = $to[$section][$field] ?? null;
                if ($a != $b) {
                    $out[] = ['section' => 'basic', 'label' => OrgDraftService::fieldLabel($field), 'change' => 'changed', 'from' => $this->show($a), 'to' => $this->show($b)];
                }
            }
        }

        foreach (['branches', 'programs', 'facilities', 'media', 'credentials'] as $section) {
            $a = $from[$section] ?? [];
            $b = $to[$section] ?? [];
            foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $id) {
                $name = $b[$id]['name'] ?? $b[$id]['title'] ?? $a[$id]['name'] ?? $a[$id]['title'] ?? ('#'.$id);
                if (! isset($a[$id])) {
                    $out[] = ['section' => $section, 'label' => $name, 'change' => 'added', 'from' => null, 'to' => null];

                    continue;
                }
                if (! isset($b[$id])) {
                    $out[] = ['section' => $section, 'label' => $name, 'change' => 'removed', 'from' => null, 'to' => null];

                    continue;
                }
                foreach ($b[$id] as $field => $value) {
                    if (($section === 'branches' && $field === 'name') || ($a[$id][$field] ?? null) == $value) {
                        continue;
                    }
                    {
                        $out[] = [
                            'section' => $section,
                            'label' => $name.' — '.__('m06.diff_fields.'.$field),
                            'change' => 'changed',
                            'from' => $this->show($a[$id][$field] ?? null),
                            'to' => $this->show($value),
                        ];
                    }
                }
            }
        }

        return $out;
    }

    private function show($value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? __('m06.yes') : __('m06.no');
        }
        if (is_array($value)) {
            return implode('، ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $value));
        }

        return \Illuminate\Support\Str::limit((string) $value, 160);
    }

    /* ------------------------------------------------------------------ */
    /* الاستعادة                                                            */
    /* ------------------------------------------------------------------ */

    public function restore(User $user, OrganizationPublishLog $log): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        if ($log->organization_id !== $org->id || $log->action !== 'published' || empty($log->snapshot)) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, ['version' => __('m06.versions.not_restorable')]);
        }
        if ($org->review_requested_at !== null) {
            throw DomainRuleViolation::make(ErrorCode::IMMUTABLE_STATE, ['version' => __('m06.versions.in_review')]);
        }

        $snap = (array) $log->snapshot;

        DB::transaction(function () use ($org, $snap) {
            $org->update(collect($snap['profile'] ?? [])->only(self::PROFILE_FIELDS)->all());

            $public = OrganizationPublicProfile::for($org->id);
            $public->fill(collect($snap['public'] ?? [])->only(self::PUBLIC_FIELDS)->all())->save();

            $mediaIds = OrganizationMedia::where('organization_id', $org->id)->pluck('id')->all();
            foreach ((array) ($snap['media'] ?? []) as $id => $row) {
                $fields = collect($row)->only(self::MEDIA_FIELDS)->all();
                if (in_array((int) $id, $mediaIds, true)) {
                    OrganizationMedia::whereKey($id)->update($fields);
                } else {
                    // وسيط حُذف بعد الإصدار: يُعاد بسطره (الملف لا يُحذف من التخزين عند الإزالة).
                    $m = new OrganizationMedia($fields + ['organization_id' => $org->id]);
                    $m->id = (int) $id;
                    $m->save();
                }
            }

            $branchIds = Branch::where('organization_id', $org->id)->pluck('id')->all();
            foreach ((array) ($snap['branches'] ?? []) as $branchId => $row) {
                if (! in_array((int) $branchId, $branchIds, true)) {
                    continue;
                }
                $fields = collect($row)->only(self::BRANCH_FIELDS)->all();
                if (! empty($fields['cover_media_id']) && ! OrganizationMedia::whereKey($fields['cover_media_id'])->exists()) {
                    $fields['cover_media_id'] = null;
                }
                BranchPublicProfile::updateOrCreate(['branch_id' => (int) $branchId], $fields + ['organization_id' => $org->id]);
            }

            $programs = (array) ($snap['programs'] ?? []);
            foreach (OrganizationProgram::where('organization_id', $org->id)->get() as $p) {
                isset($programs[$p->id])
                    ? $p->update(collect($programs[$p->id])->only(self::PROGRAM_FIELDS)->all())
                    : $p->update(['is_active' => false]); // أضيف بعد الإصدار: يبقى، لكن خارج العرض.
            }

            $facilities = (array) ($snap['facilities'] ?? []);
            foreach (OrganizationFacility::where('organization_id', $org->id)->get() as $f) {
                isset($facilities[$f->id])
                    ? $f->update(collect($facilities[$f->id])->only(self::FACILITY_FIELDS)->all())
                    : $f->update(['status' => 'unavailable']);
            }

            $credIds = OrganizationCredential::where('organization_id', $org->id)->pluck('id')->all();
            foreach ((array) ($snap['credentials'] ?? []) as $id => $row) {
                if (! in_array((int) $id, $credIds, true)) {
                    $c = new OrganizationCredential(collect($row)->only(self::CREDENTIAL_FIELDS)->all() + ['organization_id' => $org->id]);
                    $c->id = (int) $id;
                    $c->save();
                }
            }
        });

        OrganizationPublishLog::create([
            'organization_id' => $org->id,
            'action' => 'restored',
            'rev' => $org->published_rev,
            'source_rev' => $log->rev,
            'note' => null,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        $this->audit->log(
            'org.version_restored', 'M06', $org->getMorphClass(), $org->id,
            null, ['source_rev' => (int) $log->rev, 'log_id' => $log->id],
            $user->id, $user->organization_id,
        );

        return $org->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* مسار المراجعة                                                         */
    /* ------------------------------------------------------------------ */

    /** «سحب الطلب»: يعيد المسودة من «قيد المراجعة» إلى التحرير. */
    public function withdrawReview(User $user, ?string $note): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        if ($org->review_requested_at === null) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, ['publish' => __('m06.publish.not_in_review')]);
        }

        $org->update(['review_requested_at' => null, 'review_requested_by' => null]);
        $this->log($org, $user, 'withdrawn', $note);
        $this->audit->log('org.review_withdrawn', 'M06', $org->getMorphClass(), $org->id, null, ['note' => $note], $user->id, $user->organization_id);

        return $org->fresh();
    }

    /** «إعادة للتعديل» من صاحب الاعتماد مع سبب مكتوب. */
    public function returnForChanges(User $user, string $reason): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        if ($org->review_requested_at === null) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_TRANSITION, ['publish' => __('m06.publish.not_in_review')]);
        }
        if (trim($reason) === '') {
            throw DomainRuleViolation::make(ErrorCode::VALIDATION_FAILED, ['reason' => __('m06.publish.reason_required')], 422);
        }

        $org->update(['review_requested_at' => null, 'review_requested_by' => null]);
        $public = OrganizationPublicProfile::for($org->id);
        $public->fill(['review_returned_at' => now(), 'review_returned_by' => $user->id, 'review_return_reason' => $reason])->save();

        $this->log($org, $user, 'returned', $reason);
        $this->audit->log('org.review_returned', 'M06', $org->getMorphClass(), $org->id, null, ['reason' => $reason], $user->id, $user->organization_id);

        return $org->fresh();
    }

    /** يُستدعى عند الإرسال للمراجعة أو النشر: تنتهي حالة «تحتاج تعديلاً». */
    public static function clearReturn(int $organizationId): void
    {
        OrganizationPublicProfile::where('organization_id', $organizationId)
            ->update(['review_returned_at' => null, 'review_returned_by' => null, 'review_return_reason' => null]);
    }

    private function log(Organization $org, User $user, string $action, ?string $note): void
    {
        OrganizationPublishLog::create([
            'organization_id' => $org->id,
            'action' => $action,
            'rev' => $org->published_rev + 1,
            'note' => $note,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);
    }
}
