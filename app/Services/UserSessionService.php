<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M11 S12 — الجلسات النشطة للمستخدم الحالي. متاحة فقط حين تُخزَّن الجلسات في قاعدة البيانات
 * (SESSION_DRIVER=database)؛ غير ذلك لا يمكن سردها أو إنهاؤها، فتُعرض الحالة بسببها.
 */
class UserSessionService
{
    public function __construct(private AuditLogService $audit)
    {
    }

    public function available(): bool
    {
        return config('session.driver') === 'database';
    }

    /** @return Collection<int, object> */
    public function sessions(User $user, ?string $currentId): Collection
    {
        if (! $this->available()) {
            return collect();
        }

        $cutoff = now()->subMinutes((int) config('session.lifetime', 120))->timestamp;

        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', $cutoff)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(function ($row) use ($currentId) {
                $row->current = $currentId !== null && hash_equals($row->id, $currentId);
                $row->agent = self::describeAgent((string) $row->user_agent);
                $row->key = substr(hash('sha256', $row->id), 0, 16);

                return $row;
            });
    }

    /** ينهي جلسة واحدة (بمفتاحها المشتق، لا بمعرّفها الخام) أو كل الجلسات الأخرى. */
    public function terminate(User $user, ?string $currentId, ?string $key): int
    {
        if (! $this->available()) {
            return 0;
        }

        $ids = $this->sessions($user, $currentId)
            ->reject(fn ($s) => $s->current)
            ->when($key !== null, fn ($c) => $c->filter(fn ($s) => hash_equals($s->key, $key)))
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return 0;
        }

        $count = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->whereIn('id', $ids)->delete();

        $this->audit->log('security.sessions_terminated', 'M11', $user->getMorphClass(), $user->id, null,
            ['count' => $count, 'scope' => $key === null ? 'all_others' : 'one'], $user->id, $user->organization_id);

        return $count;
    }

    public static function describeAgent(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            $agent === '' => null,
            default => null,
        };
        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return trim(($browser ?? __('m11.security.unknown_agent')).($os ? ' · '.$os : ''));
    }
}
