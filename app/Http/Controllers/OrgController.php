<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationReview;
use App\Services\OrgService;
use App\Http\Controllers\OrgProfileController;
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

    /** M06: الكتابة تحتاج m06.record — الشاشة وحدها لا تكفي. */
    private function denyWrite(Request $request): ?Response
    {
        if (\App\Services\PermissionScopeService::can($request->user(), 'M06', 'record')) {
            return null;
        }

        return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.record'], 403);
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

        // جاهزية النشر: كل عنصر ناقص يشير إلى التبويب الذي يُستكمل فيه.
        $readiness = collect(config('schoolfinder.org.publish.required_fields', []))
            ->map(fn ($field) => ['key' => $field, 'label' => __("messages.org.field_{$field}"), 'done' => ! blank($org->{$field}), 'tab' => 'basic'])
            ->push(['key' => 'branch', 'label' => __('messages.org.required_active_branch'), 'done' => $totals['branches_active'] > 0, 'tab' => 'branches'])
            ->push(['key' => 'program', 'label' => __('messages.org.required_active_program'), 'done' => $totals['programs'] > 0, 'tab' => 'programs'])
            ->values();

        // التغييرات في المسودة بعد آخر نشر (من سجل التدقيق) وحالة الملف: مسودة · قيد المراجعة · منشور.
        $changes = app(\App\Services\OrgDraftService::class)->changes($org);
        $pendingAreas = $changes->pluck('area')->unique()->values()->all();
        $inReview = $org->review_requested_at !== null
            && ($changes->isEmpty() || $changes->max('at')?->lte($org->review_requested_at));
        $profileStatus = $inReview ? 'review' : (($org->is_published && $changes->isEmpty()) ? 'published' : 'draft');

        $preview = $tab === 'publish' ? $this->previewData($request, $org, $branches, $programs) : null;

        $approvedReviews = OrganizationReview::where('organization_id', $orgId)->where('status', 'approved');
        $reviewStats = [
            'avg' => (clone $approvedReviews)->avg('rating'),
            'approved' => (clone $approvedReviews)->count(),
            'pending' => OrganizationReview::where('organization_id', $orgId)->where('status', 'pending')->count(),
            'hidden' => OrganizationReview::where('organization_id', $orgId)->where('status', 'hidden')->count(),
        ];

        $m06 = $this->screenData($request, $tab, $org, $changes, $missing, $branches, $programs, $facilities, $media);

        return view('organization.index', $m06 + [
            'readiness' => $readiness,
            'changes' => $changes,
            'profileStatus' => $profileStatus,
            'canApprove' => $this->canApprove($user),
            'preview' => $preview,
            'pendingAreas' => $pendingAreas,
            'reviewStats' => $reviewStats,
            'approvedForPreview' => (clone $approvedReviews)->latest('id')->limit(2)->get(),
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
            'facilityTypes' => OrgService::serviceTypes(),
            'facilityStatuses' => OrgService::facilityStatuses(),
            'mediaTypes' => OrgService::mediaTypes(),
            'reviewStatuses' => OrgService::reviewStatuses(),
            'followerSources' => OrgService::followerSources(),
        ]);
    }

    /**
     * M06 (لوحة التصميم ص 28–37): بيانات الشاشات العشر — كل رقم من قاعدة البيانات ضمن مؤسسة المستخدم ونطاق فروعه.
     */
    private function screenData(Request $request, string $tab, \App\Models\Organization $org, $changes, array $missing, $branches, $programs, $facilities, $media): array
    {
        $user = $request->user();
        $insight = app(\App\Services\OrgInsightService::class);
        $can = fn (string $module, string $level = 'screen') => \App\Services\PermissionScopeService::can($user, $module, $level);
        $public = \App\Models\OrganizationPublicProfile::for($org->id);
        $pubState = $insight->publishState($org, $changes, $missing);
        $lastPublished = $insight->lastPublishedLog($org);
        $scope = \App\Services\OrgInsightService::scopeIds($user);

        $data = [
            'pubState' => $pubState,
            'publicProfile' => $public,
            'lastPublished' => $lastPublished,
            'canWrite' => $can('M06', 'record'),
            'canExport' => $can('M06', 'export'),
            'canModule' => ['M02' => $can('M02'), 'M03' => $can('M03'), 'M04' => $can('M04'), 'M05' => $can('M05'), 'M11' => $can('M11')],
            'branchNames' => $branches->pluck('name', 'id'),
            'scopeIds' => $scope,
        ];

        if ($tab === 'overview') {
            $items = $insight->completenessItems($org);
            $data['completeness'] = $items;
            $data['score'] = $insight->score($items);
            $data['needsReview'] = $insight->credentialsNeedingReview($org);
        }

        if ($tab === 'basic') {
            $data['basicValues'] = app(\App\Services\OrgProfileService::class)->basicValues($org);
            $data['logo'] = $media->firstWhere('type', 'logo');
            $data['lastSave'] = $insight->lastEvent($org, ['org.basics_updated', 'org.profile_updated', 'org.draft_saved']);
            $data['credentials'] = \App\Models\OrganizationCredential::where('organization_id', $org->id)->orderBy('expires_at')->get();
        }

        if ($tab === 'branches') {
            $data['branchCards'] = $insight->branchCards($org, $user);
            $data['photos'] = $media->where('type', 'photo')->values();
        }

        if ($tab === 'programs') {
            $data['programStats'] = $insight->programStats($programs);
        }

        if ($tab === 'facilities') {
            $data['facilityRows'] = $facilities->sortBy([['sort', 'asc'], ['id', 'asc']])->values();
            $data['transport'] = $facilities->firstWhere('type', 'transport');
        }

        if ($tab === 'media') {
            $snapshot = $insight->publishedSnapshot($org)['media'] ?? [];
            $data['mediaRows'] = $media->sortBy([['sort', 'asc'], ['id', 'asc']])->values();
            $data['publishedMedia'] = collect($snapshot)->filter(fn ($row, $id) => ($media->firstWhere('id', (int) $id)?->url) === ($row['url'] ?? null))->keys()->map(fn ($k) => (int) $k)->all();
        }

        if ($tab === 'reviews') {
            $filter = in_array($request->query('show'), ['unanswered', 'flagged'], true) ? $request->query('show') : null;
            $branchFilter = (int) $request->query('branch') ?: null;
            $ratingFilter = in_array((int) $request->query('rating'), [1, 2, 3, 4, 5], true) ? (int) $request->query('rating') : null;
            $base = $insight->reviewBase($org, $scope);
            $data['reviewSummary'] = $insight->reviewSummary($org, $scope);
            $data['reviewCounts'] = [
                'all' => $data['reviewSummary']['total'],
                'unanswered' => $data['reviewSummary']['unanswered'],
                'flagged' => $data['reviewSummary']['flagged'],
            ];
            $data['reviewList'] = (clone $base)->with('branch:id,name')
                ->when($filter === 'unanswered', fn ($q) => $q->whereNull('reply_text'))
                ->when($filter === 'flagged', fn ($q) => \App\Services\OrgInsightService::whereUnderReview($q))
                ->when($branchFilter, fn ($q) => $q->where('branch_id', $branchFilter))
                ->when($ratingFilter, fn ($q) => $q->where('rating', $ratingFilter))
                ->latest('id')->limit(100)->get();
            $data['reviewFilters'] = ['show' => $filter, 'branch' => $branchFilter, 'rating' => $ratingFilter];
        }

        if ($tab === 'followers') {
            $data['followerInsights'] = $insight->followerInsights($org, $user);
        }

        if ($tab === 'publishlog') {
            $versions = \App\Models\OrganizationPublishLog::with('author:id,name')->where('organization_id', $org->id)
                ->where('action', 'published')->latest('id')->get();
            $data['versionRows'] = $versions;
            $data['lastChangeAt'] = $changes->max('at');
            $data['lastChangeBy'] = $changes->sortByDesc('at')->first()['by'] ?? null;
            $versionService = app(\App\Services\OrgVersionService::class);
            $view = $versions->firstWhere('id', (int) $request->query('view'));
            $compare = $versions->firstWhere('id', (int) $request->query('compare'));
            $data['viewVersion'] = $view;
            $data['compareVersion'] = $compare;
            if ($compare) {
                $with = $versions->firstWhere('id', (int) $request->query('with'));
                $data['compareWith'] = $with;
                $data['diff'] = $versionService->diff((array) $compare->snapshot, $with ? (array) $with->snapshot : $versionService->capture($org));
            }
        }

        return $data;
    }

    /* ------------------------------------------------------------------ */
    /* البيانات الأساسية                                                     */
    /* ------------------------------------------------------------------ */

    public function updateProfile(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $org = \App\Models\Organization::findOrFail($request->user()->organization_id);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:120'],
            'tagline' => ['nullable', 'string', 'max:120'],
            'about' => ['nullable', 'string', 'max:4000'],
            'description' => ['nullable', 'string', 'max:2000'],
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

    public function storeBranch(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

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

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->org->toggleBranch($request->user(), $branch);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.branch_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* البرامج التعليمية                                                       */
    /* ------------------------------------------------------------------ */

    public function storeProgram(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        // M06 S04: الحقول الجديدة (المنهج، اللغات، حالة التقديم، الصفوف، الفروع) اختيارية حتى يبقى المسار القائم كما هو.
        $rules = OrgProfileController::programRules();
        $rules['admission_status'] = ['nullable', ...array_slice($rules['admission_status'], 1)];
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'program_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $data = $validator->validated();
        $data['admission_status'] = $data['admission_status'] ?? 'open';

        try {
            app(\App\Services\OrgProfileService::class)->saveProgram($request->user(), null, $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'program_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.program_created')]);
    }

    public function toggleProgram(Request $request, OrganizationProgram $program): RedirectResponse|Response
    {
        if ($program->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->org->toggleProgram($request->user(), $program);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.program_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* المرافق                                                               */
    /* ------------------------------------------------------------------ */

    public function storeFacility(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        // M06 S05: النوع (مرفق/خدمة/رقمية) ونطاق الفروع وملاحظة الحالة — اختيارية للمسار القائم.
        $rules = OrgProfileController::facilityRules();
        $rules['kind'] = ['nullable', ...array_slice($rules['kind'], 1)];
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'facility_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $data = $validator->validated();
        $data['kind'] = $data['kind'] ?? 'facility';

        try {
            app(\App\Services\OrgProfileService::class)->saveFacility($request->user(), null, $data);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'facility_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.facility_created')]);
    }

    public function toggleFacility(Request $request, OrganizationFacility $facility): RedirectResponse|Response
    {
        if ($facility->organization_id !== $request->user()->organization_id) {
            return $this->denyRecord();
        }

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->org->toggleFacility($request->user(), $facility);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.facility_toggled')]);
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط                                                               */
    /* ------------------------------------------------------------------ */

    public function storeMedia(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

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

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->org->removeMedia($request->user(), $media);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.media_removed')]);
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات                                                             */
    /* ------------------------------------------------------------------ */

    public function storeReview(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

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

        if ($deny = $this->denyWrite($request)) {
            return $deny;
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

    public function storeFollower(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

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

        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $this->org->removeFollower($request->user(), $follower);

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.follower_removed')]);
    }

    /* ------------------------------------------------------------------ */
    /* النشر                                                                */
    /* ------------------------------------------------------------------ */

    /** «اعتماد ونشر» لمن يملك اعتماد المحتوى (المدير العام أو m06.publish). */
    private function canApprove($user): bool
    {
        return $user->isSuperAdmin() || \App\Services\PermissionScopeService::canKey($user, 'm06.publish');
    }

    /**
     * بيانات المعاينة: اللغة · الفرع · العرض (هاتف/سطح المكتب)، والأرقام تُقرأ لحظة العرض
     * من الموديول المالك لها (المقاعد والرسوم من M05، أقرب موعد زيارة من M03).
     */
    private function previewData(Request $request, \App\Models\Organization $org, $branches, $programs): array
    {
        $active = $branches->where('is_active', true)->values();
        $branch = $active->firstWhere('id', (int) $request->query('branch')) ?? $active->first();
        $lang = in_array($request->query('lang'), ['ar', 'en'], true) ? $request->query('lang') : 'ar';
        $device = in_array($request->query('device'), ['phone', 'desktop'], true) ? $request->query('device') : 'phone';

        $year = \App\Models\AcademicYear::where('organization_id', $org->id)->where('is_current', true)->first();
        $seats = null;
        $fees = null;
        if ($branch) {
            $caps = \App\Models\Capacity::where('organization_id', $org->id)->where('branch_id', $branch->id)
                ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))->get();
            $seats = $caps->isEmpty() ? null : $caps->sum(fn ($c) => \App\Services\SeatService::availableFor($c));
            $fees = \App\Models\Fee::where('organization_id', $org->id)
                ->where(fn ($q) => $q->where('branch_id', $branch->id)->orWhereNull('branch_id'))
                ->when($year, fn ($q) => $q->where('academic_year_id', $year->id))
                ->where('active', true)->count();
        }

        // أقرب يوم حجز: يوم عمل (S01) ليس من أيام إيقاف الحجز (S05).
        $workDays = \App\Services\VisitService::workDays($org);
        $closed = \App\Services\VisitService::closedDates($org);
        $nextVisit = null;
        for ($d = now()->addDay()->startOfDay(), $i = 0; $i < 21; $i++, $d->addDay()) {
            if (in_array(strtolower($d->format('D')), $workDays, true) && ! in_array($d->format('Y-m-d'), $closed, true)) {
                $nextVisit = $d->copy();
                break;
            }
        }

        $stageOrder = \App\Services\OrgService::stages();
        $stages = $programs->where('is_active', true)->pluck('stage')->unique()
            ->sortBy(fn ($s) => array_search($s, $stageOrder, true))->values();
        $address = $branch?->address ?: $org->address;
        $city = \App\Models\OrganizationPublicProfile::for($org->id)->city
            ?: ($address ? trim(collect(preg_split('/[،,]/u', $address))->last()) : null);

        return [
            'lang' => $lang,
            'device' => $device,
            'branch' => $branch,
            'branches' => $active,
            'city' => $city,
            'stagesLabel' => $stages->isEmpty() ? null : ($stages->count() === 1
                ? __('messages.org.stages.'.$stages->first(), [], $lang)
                : __('messages.org.ui.stage_range', ['from' => __('messages.org.stages.'.$stages->first(), [], $lang), 'to' => __('messages.org.stages.'.$stages->last(), [], $lang)], $lang)),
            'seats' => $seats,
            'fees' => $fees,
            'nextVisit' => $nextVisit,
            'cover' => \App\Models\OrganizationMedia::where('organization_id', $org->id)->where('type', 'photo')->orderByDesc('is_featured')->first(),
            'logo' => \App\Models\OrganizationMedia::where('organization_id', $org->id)->where('type', 'logo')->first(),
        ];
    }

    public function submitReview(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $data = $request->validate(['note' => ['nullable', 'string', 'max:1000']]);
        $org = \App\Models\Organization::findOrFail($request->user()->organization_id);
        $changes = app(\App\Services\OrgDraftService::class)->changes($org)->count();

        try {
            $this->org->submitForReview($request->user(), $data['note'] ?? null, $changes);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return back()->withErrors([...$e->errors(), 'publish_form' => collect($e->errors())->flatten()->implode(' • ')])->withInput();
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.ui.submitted_toast')]);
    }

    public function saveDraft(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

        $org = \App\Models\Organization::findOrFail($request->user()->organization_id);
        $this->org->saveDraft($request->user(), app(\App\Services\OrgDraftService::class)->changes($org)->count());

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.org.ui.draft_saved')]);
    }

    public function publish(Request $request): RedirectResponse|Response
    {
        if (! $this->canApprove($request->user())) {
            return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.publish'], 403);
        }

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

    public function unpublish(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->denyWrite($request)) {
            return $deny;
        }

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