<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\OrgProfileController as WebRules;
use App\Http\Resources\OrganizationFacilityResource;
use App\Http\Resources\OrganizationMediaResource;
use App\Http\Resources\OrganizationProgramResource;
use App\Http\Resources\OrganizationPublishLogResource;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\OrganizationReviewResource;
use App\Models\Branch;
use App\Models\BranchPublicProfile;
use App\Models\Organization;
use App\Models\OrganizationCredential;
use App\Models\OrganizationFacility;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublicProfile;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Services\OrgDraftService;
use App\Services\OrgInsightService;
use App\Services\OrgProfileService;
use App\Services\OrgService;
use App\Services\OrgVersionService;
use App\Services\PermissionScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M06 (لوحة التصميم ص 28–37) — مرآة /api/v1 لإجراءات الويب الجديدة في OrgProfileController.
 * القواعد نفسها في الخدمات؛ هنا البوابة (record/export/publish) والتحقق والغلاف.
 */
class OrgProfileController extends ApiController
{
    public function __construct(
        private readonly OrgProfileService $profile,
        private readonly OrgVersionService $versions,
        private readonly OrgInsightService $insight,
    ) {
    }

    private function org(Request $request): Organization
    {
        return Organization::findOrFail($this->organizationId($request));
    }

    private function find(Request $request, string $model, int $id, string $type): object
    {
        $record = $this->orgScopedQuery($request, $model)->find($id);
        $this->authorizeRecord($request, $record, 'M06', $type);

        return $record;
    }

    /* ------------------------------------------------------------------ */
    /* S01 نظرة عامة                                                        */
    /* ------------------------------------------------------------------ */

    /** GET /organization/overview-summary — اكتمال موزون، حالة النشر، التغييرات، الشهادات القريبة من الانتهاء. */
    public function overview(Request $request): JsonResponse
    {
        $org = $this->org($request);
        $changes = app(OrgDraftService::class)->changes($org);
        $items = $this->insight->completenessItems($org);
        $last = $this->insight->lastPublishedLog($org);

        return ApiEnvelope::item([
            'score' => $this->insight->score($items),
            'items' => $items->map(fn ($i) => collect($i)->except('sub')->all())->values(),
            'publish_state' => $this->insight->publishState($org, $changes),
            'published_rev' => (int) $org->published_rev,
            'published_at' => $last?->created_at?->toIso8601String(),
            'pending_changes' => $changes->map(fn ($c) => ['key' => $c['key'], 'label' => $c['label'], 'area' => $c['area'], 'at' => $c['at']?->toIso8601String(), 'by' => $c['by']])->values(),
            'credentials_needing_review' => $this->insight->credentialsNeedingReview($org)->map(fn ($c) => [
                'id' => (int) $c->id, 'title' => $c->title, 'expires_at' => $c->expires_at?->format('Y-m-d'),
            ])->values(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* S02 البيانات الأساسية                                                 */
    /* ------------------------------------------------------------------ */

    public function showBasics(Request $request): JsonResponse
    {
        return ApiEnvelope::item($this->profile->basicValues($this->org($request)));
    }

    /**
     * PATCH /organization/basics — حفظ جزئي (ما يُرسل فقط). original اختياري: إن أُرسل (قيم العميل لحظة القراءة)
     * يُرفض الحفظ بـ 409 عند تعارض مع تعديل مستخدم آخر بدل الكتابة فوقه.
     */
    public function updateBasics(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'display_languages' => ['sometimes', 'required', Rule::in(config('m06.display_languages'))],
            'about' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'website' => ['sometimes', 'nullable', 'string', 'max:160'],
            'social_links' => ['sometimes', 'nullable', 'array', 'max:6'],
            'social_links.*' => ['nullable', 'url', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'original' => ['sometimes', 'array'],
        ]);

        $original = $data['original'] ?? null;
        unset($data['original']);

        $org = $this->profile->updateBasics($request->user(), $data, $original);

        return ApiEnvelope::item($this->profile->basicValues($org), ['partial' => true]);
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $data = $request->validate([
            'logo' => ['required', 'file', 'mimes:'.implode(',', config('m06.media.logo_mimes')), 'max:'.(int) config('m06.media.max_image_kb')],
        ]);

        return ApiEnvelope::item(OrganizationMediaResource::make($this->profile->setLogo($request->user(), $data['logo'])));
    }

    public function credentials(Request $request): JsonResponse
    {
        return ApiEnvelope::item(OrganizationCredential::where('organization_id', $this->organizationId($request))->orderBy('expires_at')->get()
            ->map(fn ($c) => $this->credential($c))->values());
    }

    public function storeCredential(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'issuer' => ['nullable', 'string', 'max:160'],
            'expires_at' => ['nullable', 'date'],
            'proof_url' => ['nullable', 'url', 'max:255'],
        ]);

        return ApiEnvelope::created($this->credential($this->profile->addCredential($request->user(), $data)));
    }

    public function destroyCredential(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $credential = $this->find($request, OrganizationCredential::class, $id, 'credential');
        $this->profile->removeCredential($request->user(), $credential);

        return ApiEnvelope::item(['id' => $id], ['deleted' => true]);
    }

    private function credential(OrganizationCredential $c): array
    {
        return [
            'id' => (int) $c->id, 'title' => $c->title, 'issuer' => $c->issuer, 'expires_at' => $c->expires_at?->format('Y-m-d'),
            'proof_url' => $c->proof_url, 'verified' => $c->verified_at !== null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* S03 الفروع                                                           */
    /* ------------------------------------------------------------------ */

    public function showBranchPublic(Request $request, int $id): JsonResponse
    {
        $branch = $this->find($request, Branch::class, $id, 'branch');

        return ApiEnvelope::item($this->branchPublic($branch, BranchPublicProfile::where('branch_id', $branch->id)->first()));
    }

    public function updateBranchPublic(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $branch = $this->find($request, Branch::class, $id, 'branch');
        $data = $request->validate([
            'public_description' => ['nullable', 'string', 'max:2000'],
            'public_description_en' => ['nullable', 'string', 'max:2000'],
            'reception_hours' => ['nullable', 'string', 'max:160'],
            'cover_media_id' => ['nullable', 'integer'],
        ]);

        return ApiEnvelope::item($this->branchPublic($branch, $this->profile->updateBranchPublic($request->user(), $branch, $data)));
    }

    private function branchPublic(Branch $branch, ?BranchPublicProfile $p): array
    {
        return [
            'branch_id' => (int) $branch->id,
            'name' => $branch->name,
            'is_active' => (bool) $branch->is_active,
            'public_description' => $p?->public_description,
            'public_description_en' => $p?->public_description_en,
            'reception_hours' => $p?->reception_hours,
            'cover_media_id' => $p?->cover_media_id !== null ? (int) $p->cover_media_id : null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* S04 البرامج                                                          */
    /* ------------------------------------------------------------------ */

    public function updateProgramDetails(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $program = $this->find($request, OrganizationProgram::class, $id, 'program');
        $rules = collect(WebRules::programRules())->map(fn ($r, $k) => str_contains($k, '.') ? $r : ['sometimes', ...$r])->all();
        $rules['grades'] = ['sometimes', 'nullable', 'array', 'max:30'];
        $rules['grades.*'] = ['string', 'max:60'];
        $data = $request->validate($rules);

        return ApiEnvelope::item(OrganizationProgramResource::make($this->profile->saveProgram($request->user(), $program, $data)));
    }

    public function moveProgram(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $program = $this->find($request, OrganizationProgram::class, $id, 'program');
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->profile->moveProgram($request->user(), $program, $data['direction']);

        return ApiEnvelope::item(OrganizationProgramResource::make($program->fresh()));
    }

    public function updateAdmissionPolicy(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $data = $request->validate(['admission_policy' => ['present', 'nullable', 'string', 'max:4000']]);
        $this->profile->updateAdmissionPolicy($request->user(), $data['admission_policy']);

        return ApiEnvelope::item(['admission_policy' => OrganizationPublicProfile::for($this->organizationId($request))->admission_policy]);
    }

    /* ------------------------------------------------------------------ */
    /* S05 المرافق والخدمات                                                  */
    /* ------------------------------------------------------------------ */

    public function updateFacilityDetails(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $facility = $this->find($request, OrganizationFacility::class, $id, 'facility');
        $rules = collect(WebRules::facilityRules())->map(fn ($r, $k) => str_contains($k, '.') ? $r : ['sometimes', ...$r])->all();
        $data = $request->validate($rules);
        $data['status'] = $data['status'] ?? $facility->status;

        return ApiEnvelope::item(OrganizationFacilityResource::make($this->profile->saveFacility($request->user(), $facility, $data)));
    }

    /* ------------------------------------------------------------------ */
    /* S06 الوسائط                                                          */
    /* ------------------------------------------------------------------ */

    public function uploadMedia(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $data = $request->validate([
            'file' => WebRules::mediaFileRule(),
            'title' => ['nullable', 'string', 'max:160'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);
        $media = $this->profile->uploadMedia($request->user(), $data['file'], $data);

        return ApiEnvelope::created(OrganizationMediaResource::make($media), route('api.v1.organization.media.show', ['id' => $media->id]));
    }

    public function replaceMedia(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $media = $this->find($request, OrganizationMedia::class, $id, 'media');
        $data = $request->validate(['file' => WebRules::mediaFileRule()]);

        return ApiEnvelope::item(OrganizationMediaResource::make($this->profile->replaceMedia($request->user(), $media, $data['file'])));
    }

    public function updateMediaMeta(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $media = $this->find($request, OrganizationMedia::class, $id, 'media');
        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return ApiEnvelope::item(OrganizationMediaResource::make($this->profile->updateMediaMeta($request->user(), $media, $data)));
    }

    public function setCover(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $media = $this->find($request, OrganizationMedia::class, $id, 'media');

        return ApiEnvelope::item(OrganizationMediaResource::make($this->profile->setCover($request->user(), $media)));
    }

    public function moveMedia(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $media = $this->find($request, OrganizationMedia::class, $id, 'media');
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);
        $this->profile->moveMedia($request->user(), $media, $data['direction']);

        return ApiEnvelope::item(OrganizationMediaResource::make($media->fresh()));
    }

    /* ------------------------------------------------------------------ */
    /* S08 المراجعات                                                        */
    /* ------------------------------------------------------------------ */

    public function replyReview(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $review = $this->find($request, OrganizationReview::class, $id, 'review');
        $data = $request->validate(['reply' => ['required', 'string', 'max:2000']]);

        return ApiEnvelope::item(OrganizationReviewResource::make($this->profile->replyReview($request->user(), $review, $data['reply'])));
    }

    public function flagReview(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $review = $this->find($request, OrganizationReview::class, $id, 'review');
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return ApiEnvelope::item(OrganizationReviewResource::make($this->profile->flagReview($request->user(), $review, $data['reason'])));
    }

    /* ------------------------------------------------------------------ */
    /* S09 المتابعون — مجمع فقط                                               */
    /* ------------------------------------------------------------------ */

    public function followerInsights(Request $request): JsonResponse
    {
        $i = $this->insight->followerInsights($this->org($request), $request->user());

        return ApiEnvelope::item([
            'total' => $i['total'],
            'recent' => $i['recent'],
            'recent_days' => $i['recent_days'],
            'series' => collect($i['series'])->map(fn ($p) => ['month' => $p['month']->format('Y-m'), 'count' => $p['count']])->values(),
            'stages' => $i['stages']->values(),
            'branches' => $i['branches']->values(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* S07/S10 المراجعة والإصدارات                                            */
    /* ------------------------------------------------------------------ */

    public function withdrawReview(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M06');

        return ApiEnvelope::item(OrganizationResource::make($this->versions->withdrawReview($request->user(), $request->validate(['note' => ['nullable', 'string', 'max:1000']])['note'] ?? null)), ['action' => 'withdrawn']);
    }

    public function returnReview(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm06.publish', 'M06');
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return ApiEnvelope::item(OrganizationResource::make($this->versions->returnForChanges($request->user(), $data['reason'])), ['action' => 'returned']);
    }

    public function versions(Request $request): JsonResponse
    {
        return ApiEnvelope::item(OrganizationPublishLogResource::collection(
            $this->orgScopedQuery($request, OrganizationPublishLog::class)->where('action', 'published')->with('author')->latest('id')->get(),
        )->resolve($request));
    }

    public function showVersion(Request $request, int $id): JsonResponse
    {
        $log = $this->version($request, $id);

        return ApiEnvelope::item(OrganizationPublishLogResource::make($log->load('author'))->resolve($request) + ['snapshot' => $log->snapshot]);
    }

    /** GET /organization/versions/{id}/compare?with={id} — بلا with: مقارنة مع المسودة الحالية. */
    public function compareVersion(Request $request, int $id): JsonResponse
    {
        $log = $this->version($request, $id);
        $data = $request->validate(['with' => ['nullable', 'integer']]);
        $with = isset($data['with']) ? $this->version($request, (int) $data['with']) : null;

        return ApiEnvelope::item([
            'from_rev' => (int) $log->rev,
            'to' => $with ? ['rev' => (int) $with->rev] : 'draft',
            'differences' => $this->versions->diff((array) $log->snapshot, $with ? (array) $with->snapshot : $this->versions->capture($this->org($request))),
        ]);
    }

    public function restoreVersion(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M06');
        $log = $this->version($request, $id);

        return ApiEnvelope::item(OrganizationResource::make($this->versions->restore($request->user(), $log)), ['action' => 'restored', 'source_rev' => (int) $log->rev]);
    }

    private function version(Request $request, int $id): OrganizationPublishLog
    {
        $log = $this->orgScopedQuery($request, OrganizationPublishLog::class)->where('action', 'published')->find($id);
        $this->authorizeRecord($request, $log, 'M06', 'version');

        return $log;
    }
}
