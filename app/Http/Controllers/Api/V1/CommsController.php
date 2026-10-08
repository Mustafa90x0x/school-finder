<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\CommChannelResource;
use App\Http\Resources\DeliveryLogResource;
use App\Http\Resources\MessageTemplateResource;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Services\CommsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M12 — التواصل: القنوات والقوالب وسجل التسليم.
 *
 * ثلاث قواعد تحكم هذا الموديول، وكلها في CommsService لا هنا:
 *   1. القالب يُعتمد قبل الإرسال، والاعتماد إجراء رسمي مُدقَّق.
 *   2. القناة المفعّلة شرط للإرسال لا شرط لعرض الشاشة.
 *   3. «أُرسلت ← سُلّمت ← قُرئت» أحادي الاتجاه، والاستثناء الوحيد
 *      إعادة محاولة الفاشلة: failed → sent.
 *
 * لا تُعاد كتابة هذه القواعد هنا. المتحكم يتحقق من الشكل فقط
 * والخدمة تملك المنطق، وإلا صار هناك مصدران للحقيقة يتفرّقان.
 *
 * نطاق القوائم هنا بالمؤسسة وحدها لا orgScopedQuery فحسب: لا
 * comm_channels ولا message_templates ولا delivery_logs تحمل
 * branch_id أصلاً — هي إعدادات مؤسسة لا سجلات فروع، و scopedQuery
 * يفرض whereIn على عمود غير موجود فينهار الاستعلام.
 */
class CommsController extends ApiController
{
    private const TABS = ['channels', 'templates', 'deliveries'];

    public function __construct(private readonly CommsService $comms)
    {
    }

    /**
     * GET /communications
     *
     * التبويب لا يُسقط بصمت: قيمة مجهولة خطأ تصفية صريح، والعميل
     * يعرف أن اسمه خطأ لا أن الشاشة فارغة.
     */
    public function index(Request $request): JsonResponse
    {
        $tab = $this->filterIn($request, 'tab', self::TABS) ?? 'channels';

        return match ($tab) {
            'templates' => $this->templatesTab($request),
            'deliveries' => $this->deliveriesTab($request),
            default => $this->channelsTab($request),
        };
    }

    /**
     * GET /communications/filters
     */
    public function filters(Request $request): JsonResponse
    {
        return ApiEnvelope::item([
            'tabs' => collect(self::TABS)->map(fn (string $key) => [
                'key' => $key,
                'label' => __('messages.comms.tabs.' . $key),
            ])->values()->all(),
            'channels' => collect(CommsService::channels())->map(fn (array $cfg, string $key) => [
                'key' => $key,
                'label' => CommsService::channelLabel($key),
                'color' => CommsService::channelColor($key),
            ])->values()->all(),
            'scenarios' => collect(CommsService::scenarios())->map(fn (string $key) => [
                'key' => $key,
                'label' => CommsService::scenarioLabel($key),
            ])->values()->all(),
            'statuses' => collect(CommsService::deliveryStatuses())->map(fn (array $meta, string $key) => [
                'key' => $key,
                'label' => CommsService::deliveryStatusLabel($key),
                'color' => $meta['color'] ?? 'gray',
                'is_terminal' => (bool) ($meta['terminal'] ?? false),
            ])->values()->all(),
        ]);
    }

    /**
     * GET /communications/channels/{id}
     */
    public function showChannel(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(CommChannelResource::make($this->findChannel($request, $id)));
    }

    /**
     * PATCH /communications/channels/{id}
     *
     * تبديل حالة قناة تغيير إعداد لا حالة سجل، لكن أثره مباشر على
     * الإرسال، فمستوى record هو المناسب.
     *
     * المسار بمعرّف لا بالمفتاح: مفتاح القناة مجموعة محدّدة
     * (whatsapp, sms, email …) لا يُنشأ، بينما الصف نفسه يُنشأ
     * عند أول تبديل. عنوان بمفتاح لا يصفّر page لا يميّز صفاً
     * غير موجود عن قناة لم تُضبط بعد.
     */
    public function toggleChannel(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $channel = $this->findChannel($request, $id);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            // المرسل المعتمد والملاحظة (شاشة القنوات M12): يُحفظان فقط إن أُرسلا،
            // فطلب التبديل القديم بحقل enabled وحده لا يمسح شيئاً.
            'sender' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $row = $request->hasAny(['sender', 'notes'])
            ? $this->comms->updateChannel($request->user(), (string) $channel->key, [
                'enabled' => (bool) $data['enabled'],
                'sender' => array_key_exists('sender', $data) ? $data['sender'] : $channel->sender,
                'notes' => array_key_exists('notes', $data) ? $data['notes'] : $channel->notes,
            ])
            : $this->comms->setChannelEnabled($request->user(), (string) $channel->key, (bool) $data['enabled']);

        return ApiEnvelope::item(CommChannelResource::make($row));
    }

    /**
     * GET /communications/templates/{id}
     */
    public function showTemplate(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(MessageTemplateResource::make($this->findTemplate($request, $id)));
    }

    /**
     * POST /communications/templates
     */
    public function storeTemplate(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scenario' => ['required', 'string', Rule::in(CommsService::scenarios())],
            'channel' => ['required', 'string', Rule::in(CommsService::channelKeys())],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = $this->comms->createTemplate($request->user(), $data);

        // is_approved false في الجسم: القالب لا يُرسل قبل الاعتماد،
        // فلا داعي ليبتكر العميل ذلك.
        return ApiEnvelope::created(
            MessageTemplateResource::make($template),
            '/api/v1/communications/templates/'.$template->id,
        );
    }

    /**
     * POST /communications/templates/{id}/approve
     */
    public function approveTemplate(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $template = $this->findTemplate($request, $id);

        return ApiEnvelope::item(
            MessageTemplateResource::make($this->comms->approveTemplate($request->user(), $template)),
        );
    }

    /**
     * DELETE /communications/templates/{id}/approval
     *
     * سحب الاعتماد إجراء رسمي معتمد مثل اعتماده، لا مجرد تبديل
     * `is_approved` مخفي: القالب المعتمد قابل للإرسال، وسحبه يعيده
     * إلى انتظار الاعتماد فله أثر على قالب قائم في القائمة.
     *
     * المسار `approval` بمفرده لا `revoke`: المورد هو الاعتماد
     * نفسه، والفعل عليه. `DELETE` لا `PATCH`: لا حالة جديدة
     * تُحفظ، بل يُحذف اعتماد قائم.
     */
    public function revokeTemplateApproval(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $template = $this->findTemplate($request, $id);

        return ApiEnvelope::item(
            MessageTemplateResource::make($this->comms->revokeApproval($request->user(), $template)),
        );
    }

    /**
     * PUT /communications/channels/{key}
     *
     * المسار بالمفتاح لا بالمعرّف، بخلاف `PATCH channels/{id}`:
     * قناة لم تُضبط بعد لا تملك صفاً ولا `id`، فالعنوان بمعرّف
     * يجعل إتمام ضبطها مستحيلاً — الشاشة تعرضها و`is_configured:
     * false` فلا زرّ لها أصلاً. هنا العميل يملك المفتاح من
     * الإعدادات فيستدعي المسار فينشأ الصف أو يُحدَّث، ويردّ
     * `id` بعده.
     *
     * الحقول الثلاثة تُحفظ معاً لأن الضبط configuring واحد:
     * إرسال `enabled` وحده عبر `PATCH` موجود أصلاً، وهذا
     * المسار لضبط القناة كاملةً (المرسل المعتمد والملاحظة).
     */
    public function configureChannel(Request $request, string $key): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'sender' => ['sometimes', 'nullable', 'string', 'max:120'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        /*
         * `updateChannel` يكتب `sender => $data['sender'] ?? null`،
         * فهو يصفّر ما لم يُرسَل. هنا الحقلان `sometimes`، فطلب
         * الضبط بلا مرسل كان يمسح المرسل المعتمد بضغطة — عكس
         * `PATCH channels/{id}` الذي يحفظ الموجود عند غياب الحقل.
         * الغائب يُقرأ من الصف القائم، والمقصد محذوف صراحةً بـ
         * `null` فيبقى قابلاً للمسح.
         */
        $existing = CommChannel::where('organization_id', $this->organizationId($request))
            ->where('key', $key)
            ->first();

        $row = $this->comms->updateChannel($request->user(), $key, [
            'enabled' => (bool) $data['enabled'],
            'sender' => array_key_exists('sender', $data) ? $data['sender'] : $existing?->sender,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $existing?->notes,
        ]);

        return ApiEnvelope::item(CommChannelResource::make($row));
    }

    /**
     * POST /communications/send
     *
     * الإرسال كتابة لا قراءة: يسجّل DeliveryLog ويحرّك last_used_at
     * على القالب. لذلك يُفحص النطاق قبل الخدمة لا بعدها — لو فُحص
     * بعد لأمكن تسجيل سجل لقالب مؤسسة أخرى ثم رفض الرد.
     */
    public function send(Request $request): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $data = $request->validate([
            'template_id' => ['required', 'integer'],
            'channel' => ['required', 'string', Rule::in(CommsService::channelKeys())],
            'opportunity_id' => ['nullable', 'integer'],
        ]);

        $template = $this->findTemplate($request, (int) $data['template_id']);

        // nullable بلا قيمة مُدخلة لا يُنتج مفتاحاً في validated() إطلاقاً،
        // فالقراءة بـ $data['opportunity_id'] ترمي undefined key.
        $opportunityId = isset($data['opportunity_id']) ? (int) $data['opportunity_id'] : null;

        if ($opportunityId !== null) {
            $this->authorizeRecord($request, Opportunity::find($opportunityId), 'M12', 'opportunity');
        }

        $log = $this->comms->send($request->user(), $template, $data['channel'], $opportunityId);

        return ApiEnvelope::created(
            DeliveryLogResource::make($log),
            '/api/v1/communications/deliveries/'.$log->id,
        );
    }

    /**
     * GET /communications/deliveries/{id}
     */
    public function showDelivery(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item(DeliveryLogResource::make($this->findDelivery($request, $id)));
    }

    /**
     * PATCH /communications/deliveries/{id}
     *
     * آلة الحالات كلها في CommsService::updateStatus ومنها الاستثناء
     * الوحيد: failed → sent يعيد المحاولة ويتخطّى كل الحُرّاس. هذا
     * سلوك مقصود لا ثقب، ولذلك الوثيقتان تسمّيانه إعادة محاولة.
     */
    public function updateDeliveryStatus(Request $request, int $id): JsonResponse
    {
        $this->assertLevel($request, 'M12');

        $log = $this->findDelivery($request, $id);

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(array_keys(CommsService::deliveryStatuses()))],
        ]);

        return ApiEnvelope::item(
            DeliveryLogResource::make($this->comms->updateStatus($request->user(), $log, $data['status'])),
        );
    }

    /* ------------------------------------------------------------------ */
    /* التبويبات                                                          */
    /* ------------------------------------------------------------------ */

    /**
     * لا يُبنى من جدول comm_channels وحده: كل قناة في الإعدادات
     * تظهر هنا بحالة enabled الافتراضية حتى لو لم تُضبط بعد. شاشة
     * «القنوات» يجب أن تُعرض قبل أن يكون للمستخدم ما يفعّله.
     */
    private function channelsTab(Request $request): JsonResponse
    {
        $configured = $this->orgScopedQuery($request, CommChannel::class)
            ->get()
            ->keyBy('key');

        $enabled = CommsService::enabledChannelsFor($this->organizationId($request));

        $items = collect(CommsService::channels())->map(function (array $cfg, string $key) use ($configured, $enabled) {
            $row = $configured->get($key);

            if ($row !== null) {
                return CommChannelResource::make($row)->resolve();
            }

            // قناة لم تُضبط بعد: لا id، فبلا مسار تبديل ولا audited_at.
            return [
                'id' => null,
                'key' => $key,
                'label' => CommsService::channelLabel($key),
                'color' => CommsService::channelColor($key),
                'name' => CommsService::channelLabel($key),
                'is_enabled' => (bool) $enabled[$key],
                'is_configured' => false,
                'is_required' => (bool) ($cfg['required'] ?? false),
                'adapter' => null,
                'notes' => null,
                'configured_at' => null,
                'created_at' => null,
                'updated_at' => null,
            ];
        })->values();

        return ApiEnvelope::collection($items, [
            'tab' => 'channels',
            'counts' => [
                'enabled' => collect($enabled)->filter()->count(),
                'configured' => $configured->count(),
                'total' => count($enabled),
            ],
        ]);
    }

    private function templatesTab(Request $request): JsonResponse
    {
        $base = $this->orgScopedQuery($request, MessageTemplate::class);

        if ($request->filled('channel')) {
            $base->where('channel', $this->filterIn($request, 'channel', CommsService::channelKeys()));
        }

        if ($request->filled('scenario')) {
            $base->where('scenario', $this->filterIn($request, 'scenario', CommsService::scenarios()));
        }

        // العدّادات قبل البحث: كتابة حرف لا تُسقط رقم شارة.
        $counts = [
            'all' => (clone $base)->count(),
            'approved' => (clone $base)->where('is_approved', true)->count(),
            'pending' => (clone $base)->where('is_approved', false)->count(),
        ];

        $query = $this->applySearch($request, $base, ['name', 'subject', 'body']);

        $paginator = $this->paginateQuery(
            $request,
            $this->applySort($request, $query, ['name', 'created_at', 'updated_at'], 'created_at'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            MessageTemplateResource::collection($paginator),
            ['tab' => 'templates', 'counts' => $counts],
        );
    }

    private function deliveriesTab(Request $request): JsonResponse
    {
        // نطاق الفروع عبر فرصة الرسالة (delivery_logs بلا branch_id): مستخدم بنطاق محدد لا يرى غير فروعه.
        $base = CommsService::scopedDeliveries($request->user());

        if ($request->filled('channel')) {
            $base->where('channel', $this->filterIn($request, 'channel', CommsService::channelKeys()));
        }

        if ($request->filled('status')) {
            $base->where('status', $this->filterIn($request, 'status', array_keys(CommsService::deliveryStatuses())));
        }

        if ($request->filled('opportunity_id')) {
            $base->where('opportunity_id', (int) $request->query('opportunity_id'));
        }

        $counts = [
            'all' => (clone $base)->count(),
            'failed' => (clone $base)->where('status', 'failed')->count(),
            'read' => (clone $base)->where('status', 'read')->count(),
            'today' => (clone $base)->whereDate('created_at', today())->count(),
        ];

        $query = $this->applySearch($request, $base, ['recipient', 'channel', 'status']);

        $paginator = $this->paginateQuery(
            $request,
            $this->applySort($request, $query, ['created_at', 'sent_at', 'status'], 'created_at'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            DeliveryLogResource::collection($paginator),
            ['tab' => 'deliveries', 'counts' => $counts],
        );
    }

    /* ------------------------------------------------------------------ */

    private function findChannel(Request $request, int $id): CommChannel
    {
        $channel = CommChannel::find($id);

        $this->authorizeRecord($request, $channel, 'M12', 'channel');

        return $channel;
    }

    private function findTemplate(Request $request, int $id): MessageTemplate
    {
        $template = MessageTemplate::find($id);

        $this->authorizeRecord($request, $template, 'M12', 'template');

        return $template;
    }

    private function findDelivery(Request $request, int $id): DeliveryLog
    {
        $log = DeliveryLog::find($id);

        $this->authorizeRecord($request, $log, 'M12', 'delivery');

        return $log;
    }
}
