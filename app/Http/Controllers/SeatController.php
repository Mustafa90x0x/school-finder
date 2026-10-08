<?php

namespace App\Http\Controllers;

use App\Http\Requests\Filters\SeatIndexRequest;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\Opportunity;
use App\Services\CurrencyService;
use App\Services\PermissionScopeService;
use App\Services\SeatScreenService;
use App\Services\SeatService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class SeatController extends Controller
{
    public function __construct(private SeatService $seats) {}

    /* ------------------------------------------------------------------ */
    /* نطاق السجلات */
    /* ------------------------------------------------------------------ */

    private function scopeBranches(Request $request): array
    {
        $user = $request->user();

        return PermissionScopeService::coversAllBranches($user, $user->organization_id)
            ? Branch::where('organization_id', $user->organization_id)->pluck('id')->all()
            : PermissionScopeService::branchScope($user, $user->organization_id);
    }

    private function canAccessRecord(Request $request, int $branchId): bool
    {
        return in_array($branchId, $this->scopeBranches($request), true);
    }

    private function denyRecord(): Response
    {
        return response()->view('errors.permission', [
            'module' => 'M05',
            'requiredPermission' => 'm05.record',
            'record' => true,
            'outOfScope' => true,
        ], 403);
    }

    /* ------------------------------------------------------------------ */
    /* القائمة (3 تبويبات: السعة / الرسوم / السجل) */
    /* ------------------------------------------------------------------ */

    public function index(SeatIndexRequest $request, SeatScreenService $screens): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        // تبويبات الموديول الأربعة (لوحة التصميم ص 24–27): مصفوفة المقاعد · حجوزات المقاعد · دليل الرسوم · الخصومات والمنح.
        // أسماء بديلة مقبولة: matrix → capacity، holds/ledger → reservations.
        $tab = (string) $request->query('tab', 'capacity');
        $tab = match ($tab) {
            'matrix' => 'capacity',
            'ledger', 'holds' => 'reservations',
            default => $tab,
        };
        $activeTab = in_array($tab, ['capacity', 'reservations', 'fees', 'discounts'], true) ? $tab : 'capacity';

        $years = AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get();
        $branches = Branch::where('organization_id', $orgId)->whereIn('id', $branchIds)->orderBy('sort')->get();

        // العام: ?year= إن وُجد، وإلا عام الرأس (العام الحالي) — المرشح نفسه في مُبدّل العام.
        $yearId = $request->query('year') ? (int) $request->query('year') : \App\Support\PanelContext::selectedYear()?->id;
        $branchId = $request->query('branch') ? (int) $request->query('branch') : null;
        $stage = $request->query('stage') ?: null;

        $filters = ['year' => $yearId, 'branch' => $branchId, 'stage' => $stage];

        $data = match ($activeTab) {
            'reservations' => ['holds' => $screens->holds($user, $filters + [
                'view' => in_array($request->query('view'), SeatScreenService::HOLD_VIEWS, true) ? $request->query('view') : 'all',
            ])],
            'fees' => ['fees' => $screens->fees($user, $filters + [
                'version' => $request->query('fee_version') ? (int) $request->query('fee_version') : null,
                'history' => $request->boolean('history'),
            ])],
            'discounts' => ['discounts' => $screens->discounts($user, $filters + [
                'status' => in_array($request->query('status'), SeatScreenService::DISCOUNT_STATUSES, true) ? $request->query('status') : 'all',
            ])],
            default => ['matrix' => $screens->matrix($user, $filters)],
        };

        $orgCurrency = (new SettingService)->get($user->organization, 'currency');

        return view('seats.index', $data + [
            'tab' => $activeTab,
            'years' => $years,
            'branches' => $branches,
            'filterYear' => $yearId,
            'filterBranch' => $branchId,
            'filterStage' => $stage,
            'selectedYear' => $years->firstWhere('id', $yearId),
            'selectedBranch' => $branches->firstWhere('id', $branchId),
            'hasFilters' => (bool) $request->query('year') || (bool) $branchId || (bool) $stage,
            'currencySymbol' => CurrencyService::symbol($orgCurrency),
            'feeKinds' => SeatService::feeKinds(),
            'stages' => config('schoolfinder.seats.stages', []),
            'grades' => array_values(array_unique(array_merge(
                Capacity::where('organization_id', $orgId)->whereIn('branch_id', $branchIds)->pluck('grade')->all(),
                Opportunity::where('organization_id', $orgId)->whereIn('branch_id', $branchIds)->whereNotNull('grade')->pluck('grade')->all(),
            ))),
            'canRecord' => PermissionScopeService::can($user, 'M05', 'record'),
            'canFinance' => PermissionScopeService::canKey($user, 'm05.finance.manage'),
            'canExport' => PermissionScopeService::can($user, 'M05', 'export'),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* السعة: إنشاء سطر / تعديل */
    /* ------------------------------------------------------------------ */

    public function storeCapacity(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'branch_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'grade' => ['required', 'string', 'max:80'],
            'approved' => ['required', 'integer', 'min:0'],
            'stage' => ['nullable', Rule::in(config('schoolfinder.seats.stages', []))],
            'continuing' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validator->fails()
            || ! $this->canAccessRecord($request, (int) $request->input('branch_id'))
            || ! AcademicYear::where('organization_id', $user->organization_id)->whereKey($request->input('academic_year_id'))->exists()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'capacity_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        Capacity::firstOrCreate(
            [
                'branch_id' => $request->input('branch_id'),
                'academic_year_id' => $request->input('academic_year_id'),
                'grade' => $request->input('grade'),
            ],
            [
                'organization_id' => $user->organization_id,
                'approved' => $request->input('approved'),
                'stage' => $request->input('stage') ?: null,
                'continuing' => (int) $request->input('continuing', 0),
            ]
        );

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.seats.capacity_updated')]);
    }

    public function updateCapacity(Request $request, Capacity $capacity): RedirectResponse
    {
        $user = $request->user();
        $validator = Validator::make($request->all(), [
            'approved' => ['required', 'integer', 'min:0'],
            'exception_note' => ['nullable', 'string', 'max:500'],
            'stage' => ['nullable', Rule::in(config('schoolfinder.seats.stages', []))],
            'continuing' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($capacity->organization_id !== $user->organization_id || ! $this->canAccessRecord($request, $capacity->branch_id)) {
            return $this->denyRecord();
        }

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'capacity_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        // المرحلة والقائمون (لوحة التصميم S01) أولاً: القائمون يدخلون في الحدّ الأدنى للسعة.
        $profile = array_intersect_key($validator->validated(), array_flip(['stage', 'continuing']));
        if ($request->has('stage')) {
            $profile['stage'] = $profile['stage'] ?? null;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $capacity, $profile, $validator) {
            if ($profile !== []) {
                $capacity = $this->seats->updateCapacityProfile($user, $capacity, $profile);
            }

            $this->seats->updateCapacity($user, $capacity, (int) $validator->validated()['approved'], $validator->validated()['exception_note'] ?? null);
        });

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('messages.seats.capacity_updated')]);
    }

    /* ------------------------------------------------------------------ */
    /* الرسوم */
    /* ------------------------------------------------------------------ */

    public function storeFee(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'branch_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(array_keys(SeatService::feeKinds()))],
            'grade' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()
            || ! $this->canAccessRecord($request, (int) $request->input('branch_id'))
            || ! AcademicYear::where('organization_id', $user->organization_id)->whereKey($request->input('academic_year_id'))->exists()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'fee_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->seats->createFee($user, $validator->validated());

        return redirect()->route('seats.index', ['tab' => 'fees'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.seats.fee_created')]);
    }

    /* ------------------------------------------------------------------ */
    /* تأكيد التسجيل (من تبويب القرار في ملف الطلب M04) */
    /* ------------------------------------------------------------------ */

    public function register(Request $request, Application $application): RedirectResponse
    {
        $user = $request->user();

        if ($application->organization_id !== $user->organization_id
            || ! $this->canAccessRecord($request, $application->branch_id)) {
            return $this->denyRecord();
        }

        $validator = Validator::make($request->all(), [
            'registration_number' => ['nullable', 'string', 'max:40'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'registration_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->seats->register($user, $application, $request->input('registration_number') ?: null);

        return redirect()->route('applications.show', ['application' => $application, 'tab' => 'decision'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('messages.seats.registered').' '.$application->fresh()->registration_number]);
    }
}
