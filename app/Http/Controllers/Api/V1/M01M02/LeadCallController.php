<?php

namespace App\Http\Controllers\Api\V1\M01M02;

use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Opportunity;
use App\Services\CallService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * m01m02 — مكالمات الفرصة على /api/v1 (لوحة التصميم ص 7–8).
 * القراءة بـ m02.screen ضمن نطاق السجل؛ التسجيل يتطلب m02.record، ويُرفض على فرصة مغلقة (409 opportunity_closed).
 */
class LeadCallController extends ApiController
{
    public function __construct(private readonly CallService $calls) {}

    private function findLead(Request $request, int $id): Opportunity
    {
        $lead = Opportunity::find($id);
        $this->authorizeRecord($request, $lead, 'M02', 'lead');

        return $lead;
    }

    /** GET /leads/{id}/calls */
    public function index(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);

        return ApiEnvelope::item($lead->calls()->with('author')->get()->map(fn ($c) => CallService::toArray($c))->all());
    }

    /** POST /leads/{id}/calls */
    public function store(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $data = $request->validate(CallService::rules());

        $call = $this->calls->log($request->user(), $lead, $data);

        return ApiEnvelope::created(CallService::toArray($call->load('author')));
    }
}
