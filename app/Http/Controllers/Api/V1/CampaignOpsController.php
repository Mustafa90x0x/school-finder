<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\CampaignResource;
use App\Models\AdsCampaign;
use App\Models\Invoice;
use App\Services\Ads\CampaignOpsService;
use App\Services\CampaignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * M07 — مرآة /api/v1 لشاشات الحملات (38) وملف الحملة (43، 44):
 * القائمة بالحالة المعروضة والنتائج المنسوبة، الأداء، النسخ إلى مسودة، الإصدارات،
 * تعديل الاستهداف بعد الإطلاق، نسخ المحتوى، وترقية الباقة.
 * النطاق: المؤسسة + نطاق الفروع (خارجه 404)؛ الكتابة m07.record.
 */
class CampaignOpsController extends ApiController
{
    public function __construct(private CampaignOpsService $ops) {}

    private function find(Request $request, int $id): AdsCampaign
    {
        return app(CampaignController::class)->findCampaign($request, $id);
    }

    private function present(Request $request, AdsCampaign $campaign): array
    {
        return CampaignResource::make($campaign)->resolve($request);
    }

    /**
     * GET /campaigns/overview?state=&package=&branch_id=&stage=&month=&page=&per_page=
     *
     * قائمة الحملات كما في تصميم S01: الحالة المعروضة (active/draft/paused/ended/blocked) بعدّاداتها،
     * والنتائج المنسوبة لكل حملة (فرص · طلبات مرسلة · تسجيلات).
     */
    public function overview(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');

        $data = $request->validate([
            'state' => ['sometimes', 'nullable', Rule::in(['active', 'draft', 'paused', 'ended', 'blocked'])],
            'package' => ['sometimes', 'nullable', Rule::in([...array_keys(CampaignService::packages()), 'none'])],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'stage' => ['sometimes', 'nullable', Rule::in(CampaignService::stages())],
            'month' => ['sometimes', 'nullable', 'date_format:Y-m'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $user = $request->user();
        $this->ops->expireDue($user->organization_id);

        $listing = $this->ops->listing($user, array_filter([
            'state' => $data['state'] ?? null, 'package' => $data['package'] ?? null, 'branch' => $data['branch_id'] ?? null,
            'stage' => $data['stage'] ?? null, 'month' => $data['month'] ?? null,
        ]));

        $perPage = (int) ($data['per_page'] ?? 20);
        $page = (int) ($data['page'] ?? 1);
        $rows = $listing['rows']->forPage($page, $perPage)->values();
        $results = $this->ops->results($user->organization_id, $rows->pluck('id')->all());

        return ApiEnvelope::item([
            'campaigns' => $rows->map(fn (AdsCampaign $c) => $this->present($request, $c) + [
                'results' => $c->status === 'draft' ? null : ($results[$c->id] ?? null),
                'price_per_week' => $c->package ? (CampaignService::packages()[$c->package]['price'] ?? null) : null,
            ])->all(),
            'counts' => $listing['counts'],
        ], [
            'page' => $page, 'per_page' => $perPage, 'total' => $listing['rows']->count(),
        ]);
    }

    /** GET /campaigns/{id}/performance — الملخص والأداء (S03 T1). */
    public function performance(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->ops->syncPayment($this->find($request, $id));

        return ApiEnvelope::item([
            'campaign' => $this->present($request, $campaign),
            'performance' => $this->ops->performance($campaign),
            'attribution' => [
                'model' => null,
                'model_codified' => (bool) config('schoolfinder.attribution.model_codified'),
                'definition_version' => config('schoolfinder.attribution.definition_version'),
            ],
            'upgrade' => [
                'blocked_reason' => $this->ops->upgradeBlocker($request->user(), $campaign),
                'targets' => collect(CampaignOpsService::upgradeTargets($campaign->package))
                    ->map(fn ($p) => ['package' => $p, 'amount' => CampaignOpsService::upgradeAmount($campaign, $p)])->values()->all(),
            ],
            'gateway_connected' => CampaignOpsService::gatewayConnected(),
        ]);
    }

    /** POST /campaigns/{id}/duplicate — نسخ إلى مسودة (بلا باقة ولا فترة ولا دفع). */
    public function duplicate(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $copy = $this->ops->duplicate($request->user(), $this->find($request, $id));

        return ApiEnvelope::created($this->present($request, $copy), null, [
            'next_step' => app(CampaignService::class)->nextStep($copy),
        ]);
    }

    /** GET /campaigns/{id}/versions — لقطات الإصدارات السابقة. */
    public function versions(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->find($request, $id);

        return ApiEnvelope::item([
            'version' => (int) $campaign->version,
            'versions' => $campaign->versions()->latest('version')->get()->map(fn ($v) => [
                'version' => $v->version, 'section' => $v->section, 'changes' => $v->changes, 'snapshot' => $v->snapshot,
                'created_by' => $v->created_by, 'created_at' => $v->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /** PUT /campaigns/{id}/targeting — تعديل الاستهداف بعد الإطلاق (يرفع الإصدار إن تغيّر شيء). */
    public function targeting(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->find($request, $id);
        $orgId = $this->organizationId($request);
        $geo = CampaignService::geography($orgId);

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'outcome' => ['required', Rule::in(array_keys(CampaignService::outcomes()))],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('organization_id', $orgId)],
            'academic_year_id' => ['required', 'integer', Rule::exists('academic_years', 'id')->where('organization_id', $orgId)],
            'governorate' => ['required', Rule::in(array_keys($geo))],
            'area' => [Rule::requiredIf(fn () => ($geo[$request->input('governorate')] ?? []) !== []), 'nullable', 'string', 'max:60'],
            'neighborhoods' => ['nullable', 'array'],
            'neighborhoods.*' => ['string', 'max:60'],
            'stages' => ['required', 'array', 'min:1'],
            'stages.*' => [Rule::in(CampaignService::stages())],
            'curricula' => ['nullable', 'array'],
            'curricula.*' => [Rule::in(CampaignService::curricula())],
        ]);

        $before = (int) $campaign->version;
        $updated = $this->ops->reviseTargeting($request->user(), $campaign, $data);

        return ApiEnvelope::item($this->present($request, $updated), ['revised' => $updated->version > $before]);
    }

    /** GET /campaigns/{id}/creatives — نسخ المحتوى (أ، ب، …) وحالتها. */
    public function creatives(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07', 'screen');
        $campaign = $this->find($request, $id);

        return ApiEnvelope::item(['creatives' => $this->ops->creatives($campaign)->map(fn ($c) => $this->creative($c))->values()->all()]);
    }

    /** POST /campaigns/{id}/creatives — إضافة نسخة (multipart عند إرفاق صورة)؛ تبقى in_review. */
    public function storeCreative(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->find($request, $id);

        $data = $request->validate([
            'headline' => ['required', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:150'],
            'cta' => ['required', Rule::in(CampaignService::ctasFor($campaign->outcome))],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('schoolfinder.campaigns.image.max_kb', 5120)],
        ]);

        $creative = $this->ops->addCreative($request->user(), $campaign, $data, $request->file('image'));

        return ApiEnvelope::created($this->creative($creative), null, ['version' => (int) $campaign->fresh()->version]);
    }

    /** POST /campaigns/{id}/upgrade — ترقية الباقة (خصم عبر البوابة، أو فاتورة pending إن لم تتصل). */
    public function upgrade(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M07');
        $campaign = $this->find($request, $id);

        $data = $request->validate([
            'package' => ['required', Rule::in(array_keys(CampaignService::packages()))],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('organization_id', $this->organizationId($request))],
        ]);

        $updated = $this->ops->upgrade($request->user(), $campaign, $data['package'], (int) $data['payment_method_id']);

        return ApiEnvelope::item($this->present($request, $updated), [
            'action' => $updated->pending_package ? 'invoice_issued' : 'upgraded',
            'invoice' => $updated->pending_invoice_id ? Invoice::whereKey($updated->pending_invoice_id)->value('number') : null,
        ]);
    }

    private function creative($c): array
    {
        return [
            'id' => $c->exists ? (int) $c->id : null,
            'label' => $c->label,
            'headline' => $c->headline,
            'body' => $c->body,
            'cta' => $c->cta,
            'status' => $c->status,
            'version' => (int) $c->version,
            'has_image' => filled($c->image_path) && Storage::disk('local')->exists((string) $c->image_path),
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }
}
