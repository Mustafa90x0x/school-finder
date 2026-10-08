<?php

namespace App\Services\Team;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\PermissionScopeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;

/**
 * سجل التدقيق — M09 S04 (ص 56).
 *
 * «يُسجل لكل إجراء: المنفذ والوقت والسجل والتغيير والسبب حين يكون مطلوبًا. السجل غير قابل للتعديل أو الحذف.»
 * هذه الخدمة قراءة وعرض وتصدير فقط؛ لا مسار تعديل أو حذف لسجل التدقيق.
 *
 * نطاق الفروع: صاحب نطاق محدد لا يرى إجراءً يحمل branch_id خارج نطاقه (القراءة والتصدير سواء).
 */
class AuditTrailService
{
    /**
     * @param  array{actor?:?int, action?:?string, module?:?string, period?:?int, search?:?string}  $filters
     */
    public function query(User $viewer, array $filters): Builder
    {
        $orgId = $viewer->organization_id;

        $q = AuditLog::query()
            ->where('organization_id', $orgId)
            ->when($filters['actor'] ?? null, fn ($q, $actor) => $q->where('user_id', (int) $actor))
            ->when($filters['action'] ?? null, fn ($q, $action) => $q->where('action', $action))
            ->when(($filters['module'] ?? null) && isset(config('schoolfinder.modules')[$filters['module']]), fn ($q) => $q->where('module', $filters['module']))
            ->when($filters['period'] ?? null, fn ($q, $days) => $q->where('created_at', '>=', now()->subDays((int) $days)))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->where('action', 'like', "%{$s}%")
                ->orWhere('entity_type', 'like', "%{$s}%")
                ->orWhere('entity_id', 'like', "%{$s}%")));

        if (! PermissionScopeService::coversAllBranches($viewer, $orgId)) {
            $scope = array_map('intval', PermissionScopeService::branchScope($viewer, $orgId) ?? []);
            $q->where(fn ($w) => $w->whereNull('new_values->branch_id')->orWhereIn('new_values->branch_id', $scope));
        }

        return $q;
    }

    public function paginate(User $viewer, array $filters, int $perPage): LengthAwarePaginator
    {
        $page = $this->query($viewer, $filters)
            ->with('user:id,name')
            ->latest('created_at')->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $this->withLabels($page->getCollection());

        return $page;
    }

    /**
     * يضبط entity_label لكل سجل: اسم السجل الفعلي إن عُرف، وإلا «نوعه بالعربية رقم N» — لا اسم نموذج إنجليزي.
     */
    public function withLabels(Collection $logs): Collection
    {
        $labels = $this->entityLabels($logs);
        $logs->each(function (AuditLog $log) use ($labels) {
            $log->setAttribute('entity_label', $log->entity_type === null
                ? null
                : ($labels[$log->entity_type][$log->entity_id] ?? self::entityFallback($log->entity_type, $log->entity_id)));
        });

        return $logs;
    }

    public function hasAny(int $orgId): bool
    {
        return AuditLog::where('organization_id', $orgId)->exists();
    }

    /** المنفذون في سجل المؤسسة ضمن نطاق القارئ (للمرشّح). */
    public function actors(User $viewer): Collection
    {
        return User::where('organization_id', $viewer->organization_id)
            ->whereIn('id', $this->query($viewer, [])->whereNotNull('user_id')->distinct()->pluck('user_id'))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** أنواع الإجراء الموجودة فعلاً ضمن نطاق القارئ (للمرشّح). */
    public function actions(User $viewer): Collection
    {
        return $this->query($viewer, [])->distinct()->orderBy('action')->pluck('action')
            ->mapWithKeys(fn ($a) => [$a => self::actionLabel($a)]);
    }

    /* ------------------------------------------------------------------ */
    /* العرض                                                                */
    /* ------------------------------------------------------------------ */

    /**
     * تسمية الإجراء بالعربية. المصدر: الخريطة المسطّحة fx-admin.audit_actions (كل مفتاح يُصدره الكود)،
     * ثم الخريطة القديمة m09m10.audit.actions، ثم تسمية مشتقة «الفعل · المجال». لا يُعاد المفتاح الخام أبدًا.
     */
    public static function actionLabel(string $action): string
    {
        $map = __('fx-admin.audit_actions');
        if (is_array($map) && is_string($map[$action] ?? null)) {
            return $map[$action];
        }

        $key = 'm09m10.audit.actions.'.$action;
        if (Lang::has($key) && is_string(__($key))) {
            return __($key);
        }

        return self::fallbackActionLabel($action);
    }

    public static function fallbackActionLabel(string $action): string
    {
        $parts = explode('.', $action);
        $last = (string) end($parts);
        $f = (array) __('fx-admin.audit_fallback');
        $domain = $f['domains'][$parts[0]] ?? null;

        $verb = null;
        foreach ((array) ($f['verbs'] ?? []) as $suffix => $label) {
            if ($last === $suffix || str_ends_with($last, '_'.$suffix)) {
                $verb = $label;
                break;
            }
        }

        return match (true) {
            $verb !== null && $domain !== null => __('fx-admin.audit_fallback.with_domain', ['verb' => $verb, 'domain' => $domain]),
            $domain !== null => __('fx-admin.audit_fallback.domain_only', ['domain' => $domain]),
            default => __('fx-admin.audit_fallback.generic'),
        };
    }

    /** النوع المعياري لسجل: اسم النموذج بصيغة snake (App\Models\DiscountEntitlement → discount_entitlement) أو النص كما هو. */
    public static function entityTypeKey(string $type): string
    {
        return str_contains($type, '\\') ? \Illuminate\Support\Str::snake(class_basename($type)) : $type;
    }

    public static function entityTypeLabel(string $type): string
    {
        $types = (array) __('fx-admin.audit_entities.types');

        return $types[self::entityTypeKey($type)] ?? __('fx-admin.audit_entities.unknown');
    }

    public static function entityFallback(string $type, ?string $id): string
    {
        $label = self::entityTypeLabel($type);

        return $id === null || $id === '' ? $label : __('fx-admin.audit_entities.record', ['type' => $label, 'id' => $id]);
    }

    /** «التغيير»: لكل حقل تغيّر بين old وnew: «قديم ← جديد». */
    public static function changeSummary(AuditLog $log): string
    {
        $old = (array) ($log->old_values ?? []);
        $new = (array) ($log->new_values ?? []);
        $skip = ['reason', 'branch_id', 'via', 'note'];
        $parts = [];

        foreach ($new as $field => $value) {
            if (in_array($field, $skip, true) || ! array_key_exists($field, $old) || $old[$field] === $value) {
                continue;
            }

            $parts[] = self::scalar($field, $old[$field]).' ← '.self::scalar($field, $value);
        }

        if ($parts === [] && $old === [] && $new !== []) {
            return __('m09m10.audit.created');
        }

        if ($parts === [] && $new === [] && $old !== []) {
            return __('m09m10.audit.removed');
        }

        return $parts === [] ? '—' : implode(' · ', array_slice($parts, 0, 3));
    }

    public static function reason(AuditLog $log): ?string
    {
        $new = (array) ($log->new_values ?? []);

        foreach (['reason', 'close_reason', 'cancel_reason', 'decision_reason'] as $k) {
            if (filled($new[$k] ?? null) && is_string($new[$k])) {
                return $new[$k];
            }
        }

        return null;
    }

    private static function scalar(string $field, mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? __('m09m10.common.yes') : __('m09m10.common.no');
        }

        if (is_array($value)) {
            return $field === 'branch_scope' || $field === 'permissions'
                ? (string) count($value)
                : mb_strimwidth(json_encode($value, JSON_UNESCAPED_UNICODE), 0, 40, '…');
        }

        $key = 'm09m10.audit.values.'.$value;

        return Lang::has($key) ? __($key) : mb_strimwidth((string) $value, 0, 40, '…');
    }

    /**
     * اسم السجل لكل صفّ في الصفحة — استعلام واحد لكل نوع كيان (لا N+1).
     * المفاتيح أنواع معيارية (entityTypeKey) فتشمل الأسماء الكاملة للنماذج والأنواع النصية ('application', 'visit'…).
     *
     * @return array<string, array<string, string>>
     */
    private function entityLabels(Collection $logs): array
    {
        $resolvers = [
            'user' => fn ($ids) => \App\Models\User::whereIn('id', $ids)->pluck('name', 'id'),
            'role' => fn ($ids) => \App\Models\Role::whereIn('id', $ids)->pluck('name', 'id'),
            'invoice' => fn ($ids) => \App\Models\Invoice::whereIn('id', $ids)->pluck('number', 'id'),
            'subscription_plan' => fn ($ids) => \App\Models\SubscriptionPlan::whereIn('id', $ids)->get()->mapWithKeys(fn ($p) => [$p->id => $p->display_name]),
            'subscription' => fn ($ids) => \App\Models\Subscription::whereIn('id', $ids)->with('plan')->get()
                ->mapWithKeys(fn ($s) => [$s->id => __('fx-admin.audit_entities.subscription', ['plan' => $s->plan?->display_name ?? '—'])]),
            'payment_method' => fn ($ids) => \App\Models\PaymentMethod::whereIn('id', $ids)->get()
                ->mapWithKeys(fn ($m) => [$m->id => trim(__('fx-admin.audit_entities.payment_method', ['label' => (string) $m->label, 'masked' => (string) $m->masked]))]),
            'discount_entitlement' => fn ($ids) => \App\Models\DiscountEntitlement::whereIn('id', $ids)->with('rule:id,name')->get()
                ->mapWithKeys(fn ($e) => [$e->id => __('fx-admin.audit_entities.discount_entitlement', ['rule' => $e->rule?->name ?? '—'])]),
            'discount_rule' => fn ($ids) => \App\Models\DiscountRule::whereIn('id', $ids)->pluck('name', 'id'),
            'branch' => fn ($ids) => \App\Models\Branch::whereIn('id', $ids)->pluck('name', 'id'),
            'ads_campaign' => fn ($ids) => \App\Models\AdsCampaign::whereIn('id', $ids)->pluck('name', 'id'),
            'opportunity' => fn ($ids) => \App\Models\Opportunity::whereIn('id', $ids)->get()->mapWithKeys(fn ($o) => [$o->id => $o->reference.' · '.$o->contact_name]),
            'application' => fn ($ids) => \App\Models\Application::whereIn('id', $ids)->get()->mapWithKeys(fn ($a) => [$a->id => $a->reference]),
            'team_invitation' => fn ($ids) => \App\Models\TeamInvitation::whereIn('id', $ids)->pluck('email', 'id'),
            'role_user' => fn ($ids) => \App\Models\RoleUser::whereIn('id', $ids)->with('user:id,name')->get()->mapWithKeys(fn ($a) => [$a->id => $a->user?->name ?? ('#'.$a->id)]),
            'message_template' => fn ($ids) => \App\Models\MessageTemplate::whereIn('id', $ids)->pluck('name', 'id'),
            'saved_report' => fn ($ids) => \App\Models\SavedReport::whereIn('id', $ids)->pluck('name', 'id'),
            'seat_hold' => fn ($ids) => \App\Models\SeatHold::whereIn('id', $ids)->pluck('number', 'id'),
            'organization' => fn ($ids) => \App\Models\Organization::whereIn('id', $ids)->pluck('name', 'id'),
        ];
        $resolvers['lead'] = $resolvers['opportunity'];
        $resolvers['template'] = $resolvers['message_template'];

        $out = [];

        foreach ($logs->whereNotNull('entity_type')->groupBy('entity_type') as $type => $group) {
            $key = self::entityTypeKey((string) $type);
            if (! isset($resolvers[$key])) {
                continue;
            }
            $ids = $group->pluck('entity_id')->filter(fn ($id) => is_numeric($id))->unique()->values();
            if ($ids->isEmpty()) {
                continue;
            }
            $out[$type] = collect($resolvers[$key]($ids))
                ->filter(fn ($v) => filled($v))
                ->mapWithKeys(fn ($v, $k) => [(string) $k => (string) $v])->all();
        }

        return $out;
    }
}
