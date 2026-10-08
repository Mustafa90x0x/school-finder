<?php

namespace App\Services\Readiness;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Capacity;
use App\Models\OrganizationSetting;
use App\Models\ReadinessPreflightRun;
use App\Models\RoleUser;
use App\Models\User;
use App\Models\Visit;
use App\Services\AuditLogService;
use App\Services\Comms\CommsProviderRegistry;
use App\Services\CommsService;
use App\Services\OrgDraftService;
use App\Services\OrgService;
use App\Services\PermissionScopeService;
use App\Services\SettingService;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * جاهزية التشغيل (لوحة التصميم ص 79–81) — تُحسب لحظيًا من بيانات الموديولات، لا من قائمة يدوية.
 *
 * ثلاثة مخرجات من «حقائق» واحدة (facts):
 *   1. الخطوات الثلاث عشرة (9 لازمة + 4 اختيارية) بحالة: done · followup · not_started · locked.
 *   2. فحص ما قبل التشغيل: بنود حاجب / تنبيه / مطابق، يُحفظ كل تشغيل ويُقرّ بلا حاجب.
 *   3. خريطة الاعتماديات: عقد الإعداد بحالة خطواتها، وعقد الوظائف مفتوحة فقط حين يكتمل ما قبلها.
 *
 * القراءة من جداول الموديولات الأخرى للقراءة فقط. ما يتعلق بالفروع يُحسب داخل نطاق فروع المستخدم
 * (null = كل الفروع، [] = لا فرع — لا يُعامل [] ككل الفروع).
 */
class ReadinessService
{
    /** ترتيب الخطوات وأقسامها — اللازمة أولًا ثم الاختيارية. */
    public const STEPS = [
        's01' => ['section' => 'refs', 'code' => 'M11 S01', 'owner' => 'owner', 'required' => true, 'url' => ['settings', 'org']],
        's02' => ['section' => 'refs', 'code' => 'M11 S02', 'owner' => 'owner', 'required' => true, 'url' => ['settings', 'structure']],
        'team' => ['section' => 'refs', 'code' => 'M09', 'owner' => 'owner', 'required' => true, 'url' => ['team', 'members']],
        's03' => ['section' => 'rules', 'code' => 'M11 S03', 'owner' => 'admissions', 'required' => true, 'url' => ['settings', 'leads']],
        's04' => ['section' => 'rules', 'code' => 'M11 S04', 'owner' => 'admissions', 'required' => true, 'url' => ['settings', 'admissions']],
        'capacity' => ['section' => 'rules', 'code' => 'M05 S01', 'owner' => 'admissions', 'required' => true, 'url' => ['seats', null]],
        's06' => ['section' => 'rules', 'code' => 'M11 S06', 'owner' => 'admissions', 'required' => true, 'url' => ['settings', 'enrollment']],
        's07' => ['section' => 'presence', 'code' => 'M11 S07', 'owner' => 'admissions', 'required' => true, 'url' => ['comms', null]],
        'publish' => ['section' => 'presence', 'code' => 'M06 S07', 'owner' => 'owner', 'required' => true, 'url' => ['organization', 'publish']],
        's08' => ['section' => 'presence', 'code' => 'M11 S08', 'owner' => 'marketing', 'required' => false, 'url' => ['settings', 'attribution']],
        's05' => ['section' => 'optional', 'code' => 'M11 S05', 'owner' => 'visits', 'required' => false, 'url' => ['settings', 'visits']],
        's10' => ['section' => 'optional', 'code' => 'M11 S10', 'owner' => 'owner', 'required' => false, 'url' => ['settings', 'import']],
        's09' => ['section' => 'optional', 'code' => 'M11 S09', 'owner' => 'owner', 'required' => false, 'url' => ['settings', 'integrations']],
    ];

    /** خطوات تُقفل حتى تكتمل غيرها (قائمة الجاهزية). */
    public const LOCKS = [
        'capacity' => ['s02'],
        's06' => ['capacity'],
        'publish' => ['s01', 's02'],
    ];

    public function __construct(
        private SettingService $settings,
        private OrgService $org,
        private OrgDraftService $drafts,
        private CommsProviderRegistry $providers,
        private AuditLogService $audit,
    ) {
    }

    /* ------------------------------------------------------------------ */
    /* الحقائق                                                             */
    /* ------------------------------------------------------------------ */

    /** @return array<string, mixed> */
    public function facts(User $user): array
    {
        $organization = $user->organization;
        $orgId = (int) $user->organization_id;

        $allBranches = PermissionScopeService::coversAllBranches($user, $orgId);
        $scope = $allBranches ? null : array_map('intval', PermissionScopeService::branchScope($user, $orgId) ?? []);
        $inScope = fn ($q, string $col = 'branch_id') => $scope === null ? $q : $q->whereIn($col, $scope === [] ? [0] : $scope);

        $branches = $inScope(Branch::where('organization_id', $orgId)->where('is_active', true), 'id')->orderBy('sort')->get(['id', 'name']);
        $year = AcademicYear::where('organization_id', $orgId)->where('is_current', true)->first();

        $capacities = $year
            ? $inScope(Capacity::where('organization_id', $orgId)->where('academic_year_id', $year->id))->get(['grade', 'approved', 'updated_at'])
            : collect();

        // الفريق: أعضاء نشطون، أصحاب صلاحية القرار (m04.record أو المدير العام) داخل النطاق، ومتابعات.
        $members = User::where('organization_id', $orgId)->get(['id', 'name', 'is_active', 'must_change_password']);
        $assignments = RoleUser::where('organization_id', $orgId)->with('role.permissions:id,key')->get();
        $deciders = $assignments->filter(function ($a) use ($members, $scope) {
            $member = $members->firstWhere('id', $a->user_id);
            if (! $member || ! $member->is_active || ! $a->role) {
                return false;
            }
            $can = $a->role->key === 'super-admin' || $a->role->permissions->contains('key', 'm04.record');
            if (! $can) {
                return false;
            }
            if ($a->branch_scope === null || $scope === null) {
                return true;
            }

            return array_intersect(array_map('intval', (array) $a->branch_scope), $scope) !== [];
        })->pluck('user_id')->unique();

        $active = $members->where('is_active', true);
        $assignedIds = $assignments->pluck('user_id')->unique();
        $inactiveIds = $members->where('is_active', false)->pluck('id');
        $inactiveVisits = $inactiveIds->isEmpty() ? collect() : Visit::where('organization_id', $orgId)
            ->whereIn('responsible_id', $inactiveIds)
            ->where('status', 'scheduled')
            ->where('scheduled_at', '>=', now())
            ->selectRaw('responsible_id, count(*) as c')->groupBy('responsible_id')->pluck('c', 'responsible_id');

        $adopted = OrganizationSetting::where('organization_id', $orgId)->get(['group', 'updated_at'])
            ->groupBy('group')
            ->map(fn ($rows) => (object) ['c' => $rows->count(), 'u' => $rows->max('updated_at')]);

        $enabled = CommsService::enabledChannelsFor($orgId);
        $commsChannels = collect(['email', 'whatsapp', 'sms'])->filter(fn ($k) => array_key_exists($k, $enabled));

        $missing = $organization ? $this->org->completeness($organization) : ['org' => ''];
        $changes = $organization && $organization->is_published ? $this->drafts->changes($organization)->count() : 0;

        $lastChange = AuditLog::where('organization_id', $orgId)
            ->whereIn('module', ['M05', 'M06', 'M09', 'M11', 'M12'])
            ->with('user:id,name')->latest('id')->first();

        return [
            'organization' => $organization,
            'scope' => $scope,
            'branches' => $branches,
            'year' => $year,
            'capacity' => [
                'rows' => $capacities->count(),
                'seats' => (int) $capacities->sum('approved'),
                'grades' => $capacities->pluck('grade')->unique()->count(),
                'zero' => $capacities->where('approved', '<=', 0)->count(),
                'updated' => $capacities->max('updated_at'),
            ],
            'team' => [
                'active' => $active->count(),
                'deciders' => $deciders->count(),
                'unassigned' => $active->whereNotIn('id', $assignedIds)->count(),
                'first_login' => $active->where('must_change_password', true)->count(),
                'inactive_with_visits' => $inactiveVisits->count(),
                'inactive_visits' => (int) $inactiveVisits->sum(),
            ],
            'adopted' => $adopted,
            'channels' => [
                'enabled' => $commsChannels->filter(fn ($k) => $enabled[$k])->values()->all(),
                'disabled' => $commsChannels->reject(fn ($k) => $enabled[$k])->values()->all(),
                'connected' => $commsChannels->filter(fn ($k) => $this->providers->connected($k))->values()->all(),
            ],
            'publish' => [
                'published' => (bool) ($organization?->is_published),
                'rev' => $organization?->published_rev,
                'at' => $organization?->published_at,
                'missing' => $missing,
                'changes' => $changes,
            ],
            'attribution' => [
                'version' => config('schoolfinder.attribution.definition_version'),
                'codified' => (bool) config('schoolfinder.attribution.model_codified'),
                'window' => (int) config('schoolfinder.attribution.window_days'),
            ],
            'last_change' => $lastChange,
        ];
    }

    private function adopted(array $f, string $group): bool
    {
        return isset($f['adopted'][$group]) && (int) $f['adopted'][$group]->c > 0;
    }

    /* ------------------------------------------------------------------ */
    /* الخطوات                                                             */
    /* ------------------------------------------------------------------ */

    /** @return Collection<string, array<string, mixed>> */
    public function steps(User $user, ?array $facts = null): Collection
    {
        $f = $facts ?? $this->facts($user);
        $n = fn (string $key, array $r = []) => __('m12.readiness.notes.'.$key, $r);
        $org = $f['organization'];
        $steps = collect();

        foreach (self::STEPS as $key => $meta) {
            [$status, $note] = match ($key) {
                's01' => $this->stepOrg($f, $n),
                's02' => $this->stepStructure($f, $n),
                'team' => $this->stepTeam($f, $n),
                's03' => $this->adopted($f, 's03')
                    ? ['done', $n('s03_done', ['hours' => $this->settings->get($org, 'first_response_hours'), 'hold' => $this->settings->get($org, 'lead_hold_max_hours')])]
                    : ['not_started', null],
                's04' => $this->adopted($f, 's04')
                    ? ['done', $this->policyDetail($f)]
                    : ['not_started', null],
                'capacity' => $this->stepCapacity($f, $n),
                's06' => $this->adopted($f, 's06')
                    ? ['done', $this->enrollmentDetail($f)]
                    : ['not_started', null],
                's07' => $this->stepChannels($f, $n),
                'publish' => $this->stepPublish($f, $n),
                's08' => $f['attribution']['version'] && $f['attribution']['codified']
                    ? ['done', $n('s08_done', ['version' => $f['attribution']['version'], 'days' => $f['attribution']['window']])]
                    : ['not_started', $n('s08_pending')],
                's05' => $this->adopted($f, 's05')
                    ? ['done', $n('s05_done', ['duration' => $this->settings->appointmentDuration($org), 'lead' => $this->settings->get($org, 'reminder_lead_min')])]
                    : ['not_started', $n('s05_note')],
                's10' => ['not_started', $n('s10_note')],
                's09' => ['not_started', $n('s09_note', ['channels' => collect(['email', 'whatsapp', 'sms'])->map(fn ($c) => __('messages.comms.ui.short')[$c] ?? $c)->implode(' · ')])],
            };

            $steps->put($key, [
                'key' => $key,
                'code' => $meta['code'],
                'section' => $meta['section'],
                'required' => $meta['required'],
                'owner' => $meta['owner'],
                'status' => $status,
                'note' => $note,
                'url' => $this->url($meta['url']),
            ]);
        }

        // الإقفال: خطوة لا تُضبط قبل ما تعتمد عليه، ويُعرض سبب الإقفال بدل حالتها.
        foreach (self::LOCKS as $key => $deps) {
            $blocked = collect($deps)->reject(fn ($d) => in_array($steps[$d]['status'], ['done', 'followup'], true));
            if ($blocked->isNotEmpty() && $steps[$key]['status'] !== 'done' && $steps[$key]['status'] !== 'followup') {
                $step = $steps[$key];
                $step['status'] = 'locked';
                $step['note'] = match ($key) {
                    'capacity' => $n('capacity_needs_structure'),
                    's06' => $n('s06_needs_capacity'),
                    default => $n('publish_needs'),
                };
                $step['locked_by'] = $blocked->values()->all();
                $steps->put($key, $step);
            }
        }

        return $steps;
    }

    private function stepOrg(array $f, callable $n): array
    {
        $org = $f['organization'];
        if (! $org || blank($org->name) || blank($org->timezone)) {
            return ['not_started', $n('s01_missing')];
        }

        if (! $this->adopted($f, 's01')) {
            return ['done', $n('s01_defaults')];
        }

        return ['done', $n('s01_done', [
            'tz' => self::timezoneLabel((string) $this->settings->get($org, 'org_timezone')),
            'locale' => $this->settings->get($org, 'org_locale') === 'en' ? 'English' : 'العربية',
            'currency' => self::currencyLabel((string) $this->settings->get($org, 'currency')),
        ])];
    }

    /** «الرياض (GMT+3)» بدل معرّف المنطقة الخام؛ المعرّف غير المعروف يبقى كما هو. */
    public static function timezoneLabel(string $tz): string
    {
        if ($tz === '') {
            return '—';
        }
        $name = ((array) __('messages.visits.tz'))[$tz] ?? $tz;
        try {
            $offset = (new \DateTimeZone($tz))->getOffset(new \DateTimeImmutable('now')) / 3600;
        } catch (\Throwable) {
            return $name;
        }
        $fmt = rtrim(rtrim(number_format(abs($offset), 1, '.', ''), '0'), '.');

        return $name.' (GMT'.($offset < 0 ? '−' : '+').$fmt.')';
    }

    public static function currencyLabel(string $code): string
    {
        return ((array) __('messages.currencies'))[$code] ?? $code;
    }

    private function stepStructure(array $f, callable $n): array
    {
        if ($f['branches']->isEmpty()) {
            return ['not_started', $n('s02_no_branch')];
        }
        if (! $f['year']) {
            return ['not_started', $n('s02_no_year')];
        }

        return ['done', $this->structureDetail($f)];
    }

    public function structureDetail(array $f): string
    {
        return __('m12.readiness.notes.s02_done', [
            'branches' => trans_choice('m12.readiness.notes.s02_branches', $f['branches']->count(), ['count' => $f['branches']->count()]),
            'grades' => trans_choice('m12.readiness.notes.s02_grades', $f['capacity']['grades'], ['count' => $f['capacity']['grades']]),
            'year' => $f['year']?->name ?? '—',
        ]);
    }

    private function teamFollowups(array $f): array
    {
        $t = $f['team'];
        $items = [];
        if ($t['unassigned'] > 0) {
            $items[] = trans_choice('m12.readiness.notes.team_unassigned', $t['unassigned'], ['count' => $t['unassigned']]);
        }
        if ($t['first_login'] > 0) {
            $items[] = trans_choice('m12.readiness.notes.team_first_login', $t['first_login'], ['count' => $t['first_login']]);
        }
        if ($t['inactive_with_visits'] > 0) {
            $items[] = trans_choice('m12.readiness.notes.team_inactive_visits', $t['inactive_with_visits'], ['count' => $t['inactive_with_visits'], 'visits' => $t['inactive_visits']]);
        }

        return $items;
    }

    private function stepTeam(array $f, callable $n): array
    {
        if ($f['team']['deciders'] === 0) {
            return ['not_started', $n('team_no_decider')];
        }
        $items = $this->teamFollowups($f);
        if ($items !== []) {
            return ['followup', $n('team_followup', ['items' => implode('، ', $items)])];
        }

        return ['done', $n('team_done', ['members' => $f['team']['active'], 'deciders' => $f['team']['deciders']])];
    }

    public function policyDetail(array $f): string
    {
        $org = $f['organization'];

        return __('m12.readiness.notes.s04_done', [
            'required' => count((array) $this->settings->get($org, 'docs_required')),
            'interview' => $this->settings->get($org, 'interview_decision_required')
                ? __('m12.readiness.notes.interview_required')
                : __('m12.readiness.notes.interview_optional'),
        ]);
    }

    public function enrollmentDetail(array $f): string
    {
        $org = $f['organization'];

        return __('m12.readiness.notes.s06_done', [
            'days' => $this->settings->get($org, 'seat_hold_days'),
            'release' => $this->settings->get($org, 'seat_hold_auto_release') ? __('m12.readiness.notes.on') : __('m12.readiness.notes.off'),
        ]);
    }

    public function capacityDetail(array $f): string
    {
        $c = $f['capacity'];

        return __('m12.readiness.notes.capacity_done', [
            'seats' => number_format($c['seats']),
            'grades' => $c['grades'],
            'date' => $c['updated'] ? \Illuminate\Support\Carbon::parse($c['updated'])->format('Y-m-d') : '—',
        ]);
    }

    private function stepCapacity(array $f, callable $n): array
    {
        $c = $f['capacity'];
        if ($c['rows'] === 0 || $c['seats'] <= 0) {
            return ['not_started', $n('capacity_none')];
        }
        if ($c['zero'] > 0) {
            return ['followup', $this->capacityDetail($f).' '.$n('capacity_zero', ['count' => $c['zero']])];
        }

        return ['done', $this->capacityDetail($f)];
    }

    private function channelNames(array $keys): string
    {
        return collect($keys)->map(fn ($k) => __('messages.comms.ui.channel_names')[$k] ?? $k)->implode('، ');
    }

    private function stepChannels(array $f, callable $n): array
    {
        $ch = $f['channels'];
        if ($ch['enabled'] === []) {
            return ['not_started', $n('s07_none')];
        }
        $notes = [];
        if ($ch['disabled'] !== []) {
            $notes[] = $n('s07_disabled_some', ['channels' => $this->channelNames($ch['disabled'])]);
        }
        if ($ch['connected'] === []) {
            $notes[] = $n('s07_no_provider');
        }

        return $notes === []
            ? ['done', $n('s07_done', ['channels' => $this->channelNames($ch['enabled'])])]
            : ['followup', implode(' ', $notes)];
    }

    private function stepPublish(array $f, callable $n): array
    {
        $p = $f['publish'];
        if ($p['missing'] !== []) {
            return ['not_started', $n('publish_missing', ['fields' => implode('، ', array_values($p['missing']))])];
        }
        if (! $p['published']) {
            return ['not_started', $n('publish_not_published')];
        }
        if ($p['changes'] > 0) {
            return ['followup', trans_choice('m12.readiness.notes.publish_pending_changes', $p['changes'], ['count' => $p['changes'], 'rev' => $p['rev']])];
        }

        return ['done', $n('publish_done', ['rev' => $p['rev'], 'date' => $p['at']?->format('Y-m-d') ?? '—'])];
    }

    private function url(array $target): string
    {
        [$where, $tab] = $target;

        return match ($where) {
            'settings' => route('settings.index', ['tab' => $tab]),
            'team' => route('team.index', ['tab' => $tab]),
            'seats' => route('seats.index'),
            'comms' => route('communications.index'),
            'organization' => route('organization.index', ['tab' => $tab]),
        };
    }

    /**
     * @return array{required_total:int, required_done:int, followup:int, optional_total:int, optional_done:int, complete:bool,
     *               followups: Collection, blocked: Collection}
     */
    public function summary(Collection $steps): array
    {
        $required = $steps->where('required', true);
        $optional = $steps->where('required', false);
        $isSet = fn ($s) => in_array($s['status'], ['done', 'followup'], true);

        return [
            'required_total' => $required->count(),
            'required_done' => $required->filter($isSet)->count(),
            'followup' => $required->where('status', 'followup')->count(),
            'optional_total' => $optional->count(),
            'optional_done' => $optional->filter($isSet)->count(),
            'complete' => $required->every($isSet),
            'followups' => $steps->where('status', 'followup')->values(),
            'blocked' => $required->reject($isSet)->values(),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* فحص ما قبل التشغيل                                                  */
    /* ------------------------------------------------------------------ */

    /** @return array<int, array{key:string, level:string, title:string, body:string, source:string, cta:string, url:string}> */
    public function findings(User $user, ?array $facts = null): array
    {
        $f = $facts ?? $this->facts($user);
        $c = fn (string $k, array $r = []) => __('m12.preflight.checks.'.$k, $r);
        $out = [];
        $add = function (string $check, string $variant, string $level, array $repl = [], ?string $url = null) use (&$out, $c) {
            $out[] = [
                'key' => $check.'.'.$variant,
                'level' => $level,
                'title' => $c($check.'.'.$variant.'.title', $repl),
                'body' => $c($check.'.'.$variant.'.body', $repl),
                'source' => $c($check.'.source'),
                'cta' => $c($check.'.cta'),
                'url' => $url ?? '',
            ];
        };
        $steps = $this->steps($user, $f);
        $u = fn ($k) => $steps[$k]['url'];
        $org = $f['organization'];

        // حاجب أو مطابق.
        if ($steps['s01']['status'] === 'done') {
            $add('org', 'pass', 'pass', ['detail' => (string) $steps['s01']['note']], $u('s01'));
        } else {
            $add('org', 'blocker', 'blocker', [], $u('s01'));
        }

        $steps['s02']['status'] === 'done'
            ? $add('structure', 'pass', 'pass', ['detail' => $this->structureDetail($f)], $u('s02'))
            : $add('structure', 'blocker', 'blocker', [], $u('s02'));

        $rolesUrl = route('team.index', ['tab' => 'roles']);
        $f['team']['deciders'] > 0
            ? $add('decider', 'pass', 'pass', ['count' => $f['team']['deciders']], $rolesUrl)
            : $add('decider', 'blocker', 'blocker', [], $rolesUrl);

        $this->adopted($f, 's04')
            ? $add('policy', 'pass', 'pass', ['detail' => $this->policyDetail($f)], $u('s04'))
            : $add('policy', 'blocker', 'blocker', [], $u('s04'));

        if ($f['capacity']['rows'] === 0 || $f['capacity']['seats'] <= 0) {
            $add('capacity', 'blocker', 'blocker', [], $u('capacity'));
        } elseif ($f['capacity']['zero'] > 0) {
            $add('capacity', 'warning', 'warning', ['detail' => __('m12.readiness.notes.capacity_zero', ['count' => $f['capacity']['zero']])], $u('capacity'));
        } else {
            $add('capacity', 'pass', 'pass', ['detail' => $this->capacityDetail($f)], $u('capacity'));
        }

        // تنبيهات أو مطابق.
        $this->adopted($f, 's06')
            ? $add('enrollment', 'pass', 'pass', ['detail' => $this->enrollmentDetail($f)], $u('s06'))
            : $add('enrollment', 'warning', 'warning', [], $u('s06'));

        $ch = $f['channels'];
        if ($ch['enabled'] === []) {
            $add('channels', 'warning_none', 'warning', [], $u('s07'));
        } else {
            if ($ch['disabled'] !== []) {
                $add('channels', 'warning_some', 'warning', ['channels' => $this->channelNames($ch['disabled']), 'enabled' => $this->channelNames($ch['enabled'])], $u('s07'));
            }
            if ($ch['connected'] === []) {
                $add('channels', 'warning_provider', 'warning', [], $u('s07'));
            }
            if ($ch['disabled'] === [] && $ch['connected'] !== []) {
                $add('channels', 'pass', 'pass', ['channels' => $this->channelNames($ch['enabled'])], $u('s07'));
            }
        }

        $p = $f['publish'];
        if (! $p['published']) {
            $add('publish', 'warning_unpublished', 'warning', [], $u('publish'));
        } elseif ($p['changes'] > 0) {
            $add('publish', 'warning_changes', 'warning', ['count' => $p['changes'], 'rev' => $p['rev']], $u('publish'));
        } else {
            $add('publish', 'pass', 'pass', ['rev' => $p['rev']], $u('publish'));
        }

        $steps['s08']['status'] === 'done'
            ? $add('attribution', 'pass', 'pass', ['version' => $f['attribution']['version'], 'days' => $f['attribution']['window']], $u('s08'))
            : $add('attribution', 'warning', 'warning', [], $u('s08'));

        $teamItems = $this->teamFollowups($f);
        if ($teamItems !== []) {
            $add('team', 'warning', 'warning', ['detail' => implode('، ', $teamItems).'.'], $u('team'));
        }

        $order = ['blocker' => 0, 'warning' => 1, 'pass' => 2];
        usort($out, fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']]);

        return $out;
    }

    /** بصمة النتيجة الحالية — تغيّرها يعني أن تشغيلًا محفوظًا لم يعد يمثل الإعدادات الآن. */
    public static function fingerprint(array $findings): string
    {
        return sha1(json_encode(array_map(fn ($x) => [$x['key'], $x['level'], $x['body']], $findings), JSON_UNESCAPED_UNICODE));
    }

    /** @return array{branches: ?array, branch_names: array, year: ?string} */
    public function scopeOf(array $f): array
    {
        return [
            'branches' => $f['scope'],
            'branch_names' => $f['branches']->pluck('name')->all(),
            'year' => $f['year']?->name,
        ];
    }

    public function latestRun(User $user): ?ReadinessPreflightRun
    {
        return ReadinessPreflightRun::where('organization_id', $user->organization_id)
            ->with(['runner:id,name', 'acknowledger:id,name'])
            ->latest('ran_at')->latest('id')->first();
    }

    public function run(User $user): ReadinessPreflightRun
    {
        $facts = $this->facts($user);
        $findings = $this->findings($user, $facts);
        $counts = collect($findings)->countBy('level');

        $run = ReadinessPreflightRun::create([
            'organization_id' => $user->organization_id,
            'run_by' => $user->id,
            'ran_at' => now(),
            'blockers' => (int) ($counts['blocker'] ?? 0),
            'warnings' => (int) ($counts['warning'] ?? 0),
            'passes' => (int) ($counts['pass'] ?? 0),
            'scope' => $this->scopeOf($facts) + ['fingerprint' => self::fingerprint($findings)],
            'findings' => $findings,
        ]);

        $this->audit->log('readiness.preflight_run', 'M11', $run->getMorphClass(), $run->id, null, [
            'blockers' => $run->blockers,
            'warnings' => $run->warnings,
            'passes' => $run->passes,
        ], $user->id, $user->organization_id);

        return $run;
    }

    /** هل تغيّرت الإعدادات بعد هذا التشغيل؟ */
    public function isStale(User $user, ReadinessPreflightRun $run): bool
    {
        return ($run->scope['fingerprint'] ?? null) !== self::fingerprint($this->findings($user));
    }

    /**
     * إقرار التشغيل: آخر تشغيل فقط، بلا حاجب، غير مُقرّ، ولم تتغيّر الإعدادات بعده.
     * يُقيَّد في سجل التدقيق باسم من أقرّه وبقائمة التنبيهات وقتها.
     */
    public function acknowledge(User $user, ReadinessPreflightRun $run): ReadinessPreflightRun
    {
        $e = fn (string $key) => ValidationException::withMessages(['preflight' => __('m12.preflight.errors.'.$key)]);

        if ($run->organization_id !== $user->organization_id) {
            throw $e('not_latest');
        }
        if ($run->blockers > 0) {
            throw $e('has_blockers');
        }
        if ($run->acknowledged_at !== null) {
            throw $e('already');
        }
        if ($this->latestRun($user)?->id !== $run->id) {
            throw $e('not_latest');
        }
        if ($this->isStale($user, $run)) {
            throw $e('stale');
        }

        $run->update(['acknowledged_by' => $user->id, 'acknowledged_at' => now()]);

        $this->audit->log('readiness.preflight_acknowledged', 'M11', $run->getMorphClass(), $run->id, ['acknowledged_at' => null], [
            'warnings' => collect($run->findings)->where('level', 'warning')->pluck('title')->values()->all(),
            'acknowledged_by' => $user->id,
        ], $user->id, $user->organization_id);

        return $run->fresh(['runner', 'acknowledger']);
    }

    /* ------------------------------------------------------------------ */
    /* خريطة الاعتماديات                                                   */
    /* ------------------------------------------------------------------ */

    /** عقد الخريطة: [المفتاح => [العمود، الصف، الرمز، يحتاج[]، اختيارية، خطوة؟]] — العمود 0 أقصى اليمين. */
    public const MAP = [
        's01' => ['col' => 0, 'row' => 1, 'code' => 'M11 S01', 'needs' => [], 'step' => 's01'],
        's02' => ['col' => 0, 'row' => 2, 'code' => 'M11 S02', 'needs' => [], 'step' => 's02'],
        'team' => ['col' => 0, 'row' => 3, 'code' => 'M09', 'needs' => [], 'step' => 'team'],
        's03' => ['col' => 1, 'row' => 0, 'code' => 'M11 S03', 'needs' => ['s01', 's02', 'team'], 'step' => 's03'],
        's04' => ['col' => 1, 'row' => 1, 'code' => 'M11 S04', 'needs' => ['s01', 's02', 'team'], 'step' => 's04'],
        'capacity' => ['col' => 1, 'row' => 2, 'code' => 'M05 S01', 'needs' => ['s02'], 'step' => 'capacity'],
        's05' => ['col' => 1, 'row' => 3, 'code' => 'M11 S05', 'needs' => ['s01', 's02', 'team'], 'step' => 's05', 'optional' => true],
        'publish' => ['col' => 1, 'row' => 4, 'code' => 'M06', 'needs' => ['s01', 's02'], 'step' => 'publish'],
        's07' => ['col' => 1, 'row' => 5, 'code' => 'M11 S07', 'needs' => ['s01', 's02', 'team'], 'step' => 's07'],
        'leads' => ['col' => 2, 'row' => 0, 'code' => 'M02', 'needs' => ['s03']],
        'applications' => ['col' => 2, 'row' => 1, 'code' => 'M04 S01–S05', 'needs' => ['s04']],
        's06' => ['col' => 2, 'row' => 2, 'code' => 'M11 S06', 'needs' => ['capacity'], 'step' => 's06'],
        'visits' => ['col' => 2, 'row' => 3, 'code' => 'M03', 'needs' => ['s05'], 'optional' => true],
        'seat' => ['col' => 3, 'row' => 2, 'code' => 'M05 S02', 'needs' => ['s06']],
        'decision' => ['col' => 3, 'row' => 1, 'code' => 'M04 S06', 'needs' => ['applications', 'seat']],
        'enrollment' => ['col' => 4, 'row' => 1, 'code' => 'M04 S07', 'needs' => ['decision']],
    ];

    /** @return Collection<string, array<string, mixed>> */
    public function mapNodes(Collection $steps): Collection
    {
        $nodes = collect();
        $isSet = fn (string $s) => in_array($s, ['done', 'followup'], true);

        foreach (self::MAP as $key => $meta) {
            $status = isset($meta['step'])
                ? $steps[$meta['step']]['status']
                : (collect($meta['needs'])->every(fn ($d) => $isSet($nodes[$d]['status'] ?? 'not_started')) ? 'done' : 'locked');
            $nodes->put($key, $meta + ['key' => $key, 'status' => $status, 'optional' => (bool) ($meta['optional'] ?? false)]);
        }

        return $nodes;
    }
}
