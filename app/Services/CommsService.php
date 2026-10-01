<?php

namespace App\Services;

use App\Models\Application;
use App\Models\CommChannel;
use App\Models\DeliveryLog;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * التواصل والإشعارات M12 — القنوات والقوالب وسجل التسليم.
 * قواعد المرجع:
 * - المحادثات تُسجَّل في نشاط العميل (M02/الاستفسارات) وحدها: «لا يُكرَّر».
 * - كل رسالة سجلٌ واحد في مكان واحد؛ سجل التسليم يحمل رابطاً للمحادثة/الطلب مع حالة
 *   تسليم (أُرسلت / سُلّمت / قُرئت / فشلت) دون نسخة من نص الرسالة.
 * - القالب يُعتمد قبل الاستخدام (M11 S01)، والأثر الرسمي يُقيَّد في سجل التدقيق.
 */
class CommsService
{
    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* القنوات */
    /* ------------------------------------------------------------------ */

    public static function channels(): array
    {
        return config('schoolfinder.comms.channels', []);
    }

    public static function channelKeys(): array
    {
        return array_keys(self::channels());
    }

    public static function channelLabel(string $key): string
    {
        return __('messages.opportunity.channels.'.$key);
    }

    public static function channelColor(string $key): string
    {
        return self::channels()[$key]['color'] ?? 'gray';
    }

    /**
     * حالة التفعيل الفعلية لكل قناة.
     *
     * مرجعان كانا متنافسين: صفّ comm_channels (M10 S30، عدّاد
     * وaudit) ومربّعات S02 (channel_*). المرجع الآن —
     *
     *   1. إعدادات المؤسسة S02: قيد عام. تعطيلها هنا يُطفئ القناة
     *      مهما سمحت بها M10، فالمصفوفة الاثنتان لا تتناقضان.
     *   2. comm_channels عند غيابه: تحكم القناة فردياً (واتساب مفعّل
     *      والبريد معطّل مثلاً).
     *   3. config أخيراً: افتراض النظام.
     *
     * كان S02 بلا أثر رغم أنه أول ما يقرأه المدير. والحل يبقي
     * متيناً: تبديل M10 وحده لا يُمحى بلا سبب.
     */
    public static function enabledChannelsFor(?int $orgId): array
    {
        $rows = CommChannel::where('organization_id', $orgId)->pluck('is_enabled', 'key')->all();

        return collect(self::channels())
            ->map(function ($cfg, $key) use ($rows, $orgId) {
                if ($orgId !== null && ! self::channelAllowedBySettings($orgId, $key)) {
                    return false;
                }

                return (bool) ($rows[$key] ?? $cfg['enabled']);
            })
            ->all();
    }

    /**
     * هل تسمح إعدادات S02 بهذه القناة أصلاً؟
     */
    private static function channelAllowedBySettings(int $orgId, string $key): bool
    {
        $organization = Organization::find($orgId);

        if ($organization === null) {
            return true;
        }

        $settingKey = 'channel_'.$key;

        if (! in_array($settingKey, (new SettingService)->schemaKeys(), true)) {
            // قناة بلا مربّع مقابل (phone/chat/form/other): S02 لا
            // يحكمها، فيبقى حكم M10 وحده.
            return true;
        }

        return (bool) app(SettingService::class)->get($organization, $settingKey);
    }

    public function setChannelEnabled(User $user, string $key, bool $enabled): CommChannel
    {
        if (! in_array($key, self::channelKeys(), true)) {
            throw ValidationException::withMessages([
                'channel' => __('messages.comms.invalid_channel'),
            ]);
        }

        $channel = CommChannel::firstOrCreate(
            ['organization_id' => $user->organization_id, 'key' => $key],
            ['name' => self::channelLabel($key)]
        );

        $old = (bool) $channel->is_enabled;
        $channel->update([
            'is_enabled' => $enabled,
            'configured_at' => $old === $enabled ? $channel->configured_at : now(),
        ]);

        $this->audit->log(
            'comms.channel_toggle',
            'M12',
            $channel->getMorphClass(),
            $channel->id,
            $old !== $enabled ? ['is_enabled' => $old] : null,
            ['channel' => $key, 'is_enabled' => $enabled],
            $user->id,
            $user->organization_id,
        );

        return $channel->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* القوالب */
    /* ------------------------------------------------------------------ */

    public static function scenarios(): array
    {
        return config('schoolfinder.comms.template_scenarios', []);
    }

    public static function scenarioLabel(string $key): string
    {
        return __('messages.comms.scenarios.'.$key);
    }

    public function createTemplate(User $user, array $data): MessageTemplate
    {
        if (! in_array($data['channel'], self::channelKeys(), true)) {
            throw ValidationException::withMessages([
                'channel' => __('messages.comms.invalid_channel'),
            ]);
        }

        if (! in_array($data['scenario'], self::scenarios(), true)) {
            throw ValidationException::withMessages([
                'scenario' => __('messages.comms.invalid_scenario'),
            ]);
        }

        $template = MessageTemplate::create([
            'organization_id' => $user->organization_id,
            'name' => $data['name'],
            'scenario' => $data['scenario'],
            'channel' => $data['channel'],
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'],
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by' => $user->name,
        ]);

        $this->audit->log(
            'comms.template_created',
            'M12',
            $template->getMorphClass(),
            $template->id,
            null,
            ['name' => $template->name, 'scenario' => $template->scenario, 'channel' => $template->channel],
            $user->id,
            $user->organization_id,
        );

        return $template;
    }

    /** اعتماد القالب قبل الاستخدام — أثر رسمي في سجل التدقيق. */
    public function approveTemplate(User $user, MessageTemplate $template): MessageTemplate
    {
        if ($template->organization_id !== $user->organization_id) {
            throw ValidationException::withMessages(['template' => __('messages.comms.out_of_scope')]);
        }

        $wasApproved = (bool) $template->is_approved;
        $template->update([
            'is_approved' => true,
            'approved_by' => $user->id,
            'approved_at' => now(),
        ]);

        $this->audit->log(
            'comms.template_approved',
            'M12',
            $template->getMorphClass(),
            $template->id,
            $wasApproved ? null : ['is_approved' => false],
            ['is_approved' => true, 'approved_by' => $user->id],
            $user->id,
            $user->organization_id,
        );

        return $template->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* سجل التسليم */
    /* ------------------------------------------------------------------ */

    public static function deliveryStatuses(): array
    {
        return config('schoolfinder.comms.delivery_statuses', []);
    }

    public static function deliveryStatusLabel(string $key): string
    {
        return __('messages.opportunity.inquiry_statuses.'.$key);
    }

    public static function deliveryStatusColor(string $key): string
    {
        return self::deliveryStatuses()[$key]['color'] ?? 'gray';
    }

    public static function deliveryStatusIsTerminal(string $key): bool
    {
        return (bool) (self::deliveryStatuses()[$key]['terminal'] ?? false);
    }

    /** إرسال رسالة قالب — يُسجَّل سجل واحد برابط للمحادثة (لا نسخة من النص). */
    public function send(User $user, MessageTemplate $template, string $channel, ?int $opportunityId): DeliveryLog
    {
        if ($template->organization_id !== $user->organization_id) {
            throw ValidationException::withMessages(['template' => __('messages.comms.out_of_scope')]);
        }

        if (! in_array($channel, self::channelKeys(), true)) {
            throw ValidationException::withMessages(['channel' => __('messages.comms.invalid_channel')]);
        }

        if (! $template->is_approved) {
            throw ValidationException::withMessages(['template' => __('messages.comms.template_required_approval')]);
        }

        $enabled = self::enabledChannelsFor($user->organization_id);
        if (! ($enabled[$channel] ?? false)) {
            throw ValidationException::withMessages(['channel' => __('messages.comms.channel_disabled')]);
        }

        $opportunity = null;
        $application = null;

        if ($opportunityId !== null) {
            $opportunity = Opportunity::where('organization_id', $user->organization_id)->find($opportunityId);
            if (! $opportunity) {
                throw ValidationException::withMessages(['opportunity_id' => __('messages.comms.opportunity_scope')]);
            }
            $application = Application::where('opportunity_id', $opportunity->id)
                ->latest('id')
                ->first();
        }

        $recipient = $opportunity
            ? ($channel === 'email' ? ($opportunity->email ?: __('messages.comms.no_recipient')) : ($opportunity->phone ?: __('messages.comms.no_recipient')))
            : __('messages.comms.no_recipient');

        $log = DeliveryLog::create([
            'organization_id' => $user->organization_id,
            'template_id' => $template->id,
            'opportunity_id' => $opportunity?->id,
            'application_id' => $application?->id,
            'channel' => $channel,
            'recipient' => $recipient,
            'direction' => 'out',
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $template->update(['last_used_at' => now()]);

        $this->audit->log(
            'comms.delivery_sent',
            'M12',
            $log->getMorphClass(),
            $log->id,
            null,
            [
                'template_id' => $log->template_id,
                'opportunity_id' => $log->opportunity_id,
                'application_id' => $log->application_id,
                'channel' => $log->channel,
            ],
            $user->id,
            $user->organization_id,
        );

        return $log;
    }

    /**
     * تقدم حالة تسليم: أُرسلت ← سُلّمت ← قُرئت (أو فشلت). «قُرئت/فشلت» نهائيتان؛
     * إعادة محاولة الفاشلة تعيدها «أُرسلت».
     */
    public function updateStatus(User $user, DeliveryLog $log, string $to): DeliveryLog
    {
        if ($log->organization_id !== $user->organization_id) {
            throw ValidationException::withMessages(['status' => __('messages.comms.out_of_scope')]);
        }

        $valid = array_keys(self::deliveryStatuses());
        if (! in_array($to, $valid, true)) {
            throw ValidationException::withMessages(['status' => __('messages.comms.invalid_status')]);
        }

        $from = $log->status;
        $order = fn ($k) => self::deliveryStatuses()[$k]['order'] ?? 0;
        $isRetry = $from === 'failed' && $to === 'sent';

        // إعادة محاولة الفاشلة: فريدة ولا تخضع لحارس النهايات.
        if (! $isRetry) {
            if ($from === $to) {
                throw ValidationException::withMessages(['status' => __('messages.comms.invalid_transition')]);
            }
            if (self::deliveryStatusIsTerminal($from)) {
                throw ValidationException::withMessages(['status' => __('messages.comms.invalid_transition')]);
            }
            if ($from === 'sent' && $to === 'read') {
                throw ValidationException::withMessages(['status' => __('messages.comms.invalid_transition')]);
            }
            if ($order($to) < $order($from)) {
                throw ValidationException::withMessages(['status' => __('messages.comms.invalid_transition')]);
            }
        }

        $date = now();
        $log->update([
            'status' => $to,
            'delivered_at' => $to === 'delivered' ? $date : $log->delivered_at,
            'read_at' => $to === 'read' ? $date : $log->read_at,
            'sent_at' => $isRetry ? $date : $log->sent_at,
            'error' => $to === 'failed' ? __('messages.comms.retry_manual') : null,
        ]);

        $this->audit->log(
            $isRetry ? 'comms.delivery_retried' : 'comms.delivery_status',
            'M12',
            $log->getMorphClass(),
            $log->id,
            ['old' => $from],
            ['new' => $to],
            $user->id,
            $user->organization_id,
        );

        return $log->fresh();
    }
}
