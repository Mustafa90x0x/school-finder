<?php

namespace App\Http\Controllers\Api\V1\M01M02;

use App\Http\Api\ApiEnvelope;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\DeliveryLogResource;
use App\Http\Resources\InquiryResource;
use App\Http\Resources\MessageTemplateResource;
use App\Models\Inquiry;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Visit;
use App\Services\Comms\TemplateRenderer;
use App\Services\CommsService;
use App\Services\InquiryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * تطبيق الهاتف — القوالب المعتمدة من داخل محادثة العميل، والتذكير بالموعد.
 *
 * الإرسال نفسه هو CommsService::send كما هو (اعتماد القالب، تفعيل القناة، متغيرات السجل) —
 * لا قاعدة جديدة هنا. الصلاحية مزدوجة: السجل داخل النطاق بصلاحية موديوله (m02/m03.record)
 * **و** صلاحية التواصل نفسها كما في POST /communications/send — القراءة m12.screen والإرسال
 * m12.record. لا يُرسل من الهاتف من لا يُرسل من لوحة الويب. والإرسال يُسجَّل أيضاً رسالةً
 * صادرة في محادثة الاستفسار (إن وُجدت) فتظهر في المحادثة وتُحتسب رداً.
 */
class LeadMessagingController extends ApiController
{
    public function __construct(
        private readonly CommsService $comms,
        private readonly InquiryService $inquiries,
    ) {}

    private function findLead(Request $request, int $id): Opportunity
    {
        $lead = Opportunity::find($id);
        $this->authorizeRecord($request, $lead, 'M02', 'lead');

        return $lead;
    }

    /**
     * GET /leads/{id}/templates — القوالب القابلة للإرسال لهذا العميل الآن:
     * معتمدة ومفعّلة وقناتها مفعّلة، مع معاينة النص بمتغيرات السجل وهل ينقصه شيء.
     */
    public function templates(Request $request, int $id): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M12', 'screen');
        $scenario = $request->query('scenario');
        $enabled = CommsService::enabledChannelsFor($lead->organization_id);
        $renderer = app(TemplateRenderer::class);

        $templates = MessageTemplate::where('organization_id', $lead->organization_id)
            ->where('is_approved', true)
            ->where('is_active', true)
            ->orderByRaw('case when scenario = ? then 0 else 1 end', [(string) $scenario])
            ->orderBy('name')
            ->get()
            ->filter(fn (MessageTemplate $t) => (bool) ($enabled[$t->channel] ?? false))
            ->values();

        return ApiEnvelope::item($templates->map(function (MessageTemplate $t) use ($request, $renderer, $lead) {
            $rendered = $renderer->render($t, $lead);

            return MessageTemplateResource::make($t)->resolve($request) + [
                'preview' => $rendered['body'],
                'missing_variables' => $rendered['missing'],
                'sendable' => (bool) $rendered['sendable'] && TemplateRenderer::unknownVariables($t) === [],
            ];
        })->all());
    }

    /**
     * POST /leads/{id}/templates/{template}/send — إرسال قالب معتمد للعميل.
     * inquiry_id (اختياري): المحادثة التي يُسجَّل فيها الإرسال رداً صادراً.
     */
    public function send(Request $request, int $id, int $template): JsonResponse
    {
        $lead = $this->findLead($request, $id);
        $this->assertLevel($request, 'M02');
        $this->assertLevel($request, 'M12');

        $data = $request->validate([
            'inquiry_id' => ['nullable', 'integer'],
        ]);

        $model = MessageTemplate::where('organization_id', $lead->organization_id)->find($template);

        if ($model === null || ! $model->is_approved || ! $model->is_active) {
            throw ValidationException::withMessages(['template' => __('api.errors.template_not_sendable')]);
        }

        [$log, $reply] = $this->deliver($request, $lead, $model, isset($data['inquiry_id']) ? (int) $data['inquiry_id'] : null);

        return ApiEnvelope::created(DeliveryLogResource::make($log), meta: [
            'reply' => $reply ? InquiryResource::make($reply->load('sender'))->resolve($request) : null,
        ]);
    }

    /**
     * POST /visits/{id}/remind — تذكير ولي الأمر بموعده بقالب «تذكير بالزيارة» المعتمد.
     * يتطلب m03.record وموعداً قائماً لم يبدأ.
     */
    public function remind(Request $request, int $id): JsonResponse
    {
        $visit = Visit::find($id);
        $this->authorizeRecord($request, $visit, 'M03', 'visit');
        $this->assertLevel($request, 'M03');
        $this->assertLevel($request, 'M12');

        if (! $visit->isLive() || $visit->scheduled_at === null || ! $visit->scheduled_at->isFuture()) {
            throw ValidationException::withMessages(['visit' => __('api.errors.remind_not_live')]);
        }

        $lead = $visit->opportunity;
        $enabled = CommsService::enabledChannelsFor($visit->organization_id);

        $template = MessageTemplate::where('organization_id', $visit->organization_id)
            ->where('scenario', 'visit_reminder')
            ->where('is_approved', true)
            ->where('is_active', true)
            ->orderByRaw("case when channel = 'whatsapp' then 0 else 1 end")
            ->get()
            ->first(fn (MessageTemplate $t) => (bool) ($enabled[$t->channel] ?? false));

        if ($template === null || $lead === null) {
            throw ValidationException::withMessages(['template' => __('api.errors.no_reminder_template')]);
        }

        $root = Inquiry::query()->threads()
            ->where('opportunity_id', $lead->id)
            ->where('processing_status', '!=', 'closed')
            ->latest('id')
            ->first();

        [$log, $reply] = $this->deliver($request, $lead, $template, $root?->id);

        return ApiEnvelope::created(DeliveryLogResource::make($log), meta: [
            'template' => ['id' => (int) $template->id, 'name' => $template->name, 'channel' => $template->channel],
            'reply' => $reply ? InquiryResource::make($reply->load('sender'))->resolve($request) : null,
        ]);
    }

    /**
     * الإرسال + تسجيله في المحادثة.
     *
     * @return array{0: \App\Models\DeliveryLog, 1: ?Inquiry}
     */
    private function deliver(Request $request, Opportunity $lead, MessageTemplate $template, ?int $inquiryId): array
    {
        $user = $request->user();

        return DB::transaction(function () use ($user, $lead, $template, $inquiryId) {
            $log = $this->comms->send($user, $template, (string) $template->channel, (int) $lead->id);

            $reply = null;
            if ($inquiryId !== null) {
                $root = Inquiry::query()->threads()
                    ->where('opportunity_id', $lead->id)
                    ->where('organization_id', $lead->organization_id)
                    ->find($inquiryId);

                if ($root !== null && $root->processing_status !== 'closed') {
                    $body = app(TemplateRenderer::class)->render($template, $lead)['body'];

                    $reply = $this->inquiries->addMessage($user, $lead, [
                        'channel' => (string) $template->channel,
                        'direction' => 'out',
                        'status' => 'submitted',
                        'content' => mb_substr((string) $body, 0, 2000),
                        'parent_id' => $root->id,
                    ]);
                }
            }

            return [$log, $reply];
        });
    }
}
