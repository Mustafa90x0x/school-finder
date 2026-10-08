<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Api\ApiEnvelope;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Services\Comms\CommsProviderRegistry;
use App\Services\Comms\TemplateRenderer;
use App\Services\CommsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * M12 — ما أضافته شاشات التصميم (ص 76–78) فوق CommsController القائم:
 * ملخص سجل التسليم (الأرقام وأسباب الفشل)، معاينة قالب بمتغيرات من سجل حقيقي، وحالة موفري الإرسال.
 */
class CommsInsightController extends ApiController
{
    /**
     * GET /communications/deliveries/summary
     *
     * نفس نطاق الفروع والمرشحات المعروضة في الشاشة: channel · status · period (today|7d|30d).
     */
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['nullable', 'string', 'in:'.implode(',', CommsService::channelKeys())],
            'period' => ['nullable', 'string', 'in:today,7d,30d'],
        ]);

        $base = CommsService::scopedDeliveries($request->user())
            ->when($data['channel'] ?? null, fn ($q, $v) => $q->where('channel', $v));
        CommsService::applyPeriod($base, $data['period'] ?? 'all');

        return ApiEnvelope::item(CommsService::summary($base), [
            'period' => $data['period'] ?? 'all',
            'failure_reasons' => CommsService::failureReasons(),
        ]);
    }

    /**
     * GET /communications/templates/{id}/preview?opportunity_id=
     *
     * المتغيرات تُملأ من السجل المرتبط فقط؛ sendable=false حين يبقى متغير غير معروف أو قيمة غائبة.
     */
    public function preview(Request $request, int $id, TemplateRenderer $renderer): JsonResponse
    {
        $template = MessageTemplate::find($id);
        $this->authorizeRecord($request, $template, 'M12', 'template');

        $data = $request->validate(['opportunity_id' => ['nullable', 'integer']]);
        $opportunity = null;
        if (isset($data['opportunity_id'])) {
            $opportunity = Opportunity::find((int) $data['opportunity_id']);
            $this->authorizeRecord($request, $opportunity, 'M12', 'opportunity');
        }

        return ApiEnvelope::item([
            'template_id' => $template->id,
            'opportunity_id' => $opportunity?->id,
            'variables' => TemplateRenderer::variables($template->subject, $template->body),
        ] + $renderer->render($template, $opportunity));
    }

    /**
     * GET /communications/providers
     *
     * لا مشغّل موفر منفّذ في هذا الإصدار: كل القنوات connected=false، والإرسال تسجيل يدوي.
     */
    public function providers(CommsProviderRegistry $providers): JsonResponse
    {
        return ApiEnvelope::collection(collect(CommsService::channelKeys())->map(fn ($key) => [
            'channel' => $key,
            'template_approval' => $providers->templateApprovalState($key),
        ] + $providers->status($key))->values());
    }
}
