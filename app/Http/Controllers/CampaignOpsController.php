<?php

namespace App\Http\Controllers;

use App\Models\AdsCampaign;
use App\Models\AdsCampaignCreative;
use App\Services\Ads\CampaignOpsService;
use App\Services\CampaignService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * M07 — إجراءات ملف الحملة وقائمتها (تصاميم 38 و43 و44): نسخ إلى مسودة، ترقية الباقة،
 * تعديل الاستهداف بعد الإطلاق (إصدار جديد)، إضافة نسخة محتوى (قيد المراجعة).
 * كل إجراء: الحملة في المؤسسة ونطاق الفروع (وإلا 403 بصفحة النقص) + صلاحية m07.record.
 */
class CampaignOpsController extends Controller
{
    public function __construct(private CampaignOpsService $ops) {}

    private function deny(): Response
    {
        return response()->view('errors.permission', ['module' => 'M07', 'requiredPermission' => 'm07.record', 'record' => true], 403);
    }

    private function allowed(Request $request, AdsCampaign $campaign): bool
    {
        return $this->ops->canSee($request->user(), $campaign) && CampaignOpsService::canManage($request->user());
    }

    private function fail(ValidationException $e, string $bag = 'status_form'): RedirectResponse
    {
        $errors = $e->errors();

        return back()->withErrors([...$errors, $bag => collect($errors)->flatten()->implode(' • ')])->withInput();
    }

    public function duplicate(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->allowed($request, $campaign)) {
            return $this->deny();
        }

        $copy = $this->ops->duplicate($request->user(), $campaign);
        $step = app(CampaignService::class)->nextStep($copy);

        return redirect()->route('campaigns.create', ['step' => $step, 'campaign' => $copy->id])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m07.duplicate.done', ['name' => $copy->name])]);
    }

    public function upgrade(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->allowed($request, $campaign)) {
            return $this->deny();
        }

        $data = $request->validate([
            'package' => ['required', Rule::in(array_keys(CampaignService::packages()))],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('organization_id', $request->user()->organization_id)],
        ]);

        try {
            $updated = $this->ops->upgrade($request->user(), $campaign, $data['package'], (int) $data['payment_method_id']);
        } catch (ValidationException $e) {
            return $this->fail($e, 'package');
        }

        $message = $updated->pending_package
            ? __('m07.upgrade.invoice_issued', ['invoice' => \App\Models\Invoice::whereKey($updated->pending_invoice_id)->value('number')])
            : __('m07.upgrade.done', ['package' => __('messages.campaigns.packages.'.$updated->package.'.name')]);

        return redirect()->route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])
            ->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    /** نموذج التعديل بعد الإطلاق — يعيد استخدام خطوتي المعالج 1 و2 بنمط «تعديل». */
    public function edit(Request $request, AdsCampaign $campaign, string $section): \Illuminate\View\View|RedirectResponse|Response
    {
        if (! $this->allowed($request, $campaign)) {
            return $this->deny();
        }
        if ($campaign->status === 'draft') {
            return redirect()->route('campaigns.create', ['step' => $section === 'targeting' ? 1 : 2, 'campaign' => $campaign->id]);
        }
        if (! CampaignOpsService::isLive($campaign)) {
            return redirect()->route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])
                ->with('sf_toast', ['type' => 'info', 'message' => __('m07.show.edit_live_only')]);
        }

        $step = $section === 'targeting' ? 1 : 2;
        $data = app(CampaignController::class)->wizardViewData($request, $campaign, $step);

        return view('campaigns.create', [...$data, 'mode' => 'edit', 'section' => $section]);
    }

    public function updateTargeting(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->allowed($request, $campaign)) {
            return $this->deny();
        }
        if ($this->stale($request, $campaign)) {
            return back()->withErrors(['conflict' => __('m07.wizard.stale')])->withInput();
        }

        $geo = CampaignService::geography($request->user()->organization_id);
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'outcome' => ['required', Rule::in(array_keys(CampaignService::outcomes()))],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('organization_id', $request->user()->organization_id)],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $request->user()->organization_id)],
            'governorate' => ['required', Rule::in(array_keys($geo))],
            'area' => [Rule::requiredIf(fn () => ($geo[$request->input('governorate')] ?? []) !== []), 'nullable', 'string', 'max:60'],
            'neighborhoods' => ['nullable', 'array'],
            'neighborhoods.*' => ['string', 'max:60'],
            'stages' => ['required', 'array', 'min:1'],
            'stages.*' => [Rule::in(CampaignService::stages())],
            'curricula' => ['nullable', 'array'],
            'curricula.*' => [Rule::in(CampaignService::curricula())],
        ], [], __('messages.campaigns.wizard_attributes'));

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'step_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        $before = (int) $campaign->version;
        try {
            $updated = $this->ops->reviseTargeting($request->user(), $campaign, $validator->validated());
        } catch (ValidationException $e) {
            return $this->fail($e, 'step_form');
        }

        return redirect()->route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])
            ->with('sf_toast', ['type' => 'success', 'message' => $updated->version > $before
                ? __('m07.edit.saved', ['v' => $updated->version]) : __('m07.edit.unchanged')]);
    }

    public function storeCreative(Request $request, AdsCampaign $campaign): RedirectResponse|Response
    {
        if (! $this->allowed($request, $campaign)) {
            return $this->deny();
        }

        $validator = Validator::make($request->all(), [
            'headline' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:150'],
            'cta' => ['required', Rule::in(CampaignService::ctasFor($campaign->outcome))],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('schoolfinder.campaigns.image.max_kb', 5120)],
        ], [], __('messages.campaigns.wizard_attributes'));

        if ($validator->fails()) {
            return back()->withErrors([...$validator->errors()->toArray(), 'step_form' => collect($validator->errors()->all())->implode(' • ')])->withInput();
        }

        try {
            $creative = $this->ops->addCreative($request->user(), $campaign, $validator->validated(), $request->file('image'));
        } catch (ValidationException $e) {
            return $this->fail($e, 'step_form');
        }

        return redirect()->route('campaigns.show', ['campaign' => $campaign, 'tab' => 'settings'])
            ->with('sf_toast', ['type' => 'success', 'message' => __('m07.edit.creative_added', ['label' => $creative->label, 'v' => $creative->version])]);
    }

    public function creativeImage(Request $request, AdsCampaign $campaign, int $creative)
    {
        $row = AdsCampaignCreative::where('campaign_id', $campaign->id)->whereKey($creative)->first();
        if (! $this->ops->canSee($request->user(), $campaign) || ! $row?->image_path || ! Storage::disk('local')->exists($row->image_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($row->image_path, null, ['Cache-Control' => 'private, max-age=300']);
    }

    private function stale(Request $request, AdsCampaign $campaign): bool
    {
        return $request->filled('loaded_at') && $campaign->updated_at
            && $campaign->updated_at->timestamp > (int) $request->input('loaded_at');
    }
}
