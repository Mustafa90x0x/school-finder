<?php

namespace App\Http\Controllers\Team;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\SettingService;
use App\Services\Team\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * قبول دعوة عضو (خارج جلسة الدخول). الرمز في الرابط؛ لا يُكشف للزائر سبب بطلان الرابط
 * (مجهول/مقبول/ملغى/منتهٍ) — رسالة واحدة. القبول يُنشئ الحساب بالدور والنطاق المحفوظين في الدعوة.
 */
class InvitationAcceptController extends Controller
{
    public function __construct(private InvitationService $invitations) {}

    public function show(string $token): View
    {
        $invitation = $this->invitations->findUsable($token);

        return view('team.invitation-accept', [
            'invitation' => $invitation,
            'organization' => $invitation ? Organization::find($invitation->organization_id) : null,
            'token' => $token,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->findUsable($token);

        if ($invitation === null) {
            return back()->withErrors(['token' => __('m09m10.invitations.errors.invalid_link')]);
        }

        $organization = Organization::find($invitation->organization_id);

        $request->validate([
            'password' => ['required', 'confirmed', ...app(SettingService::class)->passwordRules($organization)],
        ]);

        try {
            $this->invitations->accept($token, $request->input('password'));
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return redirect()->route('login')->with('status', __('m09m10.invitations.accepted_login'));
    }
}
