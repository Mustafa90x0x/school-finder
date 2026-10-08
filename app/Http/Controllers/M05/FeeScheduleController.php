<?php

namespace App\Http\Controllers\M05;

use App\Http\Controllers\Controller;
use App\Models\AcademicYear;
use App\Models\FeeSchedule;
use App\Models\FeeScheduleItem;
use App\Services\FeeScheduleService;
use App\Services\SeatScreenService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * M05 S03 — دليل الرسوم: إصدار جديد · نسخ إلى مسودة · اعتماد · إتاحة للنشر · بنود المسودة ومبالغ الصفوف.
 * التحرير على المسودة بـ m05.record؛ الاعتماد والنشر بالصلاحية المالية m05.finance.manage.
 */
class FeeScheduleController extends Controller
{
    use GatesM05;

    public function __construct(private FeeScheduleService $fees) {}

    private function back(FeeSchedule $schedule): string
    {
        return route('seats.index', ['tab' => 'fees', 'fee_version' => $schedule->id, 'year' => $schedule->academic_year_id]);
    }

    public function store(Request $request): Response
    {
        if ($deny = $this->gate($request, null, null)) {
            return $deny;
        }

        $user = $request->user();
        $data = $request->validateWithBag('m05', [
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $user->organization_id)],
        ]);

        $year = AcademicYear::findOrFail($data['academic_year_id']);
        $draft = null;

        return $this->attempt(
            function () use ($user, $year, &$draft) {
                $draft = $this->fees->createDraft($user, $year);
            },
            __('m05.fees.flash.draft_created'),
        )->setTargetUrl($draft ? $this->back($draft) : url()->previous());
    }

    public function copy(Request $request, FeeSchedule $schedule): Response
    {
        if ($deny = $this->gate($request, (int) $schedule->organization_id, null)) {
            return $deny;
        }

        if ($schedule->status === 'draft') {
            return back()->withErrors(['schedule' => __('m05.fees.why.copy_needs_approved')], 'm05');
        }

        $draft = null;
        $response = $this->attempt(
            function () use ($request, $schedule, &$draft) {
                $draft = $this->fees->createDraft($request->user(), $schedule->academicYear, $schedule);
            },
            __('m05.fees.flash.copied'),
        );

        return $draft ? $response->setTargetUrl($this->back($draft)) : $response;
    }

    public function approve(Request $request, FeeSchedule $schedule): Response
    {
        if ($deny = $this->gate($request, (int) $schedule->organization_id, null, 'finance')) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', ['lock_version' => ['nullable', 'integer']]);

        return $this->attempt(
            fn () => $this->fees->approve($request->user(), $schedule, isset($data['lock_version']) ? (int) $data['lock_version'] : null),
            __('m05.fees.flash.approved'),
            $this->back($schedule),
        );
    }

    public function publish(Request $request, FeeSchedule $schedule): Response
    {
        if ($deny = $this->gate($request, (int) $schedule->organization_id, null, 'finance')) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->fees->publish($request->user(), $schedule),
            __('m05.fees.flash.published'),
            $this->back($schedule),
        );
    }

    /* ---------------- البنود ---------------- */

    private function itemRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'required_unless:scope,per_branch_grade'],
            'periodicity' => ['required', Rule::in(config('schoolfinder.seats.fee_periodicities'))],
            'mandatory' => ['required', 'boolean'],
            'effective_from' => ['nullable', 'date'],
            'scope' => ['required', Rule::in(config('schoolfinder.seats.fee_scopes'))],
            'scope_note' => ['nullable', 'string', 'max:160'],
            'collect_online' => ['nullable', 'boolean'],
            'lock_version' => ['nullable', 'integer'],
        ];
    }

    private function itemData(array $data): array
    {
        return [
            'name' => $data['name'],
            'amount' => $data['amount'] ?? null,
            'periodicity' => $data['periodicity'],
            'mandatory' => (bool) $data['mandatory'],
            'effective_from' => $data['effective_from'] ?? null,
            'scope' => $data['scope'],
            'scope_note' => $data['scope_note'] ?? null,
            'collect_online' => (bool) ($data['collect_online'] ?? false),
        ];
    }

    public function storeItem(Request $request, FeeSchedule $schedule): Response
    {
        if ($deny = $this->gate($request, (int) $schedule->organization_id, null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', $this->itemRules());

        return $this->attempt(
            fn () => $this->fees->saveItem($request->user(), $schedule, $this->itemData($data), null, isset($data['lock_version']) ? (int) $data['lock_version'] : null),
            __('m05.fees.flash.item_saved'),
            $this->back($schedule),
        );
    }

    public function updateItem(Request $request, FeeSchedule $schedule, FeeScheduleItem $item): Response
    {
        abort_unless((int) $item->fee_schedule_id === (int) $schedule->id, 404);

        if ($deny = $this->gate($request, (int) $schedule->organization_id, null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', $this->itemRules());

        return $this->attempt(
            fn () => $this->fees->saveItem($request->user(), $schedule, $this->itemData($data), $item, isset($data['lock_version']) ? (int) $data['lock_version'] : null),
            __('m05.fees.flash.item_saved'),
            $this->back($schedule),
        );
    }

    public function destroyItem(Request $request, FeeSchedule $schedule, FeeScheduleItem $item): Response
    {
        abort_unless((int) $item->fee_schedule_id === (int) $schedule->id, 404);

        if ($deny = $this->gate($request, (int) $schedule->organization_id, null)) {
            return $deny;
        }

        $lock = $request->input('lock_version');

        return $this->attempt(
            fn () => $this->fees->deleteItem($request->user(), $schedule, $item, $lock !== null ? (int) $lock : null),
            __('m05.fees.flash.item_deleted'),
            $this->back($schedule),
        );
    }

    public function saveAmounts(Request $request, FeeSchedule $schedule, FeeScheduleItem $item): Response
    {
        abort_unless((int) $item->fee_schedule_id === (int) $schedule->id, 404);

        if ($deny = $this->gate($request, (int) $schedule->organization_id, null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', [
            'amounts' => ['required', 'array'],
            'amounts.*' => ['array'],
            'amounts.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'lock_version' => ['nullable', 'integer'],
        ]);

        $branchIds = SeatScreenService::branchIds($request->user());
        foreach (array_keys($data['amounts']) as $branchId) {
            if (! in_array((int) $branchId, $branchIds, true)) {
                return $this->deny('m05.record', true);
            }
        }

        return $this->attempt(
            fn () => $this->fees->saveGradeAmounts($request->user(), $schedule, $item, $data['amounts'], $branchIds, isset($data['lock_version']) ? (int) $data['lock_version'] : null),
            __('m05.fees.flash.amounts_saved'),
            $this->back($schedule),
        );
    }
}
