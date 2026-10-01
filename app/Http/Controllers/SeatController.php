<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\Fee;
use App\Models\Opportunity;
use App\Services\CurrencyService;
use App\Services\PermissionScopeService;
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

    public function index(Request $request): View
    {
        $user = $request->user();
        $orgId = $user->organization_id;
        $branchIds = $this->scopeBranches($request);

        $tab = $request->query('tab', 'capacity');
        $activeTab = in_array($tab, ['capacity', 'fees', 'ledger'], true) ? $tab : 'capacity';

        $yearId = $request->query('year');
        $branchId = $request->query('branch');

        $branchScope = fn ($q) => $q->whereIn('branch_id', $branchIds);

        $years = AcademicYear::where('organization_id', $orgId)->orderByDesc('sort')->get();
        $branches = Branch::where('organization_id', $orgId)->orderBy('sort')->get();

        $capacities = Capacity::query()
            ->where('organization_id', $orgId)
            ->where(fn ($q) => $branchScope($q))
            ->when($yearId && $years->contains('id', (int) $yearId), fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($branchId && $branches->contains('id', (int) $branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->with(['branch', 'academicYear'])
            ->orderBy('academic_year_id')
            ->orderBy('branch_id')
            ->orderBy('grade')
            ->get()
            ->map(fn (Capacity $c) => [
                'capacity' => $c,
                'registered' => SeatService::registeredFor($c),
                'holds' => SeatService::activeHoldsFor($c),
                'committed' => SeatService::committedFor($c),
                'available' => SeatService::availableFor($c),
            ]);

        $totals = [
            'approved' => $capacities->sum(fn ($r) => $r['capacity']->approved),
            'registered' => $capacities->sum(fn ($r) => $r['registered']),
            'holds' => $capacities->sum(fn ($r) => $r['holds']),
            'available' => $capacities->sum(fn ($r) => $r['available']),
        ];

        $fees = Fee::query()
            ->where('organization_id', $orgId)
            ->when($yearId && $years->contains('id', (int) $yearId), fn ($q) => $q->where('academic_year_id', $yearId))
            ->when($branchId && $branches->contains('id', (int) $branchId), fn ($q) => $q->where('branch_id', $branchId))
            ->with(['branch', 'academicYear'])
            ->orderByDesc('active')
            ->orderBy('grade')
            ->orderBy('amount')
            ->get();

        $ledger = AuditLog::query()
            ->where('organization_id', $orgId)
            ->where('module', 'M05')
            ->with('user')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $orgCurrency = (new SettingService)->get($request->user()->organization, 'currency');

        return view('seats.index', [
            'tab' => $activeTab,
            'capacities' => $capacities,
            'totals' => $totals,
            'fees' => $fees,
            'ledger' => $ledger,
            'years' => $years,
            'branches' => $branches,
            'filterYear' => $yearId,
            'filterBranch' => $branchId,
            'hasFilters' => (bool) $yearId || (bool) $branchId,
            'currencySymbol' => CurrencyService::symbol($orgCurrency),
            'feeKinds' => SeatService::feeKinds(),
            'grades' => array_values(array_unique(
                Opportunity::where('organization_id', $orgId)
                    ->whereNotNull('grade')->pluck('grade')->all()
            )),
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
        ]);

        if ($capacity->organization_id !== $user->organization_id || ! $this->canAccessRecord($request, $capacity->branch_id)) {
            return $this->denyRecord();
        }

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'capacity_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $this->seats->updateCapacity($user, $capacity, (int) $validator->validated()['approved'], $validator->validated()['exception_note'] ?? null);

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
