<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitAvailabilityException;
use App\Models\VisitCoordinator;
use App\Services\PermissionScopeService;
use App\Services\VisitAvailabilityService;
use App\Support\VisitSessionLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * M03 S04 التوافر — إجراءات الويب على توافر الفرع (ساعات الأسبوع، الاستثناءات، السعة، الإيقاف، المنسقون).
 * الفرع داخل نطاق المستخدم، والكتابة بصلاحية m03.record؛ والقواعد في VisitAvailabilityService.
 */
class VisitAvailabilityController extends Controller
{
    public function __construct(private VisitAvailabilityService $availability) {}

    /** الفرع من الطلب داخل النطاق، أو استجابة المنع. */
    private function branchOrDeny(Request $request, mixed $branchId): Branch|Response
    {
        $user = $request->user();
        $branch = is_numeric($branchId) ? Branch::where('organization_id', $user->organization_id)->find((int) $branchId) : null;

        $inScope = $branch && (PermissionScopeService::coversAllBranches($user, $user->organization_id)
            || in_array((int) $branch->id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true));

        if (! $inScope) {
            return response()->view('errors.permission', [
                'module' => 'M03', 'requiredPermission' => 'm03.record', 'record' => true, 'outOfScope' => true,
            ], 403);
        }

        if (! PermissionScopeService::can($user, 'M03', 'record')) {
            return response()->view('errors.permission', ['module' => 'M03', 'requiredPermission' => 'm03.record'], 403);
        }

        return $branch;
    }

    private function attempt(Branch $branch, callable $action, string $message): RedirectResponse
    {
        try {
            $log = $action();
        } catch (ValidationException $e) {
            return $this->back($branch)->withErrors($e->errors(), 'm03')->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        VisitSessionLog::push(is_string($log) ? $log : $message);

        return $this->back($branch)->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    private function back(Branch $branch): RedirectResponse
    {
        return redirect()->route('visits.index', ['tab' => 'availability', 'branch' => $branch->id]);
    }

    public function setup(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        return $this->attempt($branch, function () use ($request, $branch) {
            $this->availability->setupWeek($request->user(), $branch);

            return __('m03.log.week_setup', ['branch' => $branch->name]);
        }, __('m03.flash.week_setup'));
    }

    public function saveWeek(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        $rules = [];
        foreach (VisitAvailabilityService::WEEKDAYS as $d) {
            $rules["days.$d.is_open"] = ['nullable', 'boolean'];
            $rules["days.$d.opens_at"] = ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX];
            $rules["days.$d.closes_at"] = ['nullable', 'regex:'.VisitAvailabilityService::TIME_REGEX];
        }
        $data = $request->validateWithBag('m03', $rules, [], (array) __('m03.attributes'));

        return $this->attempt($branch, function () use ($request, $branch, $data) {
            $this->availability->saveWeek($request->user(), $branch, $data['days'] ?? []);

            return __('m03.log.week_saved', ['branch' => $branch->name]);
        }, __('m03.flash.week_saved'));
    }

    public function toggleDay(Request $request, string $weekday): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        return $this->attempt($branch, function () use ($request, $branch, $weekday) {
            $row = $this->availability->toggleDay($request->user(), $branch, $weekday);

            return $row->is_open
                ? __('m03.log.day_opened', ['day' => __('m03.weekdays.'.$weekday), 'hours' => $row->opens_at.' – '.$row->closes_at])
                : __('m03.log.day_closed', ['day' => __('m03.weekdays.'.$weekday)]);
        }, __('m03.flash.day_toggled'));
    }

    public function storeException(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        $data = $request->validateWithBag('m03', [
            'date' => ['required', 'date_format:Y-m-d'],
            'full_day' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'required_unless:full_day,1', 'regex:'.VisitAvailabilityService::TIME_REGEX],
            'ends_at' => ['nullable', 'required_unless:full_day,1', 'regex:'.VisitAvailabilityService::TIME_REGEX],
            'reason' => ['required', 'string', 'max:120'],
        ], [], (array) __('m03.attributes'));

        if ($request->boolean('full_day')) {
            $data['starts_at'] = $data['ends_at'] = null;
        }

        return $this->attempt($branch, function () use ($request, $branch, $data) {
            $exception = $this->availability->addException($request->user(), $branch, $data);
            $date = Carbon::parse($exception->date);
            $from = $exception->isFullDay() ? $date->copy()->startOfDay() : $date->copy()->setTimeFromTimeString($exception->starts_at);
            $to = $exception->isFullDay() ? $date->copy()->endOfDay() : $date->copy()->setTimeFromTimeString($exception->ends_at);
            $live = VisitAvailabilityService::overlapping($this->availability->liveVisits($branch, $date->copy()->startOfDay(), $date->copy()->endOfDay()), $from, $to);

            return __('m03.log.exception_added', [
                'date' => $date->translatedFormat('j F Y'), 'reason' => $exception->reason,
                'live' => trans_choice('m03.count.live', $live, ['n' => $live]),
            ]);
        }, __('m03.flash.exception_added'));
    }

    public function destroyException(Request $request, VisitAvailabilityException $exception): Response
    {
        $branch = $this->branchOrDeny($request, $exception->organization_id === $request->user()->organization_id ? $exception->branch_id : null);
        if ($branch instanceof Response) {
            return $branch;
        }

        return $this->attempt($branch, function () use ($request, $exception) {
            $line = __('m03.log.exception_deleted', ['date' => $exception->date->translatedFormat('j F Y'), 'reason' => $exception->reason]);
            $this->availability->deleteException($request->user(), $exception);

            return $line;
        }, __('m03.flash.exception_deleted'));
    }

    public function capacity(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        $data = $request->validateWithBag('m03', ['capacity' => ['required', 'integer', 'min:0', 'max:50']], [], (array) __('m03.attributes'));

        return $this->attempt($branch, function () use ($request, $branch, $data) {
            $old = $this->availability->settingsFor($branch)->concurrent_capacity;
            $this->availability->setCapacity($request->user(), $branch, (int) $data['capacity']);

            return __('m03.log.capacity', ['from' => $old ?? '—', 'to' => $data['capacity'], 'floor' => $this->availability->capacityFloor($branch)]);
        }, __('m03.flash.capacity'));
    }

    public function pause(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        $data = $request->validateWithBag('m03', ['paused' => ['required', 'boolean']]);

        return $this->attempt($branch, function () use ($request, $branch, $data) {
            $paused = (bool) $data['paused'];
            $this->availability->setPaused($request->user(), $branch, $paused);
            $live = $this->availability->upcomingLive($branch)->count();

            return __($paused ? 'm03.log.paused' : 'm03.log.resumed', ['live' => $live]);
        }, __($data['paused'] ? 'm03.flash.paused' : 'm03.flash.resumed'));
    }

    public function storeCoordinator(Request $request): Response
    {
        $branch = $this->branchOrDeny($request, $request->input('branch_id'));
        if ($branch instanceof Response) {
            return $branch;
        }

        $data = $request->validateWithBag('m03', [
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('organization_id', $request->user()->organization_id)->where('is_active', true)],
            'concurrent_capacity' => ['required', 'integer', 'min:1', 'max:20'],
        ], [], (array) __('m03.attributes'));

        return $this->attempt($branch, function () use ($request, $branch, $data) {
            $user = User::findOrFail($data['user_id']);
            $this->availability->addCoordinator($request->user(), $branch, $user, (int) $data['concurrent_capacity']);

            return __('m03.log.coordinator_saved', ['name' => $user->name, 'cap' => $data['concurrent_capacity']]);
        }, __('m03.flash.coordinator_saved'));
    }

    public function updateCoordinator(Request $request, VisitCoordinator $coordinator): Response
    {
        $branch = $this->branchOrDeny($request, $coordinator->organization_id === $request->user()->organization_id ? $coordinator->branch_id : null);
        if ($branch instanceof Response) {
            return $branch;
        }

        $data = $request->validateWithBag('m03', [
            'accepting_new' => ['nullable', 'boolean'],
            'concurrent_capacity' => ['nullable', 'integer', 'min:1', 'max:20'],
        ], [], (array) __('m03.attributes'));

        return $this->attempt($branch, function () use ($request, $coordinator, $data) {
            $payload = array_filter([
                'accepting_new' => array_key_exists('accepting_new', $data) && $data['accepting_new'] !== null ? (bool) $data['accepting_new'] : null,
                'concurrent_capacity' => $data['concurrent_capacity'] ?? null,
            ], fn ($v) => $v !== null);
            $row = $this->availability->updateCoordinator($request->user(), $coordinator, $payload);
            $live = Visit::where('branch_id', $row->branch_id)->where('responsible_id', $row->user_id)->where('status', 'scheduled')->where('scheduled_at', '>=', now()->startOfDay())->count();

            return __($row->accepting_new ? 'm03.log.coordinator_resumed' : 'm03.log.coordinator_paused', [
                'name' => $row->user?->name, 'live' => $live,
            ]);
        }, __('m03.flash.coordinator_updated'));
    }
}
