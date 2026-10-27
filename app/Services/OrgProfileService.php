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
use App\Models\OrganizationReview;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * M06 — تحرير المحتوى العام (لوحة التصميم ص 29–35). كل تعديل يُكتب في المسودة ويُسجَّل في التدقيق
 * (فيظهر في «تغييرات غير منشورة») ولا يظهر للزائر قبل الاعتماد والنشر.
 * قواعد: نطاق الفروع على كل ما يخص فرعاً؛ المؤسسة لا تغيّر تقييماً ولا تحذف مراجعة؛
 * التعارض في البيانات الأساسية يُعرض للاختيار ولا يُكتب فوق تعديل مستخدم آخر.
 */
class OrgProfileService
{
    public const BASIC_ORG_FIELDS = ['name', 'description', 'about', 'phone', 'email', 'website', 'address'];

    public const BASIC_PUBLIC_FIELDS = ['legal_name', 'city', 'display_languages', 'social_links', 'description_en', 'about_en'];

    public function __construct(private AuditLogService $audit)
    {
    }

    /* ------------------------------------------------------------------ */
    /* البيانات الأساسية (S02)                                               */
    /* ------------------------------------------------------------------ */

    /** القيم الحالية لحقول النموذج (للمقارنة عند الحفظ). */
    public function basicValues(Organization $org): array
    {
        $public = OrganizationPublicProfile::for($org->id);
        $values = [];
        foreach (self::BASIC_ORG_FIELDS as $f) {
            $values[$f] = $org->{$f};
        }
        foreach (self::BASIC_PUBLIC_FIELDS as $f) {
            $values[$f] = $public->{$f};
        }

        return $values;
    }

    /**
     * تعارض التحرير المتزامن: حقول غيّرها غيرك بعد فتحك للنموذج، وقيمتك فيها مختلفة.
     *
     * @return array<string, array{current:mixed, mine:mixed}>
     */
    public function conflicts(Organization $org, array $data, array $original): array
    {
        $current = $this->basicValues($org);
        $out = [];
        foreach ($data as $field => $mine) {
            if (! array_key_exists($field, $original) || ! array_key_exists($field, $current)) {
                continue;
            }
            $now = $current[$field];
            if ($this->norm($now) !== $this->norm($original[$field]) && $this->norm($mine) !== $this->norm($now)) {
                $out[$field] = ['current' => $now, 'mine' => $mine];
            }
        }

        return $out;
    }

    private function norm($v): string
    {
        if (is_array($v)) {
            return json_encode(array_values(array_filter($v, fn ($x) => $x !== null && $x !== '')), JSON_UNESCAPED_UNICODE);
        }

        return trim((string) $v);
    }

    /**
     * حفظ جزئي: يُكتب فقط ما أُرسل من الحقول (الحقول القائمة غير المعروضة في التصميم تبقى كما هي).
     * $original = قيم النموذج لحظة فتحه؛ null يتجاوز فحص التعارض (الـ API بلا نسخة أصلية).
     */
    public function updateBasics(User $user, array $data, ?array $original = null): Organization
    {
        $org = Organization::findOrFail($user->organization_id);

        if ($original !== null && ($conflicts = $this->conflicts($org, $data, $original)) !== []) {
            throw DomainRuleViolation::make(ErrorCode::BUSINESS_CONFLICT, [
                'conflict' => __('m06.basics.conflict_fields', ['fields' => collect(array_keys($conflicts))->map(fn ($f) => OrgDraftService::fieldLabel($f))->implode('، ')]),
            ]);
        }

        if (array_key_exists('social_links', $data)) {
            $data['social_links'] = array_values(array_filter((array) $data['social_links'], fn ($l) => filled($l)));
        }

        $before = $this->basicValues($org);
        $orgPart = array_intersect_key($data, array_flip(self::BASIC_ORG_FIELDS));
        $publicPart = array_intersect_key($data, array_flip(self::BASIC_PUBLIC_FIELDS));

        if ($orgPart !== []) {
            $org->update($orgPart);
        }
        if ($publicPart !== []) {
            OrganizationPublicProfile::for($org->id)->fill($publicPart)->save();
        }

        $after = $this->basicValues($org->fresh());
        $changed = collect($after)->filter(fn ($v, $k) => $this->norm($v) !== $this->norm($before[$k] ?? null))->keys()->all();

        if ($changed !== []) {
            $this->audit->log(
                'org.basics_updated', 'M06', $org->getMorphClass(), $org->id,
                collect($before)->only($changed)->all(), collect($after)->only($changed)->all(),
                $user->id, $user->organization_id,
            );
        }

        return $org->fresh();
    }

    public function setLogo(User $user, UploadedFile $file): OrganizationMedia
    {
        $logo = OrganizationMedia::where('organization_id', $user->organization_id)->where('type', 'logo')->orderBy('id')->first();

        return $logo
            ? $this->replaceMedia($user, $logo, $file)
            : $this->uploadMedia($user, $file, ['type' => 'logo', 'title' => __('m06.basics.logo')]);
    }

    /* ------------------------------------------------------------------ */
    /* الشهادات والاعتمادات                                                  */
    /* ------------------------------------------------------------------ */

    public function addCredential(User $user, array $data): OrganizationCredential
    {
        $credential = OrganizationCredential::create([
            'organization_id' => $user->organization_id,
            'title' => $data['title'],
            'issuer' => $data['issuer'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'proof_url' => $data['proof_url'] ?? null,
            'created_by' => $user->id,
        ]);

        $this->audit->log('org.credential_added', 'M06', $credential->getMorphClass(), $credential->id, null,
            ['title' => $credential->title, 'expires_at' => $credential->expires_at?->format('Y-m-d')], $user->id, $user->organization_id);

        return $credential;
    }

    public function removeCredential(User $user, OrganizationCredential $credential): void
    {
        $this->guardOrg($user, $credential);
        $credential->delete();

        $this->audit->log('org.credential_removed', 'M06', $credential->getMorphClass(), $credential->id, null,
            ['title' => $credential->title], $user->id, $user->organization_id);
    }

    /* ------------------------------------------------------------------ */
    /* الفروع (S03) — الصفحة العامة فقط                                       */
    /* ------------------------------------------------------------------ */

    public function updateBranchPublic(User $user, Branch $branch, array $data): BranchPublicProfile
    {
        $this->guardOrg($user, $branch);
        $this->guardBranch($user, $branch->id);

        if (! empty($data['cover_media_id'])) {
            $cover = OrganizationMedia::where('organization_id', $user->organization_id)->where('type', 'photo')->find($data['cover_media_id']);
            if (! $cover) {
                throw DomainRuleViolation::make(ErrorCode::VALIDATION_FAILED, ['cover_media_id' => __('m06.branches.cover_invalid')], 422);
            }
        }

        $profile = BranchPublicProfile::firstOrNew(['branch_id' => $branch->id], ['organization_id' => $branch->organization_id]);
        $fields = ['public_description', 'public_description_en', 'reception_hours', 'cover_media_id'];
        $old = collect($fields)->mapWithKeys(fn ($f) => [$f => $profile->{$f}])->all();
        $profile->fill(collect($data)->only($fields)->all())->save();
        $new = collect($fields)->mapWithKeys(fn ($f) => [$f => $profile->{$f}])->all();

        if ($old != $new) {
            $this->audit->log('org.branch_public_updated', 'M06', $branch->getMorphClass(), $branch->id, $old, $new, $user->id, $user->organization_id);
        }

        return $profile;
    }

    /* ------------------------------------------------------------------ */
    /* البرامج (S04)                                                        */
    /* ------------------------------------------------------------------ */

    private const PROGRAM_FIELDS = ['name', 'stage', 'curriculum', 'languages', 'admission_status', 'online_application_enabled', 'grades', 'branch_ids', 'description', 'description_en', 'is_active'];

    /** بقية الحقول المقرؤة عند الإنشاء الجديد. */
    private const PROGRAM_CREATE_FIELDS = ['curriculum', 'languages', 'admission_status', 'online_application_enabled', 'grades', 'branch_ids', 'description_en'];

    public function saveProgram(User $user, ?OrganizationProgram $program, array $data): OrganizationProgram
    {
        if ($program) {
            $this->guardOrg($user, $program);
        }
        if (array_key_exists('branch_ids', $data)) {
            $data['branch_ids'] = $this->scopedBranchIds($user, (array) $data['branch_ids'], (array) ($program?->branch_ids ?? []));
        }
        if (array_key_exists('grades', $data)) {
            $data['grades'] = $this->list($data['grades']);
        }

        if (! $program) {
            $program = app(OrgService::class)->createProgram($user, [
                'name' => $data['name'], 'stage' => $data['stage'], 'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'sort' => $data['sort'] ?? (int) OrganizationProgram::where('organization_id', $user->organization_id)->max('sort') + 1,
            ]);
            $program->update(collect($data)->only(self::PROGRAM_CREATE_FIELDS)->all());

            return $program->fresh();
        }

        $old = collect(self::PROGRAM_FIELDS)->mapWithKeys(fn ($f) => [$f => $program->{$f}])->all();
        $program->update(collect($data)->only(self::PROGRAM_FIELDS)->all());
        $new = collect(self::PROGRAM_FIELDS)->mapWithKeys(fn ($f) => [$f => $program->{$f}])->all();

        if ($old != $new) {
            $this->audit->log('org.program_updated', 'M06', $program->getMorphClass(), $program->id,
                array_filter($old, fn ($v, $k) => $new[$k] != $v, ARRAY_FILTER_USE_BOTH),
                array_filter($new, fn ($v, $k) => $old[$k] != $v, ARRAY_FILTER_USE_BOTH),
                $user->id, $user->organization_id);
        }

        return $program->fresh();
    }

    /** ترتيب العرض: يحرك البرنامج خطوة واحدة؛ لا يغيّر أي إعداد تشغيلي. */
    public function moveProgram(User $user, OrganizationProgram $program, string $direction): void
    {
        $this->guardOrg($user, $program);
        $this->move(OrganizationProgram::where('organization_id', $user->organization_id), $program, $direction, 'org.program_reordered', $user);
    }

    public function updateAdmissionPolicy(User $user, ?string $text): void
    {
        $public = OrganizationPublicProfile::for($user->organization_id);
        $old = $public->admission_policy;
        if ((string) $old === (string) $text) {
            return;
        }
        $public->fill(['admission_policy' => $text])->save();

        $this->audit->log('org.admission_policy_updated', 'M06', (new Organization)->getMorphClass(), $user->organization_id,
            ['admission_policy' => $old], ['admission_policy' => $text], $user->id, $user->organization_id);
    }

    /* ------------------------------------------------------------------ */
    /* المرافق والخدمات (S05)                                                */
    /* ------------------------------------------------------------------ */

    private const FACILITY_FIELDS = ['name', 'type', 'kind', 'branch_ids', 'capacity', 'status', 'status_note', 'notes'];

    public function saveFacility(User $user, ?OrganizationFacility $facility, array $data): OrganizationFacility
    {
        if ($facility) {
            $this->guardOrg($user, $facility);
        }
        if (array_key_exists('branch_ids', $data)) {
            $data['branch_ids'] = $this->scopedBranchIds($user, (array) $data['branch_ids'], (array) ($facility?->branch_ids ?? []));
        }
        if (($data['status'] ?? null) !== 'active') {
            $data['status_note'] = null;
        }

        if (! $facility) {
            $facility = app(OrgService::class)->createFacility($user, [
                'name' => $data['name'], 'type' => $data['type'], 'capacity' => $data['capacity'] ?? null,
                'status' => $data['status'], 'notes' => $data['notes'] ?? null,
            ]);
            $facility->update(collect($data)->only(['kind', 'branch_ids', 'status_note'])->all()
                + ['sort' => (int) OrganizationFacility::where('organization_id', $user->organization_id)->max('sort') + 1]);

            return $facility->fresh();
        }

        $old = collect(self::FACILITY_FIELDS)->mapWithKeys(fn ($f) => [$f => $facility->{$f}])->all();
        $facility->update(collect($data)->only(self::FACILITY_FIELDS)->all());
        $new = collect(self::FACILITY_FIELDS)->mapWithKeys(fn ($f) => [$f => $facility->{$f}])->all();

        if ($old != $new) {
            $this->audit->log('org.facility_updated', 'M06', $facility->getMorphClass(), $facility->id,
                array_filter($old, fn ($v, $k) => $new[$k] != $v, ARRAY_FILTER_USE_BOTH),
                array_filter($new, fn ($v, $k) => $old[$k] != $v, ARRAY_FILTER_USE_BOTH),
                $user->id, $user->organization_id);
        }

        return $facility->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط (S06)                                                        */
    /* ------------------------------------------------------------------ */

    public static function mediaTypeFor(UploadedFile $file): string
    {
        return str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'photo';
    }

    public function uploadMedia(User $user, UploadedFile $file, array $data): OrganizationMedia
    {
        $stored = $this->store($user, $file);
        $type = $data['type'] ?? self::mediaTypeFor($file);

        $media = OrganizationMedia::create([
            'organization_id' => $user->organization_id,
            'title' => $data['title'] ?? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'alt_text' => $data['alt_text'] ?? null,
            'type' => $type,
            'is_featured' => false,
            'sort' => (int) OrganizationMedia::where('organization_id', $user->organization_id)->max('sort') + 1,
        ] + $stored);

        $this->audit->log('org.media_created', 'M06', $media->getMorphClass(), $media->id, null,
            ['title' => $media->title ?? $media->type, 'type' => $media->type, 'uploaded' => true], $user->id, $user->organization_id);

        return $media;
    }

    /** استبدال الملف مع إبقاء موضعه ووصفه؛ الملف السابق يبقى في التخزين لأن إصداراً منشوراً قد يشير إليه. */
    public function replaceMedia(User $user, OrganizationMedia $media, UploadedFile $file): OrganizationMedia
    {
        $this->guardOrg($user, $media);
        $old = ['url' => $media->url];
        $media->update($this->store($user, $file));

        $this->audit->log('org.media_replaced', 'M06', $media->getMorphClass(), $media->id, $old,
            ['url' => $media->url, 'title' => $media->title], $user->id, $user->organization_id);

        return $media->fresh();
    }

    public function updateMediaMeta(User $user, OrganizationMedia $media, array $data): OrganizationMedia
    {
        $this->guardOrg($user, $media);
        $old = $media->only(['title', 'alt_text']);
        $media->update(collect($data)->only(['title', 'alt_text'])->all());
        $new = $media->only(['title', 'alt_text']);

        if ($old != $new) {
            $this->audit->log('org.media_updated', 'M06', $media->getMorphClass(), $media->id, $old, $new, $user->id, $user->organization_id);
        }

        return $media->fresh();
    }

    /** «تحديد صورة الغلاف»: صورة واحدة فقط مميزة للمؤسسة. */
    public function setCover(User $user, OrganizationMedia $media): OrganizationMedia
    {
        $this->guardOrg($user, $media);
        if ($media->type !== 'photo') {
            throw DomainRuleViolation::make(ErrorCode::VALIDATION_FAILED, ['media' => __('m06.media.cover_photo_only')], 422);
        }
        if ($media->is_featured) {
            return $media;
        }

        OrganizationMedia::where('organization_id', $user->organization_id)->where('is_featured', true)->update(['is_featured' => false]);
        $media->update(['is_featured' => true]);

        $this->audit->log('org.media_cover_set', 'M06', $media->getMorphClass(), $media->id, null, ['title' => $media->title], $user->id, $user->organization_id);

        return $media->fresh();
    }

    public function moveMedia(User $user, OrganizationMedia $media, string $direction): void
    {
        $this->guardOrg($user, $media);
        $this->move(OrganizationMedia::where('organization_id', $user->organization_id), $media, $direction, 'org.media_reordered', $user);
    }

    private function store(User $user, UploadedFile $file): array
    {
        $disk = config('m06.media.disk', 'public');
        $path = $file->store('org-media/'.$user->organization_id, $disk);

        return [
            'file_path' => $path,
            'url' => Storage::disk($disk)->url($path),
            'mime' => $file->getMimeType(),
            'size_kb' => (int) ceil($file->getSize() / 1024),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات (S08)                                                      */
    /* ------------------------------------------------------------------ */

    /** الرد العام باسم المؤسسة (إضافة أو تعديل). لا يمس التقييم ولا نص ولي الأمر. */
    public function replyReview(User $user, OrganizationReview $review, string $text): OrganizationReview
    {
        $this->guardReview($user, $review);
        $old = $review->reply_text;
        $review->update(['reply_text' => $text, 'replied_at' => now(), 'replied_by' => $user->id]);

        $this->audit->log($old === null ? 'org.review_replied' : 'org.review_reply_edited', 'M06', $review->getMorphClass(), $review->id,
            ['reply' => $old], ['reply' => $text], $user->id, $user->organization_id);

        return $review->fresh();
    }

    /** «طلب مراجعة محتوى مخالف»: يُرفع لطرف الإشراف بسبب مكتوب؛ لا إخفاء ولا حذف من طرف المؤسسة. */
    public function flagReview(User $user, OrganizationReview $review, string $reason): OrganizationReview
    {
        $this->guardReview($user, $review);
        if ($review->flagged_at !== null) {
            throw DomainRuleViolation::make(ErrorCode::IMMUTABLE_STATE, ['flag' => __('m06.reviews.already_flagged')]);
        }

        $review->update(['flag_reason' => $reason, 'flagged_at' => now(), 'flagged_by' => $user->id]);
        $this->audit->log('org.review_flagged', 'M06', $review->getMorphClass(), $review->id, null, ['reason' => $reason], $user->id, $user->organization_id);

        return $review->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* أدوات                                                                */
    /* ------------------------------------------------------------------ */

    private function move($query, $model, string $direction, string $action, User $user): void
    {
        $rows = (clone $query)->orderBy('sort')->orderBy('id')->get();
        $ids = $rows->pluck('id')->values()->all();
        $i = array_search($model->id, $ids, true);
        $j = $direction === 'up' ? $i - 1 : $i + 1;
        if ($i === false || $j < 0 || $j >= count($ids)) {
            return;
        }
        [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
        foreach ($ids as $pos => $id) {
            $rows->firstWhere('id', $id)->update(['sort' => $pos + 1]);
        }

        $this->audit->log($action, 'M06', $model->getMorphClass(), $model->id, ['position' => $i + 1], ['position' => $j + 1], $user->id, $user->organization_id);
    }

    /**
     * فروع العنصر: من فروع المؤسسة فقط؛ صاحب النطاق المقيد يحدد داخل نطاقه، وما كان خارج نطاقه يبقى كما هو.
     */
    private function scopedBranchIds(User $user, array $requested, array $existing): array
    {
        $orgBranches = Branch::where('organization_id', $user->organization_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $requested = array_values(array_unique(array_map('intval', $requested)));

        if (array_diff($requested, $orgBranches) !== []) {
            throw DomainRuleViolation::make(ErrorCode::VALIDATION_FAILED, ['branch_ids' => __('m06.branch_not_in_org')], 422);
        }

        $scope = OrgInsightService::scopeIds($user);
        if ($scope === null) {
            return $requested;
        }
        if (array_diff($requested, $scope, array_map('intval', $existing)) !== []) {
            throw DomainRuleViolation::make(ErrorCode::BRANCH_OUT_OF_SCOPE, ['branch_ids' => __('m06.branch_out_of_scope')], 403);
        }
        $kept = array_values(array_diff(array_map('intval', $existing), $scope));

        return array_values(array_unique([...array_values(array_intersect($requested, $scope)), ...$kept]));
    }

    private function list($value): array
    {
        $items = is_array($value) ? $value : preg_split('/[،,\n]+/u', (string) $value);

        return array_values(array_filter(array_map(fn ($v) => trim((string) $v), $items), fn ($v) => $v !== ''));
    }

    private function guardOrg(User $user, $model): void
    {
        if ((int) $model->organization_id !== (int) $user->organization_id) {
            throw \App\Exceptions\ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => $model->getMorphClass()]);
        }
    }

    private function guardBranch(User $user, int $branchId): void
    {
        if (! OrgInsightService::inScope($user, $branchId)) {
            throw DomainRuleViolation::make(ErrorCode::BRANCH_OUT_OF_SCOPE, ['branch' => __('m06.branch_out_of_scope')], 403);
        }
    }

    /** مراجعة فرعٍ خارج النطاق، أو مراجعة عامة لمستخدم مقيد بفروع: لا إجراء. */
    private function guardReview(User $user, OrganizationReview $review): void
    {
        $this->guardOrg($user, $review);
        $scope = OrgInsightService::scopeIds($user);
        if ($scope !== null && ($review->branch_id === null || ! in_array((int) $review->branch_id, $scope, true))) {
            throw DomainRuleViolation::make(ErrorCode::BRANCH_OUT_OF_SCOPE, ['review' => __('m06.branch_out_of_scope')], 403);
        }
    }
}
