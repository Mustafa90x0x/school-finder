<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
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

    /**
     * «تعديل» القناة من شاشة القنوات: التفعيل + المرسل المعتمد + ملاحظة. يُقيد في التدقيق.
     */
    public function updateChannel(User $user, string $key, array $data): CommChannel
    {
        $channel = $this->setChannelEnabled($user, $key, (bool) $data['enabled']);

        $old = $channel->only(['sender', 'notes']);
        $channel->update([
            'sender' => $data['sender'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        if ($old !== $channel->only(['sender', 'notes'])) {
            $this->audit->log(
                'comms.channel_updated',
                'M12',
                $channel->getMorphClass(),
                $channel->id,
                $old,
                $channel->only(['sender', 'notes']),
                $user->id,
                $user->organization_id,
            );
        }

        return $channel->fresh();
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

    /**
     * سحب اعتماد القالب — C-M12-4.
     *
     * عكس `approveTemplate` لا نفيٌ له: التبديل بين حالتين
     * مختلفتين. الاعتماد يجعل القالب قابلاً للإرسال، وسحبه
     * يعيده إلى حالة «ينتظر الاعتماد» فيعود إلى مسار الاعتماد
     * نفسه بدل حالة جديدة ثالثة.
     *
     * الاعتماد على صفّ غير معتمد خطأ `approval_not_present` لا
     * نجاح صامت: الردّ 200 يجعل زرّ «سحب الاعتماد» يبدو أنه
     * نجح وهو لم يغيّر شيئاً، وهو أسوأ من رفض صريح.
     *
     * `approved_by` و`approved_at` يُمسحان مع العلم: إبقاء
     * معتمد بعينه بعد `is_approved = false` يجعل «آخر اعتماد»
     * تاريخاً كاذباً يعرضه العميل كأنه يقيّد على القالب.
     */
    public function revokeApproval(User $user, MessageTemplate $template): MessageTemplate
    {
        if ($template->organization_id !== $user->organization_id) {
            throw ValidationException::withMessages(['template' => __('messages.comms.out_of_scope')]);
        }

        if (! $template->is_approved) {
            throw DomainRuleViolation::make(
                ErrorCode::APPROVAL_NOT_PRESENT,
                ['template_form' => __('messages.comms.not_approved_yet')],
            );
        }

        $old = [
            'is_approved' => true,
            'approved_by' => $template->approved_by,
            'approved_at' => $template->approved_at?->toIso8601String(),
        ];

        $template->update([
            'is_approved' => false,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $this->audit->log(
            'comms.template_approval_revoked',
            'M12',
            $template->getMorphClass(),
            $template->id,
            $old,
            ['is_approved' => false, 'approved_by' => null],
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
        return __('messages.comms.delivery_status.'.$key);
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

        // المتغيرات تُملأ من السجل المرتبط فقط: اسم لا مصدر له، أو قيمة غائبة في هذا السجل،
        // تمنع الإرسال بدل أن تخرج الرسالة بفراغ (لوحة التصميم ص 77).
        $unknown = \App\Services\Comms\TemplateRenderer::unknownVariables($template);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['template' => __('m12.templates.unknown_vars', ['vars' => implode('، ', $unknown)])]);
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

        if (\App\Services\Comms\TemplateRenderer::variables($template->subject, $template->body) !== []) {
            $rendered = app(\App\Services\Comms\TemplateRenderer::class)->render($template, $opportunity);
            if ($opportunity === null || ! $rendered['sendable']) {
                throw ValidationException::withMessages(['opportunity_id' => __('m12.templates.missing_vars', [
                    'vars' => implode('، ', $rendered['missing'] ?: \App\Services\Comms\TemplateRenderer::variables($template->subject, $template->body)),
                ])]);
            }
        }

        // لا موفر متصل = اللوحة لا ترسل شيئًا بنفسها: الصف «إرسال مسجَّل يدويًا» باسم من سجّله.
        $transport = app(\App\Services\Comms\CommsProviderRegistry::class)->connected($channel) ? 'provider' : 'manual';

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
            'sent_by' => $user->id,
            'transport' => $transport,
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
                'transport' => $log->transport,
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
    public function updateStatus(User $user, DeliveryLog $log, string $to, ?string $failureReason = null): DeliveryLog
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
            // «قُرئت» لا تُسجل قبل «سُلّمت»: الإرسال أو قبول المزود وحدهما لا يثبتان الوصول.
            if (in_array($from, ['sent', 'accepted'], true) && $to === 'read') {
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
            'failure_reason' => $to === 'failed' ? (in_array($failureReason, self::failureReasons(), true) ? $failureReason : 'other') : null,
            'attempts' => $isRetry ? ((int) $log->attempts + 1) : $log->attempts,
        ]);

        $this->audit->log(
            $isRetry ? 'comms.delivery_retried' : 'comms.delivery_status',
            'M12',
            $log->getMorphClass(),
            $log->id,
            ['old' => $from],
            array_filter(['new' => $to, 'failure_reason' => $to === 'failed' ? ($log->failure_reason ?? 'other') : null, 'attempts' => $isRetry ? $log->attempts : null], fn ($v) => $v !== null),
            $user->id,
            $user->organization_id,
        );

        return $log->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* سجل التسليم — النطاق والملخص (لوحة التصميم ص 78)                   */
    /* ------------------------------------------------------------------ */

    /** أسباب الفشل المعروضة (رموز failure_reason). */
    public static function failureReasons(): array
    {
        return ['channel_disabled', 'outside_window', 'invalid_recipient', 'recipient_opted_out', 'other'];
    }

    /**
     * سجل التسليم داخل المؤسسة ونطاق الفروع: مستخدم بنطاق فروع محدد يرى فقط رسائل فرص
     * فروعه، ولا يرى رسالة بلا فرصة مرتبطة (لا يُعرف فرعها). [] لا يعني كل الفروع.
     */
    public static function scopedDeliveries(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $query = DeliveryLog::query()->where('delivery_logs.organization_id', $user->organization_id);

        if (! PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            $branches = PermissionScopeService::branchScope($user, $user->organization_id) ?? [];
            $query->whereHas('opportunity', fn ($q) => $q->whereIn('branch_id', $branches === [] ? [0] : $branches));
        }

        return $query;
    }

    /** ترتيب سجل التسليم بوقت الإرسال المعروض (sent_at وإلا created_at) تنازليًا — ثابت عبر الأيام. */
    public static function orderBySendTime(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->orderByRaw('COALESCE(delivery_logs.sent_at, delivery_logs.created_at) DESC')
            ->orderByDesc('delivery_logs.id');
    }

    /** الفترة: today · 7d · 30d · all. */
    public static function applyPeriod(\Illuminate\Database\Eloquent\Builder $query, string $period): \Illuminate\Database\Eloquent\Builder
    {
        return match ($period) {
            'today' => $query->where('delivery_logs.created_at', '>=', now()->startOfDay()),
            '7d' => $query->where('delivery_logs.created_at', '>=', now()->subDays(7)->startOfDay()),
            '30d' => $query->where('delivery_logs.created_at', '>=', now()->subDays(30)->startOfDay()),
            default => $query,
        };
    }

    /**
     * أرقام الملخص: أُرسلت · سُلّمت (أو ما بعدها) · قُرئت · بانتظار التأكيد · فشلت،
     * وأسباب الفشل. كل رقم من الاستعلام نفسه (نطاق + فترة + مرشحات).
     *
     * @return array{sent:int, delivered:int, read:int, awaiting:int, failed:int, reasons: array<string,int>}
     */
    public static function summary(\Illuminate\Database\Eloquent\Builder $base): array
    {
        $byStatus = (clone $base)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);
        $reasons = (clone $base)->where('status', 'failed')->selectRaw('failure_reason, count(*) as c')->groupBy('failure_reason')->pluck('c', 'failure_reason');

        $out = [];
        foreach (self::failureReasons() as $key) {
            $out[$key] = 0;
        }
        foreach ($reasons as $key => $count) {
            $out[$key !== '' && $key !== null && isset($out[$key]) ? $key : 'other'] += (int) $count;
        }

        return [
            'sent' => (int) $byStatus->sum(),
            'delivered' => (int) (($byStatus['delivered'] ?? 0) + ($byStatus['read'] ?? 0)),
            'read' => (int) ($byStatus['read'] ?? 0),
            'awaiting' => (int) (($byStatus['sent'] ?? 0) + ($byStatus['accepted'] ?? 0)),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'reasons' => $out,
        ];
    }

    /**
     * محفّز القالب مشتق من سيناريوه — لا محرك إرسال آلي في هذا الإصدار، فالمحفز الآلي
     * يُعرض «لا يعمل حتى يتصل موفر».
     *
     * @return array{key: string, auto: bool}
     */
    public static function trigger(string $scenario): array
    {
        return match ($scenario) {
            'visit_reminder' => ['key' => 'before_visit', 'auto' => true],
            'acceptance' => ['key' => 'manual_permission', 'auto' => false],
            default => ['key' => 'manual', 'auto' => false],
        };
    }
}
