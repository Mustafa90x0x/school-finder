<?php

namespace App\Services\Ads;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AdsCampaign;
use App\Models\AdsCampaignCreative;
use App\Models\AdsCampaignVersion;
use App\Models\Application;
use App\Models\Branch;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Opportunity;
use App\Models\OpportunityTask;
use App\Models\Organization;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CampaignService;
use App\Services\PermissionScopeService;
use App\Services\TaskService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * M07 — قائمة الحملات (S01) وملف الحملة (S03): النطاق، الحالة المعروضة (ومنها «متعذرة»)،
 * انتهاء المدة، الدفع عبر حدّ البوابة، النسخ إلى مسودة، الإصدارات، نسخ المحتوى، ترقية الباقة،
 * ومؤشرات «من المشاهدة إلى التسجيل».
 *
 * قواعد:
 * - الحملة مرئية لمن يغطي كل الفروع، أو لمن يشمل نطاقُه فرعَها. حملة بلا فرع (عقد API قديم) لكل الفروع فقط.
 * - لا يُدّعى خصم بلا بوابة متصلة: صاحب الإذن المالي يحصل على فاتورة «pending» تُعلَّم مدفوعة في M10.
 * - الباقة لا تُجدد تلقائياً: الحملة النشطة أو الموقوفة بعد end_at تصير «منتهية».
 * - ما لا يُقاس هنا (المشاهدات والضغطات وزيارات الملف) لا يُقدَّر.
 */
class CampaignOpsService
{
    /** ترتيب الباقات تصاعدياً — الترقية إلى أعلى فقط. */
    public const PACKAGE_ORDER = ['starter', 'growth', 'pro'];

    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* النطاق                                                               */
    /* ------------------------------------------------------------------ */

    /** @return array<int, int>|null null = كل الفروع */
    public function branchIds(User $user): ?array
    {
        $orgId = $user->organization_id;

        if (PermissionScopeService::coversAllBranches($user, $orgId)) {
            return null;
        }

        return array_map('intval', PermissionScopeService::branchScope($user, $orgId) ?? []);
    }

    /** حملات المؤسسة ضمن نطاق فروع المستخدم. نطاق فارغ = لا شيء. */
    public function visibleQuery(User $user): Builder
    {
        $ids = $this->branchIds($user);

        return AdsCampaign::query()
            ->where('ads_campaigns.organization_id', $user->organization_id)
            ->when($ids !== null, fn ($q) => $ids === [] ? $q->whereRaw('1 = 0') : $q->whereIn('ads_campaigns.branch_id', $ids));
    }

    public function canSee(User $user, AdsCampaign $campaign): bool
    {
        if ((int) $campaign->organization_id !== (int) $user->organization_id) {
            return false;
        }
        $ids = $this->branchIds($user);

        return $ids === null || ($campaign->branch_id !== null && in_array((int) $campaign->branch_id, $ids, true));
    }

    public static function canManage(User $user): bool
    {
        return PermissionScopeService::can($user, 'M07', 'record');
    }

    /* ------------------------------------------------------------------ */
    /* انتهاء المدة والدفع                                                  */
    /* ------------------------------------------------------------------ */

    /** الباقة لا تُجدد تلقائياً: نشطة/موقوفة انتهت مدتها → منتهية. يعيد العدد. */
    public function expireDue(int $orgId): int
    {
        $due = AdsCampaign::where('organization_id', $orgId)
            ->whereIn('status', ['active', 'paused'])
            ->whereNotNull('end_at')
            ->whereDate('end_at', '<', now()->toDateString())
            ->get();

        foreach ($due as $campaign) {
            $old = $campaign->status;
            $campaign->update(['status' => 'ended', 'ended_at' => now()]);
            $this->audit->log('campaign.expired', 'M07', $campaign->getMorphClass(), $campaign->id,
                ['status' => $old], ['status' => 'ended', 'end_at' => $campaign->end_at?->toDateString()], null, $orgId);
        }

        return $due->count();
    }

    /**
     * فاتورة الباقة (أو فاتورة الترقية) عُلِّمت مدفوعة في «الاشتراك والفوترة»: تُسجَّل الحملة مدفوعة
     * وتُطبَّق الترقية المنتظرة. لا شيء يتغير ما دامت الفاتورة غير مدفوعة.
     */
    public function syncPayment(AdsCampaign $campaign): AdsCampaign
    {
        if ($campaign->paid_at === null && $campaign->invoice_id) {
            $invoice = Invoice::whereKey($campaign->invoice_id)->where('organization_id', $campaign->organization_id)->first();
            if ($invoice && $invoice->status === 'paid') {
                $campaign->update([
                    'paid_at' => $invoice->paid_at ?? now(),
                    'paid_amount' => $invoice->amount,
                ]);
                $this->audit->log('campaign.paid', 'M07', $campaign->getMorphClass(), $campaign->id, null,
                    ['package' => $campaign->package, 'amount' => (float) $invoice->amount, 'invoice' => $invoice->number, 'via' => 'invoice'],
                    null, $campaign->organization_id);
            }
        }

        if ($campaign->pending_package && $campaign->pending_invoice_id) {
            $invoice = Invoice::whereKey($campaign->pending_invoice_id)->where('organization_id', $campaign->organization_id)->first();
            if ($invoice && $invoice->status === 'paid') {
                $this->applyUpgrade(null, $campaign, $campaign->pending_package, (float) $invoice->amount, $invoice);
            } elseif ($invoice && $invoice->status === 'canceled') {
                $campaign->update(['pending_package' => null, 'pending_invoice_id' => null]);
            }
        }

        return $campaign;
    }

    /**
     * الدفع من المعالج (الخطوة 3) لصاحب الإذن المالي. بوابة متصلة → خصم وفاتورة مدفوعة.
     * غير متصلة → فاتورة «pending» واحدة (تُستبدل إن تغيّر المبلغ) والحملة مسودة بانتظار التحصيل.
     */
    public function settlePackage(User $user, AdsCampaign $campaign, string $package, float $amount, int $methodId): AdsCampaign
    {
        $method = PaymentMethod::where('organization_id', $user->organization_id)->whereKey($methodId)->firstOrFail();
        $gateway = NotConnectedAdsPaymentGateway::resolve();
        $description = __('messages.campaigns.package.invoice_description', [
            'name' => $campaign->name, 'package' => __('messages.campaigns.packages.'.$package.'.name'),
        ]);

        if ($gateway->isConnected()) {
            try {
                $gateway->charge($method, $amount, 'EGP', $description);
            } catch (AdsPaymentFailed $e) {
                throw ValidationException::withMessages(['payment_method_id' => $e->getMessage()]);
            }

            $this->cancelPendingInvoice($campaign, 'invoice_id');
            $invoice = $this->issueInvoice($campaign, $amount, $description, 'paid');
            $campaign->update([
                'paid_amount' => $amount, 'paid_at' => now(), 'paid_by' => $user->id, 'invoice_id' => $invoice->id,
                'payment_method_id' => $method->id, 'payment_requested_at' => null, 'payment_requested_by' => null,
            ]);
            $this->audit->log('campaign.paid', 'M07', $campaign->getMorphClass(), $campaign->id, null,
                ['package' => $package, 'amount' => $amount, 'invoice' => $invoice->number, 'gateway' => $gateway->name()],
                $user->id, $user->organization_id);

            return $campaign;
        }

        $current = $campaign->invoice_id ? Invoice::find($campaign->invoice_id) : null;
        if ($current && $current->status === 'pending' && (float) $current->amount === $amount) {
            $invoice = $current;
        } else {
            $this->cancelPendingInvoice($campaign, 'invoice_id');
            $invoice = $this->issueInvoice($campaign, $amount, $description, 'pending');
        }

        $campaign->update([
            'invoice_id' => $invoice->id, 'payment_method_id' => $method->id,
            'payment_requested_at' => now(), 'payment_requested_by' => $user->id,
        ]);
        $this->audit->log('campaign.invoice_issued', 'M07', $campaign->getMorphClass(), $campaign->id, null,
            ['package' => $package, 'amount' => $amount, 'invoice' => $invoice->number, 'gateway' => 'not_connected'],
            $user->id, $user->organization_id);

        return $campaign;
    }

    private function issueInvoice(AdsCampaign $campaign, float $amount, string $description, string $status): Invoice
    {
        return Invoice::create([
            'organization_id' => $campaign->organization_id,
            'subscription_id' => null,
            'number' => $this->nextInvoiceNumber($campaign->organization_id),
            'status' => $status,
            'amount' => $amount,
            'currency' => 'EGP',
            'description' => $description,
            'issued_at' => now(),
            'due_at' => $campaign->start_at ?? now(),
            'paid_at' => $status === 'paid' ? now() : null,
        ]);
    }

    private function cancelPendingInvoice(AdsCampaign $campaign, string $column): void
    {
        if ($campaign->{$column}) {
            Invoice::whereKey($campaign->{$column})->where('status', 'pending')->update(['status' => 'canceled']);
        }
    }

    private function nextInvoiceNumber(int $organizationId): string
    {
        do {
            $number = 'ADS-'.now()->format('Y').'-'.strtoupper(Str::random(6));
        } while (Invoice::where('organization_id', $organizationId)->where('number', $number)->exists());

        return $number;
    }

    /** «أربعة مواضع · وأولوية أعلى في النتائج» — البانرات تُعدّ مواضع، والأولوية ميزة منفصلة. */
    public static function placementsSummary(array $placements): string
    {
        $banners = count(array_diff($placements, ['search_priority']));
        $count = __('m07.placements_count')[(string) $banners] ?? (string) $banners;

        return in_array('search_priority', $placements, true) ? __('m07.placements_summary', ['count' => $count]) : $count;
    }

    public static function gatewayConnected(): bool
    {
        return NotConnectedAdsPaymentGateway::resolve()->isConnected();
    }

    /* ------------------------------------------------------------------ */
    /* الحالة المعروضة                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * سبب تعذّر تشغيل حملة نشطة أو موقوفة الآن (null = لا تعذّر).
     * فرع غير نشط · المسار المقصود غير مفعّل. (إتاحة المرحلة في الفرع تنتظر ربط المراحل بالفروع.)
     */
    public function blockedReason(AdsCampaign $campaign, ?Organization $org = null): ?string
    {
        if (! in_array($campaign->status, ['active', 'paused'], true) || blank($campaign->outcome)) {
            return null;
        }
        if ($campaign->branch_id && ! $campaign->branch?->is_active) {
            return __('m07.blocked.branch_inactive');
        }
        // ذاكرة على مستوى الطلب: القائمة وعقد الـ API يسألان عن المسار نفسه لكل صف.
        $key = 'm07.path.'.$campaign->organization_id.'.'.$campaign->outcome.'.'.$campaign->branch_id;
        $attrs = request()->attributes;
        if (! $attrs->has($key)) {
            $org ??= $campaign->organization ?? Organization::find($campaign->organization_id);
            $attrs->set($key, app(CampaignService::class)->pathEnabled($campaign, $org));
        }
        if (! $attrs->get($key)) {
            return __('m07.blocked.path_off', ['path' => __('messages.campaigns.creative.paths')[$campaign->outcome] ?? '']);
        }

        return null;
    }

    /** @return array{key: string, label: string, color: string, reason: ?string} */
    public function displayState(AdsCampaign $campaign, ?Organization $org = null): array
    {
        $reason = $this->blockedReason($campaign, $org);
        $key = $reason !== null ? 'blocked' : ($campaign->status === 'archived' ? 'ended' : $campaign->status);

        return [
            'key' => $key,
            'label' => __('m07.states.'.$key),
            'color' => ['active' => 'green', 'paused' => 'amber', 'draft' => 'gray', 'ended' => 'gray', 'blocked' => 'red'][$key] ?? 'gray',
            'reason' => $reason,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* قائمة الحملات                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * صفوف القائمة بعد المرشحات (الحالة المعروضة · الباقة · الفرع · المرحلة · الشهر) مع النتائج المنسوبة.
     *
     * @return array{rows: Collection, counts: array<string,int>, total: int}
     */
    public function listing(User $user, array $f): array
    {
        $org = $user->organization;
        $all = $this->visibleQuery($user)->with(['branch:id,name,is_active', 'academicYear:id,name'])->latest('id')->get();

        $all->each(function (AdsCampaign $c) use ($org) {
            $c->setAttribute('display', $this->displayState($c, $org));
        });

        $counts = ['all' => $all->count()];
        foreach (['active', 'draft', 'paused', 'ended', 'blocked'] as $k) {
            $counts[$k] = $all->filter(fn ($c) => $c->display['key'] === $k)->count();
        }

        $rows = $all
            ->when($f['state'] ?? null, fn ($c, $s) => $c->filter(fn ($x) => $x->display['key'] === $s))
            ->when($f['package'] ?? null, fn ($c, $p) => $c->filter(fn ($x) => $p === 'none' ? blank($x->package) : $x->package === $p))
            ->when($f['branch'] ?? null, fn ($c, $b) => $c->filter(fn ($x) => (int) $x->branch_id === (int) $b))
            ->when($f['stage'] ?? null, fn ($c, $s) => $c->filter(fn ($x) => in_array($s, $x->stages ?? [], true)))
            ->when($f['month'] ?? null, function ($c, $m) {
                $from = Carbon::createFromFormat('Y-m-d', $m.'-01')->startOfMonth();
                $to = $from->copy()->endOfMonth();

                return $c->filter(fn ($x) => $x->start_at && $x->end_at && $x->start_at->lte($to) && $x->end_at->gte($from));
            })
            ->values();

        return ['rows' => $rows, 'counts' => $counts, 'total' => $all->count()];
    }

    /**
     * النتائج المنسوبة لكل حملة: الفرص · الطلبات المرسلة للمراجعة (غير المسودة) · التسجيلات.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{leads: int, submitted: int, enrolled: int}>
     */
    public function results(int $orgId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $leads = Opportunity::where('organization_id', $orgId)->whereIn('campaign_id', $ids)
            ->selectRaw('campaign_id, COUNT(*) as n')->groupBy('campaign_id')->pluck('n', 'campaign_id');

        $apps = Application::query()
            ->join('opportunities', 'opportunities.id', '=', 'applications.opportunity_id')
            ->where('applications.organization_id', $orgId)
            ->whereIn('opportunities.campaign_id', $ids)
            ->selectRaw('opportunities.campaign_id as cid')
            ->selectRaw("SUM(CASE WHEN applications.status != 'draft' THEN 1 ELSE 0 END) as submitted")
            ->selectRaw("SUM(CASE WHEN applications.status = 'enrolled' THEN 1 ELSE 0 END) as enrolled")
            ->groupBy('opportunities.campaign_id')
            ->get()->keyBy('cid');

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = [
                'leads' => (int) ($leads[$id] ?? 0),
                'submitted' => (int) ($apps[$id]->submitted ?? 0),
                'enrolled' => (int) ($apps[$id]->enrolled ?? 0),
            ];
        }

        return $out;
    }

    /** CSV للتصدير (m07.export). */
    public function exportCsv(Collection $rows, array $results): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_values(__('m07.export.columns')));
        foreach ($rows as $c) {
            $r = $results[$c->id] ?? ['leads' => 0, 'submitted' => 0, 'enrolled' => 0];
            fputcsv($out, [
                $c->id, $c->name, $c->display['label'],
                $c->package ? __('messages.campaigns.packages.'.$c->package.'.name') : '',
                $c->branch?->name ?? '',
                $c->start_at?->toDateString() ?? '', $c->end_at?->toDateString() ?? '',
                $c->paid_amount !== null ? (string) $c->paid_amount : '',
                $r['leads'], $r['submitted'], $r['enrolled'], $c->version,
            ]);
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /* ------------------------------------------------------------------ */
    /* نسخ إلى مسودة                                                         */
    /* ------------------------------------------------------------------ */

    /** نسخة مسودة: الاستهداف والمحتوى فقط — بلا باقة ولا فترة ولا دفع. */
    public function duplicate(User $user, AdsCampaign $source): AdsCampaign
    {
        $this->guard($user, $source);

        $copy = new AdsCampaign($source->only([
            'organization_id', 'objective', 'outcome', 'branch_id', 'academic_year_id', 'governorate', 'area',
            'neighborhoods', 'stages', 'curricula', 'headline', 'body', 'cta', 'landing_url',
            'target_grades', 'target_branches', 'notes',
        ]));
        $copy->fill([
            'name' => Str::limit(__('m07.duplicate.name', ['name' => $source->name]), 160, ''),
            'status' => 'draft',
            'created_by' => $user->id,
            'copied_from_id' => $source->id,
            'channels' => [],
            'currency' => $source->currency ?: 'EGP',
            'version' => 1,
        ]);
        $copy->save();

        if ($source->image_path && Storage::disk('local')->exists($source->image_path)) {
            $path = 'campaigns/'.$source->organization_id.'/'.Str::random(32).'.'.pathinfo($source->image_path, PATHINFO_EXTENSION);
            Storage::disk('local')->copy($source->image_path, $path);
            $copy->update(['image_path' => $path]);
        }

        $this->audit->log('campaign.duplicated', 'M07', $copy->getMorphClass(), $copy->id, null,
            ['name' => $copy->name, 'copied_from_id' => $source->id], $user->id, $user->organization_id);

        return $copy->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الإصدارات والتعديل بعد الإطلاق                                         */
    /* ------------------------------------------------------------------ */

    private const SNAPSHOT_FIELDS = [
        'name', 'outcome', 'branch_id', 'academic_year_id', 'governorate', 'area', 'neighborhoods', 'stages', 'curricula',
        'headline', 'body', 'cta', 'landing_url', 'image_path', 'package', 'start_at', 'end_at',
    ];

    public static function isLive(AdsCampaign $campaign): bool
    {
        return in_array($campaign->status, ['active', 'paused'], true);
    }

    /** يحفظ لقطة الإصدار الحالي ويرفع رقم الإصدار. */
    public function bumpVersion(?User $user, AdsCampaign $campaign, string $section, array $changes): AdsCampaign
    {
        $snapshot = collect($campaign->only(self::SNAPSHOT_FIELDS))
            ->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all();

        AdsCampaignVersion::create([
            'organization_id' => $campaign->organization_id,
            'campaign_id' => $campaign->id,
            'version' => (int) $campaign->version,
            'section' => $section,
            'snapshot' => $snapshot,
            'changes' => $changes,
            'created_by' => $user?->id,
        ]);

        $campaign->update(['version' => (int) $campaign->version + 1]);

        $this->audit->log('campaign.revised', 'M07', $campaign->getMorphClass(), $campaign->id,
            ['version' => (int) $campaign->version - 1], ['version' => (int) $campaign->version, 'section' => $section, 'fields' => array_keys($changes)],
            $user?->id, $campaign->organization_id);

        return $campaign;
    }

    /**
     * تعديل الاستهداف بعد الإطلاق: تغيير فعلي يحفظ إصداراً جديداً. الفرع ضمن نطاق المستخدم.
     *
     * @param  array<string, mixed>  $data  مدخلات الخطوة 1 بعد التحقق
     */
    public function reviseTargeting(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guard($user, $campaign);
        if (! self::isLive($campaign)) {
            $this->throwStatus();
        }

        $ids = $this->branchIds($user);
        if ($ids !== null && ! in_array((int) $data['branch_id'], $ids, true)) {
            throw ValidationException::withMessages(['branch_id' => __('m07.errors.branch_out_of_scope')]);
        }

        $before = $campaign->only(['name', 'outcome', 'branch_id', 'academic_year_id', 'governorate', 'area', 'neighborhoods', 'stages', 'curricula']);
        $draft = clone $campaign;

        // نفس قواعد الخطوة 1 (تنقية الجغرافيا والمراحل والفرع والعام) على نسخة غير محفوظة.
        $service = app(CampaignService::class);
        $applied = $service->previewTargeting($user, $draft, $data);
        $after = $applied->only(array_keys($before));

        $changes = [];
        foreach ($after as $k => $v) {
            if ($v != $before[$k]) {
                $changes[$k] = ['from' => $before[$k], 'to' => $v];
            }
        }
        if ($changes === []) {
            return $campaign;
        }

        return DB::transaction(function () use ($user, $campaign, $after, $changes) {
            $this->bumpVersion($user, $campaign, 'targeting', $changes);
            $campaign->update($after + ['target_branches' => $after['branch_id'] ? [(int) $after['branch_id']] : []]);

            return $campaign->fresh();
        });
    }

    /* ------------------------------------------------------------------ */
    /* نسخ المحتوى الإبداعي                                                  */
    /* ------------------------------------------------------------------ */

    /**
     * النسخ المعروضة في «الإعداد»: المخزّنة، أو النسخة «أ» من أعمدة الحملة إن لم يُخزَّن شيء بعد.
     *
     * @return Collection<int, AdsCampaignCreative>
     */
    public function creatives(AdsCampaign $campaign): Collection
    {
        $stored = $campaign->creatives()->orderBy('id')->get();
        if ($stored->isNotEmpty() || blank($campaign->headline)) {
            return $stored;
        }

        return collect([new AdsCampaignCreative([
            'organization_id' => $campaign->organization_id, 'campaign_id' => $campaign->id, 'label' => 'أ',
            'headline' => (string) $campaign->headline, 'body' => (string) $campaign->body, 'cta' => (string) $campaign->cta,
            'image_path' => $campaign->image_path, 'status' => self::isLive($campaign) || $campaign->status === 'ended' ? 'live' : 'draft',
            'version' => 1,
        ])]);
    }

    /**
     * «إضافة نسخة» لحملة منشورة: تعديل جوهري يحفظ إصداراً جديداً، والنسخة «قيد المراجعة» —
     * مراجعة المنصة خارجية، فلا تُعتمد ولا تُعرض من هنا.
     */
    public function addCreative(User $user, AdsCampaign $campaign, array $data, ?\Illuminate\Http\UploadedFile $image = null): AdsCampaignCreative
    {
        $this->guard($user, $campaign);
        if (! self::isLive($campaign)) {
            $this->throwStatus();
        }
        if (! in_array($data['cta'], CampaignService::ctasFor($campaign->outcome), true)) {
            throw ValidationException::withMessages(['cta' => __('m07.errors.cta_outcome')]);
        }

        $path = null;
        if ($image) {
            [$w, $h] = @getimagesize($image->getRealPath()) ?: [0, 0];
            $cfg = config('schoolfinder.campaigns.image');
            if ($h < 1 || abs(($w / $h) - $cfg['ratio']) > $cfg['tolerance']) {
                throw ValidationException::withMessages(['image' => __('messages.campaigns.creative.image_ratio')]);
            }
            $path = $image->storeAs('campaigns/'.$campaign->organization_id, Str::random(32).'.'.$image->extension(), 'local');
        }

        return DB::transaction(function () use ($user, $campaign, $data, $path) {
            // النسخة «أ» الحالية تُخزَّن أولاً كما تُعرض الآن.
            if (! $campaign->creatives()->exists() && filled($campaign->headline)) {
                $campaign->creatives()->create([
                    'organization_id' => $campaign->organization_id, 'label' => 'أ', 'headline' => (string) $campaign->headline,
                    'body' => (string) $campaign->body, 'cta' => (string) $campaign->cta, 'image_path' => $campaign->image_path,
                    'status' => 'live', 'version' => (int) $campaign->version, 'created_by' => $campaign->created_by,
                ]);
            }

            $this->bumpVersion($user, $campaign, 'creative', ['creative_added' => ['to' => $data['headline']]]);

            $labels = ['أ', 'ب', 'ج', 'د', 'هـ', 'و', 'ز', 'ح'];
            $n = $campaign->creatives()->count();

            $creative = $campaign->creatives()->create([
                'organization_id' => $campaign->organization_id,
                'label' => $labels[$n] ?? (string) ($n + 1),
                'headline' => trim((string) $data['headline']),
                'body' => trim((string) $data['body']),
                'cta' => $data['cta'],
                'image_path' => $path,
                'status' => 'in_review',
                'version' => (int) $campaign->version,
                'created_by' => $user->id,
            ]);

            $this->audit->log('campaign.creative_added', 'M07', $campaign->getMorphClass(), $campaign->id, null,
                ['creative_id' => $creative->id, 'label' => $creative->label, 'status' => 'in_review', 'version' => (int) $campaign->version],
                $user->id, $user->organization_id);

            return $creative;
        });
    }

    /* ------------------------------------------------------------------ */
    /* ترقية الباقة                                                          */
    /* ------------------------------------------------------------------ */

    /** الباقات الأعلى المتاحة للترقية. */
    public static function upgradeTargets(?string $package): array
    {
        $i = array_search($package, self::PACKAGE_ORDER, true);

        return $i === false ? [] : array_slice(self::PACKAGE_ORDER, $i + 1);
    }

    /** فرق السعر للمدة المتبقية من فترة الحملة؛ null = سعر غير معتمد. */
    public static function upgradeAmount(AdsCampaign $campaign, string $to): ?float
    {
        $from = CampaignService::amountFor($campaign->package, $campaign->start_at, $campaign->end_at);
        $target = CampaignService::amountFor($to, $campaign->start_at, $campaign->end_at);

        return $from === null || $target === null ? null : max(0.0, $target - $from);
    }

    /**
     * لماذا لا تُتاح الترقية الآن (null = متاحة). يُعرض سبباً للزر المعطّل.
     */
    public function upgradeBlocker(User $user, AdsCampaign $campaign): ?string
    {
        return match (true) {
            ! self::canManage($user) => __('m07.upgrade.no_record'),
            ! CampaignService::canPay($user) => __('m07.upgrade.no_finance'),
            ! (self::isLive($campaign) || ($campaign->status === 'draft' && $campaign->paid_at !== null)) => __('m07.upgrade.not_running'),
            $campaign->pending_package !== null => __('m07.upgrade.pending', ['package' => __('messages.campaigns.packages.'.$campaign->pending_package.'.name')]),
            self::upgradeTargets($campaign->package) === [] => __('m07.upgrade.top'),
            collect(self::upgradeTargets($campaign->package))->every(fn ($p) => self::upgradeAmount($campaign, $p) === null) => __('m07.upgrade.price_pending'),
            default => null,
        };
    }

    public function upgrade(User $user, AdsCampaign $campaign, string $to, int $methodId): AdsCampaign
    {
        $this->guard($user, $campaign);
        if (($why = $this->upgradeBlocker($user, $campaign)) !== null) {
            throw DomainRuleViolation::make(ErrorCode::INVALID_CAMPAIGN_TRANSITION, ['package' => $why]);
        }
        if (! in_array($to, self::upgradeTargets($campaign->package), true)) {
            throw ValidationException::withMessages(['package' => __('m07.upgrade.not_higher')]);
        }
        $amount = self::upgradeAmount($campaign, $to);
        if ($amount === null) {
            throw ValidationException::withMessages(['package' => __('messages.campaigns.package.price_pending')]);
        }
        if ($campaign->start_at && ($booked = app(CampaignService::class)->bookedDays($to, $campaign->start_at, $campaign->end_at, $campaign->id)) !== []) {
            throw ValidationException::withMessages(['package' => __('messages.campaigns.package.booked_in_range', ['dates' => implode('، ', $booked)])]);
        }

        $method = PaymentMethod::where('organization_id', $user->organization_id)->whereKey($methodId)->firstOrFail();
        $gateway = NotConnectedAdsPaymentGateway::resolve();
        $description = __('m07.upgrade.invoice_description', [
            'name' => $campaign->name,
            'from' => __('messages.campaigns.packages.'.$campaign->package.'.name'),
            'to' => __('messages.campaigns.packages.'.$to.'.name'),
        ]);

        if ($gateway->isConnected()) {
            try {
                $gateway->charge($method, $amount, 'EGP', $description);
            } catch (AdsPaymentFailed $e) {
                throw ValidationException::withMessages(['payment_method_id' => $e->getMessage()]);
            }
            $invoice = $this->issueInvoice($campaign, $amount, $description, 'paid');

            return $this->applyUpgrade($user, $campaign, $to, $amount, $invoice);
        }

        $invoice = $this->issueInvoice($campaign, $amount, $description, 'pending');
        $campaign->update(['pending_package' => $to, 'pending_invoice_id' => $invoice->id]);
        $this->audit->log('campaign.package_upgrade_requested', 'M07', $campaign->getMorphClass(), $campaign->id,
            ['package' => $campaign->package], ['package' => $to, 'amount' => $amount, 'invoice' => $invoice->number, 'gateway' => 'not_connected'],
            $user->id, $user->organization_id);

        return $campaign->fresh();
    }

    private function applyUpgrade(?User $user, AdsCampaign $campaign, string $to, float $amount, Invoice $invoice): AdsCampaign
    {
        return DB::transaction(function () use ($user, $campaign, $to, $amount, $invoice) {
            $from = $campaign->package;
            $this->bumpVersion($user, $campaign, 'package', ['package' => ['from' => $from, 'to' => $to]]);
            $campaign->update([
                'package' => $to,
                'pending_package' => null,
                'pending_invoice_id' => null,
                'paid_amount' => (float) $campaign->paid_amount + $amount,
                'budget' => (float) $campaign->paid_amount + $amount,
                'package_changed_at' => now(),
                'package_changed_by' => $user?->id,
            ]);
            $this->audit->log('campaign.package_upgraded', 'M07', $campaign->getMorphClass(), $campaign->id,
                ['package' => $from], ['package' => $to, 'amount' => $amount, 'invoice' => $invoice->number],
                $user?->id, $campaign->organization_id);

            return $campaign->fresh();
        });
    }

    /* ------------------------------------------------------------------ */
    /* الأداء (S03 · الملخص والأداء)                                         */
    /* ------------------------------------------------------------------ */

    /**
     * @return array<string, mixed>
     */
    public function performance(AdsCampaign $campaign): array
    {
        $orgId = $campaign->organization_id;
        $oppIds = Opportunity::where('organization_id', $orgId)->where('campaign_id', $campaign->id)->pluck('id');

        $inquiries = $oppIds->isEmpty() ? 0 : Inquiry::where('organization_id', $orgId)
            ->whereIn('opportunity_id', $oppIds)->whereNull('parent_id')->where('direction', 'in')->count();

        $apps = $oppIds->isEmpty() ? collect() : Application::where('organization_id', $orgId)
            ->whereIn('opportunity_id', $oppIds)->get(['id', 'status', 'opportunity_id']);
        $submitted = $apps->where('status', '!=', 'draft')->count();
        $enrolled = $apps->where('status', 'enrolled')->count();
        $reachedApplication = $apps->pluck('opportunity_id')->unique()->count();

        $overdue = $oppIds->isEmpty() ? 0 : OpportunityTask::where('organization_id', $orgId)
            ->whereIn('opportunity_id', $oppIds)
            ->whereIn('status', TaskService::activeStatuses())
            ->where('due_at', '<', now())
            ->count();

        // فرص بلا حملة أُنشئت خلال فترة الحملة في فرعها (لا تُنسب تلقائياً).
        $unattributed = ($campaign->start_at && $campaign->end_at) ? Opportunity::where('organization_id', $orgId)
            ->whereNull('campaign_id')
            ->when($campaign->branch_id, fn ($q) => $q->where('branch_id', $campaign->branch_id))
            ->whereBetween('created_at', [$campaign->start_at->copy()->startOfDay(), $campaign->end_at->copy()->endOfDay()])
            ->count() : null;

        $leads = $oppIds->count();
        $price = $campaign->paid_amount !== null ? (float) $campaign->paid_amount : CampaignService::amountFor($campaign->package, $campaign->start_at, $campaign->end_at);

        $cost = fn (int $n) => match (true) {
            $n === 0 => null,
            $price === null => 'pending',
            default => round($price / $n, 2),
        };

        $days = ($campaign->start_at && $campaign->end_at) ? (int) $campaign->start_at->copy()->startOfDay()->diffInDays($campaign->end_at->copy()->startOfDay()) + 1 : null;
        $today = now()->startOfDay();
        $shown = null;
        $remaining = null;
        if ($days !== null && in_array($campaign->status, ['active', 'paused', 'ended', 'archived'], true)) {
            $start = $campaign->start_at->copy()->startOfDay();
            $shown = $today->lt($start) ? 0 : min($days, (int) $start->diffInDays($today) + 1);
            $remaining = max(0, $days - $shown);
            if (in_array($campaign->status, ['ended', 'archived'], true)) {
                $remaining = 0;
            }
        }

        return [
            'funnel' => [
                'views' => null, 'clicks' => null, 'profile_visits' => null,
                'inquiries' => $inquiries, 'leads' => $leads, 'submitted' => $submitted, 'enrolled' => $enrolled,
            ],
            'admissions' => ['leads' => $leads, 'overdue_followups' => $overdue, 'reached_application' => $reachedApplication],
            'unattributed_in_period' => $unattributed,
            'cost' => [
                'price' => $price,
                'per_lead' => $cost($leads), 'per_application' => $cost($submitted), 'per_enrollment' => $cost($enrolled),
            ],
            'schedule' => [
                'days' => $days, 'weeks' => $days ? (int) ceil($days / 7) : null, 'shown' => $shown, 'remaining' => $remaining,
            ],
        ];
    }

    /* ------------------------------------------------------------------ */

    private function guard(User $user, AdsCampaign $campaign): void
    {
        if (! $this->canSee($user, $campaign)) {
            throw DomainRuleViolation::make(ErrorCode::CROSS_TENANT, ['record' => __('messages.comms.out_of_scope')], 404);
        }
    }

    private function throwStatus(): void
    {
        throw DomainRuleViolation::make(ErrorCode::INVALID_CAMPAIGN_TRANSITION, ['status' => __('m07.errors.not_live')]);
    }
}
