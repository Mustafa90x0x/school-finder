<?php

namespace App\Http\Controllers\M05;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Capacity;
use App\Models\SeatHold;
use App\Services\AuditLogService;
use App\Services\SeatHoldService;
use App\Services\SeatScreenService;
use App\Services\SeatService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * M05 S01/S02 — إجراءات الويب: حفظ السعة من وضع التحرير، الحجوزات (إنشاء · تمديد · تحرير · إتمام
 * التسجيل)، والتصدير.
 */
class SeatActionController extends Controller
{
    use GatesM05;

    public function __construct(
        private SeatService $seats,
        private SeatHoldService $holds,
    ) {}

    /* ---------------- S01: حفظ السعة دفعة ---------------- */

    public function updateMatrix(Request $request): Response
    {
        if ($deny = $this->gate($request, null, null)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', [
            'capacities' => ['required', 'array', 'min:1', 'max:500'],
            'capacities.*' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        $user = $request->user();
        $allowed = Capacity::query()
            ->where('organization_id', $user->organization_id)
            ->whereIn('branch_id', SeatScreenService::branchIds($user))
            ->whereIn('id', array_map('intval', array_keys($data['capacities'])))
            ->get();

        if ($allowed->count() !== count($data['capacities'])) {
            return $this->deny('m05.record', true);
        }

        $saved = false;
        $response = $this->attempt(
            function () use ($user, $data, $allowed, &$saved) {
                $this->seats->updateCapacities($user, $data['capacities'], $allowed);
                $saved = true;
            },
            __('m05.matrix.saved_flash'),
        );

        return $saved ? $response->with('m05_matrix_saved', true) : $response;
    }

    /* ---------------- S01: نشر حالة التوفّر — حقل منشور منفصل عن رقم المقاعد (المرجع §6.2) ---------------- */

    public function updateAvailability(Request $request, Capacity $capacity): Response
    {
        if ($deny = $this->gate($request, (int) $capacity->organization_id, (int) $capacity->branch_id)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05.availability_'.$capacity->id, [
            // '' = سحب النشر (null)؛ المجال مقفول: متاح|محدود|مكتمل|قائمة انتظار.
            'availability' => ['nullable', 'string', \Illuminate\Validation\Rule::in(['', ...Capacity::AVAILABILITIES])],
        ]);
        $value = $data['availability'] === '' ? null : $data['availability'];

        return $this->attempt(
            fn () => $this->seats->updateAvailability($request->user(), $capacity, $value),
            $value === null ? __('m05.availability.unpublished_flash') : __('m05.availability.saved_flash'),
        );
    }

    /* ---------------- S02: الحجوزات ---------------- */

    public function storeHold(Request $request): Response
    {
        $data = $request->validateWithBag('m05', ['application_id' => ['required', 'integer']]);
        $application = Application::find($data['application_id']);

        if (! $application) {
            return back()->withErrors(['application_id' => __('validation.exists', ['attribute' => 'application_id'])], 'm05');
        }

        if ($deny = $this->gate($request, (int) $application->organization_id, (int) $application->branch_id)) {
            return $deny;
        }

        return $this->attempt(
            fn () => $this->holds->create($request->user(), $application),
            __('m05.holds.flash.created'),
        );
    }

    public function extendHold(Request $request, SeatHold $hold): Response
    {
        if ($deny = $this->gate($request, (int) $hold->organization_id, (int) $hold->branch_id)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', ['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->attempt(
            fn () => $this->holds->extend($request->user(), $hold, $data['reason']),
            __('m05.holds.flash.extended', ['no' => $hold->number]),
        );
    }

    public function releaseHold(Request $request, SeatHold $hold): Response
    {
        if ($deny = $this->gate($request, (int) $hold->organization_id, (int) $hold->branch_id)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', ['reason' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->attempt(
            fn () => $this->holds->release($request->user(), $hold, $data['reason']),
            __('m05.holds.flash.released', ['no' => $hold->number]),
        );
    }

    public function convertHold(Request $request, SeatHold $hold): Response
    {
        if ($deny = $this->gate($request, (int) $hold->organization_id, (int) $hold->branch_id)) {
            return $deny;
        }

        $data = $request->validateWithBag('m05', ['registration_number' => ['nullable', 'string', 'max:40']]);

        return $this->attempt(
            fn () => $this->holds->convert($request->user(), $hold, $data['registration_number'] ?? null),
            __('m05.holds.flash.converted', ['no' => $hold->number]),
        );
    }

    /* ---------------- التصدير (m05.export) ---------------- */

    public function export(Request $request, SeatScreenService $screens, AuditLogService $audit): Response
    {
        if ($deny = $this->gate($request, null, null, 'export')) {
            return $deny;
        }

        $tab = $request->query('tab') === 'reservations' ? 'reservations' : 'capacity';
        $user = $request->user();
        $year = $request->query('year');
        $filters = [
            'year' => $year && \App\Models\AcademicYear::where('organization_id', $user->organization_id)->whereKey($year)->exists() ? (int) $year : \App\Support\PanelContext::selectedYear()?->id,
            'branch' => in_array((int) $request->query('branch'), SeatScreenService::branchIds($user), true) ? (int) $request->query('branch') : null,
            'stage' => in_array($request->query('stage'), [...config('schoolfinder.seats.stages', []), 'none'], true) ? $request->query('stage') : null,
        ];

        if ($tab === 'reservations') {
            $data = $screens->holds($user, $filters + ['view' => in_array($request->query('view'), SeatScreenService::HOLD_VIEWS, true) ? $request->query('view') : 'all']);
            $header = __('m05.export.holds_header');
            $lines = $data['rows']->map(fn ($r) => [
                $r['hold']->number, $r['hold']->application?->reference, $r['hold']->application?->full_name,
                $r['hold']->grade, $r['hold']->branch?->name, $r['hold']->starts_at?->format('Y-m-d'),
                $r['hold']->ends_at?->format('Y-m-d'), __('m05.holds.status.'.$r['hold']->status),
            ]);
        } else {
            $data = $screens->matrix($user, $filters);
            $header = __('m05.export.matrix_header');
            $lines = $data['rows']->map(fn ($r) => [
                SeatScreenService::stageLabel($r['capacity']->stage), $r['capacity']->grade, $r['capacity']->branch?->name,
                $r['capacity']->academicYear?->name, $r['capacity']->approved, $r['continuing'], $r['new'],
                $r['holds'], $r['available'], $r['pct'].'%',
            ]);
        }

        $audit->log('seats.exported', 'M05', null, null, null, ['tab' => $tab, 'rows' => $lines->count()], $user->id, $user->organization_id);

        $filename = 'm05-'.$tab.'-'.now()->format('Ymd-His').'.csv';

        return new StreamedResponse(function () use ($header, $lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($lines as $line) {
                fputcsv($out, array_map(fn ($v) => self::csvSafe($v), $line));
            }
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /** حقن صيغ CSV: قيمة تبدأ بـ = + - @ تُسبق بفاصلة عليا. */
    private static function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return Str::startsWith($value, ['=', '+', '-', '@']) && ! is_numeric($value) ? "'".$value : $value;
    }
}
