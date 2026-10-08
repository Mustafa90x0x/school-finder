<?php

namespace App\Support\M01M02;

use App\Models\AuditLog;
use App\Models\Opportunity;
use Illuminate\Support\Carbon;

/** مساعدات ملف العميل (لوحة التصميم ص 7–8): مرشحات النشاط وتاريخ الإسناد. */
final class LeadFile
{
    public const ACTIVITY_TYPES = ['stage', 'inquiry', 'call', 'note', 'visit', 'task', 'system'];

    /**
     * fx-leads: خريطة «الصف ← البرنامج · المرحلة» من برامج المؤسسة الفعّالة التي تذكر الصف نصًّا.
     * أول برنامج (بالترتيب) يغلب؛ والصف الذي لا يذكره برنامج لا سطر له.
     *
     * @return array<string, string>
     */
    public static function gradePrograms(int $organizationId): array
    {
        $map = [];
        foreach (\App\Models\OrganizationProgram::where('organization_id', $organizationId)->where('is_active', true)
            ->orderBy('sort')->orderBy('id')->get(['name', 'stage', 'grades']) as $program) {
            foreach ((array) ($program->grades ?? []) as $grade) {
                $map[(string) $grade] ??= $program->name;
            }
        }

        return $map;
    }

    /**
     * fx-leads: وقت نسبي بصيغة التصميم — «اليوم 07:38» · «أمس 11:22» · «منذ 3 أيام 11:02» · «8 أكتوبر 11:02».
     */
    public static function when(?\DateTimeInterface $at): string
    {
        if ($at === null) {
            return '—';
        }
        $at = Carbon::instance($at);
        $time = $at->format('H:i');
        $days = (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay(), false);

        return match (true) {
            $days === 0 => __('m02.overview.today_at', ['time' => $time]),
            $days === 1 => __('m02.overview.yesterday_at', ['time' => $time]),
            $days === -1 => __('m02.overview.tomorrow_at', ['time' => $time]),
            $days >= 2 && $days <= 6 => trans_choice('fx_leads.when.days_ago_at', $days, ['count' => $days, 'time' => $time]),
            $at->year === now()->year => $at->translatedFormat('j F').' '.$time,
            default => $at->translatedFormat('j F Y').' '.$time,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $events
     * @param  array{type: ?string, period: ?string, actor: ?int}  $filters
     * @return array<int, array<string, mixed>>
     */
    public static function filterEvents(array $events, array $filters): array
    {
        $since = Periods::since($filters['period'] ?? null);

        return array_values(array_filter($events, fn ($e) => ($filters['type'] === null || ($e['type'] ?? 'system') === $filters['type'])
            && ($since === null || ($e['at'] instanceof Carbon && $e['at']->gte($since)))
            && ($filters['actor'] === null || (int) ($e['by_id'] ?? 0) === $filters['actor'])));
    }

    /**
     * تاريخ الإسناد الحالي: آخر حدث «opportunity.assigned» في التدقيق، وإلا وقت الإنشاء إن أُسندت معه.
     *
     * @return array{at: ?Carbon, with_creation: bool}
     */
    public static function assignedAt(Opportunity $opportunity): array
    {
        if (! $opportunity->assigned_to) {
            return ['at' => null, 'with_creation' => false];
        }

        $at = AuditLog::query()
            ->where('organization_id', $opportunity->organization_id)
            ->where('entity_type', $opportunity->getMorphClass())
            ->where('entity_id', (string) $opportunity->id)
            ->where('action', 'opportunity.assigned')
            ->latest('id')->value('created_at');

        return $at ? ['at' => Carbon::parse($at), 'with_creation' => false] : ['at' => $opportunity->created_at, 'with_creation' => true];
    }
}
