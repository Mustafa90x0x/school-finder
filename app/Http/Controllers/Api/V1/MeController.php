<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Http\Resources\MePayload;
use App\Support\ModuleCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * هوية المستدعي: /me وما يبنيه منها.
 *
 * نقطة واحدة يجيب عنها العميل قبل أول شاشة: من أنا، ما صلاحياتي،
 * وما الموديولات المفتوحة. بدونها لا يستطيع بناء تنقّل أعمى.
 */
class MeController extends ApiController
{
    /**
     * GET /me
     */
    public function show(Request $request): JsonResponse
    {
        return ApiEnvelope::item(MePayload::for($request->user()));
    }

    /**
     * GET /me/capabilities
     *
     * نفس ما في /me بدون الهوية، فالعميل الذي يخزّن /me لا يحتاج
     * نداءً ثانياً إن أراد تحديث القدرات وحدها.
     */
    public function capabilities(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiEnvelope::item([
            'modules' => MePayload::modules($user),
            'permissions' => MePayload::permissionKeys($user),
            'admin_keys' => MePayload::adminKeys($user),
            'covers_all_branches' => \App\Services\PermissionScopeService::coversAllBranches($user, $user->organization_id),
        ]);
    }

    /**
     * GET /me/branches
     *
     * الفروع داخل نطاق المستخدم فقط: عميل يحتاج قائمة أفرع صالحة
     * للمرشّحات، ولا يجب أن يكتشف وجود فرع خارج نطاقه.
     */
    public function branches(Request $request): JsonResponse
    {
        $user = $request->user();

        $branches = \App\Models\Branch::query()
            ->where('organization_id', $user->organization_id)
            ->when(
                fn () => ! \App\Services\PermissionScopeService::coversAllBranches($user, $user->organization_id),
                fn ($q) => $q->whereIn('id', \App\Services\PermissionScopeService::branchScope($user, $user->organization_id) ?: [0]),
            )
            ->orderBy('sort')
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'address', 'is_active']);

        return ApiEnvelope::collection($branches);
    }

    /**
     * GET /me/catalog — ثوابت العرض القابلة لإعادة الاستخدام.
     *
     * القيم هنا هي نفس التي يستخدمها الخادم، فتُغني العميل عن تكرار
     * التسمية العربية والإنجليزية في تطبيقه.
     */
    public function catalog(Request $request): JsonResponse
    {
        $user = $request->user();

        $modules = [];

        foreach (ModuleCatalog::all() as $code => $module) {
            $modules[] = [
                'code' => $code,
                'key' => $module['key'] ?? null,
                'name' => $module['name'] ?? null,
                'group' => $module['group'] ?? null,
                'screen_permission' => $this->screenPermission($code),
            ];
        }

        return ApiEnvelope::item([
            'api_version' => config('api.version', 'v1'),
            'modules' => $modules,
            'module_groups' => ModuleCatalog::groups(),
            'lead_stages' => \App\Services\OpportunityService::stages(),
            'visit_statuses' => \App\Services\VisitService::statuses(),
            'visit_results' => \App\Services\VisitService::validResults(),
            'application_statuses' => \App\Services\ApplicationService::statuses(),
            'document_statuses' => ['missing', 'submitted', 'approved'],
            'document_types' => collect(config('schoolfinder.application.documents', []))
                ->map(fn (array $d) => [
                    'key' => $d['key'],
                    'name' => $d['name'],
                    'required' => (bool) ($d['required'] ?? false),
                ])->values()->all(),
            'campaign_statuses' => \App\Services\CampaignService::statuses(),
            'campaign_objectives' => \App\Services\CampaignService::objectives(),
            'comm_channels' => \App\Services\CommsService::channelKeys(),
            'setting_groups' => (new \App\Services\SettingService)->groups(),
            'currencies' => \App\Services\CurrencyService::codes(),
            'permission_levels' => \App\Services\TeamService::levels(),
        ]);
    }
}
