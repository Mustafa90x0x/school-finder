<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Exceptions\ErrorCode;
use App\Models\AcademicYear;
use App\Models\AdsCampaign;
use App\Models\Branch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * الإعلانات الذكية M07 — الحملات، الإنشاء بخطوات، ملف الحملة،
 * وإسناد العملاء المحتملين إلى الحملات.
 * قواعد المرجع: أرقام الحملات لا تُعرض إلا بنموذج إسناد؛ ما لم يُنسب
 * يبقى «غير منسوب» ولا يُوزَّع تلقائياً على الحملات؛ دورة الحياة:
 * مسودة → نشطة ⇄ متوقفة → منتهية → أرشيفية.
 */
class CampaignService
{
    public function __construct(private AuditLogService $audit) {}

    /* ------------------------------------------------------------------ */
    /* الإعدادات */
    /* ------------------------------------------------------------------ */

    public static function objectives(): array
    {
        return config('schoolfinder.campaigns.objectives', []);
    }

    public static function channels(): array
    {
        return config('schoolfinder.campaigns.channels', []);
    }

    public static function statuses(): array
    {
        return config('schoolfinder.campaigns.statuses', []);
    }

    public static function currencies(): array
    {
        return config('schoolfinder.campaigns.currencies', []);
    }

    public static function terminals(): array
    {
        return config('schoolfinder.campaigns.terminals', ['ended', 'archived']);
    }

    public static function targetGrades(): array
    {
        return config('schoolfinder.campaigns.target_grades', config('schoolfinder.org.target_grades', []));
    }

    public static function unattributedLabel(): string
    {
        return (string) config('schoolfinder.attribution.unattributed_label', 'غير منسوب');
    }

    /** خطوات معالج الويب (تصميم M07 S02–S05). */
    public static function wizardSteps(): array
    {
        return ['targeting', 'creative', 'package', 'review'];
    }

    /** @return array<string, array{objective: string, cta: string}> */
    public static function outcomes(): array
    {
        return config('schoolfinder.campaigns.outcomes', []);
    }

    public static function ctas(): array
    {
        return config('schoolfinder.campaigns.ctas', []);
    }

    public static function stages(): array
    {
        return config('schoolfinder.campaigns.stages', []);
    }

    public static function curricula(): array
    {
        return config('schoolfinder.campaigns.curricula', []);
    }

    /**
     * جغرافيا الاستهداف الخاصة بالمؤسسة: قائمة دولة المؤسسة من الإعدادات
     * (schoolfinder.campaigns.geo_by_country، الدولة من منطقة المؤسسة الزمنية)
     * + مدن فروعها النشطة أولاً (من عناوين الفروع). لا تظهر مدينة من دولة أخرى.
     *
     * @return array<string, array<string, array<int, string>>> المحافظة/المدينة ← المنطقة ← الأحياء
     */
    public static function geography(Organization|int|null $organization = null): array
    {
        $org = $organization instanceof Organization
            ? $organization
            : Organization::find($organization ?? auth()->user()?->organization_id);
        if ($org === null) {
            return [];
        }

        $country = self::countryOf($org);
        $geo = $country ? (array) config('schoolfinder.campaigns.geo_by_country.'.$country, []) : [];

        $addresses = Branch::where('organization_id', $org->id)->where('is_active', true)
            ->orderBy('sort')->orderBy('id')->pluck('address')->filter()->values();

        $branchCities = [];
        foreach ($addresses as $address) {
            $matched = collect(array_keys($geo))->first(fn ($city) => mb_strpos((string) $address, (string) $city) !== false);
            if ($matched === null && $geo === []) {
                // دولة بلا قائمة معدّة: المدينة هي أول جزء من عنوان الفرع («الرياض — حي …»).
                $matched = trim((string) preg_split('/\s*[—،,\-]\s*/u', (string) $address)[0]);
            }
            if ($matched !== null && $matched !== '' && ! in_array($matched, $branchCities, true)) {
                $branchCities[] = $matched;
            }
        }

        $ordered = [];
        foreach ($branchCities as $city) {
            $ordered[$city] = $geo[$city] ?? [];
        }

        return $ordered + $geo;
    }

    /** رمز دولة المؤسسة (ISO-2) من منطقتها الزمنية — null إن لم تُعرف. */
    public static function countryOf(Organization $org): ?string
    {
        return config('schoolfinder.campaigns.timezone_country.'.($org->timezone ?? ''));
    }

    public static function statusLabel(string $status): string
    {
        return __('messages.campaigns.statuses.'.$status);
    }

    public static function statusColor(string $status): string
    {
        return (string) data_get(
            self::statuses()[$status] ?? [],
            'color',
            'gray'
        );
    }

    public static function objectiveLabel(string $objective): string
    {
        return __('messages.campaigns.objectives.'.$objective);
    }

    public static function objectiveColor(string $objective): string
    {
        return (string) data_get(
            self::objectives()[$objective] ?? [],
            'color',
            'gray'
        );
    }

    public static function channelLabel(string $channel): string
    {
        return __('messages.campaigns.channels.'.$channel);
    }

    public static function channelColor(string $channel): string
    {
        return (string) data_get(
            self::channels()[$channel] ?? [],
            'color',
            'gray'
        );
    }

    /* ------------------------------------------------------------------ */
    /* الإنشاء الخطوة بخطوة */
    /* ------------------------------------------------------------------ */

    /** يحفظ خطوة من خطوات الإنشاء ويعيد الحملة (يُنشئ مسودة في الخطوة الأولى). */
    public function saveStep(User $user, ?AdsCampaign $campaign, int $step, array $data): AdsCampaign
    {
        $this->assertStep($step);

        return match ($step) {
            1 => $this->saveBasics($user, $campaign, $data),
            2 => $this->saveAudience($user, $campaign, $data),
            3 => $this->saveChannels($user, $campaign, $data),
            4 => $this->review($user, $campaign, $data),
        };
    }

    private function saveBasics(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $orgId = $user->organization_id;

        $campaign = $campaign ?? new AdsCampaign(['organization_id' => $orgId]);

        $campaign->fill([
            'organization_id' => $orgId,
            'name' => $data['name'],
            'objective' => $data['objective'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $campaign->exists ? $campaign->created_by : $user->id,
            'status' => $campaign->status ?: 'draft',
        ]);
        $campaign->save();

        if ($campaign->wasRecentlyCreated) {
            $this->audit->log(
                'campaign.created',
                'M07',
                $campaign->getMorphClass(),
                $campaign->id,
                null,
                ['name' => $campaign->name, 'objective' => $campaign->objective],
                $user->id,
                $orgId,
            );
        }

        return $campaign->fresh();
    }

    private function saveAudience(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $grades = array_values(array_intersect($data['target_grades'] ?? [], self::targetGrades()));

        $branches = $data['target_branches'] ?? [];
        $validBranches = Branch::where('organization_id', $user->organization_id)
            ->whereIn('id', $branches)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $campaign->update([
            'target_grades' => $grades,
            'target_branches' => $validBranches,
        ]);

        return $campaign->fresh();
    }

    private function saveChannels(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $campaign->update([
            'channels' => array_values(array_intersect($data['channels'] ?? [], array_keys(self::channels()))),
            'budget' => isset($data['budget']) && $data['budget'] !== null ? round((float) $data['budget'], 2) : null,
            'currency' => in_array($data['currency'] ?? 'SAR', self::currencies(), true) ? $data['currency'] : 'SAR',
            'start_at' => $data['start_at'] ?? null,
            'end_at' => $data['end_at'] ?? null,
            'goal_leads' => isset($data['goal_leads']) && $data['goal_leads'] !== '' ? (int) $data['goal_leads'] : null,
        ]);

        return $campaign->fresh();
    }

    private function review(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (($data['commit'] ?? null) === 'launch') {
            return $this->launch($user, $campaign);
        }

        return $campaign->fresh();
    }

    /**
     * ما ينقص كل خطوة في معالج الويب.
     *
     * @return array<string, string>  مفتاح الخطوة ← اسمها
     */
    public function wizardMissing(AdsCampaign $campaign): array
    {
        $missing = [];
        $geo = self::geography($campaign->organization_id);
        $areaRequired = $campaign->governorate !== null && ($geo[$campaign->governorate] ?? []) !== [];

        if (mb_strlen((string) $campaign->name) < 2 || blank($campaign->outcome) || blank($campaign->branch_id)
            || blank($campaign->academic_year_id) || blank($campaign->governorate)
            || ($areaRequired && blank($campaign->area)) || blank($campaign->stages)) {
            $missing['targeting'] = __('messages.campaigns.steps.1');
        }
        if (blank($campaign->headline) || blank($campaign->body) || blank($campaign->cta)) {
            $missing['creative'] = __('messages.campaigns.steps.2');
        }
        if (blank($campaign->package) || blank($campaign->start_at) || blank($campaign->end_at)
            || ($campaign->paid_at === null && $campaign->payment_requested_at === null)) {
            $missing['package'] = __('messages.campaigns.steps.3');
        }

        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /* معالج الويب — حفظ كل خطوة                                             */
    /* ------------------------------------------------------------------ */

    /**
     * الخطوة 1 — الاستهداف والنتيجة. الحفظ الأول يُنشئ المسودة.
     * الفرع يُكتب أيضاً في target_branches، والنتيجة تُملأ منها objective (عقد /api/v1 والتقارير).
     */
    public function saveTargeting(User $user, ?AdsCampaign $campaign, array $data): AdsCampaign
    {
        $orgId = $user->organization_id;

        if ($campaign !== null) {
            $this->guardOwned($user, $campaign);
        }

        $campaign = $campaign ?? new AdsCampaign(['organization_id' => $orgId]);
        $this->fillTargeting($user, $campaign, $data);
        $campaign->save();

        if ($campaign->wasRecentlyCreated) {
            $this->audit->log(
                'campaign.created',
                'M07',
                $campaign->getMorphClass(),
                $campaign->id,
                null,
                ['name' => $campaign->name, 'objective' => $campaign->objective, 'outcome' => $campaign->outcome],
                $user->id,
                $orgId,
            );
        }

        return $campaign->fresh();
    }

    /** قواعد الخطوة 1 على نسخة غير محفوظة (تعديل الاستهداف بعد الإطلاق يقارن ثم يحفظ إصداراً). */
    public function previewTargeting(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        return $this->fillTargeting($user, $campaign, $data);
    }

    private function fillTargeting(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        $orgId = $user->organization_id;

        $branchId = isset($data['branch_id']) && $data['branch_id'] !== ''
            ? Branch::where('organization_id', $orgId)->whereKey($data['branch_id'])->value('id')
            : null;
        $yearId = isset($data['academic_year_id']) && $data['academic_year_id'] !== ''
            ? AcademicYear::where('organization_id', $orgId)->whereKey($data['academic_year_id'])->value('id')
            : null;

        $geo = self::geography($orgId);
        $governorate = array_key_exists($data['governorate'] ?? '', $geo) ? $data['governorate'] : null;
        $area = $governorate && array_key_exists($data['area'] ?? '', $geo[$governorate]) ? $data['area'] : null;
        $neighborhoods = $area
            ? array_values(array_intersect($data['neighborhoods'] ?? [], $geo[$governorate][$area]))
            : [];

        // المراحل تُحفظ بترتيبها التصاعدي في المؤسسة لا بترتيب النقر.
        $stages = array_values(array_intersect(self::stages(), $data['stages'] ?? []));
        $curricula = array_values(array_intersect(self::curricula(), $data['curricula'] ?? []));

        $outcome = array_key_exists($data['outcome'] ?? '', self::outcomes()) ? $data['outcome'] : null;

        $campaign->fill([
            'organization_id' => $orgId,
            'name' => trim((string) $data['name']),
            'outcome' => $outcome,
            'objective' => $outcome ? self::outcomes()[$outcome]['objective'] : ($campaign->objective ?: 'leads'),
            'branch_id' => $branchId,
            'target_branches' => $branchId ? [(int) $branchId] : [],
            'academic_year_id' => $yearId,
            'governorate' => $governorate,
            'area' => $area,
            'neighborhoods' => $neighborhoods,
            'stages' => $stages,
            'curricula' => $curricula,
            'created_by' => $campaign->exists ? $campaign->created_by : $user->id,
            'status' => $campaign->status ?: 'draft',
        ]);

        // زر الإجراء يتبع النتيجة ما لم يُختر غيره في المحتوى الإبداعي.
        if ($outcome && blank($campaign->cta)) {
            $campaign->cta = self::outcomes()[$outcome]['cta'];
        }

        return $campaign;
    }

    /** الخطوة 2 — المحتوى الإبداعي. */
    public function saveCreative(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $allowed = self::ctasFor($campaign->outcome);
        $campaign->update([
            'headline' => isset($data['headline']) ? trim((string) $data['headline']) : null,
            'body' => isset($data['body']) ? trim((string) $data['body']) : null,
            'cta' => in_array($data['cta'] ?? null, $allowed, true) ? $data['cta'] : $campaign->cta,
            'landing_url' => filled($data['landing_url'] ?? null) ? trim((string) $data['landing_url']) : $campaign->landing_url,
            'image_path' => $data['image_path'] ?? $campaign->image_path,
        ]);

        return $campaign->fresh();
    }

    /** الخطوة 3 — الباقة والجدولة والدفع (القنوات والميزانية والفترة والهدف). */
    /* ------------------------------------------------------------------ */
    /* الباقات والجدولة والدفع (تصميم M07 S04)                               */
    /* ------------------------------------------------------------------ */

    /**
     * الباقات. السعر الأسبوعي يُضبط بـ SF_ADS_PRICE_{PRO,GROWTH,STARTER}؛ غير مضبوط = null
     * فيظهر «[سعر الباقة]» (قرار معلّق) ولا يُحسب مبلغ ولا يُدفع.
     */
    public static function packages(): array
    {
        return collect(config('schoolfinder.campaigns.packages', []))
            ->map(fn ($p) => ['price' => is_numeric($p['price'] ?? null) ? (float) $p['price'] : null] + $p)
            ->all();
    }

    public static function ctasFor(?string $outcome): array
    {
        return config('schoolfinder.campaigns.outcome_ctas.'.$outcome, self::ctas());
    }

    public static function maxDays(): int
    {
        return (int) config('schoolfinder.campaigns.max_days', 7);
    }

    /** المبلغ المستحق: سعر الباقة الأسبوعي × عدد الأسابيع (المدة حتى 7 أيام = أسبوع واحد). null = سعر غير معتمد. */
    public static function amountFor(?string $package, $start, $end): ?float
    {
        $price = self::packages()[$package]['price'] ?? null;
        if ($price === null || ! $start || ! $end) {
            return null;
        }
        $days = \Illuminate\Support\Carbon::parse($start)->startOfDay()->diffInDays(\Illuminate\Support\Carbon::parse($end)->startOfDay()) + 1;

        return (float) $price * max(1, (int) ceil($days / 7));
    }

    /** مسار الوجهة الافتراضي داخل School Finder حسب النتيجة المطلوبة. */
    public static function defaultLanding(AdsCampaign $campaign, ?string $orgSlug): string
    {
        $path = config('schoolfinder.campaigns.landing_paths.'.$campaign->outcome, 'profile');

        return config('schoolfinder.campaigns.landing_host').'/'.($orgSlug ?: 'school').'/'.$path;
    }

    /**
     * أيام «محجوزة بالكامل» لباقة: عدد الحملات المتزامنة (منشورة أو مدفوعة) بلغ سعة الباقة اليومية.
     *
     * @return array<int, string> تواريخ Y-m-d
     */
    public function bookedDays(?string $package, $from, $to, ?int $exceptId = null): array
    {
        $capacity = (int) (self::packages()[$package]['capacity'] ?? 0);
        if ($capacity < 1) {
            return [];
        }

        $from = \Illuminate\Support\Carbon::parse($from)->startOfDay();
        $to = \Illuminate\Support\Carbon::parse($to)->startOfDay();

        $others = AdsCampaign::query()
            ->where('package', $package)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(fn ($q) => $q->where('status', 'active')->orWhere(fn ($qq) => $qq->where('status', 'draft')->whereNotNull('paid_at')))
            ->whereNotNull('start_at')->whereNotNull('end_at')
            ->whereDate('start_at', '<=', $to)->whereDate('end_at', '>=', $from)
            ->get(['start_at', 'end_at']);

        $booked = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $count = $others->filter(fn ($c) => $c->start_at->lte($d) && $c->end_at->gte($d))->count();
            if ($count >= $capacity) {
                $booked[] = $d->format('Y-m-d');
            }
        }

        return $booked;
    }

    /** من يملك الإذن المالي يدفع مباشرة؛ غيره يرسل الطلب للموافقة. */
    public static function canPay(User $user): bool
    {
        return PermissionScopeService::canKey($user, 'm10.pay') || PermissionScopeService::can($user, 'M10', 'record');
    }

    /**
     * حفظ الخطوة 3. «intent=draft» يحفظ الباقة والفترة فقط؛ «next» يدفع (أو يرسل طلب الموافقة المالية).
     * بعد الدفع لا تتغير الباقة ولا الفترة من المعالج (تغيير الباقة بعد الدفع إجراء مستقل).
     */
    public function savePackage(User $user, AdsCampaign $campaign, array $data, bool $commit = true): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->paid_at !== null) {
            return $campaign;
        }

        $package = array_key_exists($data['package'] ?? null, self::packages()) ? $data['package'] : null;
        $start = $data['start_at'] ?? null;
        $end = $data['end_at'] ?? null;

        if ($commit) {
            $errors = [];
            if ($start && $end) {
                $days = \Illuminate\Support\Carbon::parse($start)->diffInDays(\Illuminate\Support\Carbon::parse($end)) + 1;
                if ($days > self::maxDays()) {
                    $errors['end_at'] = __('messages.campaigns.package.too_long', ['days' => self::maxDays()]);
                }
                if ($package && ($booked = $this->bookedDays($package, $start, $end, $campaign->id)) !== []) {
                    $errors['start_at'] = __('messages.campaigns.package.booked_in_range', ['dates' => implode('، ', $booked)]);
                }
            }
            if ($package && (self::packages()[$package]['price'] ?? null) === null) {
                $errors['package'] = __('messages.campaigns.package.price_pending');
            }
            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }
        }

        $amount = self::amountFor($package, $start, $end);

        $campaign->update([
            'package' => $package,
            'start_at' => $start,
            'end_at' => $end,
            // الحقول القديمة لعقد /api/v1 والتقارير: القناة «School Finder» والميزانية = المبلغ المستحق.
            'channels' => $package ? ['schoolfinder'] : $campaign->channels,
            'budget' => $amount ?? $campaign->budget,
            'currency' => $amount !== null ? 'EGP' : $campaign->currency,
            'payment_method_id' => $data['payment_method_id'] ?? $campaign->payment_method_id,
        ]);

        if (! $commit) {
            return $campaign->fresh();
        }

        if (self::canPay($user) && filled($data['payment_method_id'] ?? null)) {
            // صاحب الإذن المالي: خصم عبر بوابة الدفع إن كانت متصلة، وإلا فاتورة غير مدفوعة
            // تُعلَّم مدفوعة من «الاشتراك والفوترة» عند التحصيل (لا يُدّعى خصم بلا بوابة).
            app(\App\Services\Ads\CampaignOpsService::class)->settlePackage(
                $user, $campaign, (string) $package, (float) $amount, (int) $data['payment_method_id'],
            );
        } else {
            $campaign->update(['payment_requested_at' => now(), 'payment_requested_by' => $user->id]);

            $this->audit->log('campaign.payment_requested', 'M07', $campaign->getMorphClass(), $campaign->id, null,
                ['package' => $package, 'amount' => $amount], $user->id, $user->organization_id);
        }

        return $campaign->fresh();
    }

    /**
     * صورة الإعلان (الخطوة 2): JPG/PNG بنسبة 1.91:1 (±tolerance) تُحفظ على القرص الخاص
     * وتُقدَّم لأعضاء المؤسسة فقط. تُستبدل الصورة القديمة إن وُجدت.
     *
     * @throws ValidationException عند مخالفة النسبة
     */
    public function storeImage(User $user, AdsCampaign $campaign, \Illuminate\Http\UploadedFile $file): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        [$w, $h] = @getimagesize($file->getRealPath()) ?: [0, 0];
        $cfg = config('schoolfinder.campaigns.image');
        if ($h < 1 || abs(($w / $h) - $cfg['ratio']) > $cfg['tolerance']) {
            throw ValidationException::withMessages(['image' => __('messages.campaigns.creative.image_ratio')]);
        }

        $path = $file->storeAs('campaigns/'.$campaign->organization_id, \Illuminate\Support\Str::random(32).'.'.$file->extension(), 'local');
        $this->deleteImageFile($campaign);
        $campaign->update(['image_path' => $path]);

        return $campaign->fresh();
    }

    public function removeImage(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);
        $this->deleteImageFile($campaign);
        $campaign->update(['image_path' => null]);

        return $campaign->fresh();
    }

    private function deleteImageFile(AdsCampaign $campaign): void
    {
        if ($campaign->image_path) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($campaign->image_path);
        }
    }

    private function nextAdsInvoiceNumber(int $organizationId): string
    {
        do {
            $number = 'ADS-'.now()->format('Y').'-'.strtoupper(\Illuminate\Support\Str::random(6));
        } while (\App\Models\Invoice::where('organization_id', $organizationId)->where('number', $number)->exists());

        return $number;
    }

    /**
     * شروط الإطلاق (الخطوة 4): اسم صالح · الفرع متاح · المسار المقصود مفعّل · دفع الباقة.
     *
     * @return array<string, bool>
     */
    public function launchChecks(AdsCampaign $campaign): array
    {
        // فاتورة الباقة قد تكون عُلِّمت مدفوعة في M10 منذ آخر قراءة.
        $campaign = app(\App\Services\Ads\CampaignOpsService::class)->syncPayment($campaign);
        $org = $campaign->organization ?? \App\Models\Organization::find($campaign->organization_id);

        return [
            'name' => mb_strlen(trim((string) $campaign->name)) >= 2,
            'stage_branch' => filled($campaign->stages) && (bool) $campaign->branch?->is_active,
            'path' => $this->pathEnabled($campaign, $org),
            'payment' => $campaign->paid_at !== null,
        ];
    }

    public function pathEnabled(AdsCampaign $campaign, $org): bool
    {
        return match ($campaign->outcome) {
            'visit' => VisitService::workDays($org) !== [] && (bool) $campaign->branch?->is_active,
            'inquiry' => in_array(true, CommsService::enabledChannelsFor($campaign->organization_id), true),
            default => filled($campaign->outcome),
        };
    }

    /** الخطوات المكتملة قبل الإطلاق. */
    /**
     * حالة خطوات معالج الإنشاء الأربع لمسودة (أو لحملة لم تُنشأ بعد).
     *
     * الخطوة «مكتملة» إذا حُفظت بياناتها المطلوبة. وهي «متاحة» إذا اكتملت كل الخطوات قبلها:
     * لا يُفتح «الجمهور» قبل حفظ «الأساسيات» لأن الحفظ الأول هو ما يُنشئ المسودة،
     * ولا «المراجعة» قبل اكتمال الثلاث لأنها لا تراجع شيئاً ناقصاً.
     *
     * @return array<int, array{key: string, done: bool, reachable: bool}>
     */
    public function stepStates(?AdsCampaign $campaign): array
    {
        $missing = $campaign === null
            ? ['targeting' => true, 'creative' => true, 'package' => true]
            : $this->wizardMissing($campaign);

        $states = [];
        $previousDone = true;

        foreach (self::wizardSteps() as $index => $key) {
            $step = $index + 1;
            $done = $key === 'review' ? false : ! array_key_exists($key, $missing);

            $states[$step] = [
                'key' => $key,
                'done' => $done,
                'reachable' => $step === 1 || ($campaign !== null && $previousDone),
            ];

            $previousDone = $previousDone && $done;
        }

        return $states;
    }

    /** أول خطوة غير مكتملة — حيث يُستأنف إكمال المسودة. */
    public function nextStep(?AdsCampaign $campaign): int
    {
        foreach ($this->stepStates($campaign) as $step => $state) {
            if (! $state['done']) {
                return $step;
            }
        }

        return count(self::wizardSteps());
    }

    public function missingForLaunch(AdsCampaign $campaign): array
    {
        $missing = [];

        if (blank($campaign->name) || blank($campaign->objective)) {
            $missing['basics'] = __('messages.campaigns.step_basics');
        }
        // الجمهور مكتمل بإحدى الصيغتين: مراحل + فرع من معالج الويب، أو صفوف + فروع من /api/v1.
        $webAudience = filled($campaign->stages) && filled($campaign->branch_id);
        $apiAudience = filled($campaign->target_grades) && filled($campaign->target_branches);
        if (! $webAudience && ! $apiAudience) {
            $missing['audience'] = __('messages.campaigns.step_audience');
        }
        if (blank($campaign->channels)) {
            $missing['channels'] = __('messages.campaigns.step_channels');
        }

        return $missing;
    }

    /* ------------------------------------------------------------------ */
    /* دورة الحياة */
    /* ------------------------------------------------------------------ */

    public function launch(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'draft') {
            $this->throwStatus();
        }

        $missing = $this->missingForLaunch($campaign);
        if ($missing !== []) {
            // 409 لا 422: الطلب صحيح الصياغة، لكن الحملة ناقصة
            // خطوات ولا يمكن إطلاقها. الكود كان معرّفاً في
            // ErrorCode منذ البداية ولم يُرمى قط، فكان كل انتقال
            // غير قانوني يصل العميل invalid_field بـ 422 — أي
            // «صحّح حقلاً» وحقلٌ لا يوجد.
            throw DomainRuleViolation::make(
                ErrorCode::CAMPAIGN_LAUNCH_INCOMPLETE,
                ['launch' => __('messages.campaigns.launch_incomplete').' — '.implode('، ', array_values($missing))],
            );
        }

        // حملة المعالج (لها نتيجة مطلوبة) تخضع لشروط الإطلاق الأربعة (الخطوة 4) في الويب و/api/v1 سواء.
        if (filled($campaign->outcome)) {
            $failed = array_keys(array_filter($this->launchChecks($campaign), fn ($ok) => ! $ok));
            if ($failed !== []) {
                throw DomainRuleViolation::make(
                    ErrorCode::CAMPAIGN_LAUNCH_INCOMPLETE,
                    ['launch' => __('messages.campaigns.launch_incomplete').' — '
                        .implode('، ', array_map(fn ($k) => __('messages.campaigns.review.checks.'.$k), $failed))],
                );
            }
        }

        return $this->transition($user, $campaign, 'active', 'campaign.launched', ['draft' => 'active']);
    }

    public function pause(User $user, AdsCampaign $campaign): AdsCampaign
    {
        return $this->transition($user, $campaign, 'paused', 'campaign.paused', ['active' => 'paused']);
    }

    public function resume(User $user, AdsCampaign $campaign): AdsCampaign
    {
        return $this->transition($user, $campaign, 'active', 'campaign.resumed', ['paused' => 'active']);
    }

    public function end(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (! in_array($campaign->status, ['active', 'paused'], true)) {
            $this->throwStatus();
        }

        $old = $campaign->status;
        $campaign->update(['status' => 'ended', 'ended_at' => now()]);

        $this->audit->log(
            'campaign.ended',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => $old],
            ['status' => 'ended'],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    public function archive(User $user, AdsCampaign $campaign): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'ended') {
            $this->throwStatus();
        }

        $campaign->update(['status' => 'archived']);

        $this->audit->log(
            'campaign.archived',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => 'ended'],
            ['status' => 'archived'],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    public function deleteDraft(User $user, AdsCampaign $campaign): void
    {
        $this->guardOwned($user, $campaign);

        if ($campaign->status !== 'draft') {
            $this->throwStatus();
        }

        $id = $campaign->id;
        $name = $campaign->name;
        $campaign->delete();

        $this->audit->log(
            'campaign.deleted',
            'M07',
            $campaign->getMorphClass(),
            $id,
            null,
            ['name' => $name],
            $user->id,
            $user->organization_id,
        );
    }

    private function transition(User $user, AdsCampaign $campaign, string $to, string $audit, array $allowed): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        if (! isset($allowed[$campaign->status]) || $allowed[$campaign->status] !== $to) {
            $this->throwStatus();
        }

        $old = $campaign->status;
        $payload = ['status' => $to];
        if ($audit === 'campaign.launched') {
            $payload['launched_at'] = now();
        }
        $campaign->update($payload);

        $this->audit->log(
            $audit,
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            ['status' => $old],
            ['status' => $to],
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* إعدادات ملف الحملة */
    /* ------------------------------------------------------------------ */

    public function updateSettings(User $user, AdsCampaign $campaign, array $data): AdsCampaign
    {
        $this->guardOwned($user, $campaign);

        $old = $campaign->only(['name', 'objective', 'notes', 'budget', 'currency', 'start_at', 'end_at', 'goal_leads']);

        $campaign->update([
            'name' => $data['name'],
            'objective' => $data['objective'],
            'notes' => $data['notes'] ?? null,
            'budget' => isset($data['budget']) && $data['budget'] !== null ? round((float) $data['budget'], 2) : null,
            'currency' => in_array($data['currency'] ?? 'SAR', self::currencies(), true) ? $data['currency'] : 'SAR',
            'start_at' => $data['start_at'] ?? null,
            'end_at' => $data['end_at'] ?? null,
            'goal_leads' => isset($data['goal_leads']) && $data['goal_leads'] !== '' ? (int) $data['goal_leads'] : null,
        ]);

        $changed = collect($old)
            ->filter(fn ($value, $key) => $campaign->{$key} != ($value == '' ? null : $value))
            ->put('name', $campaign->name)
            ->all();

        $this->audit->log(
            'campaign.settings_updated',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            $old,
            $changed,
            $user->id,
            $user->organization_id,
        );

        return $campaign->fresh();
    }

    /* ------------------------------------------------------------------ */
    /* الإسناد */
    /* ------------------------------------------------------------------ */

    /** إسناد يدوي — لا يُوزَّع غير المنسوب تلقائياً على الحملات. */
    public function attribute(User $user, AdsCampaign $campaign, array $opportunityIds): int
    {
        $this->guardOwned($user, $campaign);

        // حملة منتهية أو مؤرشفة حالة نهائية: لا تستقبل إسناداً جديداً، وإلا
        // تستمر أرقامها في التضخّم بلا حدّ. الفصل (unattribute) يبقى مسموحاً
        // حتى يمكن تنظيف سجلها التاريخي.
        if (in_array($campaign->status, self::terminals(), true)) {
            throw DomainRuleViolation::make(
                ErrorCode::INVALID_CAMPAIGN_TRANSITION,
                ['attribute' => __('messages.campaigns.attribute_terminal')],
            );
        }

        $targets = $this->orgOpportunities($user, $opportunityIds);

        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                'attribute' => __('messages.campaigns.attribute_empty'),
            ]);
        }

        $now = now();
        $reassignedFrom = [];
        $changed = 0;

        foreach ($targets as $opportunity) {
            $previous = $opportunity->campaign_id;

            if ($previous !== null && $previous !== $campaign->id) {
                $reassignedFrom[(int) $opportunity->id] = (int) $previous;
            }

            if ($previous !== $campaign->id) {
                $changed++;
            }

            $opportunity->update([
                'campaign_id' => $campaign->id,
                'updated_by' => $user->id,
                'last_activity_at' => $now,
            ]);
        }

        $this->audit->log(
            'campaign.attributed',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            null,
            [
                'count' => $changed,
                'opportunity_ids' => $targets->pluck('id')->all(),
                // النقل من حملة أخرى مسموح لكنه غير معلن في الـUI، فتسجَّل
                // حملته السابقة مفتاحاً حتى يبقى أثر النقل قابلاً للتتبع.
                'reassigned_from' => $reassignedFrom,
            ],
            $user->id,
            $user->organization_id,
        );

        return $changed;
    }

    public function unattribute(User $user, AdsCampaign $campaign, array $opportunityIds): int
    {
        $this->guardOwned($user, $campaign);

        $targets = Opportunity::where('organization_id', $user->organization_id)
            ->where('campaign_id', $campaign->id)
            ->whereIn('id', $opportunityIds)
            ->get();

        if ($targets->isEmpty()) {
            throw ValidationException::withMessages([
                'attribute' => __('messages.campaigns.unattribute_empty'),
            ]);
        }

        $now = now();
        foreach ($targets as $opportunity) {
            $opportunity->update([
                'campaign_id' => null,
                'updated_by' => $user->id,
                'last_activity_at' => $now,
            ]);
        }

        $this->audit->log(
            'campaign.unattributed',
            'M07',
            $campaign->getMorphClass(),
            $campaign->id,
            null,
            ['count' => $targets->count(), 'opportunity_ids' => $targets->pluck('id')->all()],
            $user->id,
            $user->organization_id,
        );

        return $targets->count();
    }

    private function orgOpportunities(User $user, array $opportunityIds): Collection
    {
        return Opportunity::where('organization_id', $user->organization_id)
            ->whereIn('id', collect($opportunityIds)->filter(fn ($id) => is_numeric($id))->all())
            ->get();
    }

    /* ------------------------------------------------------------------ */
    /* مؤشرات الأداء */
    /* ------------------------------------------------------------------ */

    public function kpis(AdsCampaign $campaign): array
    {
        $attributed = $campaign->attributed()->get();

        $applied = $attributed->whereIn('status', ['applied', 'decision', 'enrolled'])->count();
        $enrolled = $attributed->where('status', 'enrolled')->count();
        $rejected = $attributed->where('status', 'rejected')->count();

        return [
            'leads' => $attributed->count(),
            'applied' => $applied,
            'enrolled' => $enrolled,
            'rejected' => $rejected,
            'conversion_rate' => $attributed->isEmpty()
                ? null
                : (int) round(($applied / $attributed->count()) * 100),
            'stages' => $attributed->groupBy('status')->map->count()->sortKeys()->all(),
        ];
    }

    /** ملخص قائمة الحملات (مجموع نطاق المؤسسة أو الفلتر الحالي). */
    public function indexTotals(int $orgId, ?string $statusFilter): array
    {
        $query = AdsCampaign::where('organization_id', $orgId);

        if ($statusFilter && array_key_exists($statusFilter, self::statuses())) {
            $query->where('status', $statusFilter);
        }

        $campaigns = $query->get(['id', 'status', 'goal_leads', 'budget']);

        $attributedLeads = Opportunity::where('organization_id', $orgId)
            ->whereNotNull('campaign_id')
            ->when($statusFilter && array_key_exists($statusFilter, self::statuses()), function ($q) use ($campaigns) {
                $q->whereIn('campaign_id', $campaigns->pluck('id'));
            })
            ->count();

        $totalGoal = $campaigns->whereNotIn('status', self::terminals())->sum('goal_leads');

        return [
            'total' => $campaigns->count(),
            'active' => $campaigns->where('status', 'active')->count(),
            'paused' => $campaigns->where('status', 'paused')->count(),
            'draft' => $campaigns->where('status', 'draft')->count(),
            'ended' => $campaigns->where('status', 'ended')->count(),
            'archived' => $campaigns->where('status', 'archived')->count(),
            'attributed' => $attributedLeads,
            'goal' => (int) $totalGoal,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* أدوات مساعدة */
    /* ------------------------------------------------------------------ */

    private function assertStep(int $step): void
    {
        if (! in_array($step, [1, 2, 3, 4], true)) {
            throw ValidationException::withMessages([
                'step' => __('messages.campaigns.step_invalid'),
            ]);
        }
    }

    private function guardOwned(User $user, ?AdsCampaign $campaign): void
    {
        if ($campaign === null || $campaign->organization_id !== $user->organization_id) {
            // 404 لا 403: السجل عابرٌ للمستأجر، وإعلان وجوده
            // تسريب. المتحكمات تردّ 404 قبل الوصول إلى هنا أيضاً،
            // فهذه طبقة ثانية لا بديلة عن الأولى.
            throw DomainRuleViolation::make(
                ErrorCode::CROSS_TENANT,
                ['record' => __('messages.comms.out_of_scope')],
                404,
            );
        }
    }

    private function throwStatus(): void
    {
        // 409: الانتقال مرفوض لأن الحالة الحالية لا تسمح به، لا
        // لأن الحقل خطأ. رمي ValidationException هنا كان يجعل
        // المعالج يشتقّ الكود من نص عربي فيسقط إلى invalid_field.
        throw DomainRuleViolation::make(
            ErrorCode::INVALID_CAMPAIGN_TRANSITION,
            ['status' => __('messages.campaigns.status_transition')],
        );
    }
}
