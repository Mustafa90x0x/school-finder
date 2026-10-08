<?php

namespace App\Http\Controllers\M01M02;

use App\Http\Controllers\Controller;
use App\Models\Opportunity;
use App\Services\CallService;
use App\Services\OpportunityService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * ملف العميل (لوحة التصميم ص 5، 7–11) — إجراءات الويب المضافة:
 * «تسجيل مكالمة» و«تعديل» كل بطاقة في نظرة عامة (ولي الأمر · الطفل · الاهتمام).
 * البوابة نفسها في LeadActionController: مؤسسة المستخدم + نطاق فروعه + m02.record.
 */
class LeadFileController extends Controller
{
    public const SECTIONS = ['guardian', 'child', 'interest'];

    public function __construct(private OpportunityService $opportunities, private CallService $calls) {}

    private function gate(Request $request, Opportunity $opportunity): ?Response
    {
        $user = $request->user();
        $inScope = $opportunity->organization_id === $user->organization_id
            && (PermissionScopeService::coversAllBranches($user, $user->organization_id)
                || in_array((int) $opportunity->branch_id, array_map('intval', PermissionScopeService::branchScope($user, $user->organization_id) ?? []), true));

        if (! $inScope) {
            return response()->view('errors.permission', [
                'module' => 'M02', 'requiredPermission' => 'm02.record', 'record' => true, 'outOfScope' => true,
            ], 403);
        }

        if (! PermissionScopeService::can($user, 'M02', 'record')) {
            return response()->view('errors.permission', ['module' => 'M02', 'requiredPermission' => 'm02.record'], 403);
        }

        return null;
    }

    private function fail(ValidationException $e): RedirectResponse
    {
        return back()->withErrors($e->errors(), 'm02')->withInput()
            ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
    }

    /** POST /leads/{opportunity}/calls */
    public function storeCall(Request $request, Opportunity $opportunity): Response
    {
        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $data = $request->validateWithBag('m02', CallService::rules());

        try {
            $this->calls->log($request->user(), $opportunity, $data);
        } catch (ValidationException $e) {
            return $this->fail($e);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('m01m02.calls.logged')]);
    }

    /** PATCH /leads/{opportunity}/profile/{section} — تعديل بطاقة واحدة دون لمس غيرها. */
    public function updateSection(Request $request, Opportunity $opportunity, string $section): Response
    {
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        if ($deny = $this->gate($request, $opportunity)) {
            return $deny;
        }

        $orgId = $request->user()->organization_id;
        $rules = match ($section) {
            'guardian' => [
                'guardian_name' => ['nullable', 'string', 'max:80'],
                'guardian_relation' => ['nullable', 'string', 'max:40'],
                'phone' => ['required', 'string', 'max:20'],
                'email' => ['nullable', 'email', 'max:120'],
                'preferred_language' => ['nullable', 'string', 'max:40'],
            ],
            'child' => [
                'first_name' => ['required', 'string', 'max:60'],
                'last_name' => ['nullable', 'string', 'max:60'],
                'english_name' => ['nullable', 'string', 'max:80'],
                'birth_date' => ['nullable', 'date', 'before:today'],
            ],
            'interest' => [
                'grade' => ['nullable', 'string', 'max:40'],
                'academic_year_id' => ['nullable', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $orgId)],
                'interests' => ['nullable', 'string', 'max:300'],
            ],
        };

        $data = $request->validateWithBag('m02', $rules);

        try {
            $this->opportunities->update($request->user(), $opportunity, $data);
        } catch (ValidationException $e) {
            return $this->fail($e);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => __('m01m02.file.saved')]);
    }
}
