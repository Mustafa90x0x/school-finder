<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationReview;
use App\Services\OrgService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class OrgController extends Controller
{
    public function __construct(private OrgService $org)
    {
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M06',
            'requiredPermission' => 'm06.record',
            'record' => true,
        ], 403);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (10 تبويبات)                                                 */
    /* ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;

        $tabs = ['overview', 'basic', 'branches', 'programs', 'facilities', 'media', 'publish', 'reviews', 'followers', 'publishlog'];
        $tab = $request->query('tab', 'overview');
        $tab = in_array($tab, $tabs, true) ? $tab : 'overview';

        $org = \App\Models\Organization::findOrFail($orgId);

        $branches = Branch::where('organization_id', $orgId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $programs = OrganizationProgram::where('organization_id', $orgId)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $facilities = OrganizationFacility::where('organization_id', $orgId)
            ->orderByDesc('id')
            ->get();

        $media = OrganizationMedia::where('organization_id', $orgId)
            ->orderBy('is_featured', 'desc')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        $statusFilter = $request->query('status');

        $reviews = OrganizationReview::where('organization_id', $orgId)
            ->when($statusFilter && in_array($statusFilter, array_keys(OrgService::reviewStatuses()), true), fn ($q) => $q->where('status', $statusFilter))
            ->with('reviewer')
            ->latest('id')
            ->limit(80)
            ->get();

        $followers = OrganizationFollower::where('organization_id', $orgId)
            ->latest('followed_at')
            ->limit(100)
            ->get();

        $publishLogs = \App\Models\OrganizationPublishLog::where('organization_id', $orgId)
            ->with('author')
            ->latest('id')
            ->limit(60)
            ->get();

        $missing = $this->org->completeness($org);

        $distribution = $reviews->groupBy('status')->map->count();
        $totals = [
            'branches' => $branches->count(),
            'branches_active' => $branches->where('is_active', true)->count(),
            'programs' => $programs->where('is_active', true)->count(),
            'facilities' => $facilities->where('status', 'active')->count(),
            'media' => $media->count(),
            'followers' => $followers->count(),
            'reviews' => $reviews->count(),
            'avg_rating' => $reviews->where('status', 'approved')->avg('rating'),
            'completeness' => $this->org->completenessPercent($org),
        ];

        return view('organization.index', [
            'tab' => $tab,
            'org' => $org,
            'branches' => $branches,
            'programs' => $programs,
            'facilities' => $facilities,
            'media' => $media,
            'reviews' => $reviews,
            'followers' => $followers,
            'publishLogs' => $publishLogs,
            'missing' => $missing,
            'statusFilter' => $statusFilter,
            'hasFilters' => (bool) $statusFilter,
            'distribution' => $distribution,
            'totals' => $totals,
            'stages' => OrgService::stages(),
            'facilityTypes' => OrgService::facilityTypes(),
            'facilityStatuses' => OrgService::facilityStatuses(),
            'mediaTypes' => OrgService::mediaTypes(),
            'reviewStatuses' => OrgService::reviewStatuses(),
            'followerSources' => OrgService::followerSources(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* البيانات الأساسية                                                     */
    /* ------------------------------------------------------------------ */

    public function updateProfile(Request $request): RedirectResponse
    {
        $org = \App\Models\Organization::findOrFail($request->user()->organization_id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'about' => ['nullable', 'string', 'max:4000'],
            'license_no' => ['nullable', 'string', 'max:120'],
            'founded_year' => ['nullable', 'integer', 'between:1950,2030'],
            'accreditation' => ['nullable', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'profile_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->updateProfile($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.profile_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* الفروع                                                               */
    /* ------------------------------------------------------------------ */

    public function storeBranch(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:30', 'alpha_num'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'branch_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $this->org->createBranch($request->user(), $validator->validated());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'branch_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.branch_created')]);
    }

    public function toggleBranch(Request $request, Branch $branch): RedirectResponse|Response
    {
        if ($branch->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $this->org->toggleBranch($request->user(), $branch);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.branch_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* البرامج التعليمية                                                       */
    /* ------------------------------------------------------------------ */

    public function storeProgram(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:160'],
            'stage' => ['required', Rule::in(OrgService::stages())],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'program_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->createProgram($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.program_created')]);
    }

    public function toggleProgram(Request $request, OrganizationProgram $program): RedirectResponse|Response
    {
        if ($program->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $this->org->toggleProgram($request->user(), $program);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.program_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* المرافق                                                               */
    /* ------------------------------------------------------------------ */

    public function storeFacility(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(OrgService::facilityTypes()))],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'status' => ['required', Rule::in(array_keys(OrgService::facilityStatuses()))],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'facility_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->createFacility($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.facility_created')]);
    }

    public function toggleFacility(Request $request, OrganizationFacility $facility): RedirectResponse|Response
    {
        if ($facility->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $this->org->toggleFacility($request->user(), $facility);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.facility_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط                                                               */
    /* ------------------------------------------------------------------ */

    public function storeMedia(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => ['nullable', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(OrgService::mediaTypes()))],
            'url' => ['required', 'string', 'max:255'],
            'is_featured' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'media_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->addMedia($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.media_created')]);
    }

    public function destroyMedia(Request $request, OrganizationMedia $media): RedirectResponse|Response
    {
        if ($media->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $this->org->removeMedia($request->user(), $media);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.media_removed')]);
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات                                                             */
    /* ------------------------------------------------------------------ */

    public function storeReview(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'reviewer_name' => ['required', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'review_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->createReview($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.review_created')]);
    }

    public function updateReviewStatus(Request $request, OrganizationReview $review): RedirectResponse|Response
    {
        if ($review->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'status' => ['required', Rule::in(array_keys(OrgService::reviewStatuses()))],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $this->org->moderateReview($request->user(), $review, $validator->validated()['status']);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.review_status_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون                                                             */
    /* ------------------------------------------------------------------ */

    public function storeFollower(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:160'],
            'contact' => ['required', 'string', 'max:160'],
            'source' => ['nullable', Rule::in(OrgService::followerSources())],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'follower_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->org->addFollower($request->user(), $validator->validated());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.follower_created')]);
    }

    public function destroyFollower(Request $request, OrganizationFollower $follower): RedirectResponse|Response
    {
        if ($follower->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        $this->org->removeFollower($request->user(), $follower);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.follower_removed')]);
    }

    /* ------------------------------------------------------------------ */
    /* النشر                                                                */
    /* ------------------------------------------------------------------ */

    public function publish(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->org->publish($request->user(), $validator->validated()['note'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'publish_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.published_toast')]);
    }

    public function unpublish(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $this->org->unpublish($request->user(), $validator->validated()['note'] ?? null);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'publish_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.unpublished_toast')]);
    }
}