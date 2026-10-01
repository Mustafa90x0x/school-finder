<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Models\User;

/**
 * ملف المؤسسة M06 — البيانات الأساسية، الفروع، البرامج، المرافق، الوسائط،
 * المعاينة والنشر، المراجعات، المتابعون، سجل النشر.
 * قواعد المرجع: النشر/سحب النشر أثر رسمي يُقيَّد في سجل النشر والتدقيق؛
 * «ما يُنشر لا يُحذف» تبقى الخطوات ثابتة بعد التشغيل.
 */
class OrgService
{
    public function __construct(private AuditLogService $audit)
    {
    }

    /* ------------------------------------------------------------------ */
    /* الجاهزية                                                             */
    /* ------------------------------------------------------------------ */

    /** الحقول المطلوبة قبل النشر، مع سبب غياب كل حقل. */
    public function completeness(Organization $org): array
    {
        $missing = [];

        foreach (config('schoolfinder.org.publish.required_fields', []) as $field) {
            if (blank($org->{$field})) {
                $missing[$field] = __("messages.org.field_{$field}");
            }
        }

        if ($org->branches()->where('is_active', true)->count() === 0) {
            $missing['branch'] = __('messages.org.required_active_branch');
        }

        if ($org->programs()->where('is_active', true)->count() === 0) {
            $missing['program'] = __('messages.org.required_active_program');
        }

        return $missing;
    }

    public function completenessPercent(Organization $org): int
    {
        $fields = config('schoolfinder.org.publish.required_fields', []);
        $filled = collect($fields)->filter(fn ($f) => ! blank($org->{$f}))->count();

        $total = count($fields);
        $extra = [
            'branch' => $org->branches()->where('is_active', true)->count() > 0,
            'program' => $org->programs()->where('is_active', true)->count() > 0,
        ];

        $percent = (int) round((($filled + collect($extra)->filter()->count()) / ($total + 2)) * 100);

        return min(100, $percent);
    }

    /* ------------------------------------------------------------------ */
    /* البيانات الأساسية                                                     */
    /* ------------------------------------------------------------------ */

    public function updateProfile(User $user, array $data): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        $old = $org->only([
            'name', 'tagline', 'about', 'description', 'license_no', 'founded_year', 'accreditation',
            'address', 'website', 'phone', 'email',
        ]);

        $org->update([
            'name' => $data['name'],
            'tagline' => $data['tagline'] ?? null,
            'about' => $data['about'] ?? null,
            'description' => $data['description'] ?? null,
            'license_no' => $data['license_no'] ?? null,
            'founded_year' => $data['founded_year'] ?? null,
            'accreditation' => $data['accreditation'] ?? null,
            'address' => $data['address'] ?? null,
            'website' => $data['website'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
        ]);

        $this->audit->log(
            'org.profile_updated',
            'M06',
            $org->getMorphClass(),
            $org->id,
            $old,
            $org->only(array_keys($old)),
            $user->id,
            $user->organization_id,
        );

        return $org->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الفروع                                                               */
    /* ------------------------------------------------------------------ */

    public function createBranch(User $user, array $data): Branch
    {
        $branch = Branch::create([
            'organization_id' => $user->organization_id,
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);

        $this->audit->log(
            'org.branch_created',
            'M06',
            $branch->getMorphClass(),
            $branch->id,
            null,
            ['name' => $branch->name, 'code' => $branch->code],
            $user->id,
            $user->organization_id,
        );

        return $branch;
    }

    public function toggleBranch(User $user, Branch $branch): Branch
    {
        $this->guardScope($user, $branch);

        $old = (bool) $branch->is_active;
        $branch->update(['is_active' => ! $old]);

        $this->audit->log(
            'org.branch_toggled',
            'M06',
            $branch->getMorphClass(),
            $branch->id,
            ['is_active' => $old],
            ['is_active' => ! $old],
            $user->id,
            $user->organization_id,
        );

        return $branch->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* البرامج التعليمية                                                       */
    /* ------------------------------------------------------------------ */

    public function createProgram(User $user, array $data): OrganizationProgram
    {
        $program = OrganizationProgram::create([
            'organization_id' => $user->organization_id,
            'name' => $data['name'],
            'stage' => $data['stage'],
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);

        $this->audit->log(
            'org.program_created',
            'M06',
            $program->getMorphClass(),
            $program->id,
            null,
            ['name' => $program->name, 'stage' => $program->stage],
            $user->id,
            $user->organization_id,
        );

        return $program;
    }

    public function toggleProgram(User $user, OrganizationProgram $program): OrganizationProgram
    {
        $this->guardScope($user, $program);

        $old = (bool) $program->is_active;
        $program->update(['is_active' => ! $old]);

        $this->audit->log(
            'org.program_toggled',
            'M06',
            $program->getMorphClass(),
            $program->id,
            ['is_active' => $old],
            ['is_active' => ! $old],
            $user->id,
            $user->organization_id,
        );

        return $program->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* المرافق                                                               */
    /* ------------------------------------------------------------------ */

    public function createFacility(User $user, array $data): OrganizationFacility
    {
        $facility = OrganizationFacility::create([
            'organization_id' => $user->organization_id,
            'name' => $data['name'],
            'type' => $data['type'],
            'capacity' => $data['capacity'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ]);

        $this->audit->log(
            'org.facility_created',
            'M06',
            $facility->getMorphClass(),
            $facility->id,
            null,
            ['name' => $facility->name, 'type' => $facility->type],
            $user->id,
            $user->organization_id,
        );

        return $facility;
    }

    public function toggleFacility(User $user, OrganizationFacility $facility): OrganizationFacility
    {
        $this->guardScope($user, $facility);

        $old = $facility->status;
        $to = $old === 'active' ? 'maintenance' : 'active';
        $facility->update(['status' => $to]);

        $this->audit->log(
            'org.facility_toggled',
            'M06',
            $facility->getMorphClass(),
            $facility->id,
            ['status' => $old],
            ['status' => $to],
            $user->id,
            $user->organization_id,
        );

        return $facility->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط                                                               */
    /* ------------------------------------------------------------------ */

    public function addMedia(User $user, array $data): OrganizationMedia
    {
        if (! empty($data['is_featured'])) {
            OrganizationMedia::where('organization_id', $user->organization_id)
                ->where('is_featured', true)
                ->update(['is_featured' => false]);
        }

        $media = OrganizationMedia::create([
            'organization_id' => $user->organization_id,
            'title' => $data['title'] ?? null,
            'type' => $data['type'],
            'url' => $data['url'],
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'sort' => (int) ($data['sort'] ?? 0),
        ]);

        $this->audit->log(
            'org.media_created',
            'M06',
            $media->getMorphClass(),
            $media->id,
            null,
            ['title' => $media->title ?? $media->type, 'type' => $media->type],
            $user->id,
            $user->organization_id,
        );

        return $media;
    }

    public function removeMedia(User $user, OrganizationMedia $media): void
    {
        $this->guardScope($user, $media);

        $media->delete();

        $this->audit->log(
            'org.media_removed',
            'M06',
            $media->getMorphClass(),
            $media->id,
            null,
            ['title' => $media->title ?? $media->type],
            $user->id,
            $user->organization_id,
        );
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات                                                             */
    /* ------------------------------------------------------------------ */

    public function createReview(User $user, array $data): OrganizationReview
    {
        $review = OrganizationReview::create([
            'organization_id' => $user->organization_id,
            'reviewer_name' => $data['reviewer_name'],
            'rating' => (int) $data['rating'],
            'comment' => $data['comment'] ?? null,
            'status' => $data['status'] ?? 'pending',
        ]);

        $this->audit->log(
            'org.review_created',
            'M06',
            $review->getMorphClass(),
            $review->id,
            null,
            ['reviewer' => $review->reviewer_name, 'rating' => $review->rating],
            $user->id,
            $user->organization_id,
        );

        return $review;
    }

    public function moderateReview(User $user, OrganizationReview $review, string $status): OrganizationReview
    {
        $this->guardScope($user, $review);

        if ($review->status === $status) {
            return $review;
        }

        $old = $review->status;
        $review->update([
            'status' => $status,
            'reviewed_by' => $user->id,
            'reviewed_at' => now(),
        ]);

        $this->audit->log(
            'org.review_status',
            'M06',
            $review->getMorphClass(),
            $review->id,
            ['status' => $old],
            ['status' => $status],
            $user->id,
            $user->organization_id,
        );

        return $review->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون                                                             */
    /* ------------------------------------------------------------------ */

    public function addFollower(User $user, array $data): OrganizationFollower
    {
        $follower = OrganizationFollower::create([
            'organization_id' => $user->organization_id,
            'name' => $data['name'],
            'contact' => $data['contact'],
            'source' => $data['source'] ?? 'other',
            'followed_at' => now(),
        ]);

        $this->audit->log(
            'org.follower_created',
            'M06',
            $follower->getMorphClass(),
            $follower->id,
            null,
            ['name' => $follower->name, 'source' => $follower->source],
            $user->id,
            $user->organization_id,
        );

        return $follower;
    }

    public function removeFollower(User $user, OrganizationFollower $follower): void
    {
        $this->guardScope($user, $follower);

        $follower->delete();

        $this->audit->log(
            'org.follower_removed',
            'M06',
            $follower->getMorphClass(),
            $follower->id,
            null,
            ['name' => $follower->name],
            $user->id,
            $user->organization_id,
        );
    }

    /* ------------------------------------------------------------------ */
    /* النشر                                                                */
    /* ------------------------------------------------------------------ */

    /** النشر أثر رسمي: يتطلب اكتمال البيانات، ويزيد رقم النسخة ويسجّل في سجل النشر والتدقيق. */
    public function publish(User $user, ?string $note): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        $missing = $this->completeness($org);
        if ($missing !== []) {
            // DomainRuleViolation لا ValidationException صرفة: نقص
            // الجاهزية تعارض حالة مع بيانات المؤسسة، لا خطأ في
            // جسم الطلب. البديلplain يجعل الـ API يردّ 422 فيخلط
            // العميل بين "صحّح payload" و"أكمل بياناتك ثم أعد".
            // الاستثناء يرث ValidationException فيبقى catch الويب
            // على back()->withErrors() كما هو بلا تغيير سلوكي.
            throw DomainRuleViolation::make(ErrorCode::ORG_NOT_READY_TO_PUBLISH, [
                'publish' => __('messages.org.publish_incomplete') . ' — ' . implode('، ', array_values($missing)),
            ]);
        }

        $rev = $org->published_rev + 1;

        $org->update([
            'is_published' => true,
            'published_at' => now(),
            'published_rev' => $rev,
        ]);

        OrganizationPublishLog::create([
            'organization_id' => $org->id,
            'action' => 'published',
            'rev' => $rev,
            'note' => $note,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        $this->audit->log(
            'org.published',
            'M06',
            $org->getMorphClass(),
            $org->id,
            ['is_published' => false],
            ['is_published' => true, 'rev' => $rev],
            $user->id,
            $user->organization_id,
        );

        return $org->fresh();
    }

    public function unpublish(User $user, ?string $note): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        if (! $org->is_published) {
            // تعارض حالة أيضاً: المؤسسة غير منشورة أصلاً، فطلب
            // السحب لا معنى له. نفس سبب publish فوق.
            throw DomainRuleViolation::make(ErrorCode::IMMUTABLE_STATE, [
                'publish' => __('messages.org.not_published'),
            ]);
        }

        $org->update(['is_published' => false]);

        OrganizationPublishLog::create([
            'organization_id' => $org->id,
            'action' => 'unpublished',
            'rev' => $org->published_rev,
            'note' => $note,
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        $this->audit->log(
            'org.unpublished',
            'M06',
            $org->getMorphClass(),
            $org->id,
            ['is_published' => true],
            ['is_published' => false],
            $user->id,
            $user->organization_id,
        );

        return $org->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* إعدادات المرجع                                                         */
    /* ------------------------------------------------------------------ */

    public static function stages(): array
    {
        return array_keys(config('schoolfinder.org.stages', []));
    }

    public static function facilityTypes(): array
    {
        return config('schoolfinder.org.facility_types', []);
    }

    public static function facilityStatuses(): array
    {
        return config('schoolfinder.org.facility_statuses', []);
    }

    public static function mediaTypes(): array
    {
        return config('schoolfinder.org.media_types', []);
    }

    public static function reviewStatuses(): array
    {
        return config('schoolfinder.org.review_statuses', []);
    }

    public static function followerSources(): array
    {
        return config('schoolfinder.org.follower_sources', []);
    }

    /* ------------------------------------------------------------------ */
    /* أدوات مساعدة                                                          */
    /* ------------------------------------------------------------------ */

    private function guardScope(User $user, $model): void
    {
        if ($model->organization_id !== $user->organization_id) {
            // 404 لا 403: السجل لا وجود له من منظور المستدعي. يتحقق
            // المتحكم أيضاً عبر authorizeRecord قبل الوصول إلى هنا،
            // فبلوغ هذه الحالة يعني برمجة خاطئة لا طلباً.
            throw ApiException::notFound(ErrorCode::NOT_FOUND, [
                'resource' => $model->getMorphClass(),
            ]);
        }
    }
}