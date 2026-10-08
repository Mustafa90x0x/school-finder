<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationFacility;
use App\Models\OrganizationProgram;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * «التغييرات في هذه النسخة» (M06 · المعاينة والنشر): ما تغيّر في الصفحة العامة بعد آخر نشر،
 * مقروءاً من سجل التدقيق — حقل بحقل للبيانات الأساسية، ومجمعاً للوسائط، وباسم السجل لغيرها.
 */
class OrgDraftService
{
    private const PROFILE = 'org.profile_updated';

    /** M06 (لوحة التصميم): تعديلات تُقرأ حقلاً بحقل مثل البيانات الأساسية. */
    private const FIELDS = ['org.profile_updated', 'org.basics_updated', 'org.admission_policy_updated'];

    /** حقول تُستكمل خارج «البيانات الأساسية». */
    private const FIELD_AREA = ['admission_policy' => 'programs'];

    private const CREDENTIAL = ['org.credential_added', 'org.credential_removed'];

    private const RESTORE = 'org.version_restored';

    private const ENTITY = [
        'org.branch_created' => 'branch', 'org.branch_toggled' => 'branch',
        'org.program_created' => 'program', 'org.program_toggled' => 'program',
        'org.facility_created' => 'facility', 'org.facility_toggled' => 'facility',
        'org.review_status' => 'review',
        'org.branch_public_updated' => 'branch',
        'org.program_updated' => 'program', 'org.program_reordered' => 'program',
        'org.facility_updated' => 'facility',
    ];

    private const MEDIA = ['org.media_created', 'org.media_removed', 'org.media_updated', 'org.media_replaced', 'org.media_cover_set', 'org.media_reordered'];

    /**
     * @return Collection<int, array{key:string,label:string,at:Carbon,by:?string,area:string}>
     */
    public function changes(Organization $org): Collection
    {
        $since = (int) AuditLog::where('organization_id', $org->id)->where('action', 'org.published')->max('id');

        $logs = AuditLog::query()
            ->with('user:id,name')
            ->where('organization_id', $org->id)
            ->whereIn('action', [...self::FIELDS, ...array_keys(self::ENTITY), ...self::MEDIA, ...self::CREDENTIAL, self::RESTORE])
            ->where('id', '>', $since)
            ->orderByDesc('id')
            ->get();

        $items = collect();

        foreach ($logs as $log) {
            if (in_array($log->action, self::FIELDS, true)) {
                $old = (array) $log->old_values;
                foreach ((array) $log->new_values as $field => $value) {
                    if (($old[$field] ?? null) == $value || $items->has('field.'.$field)) {
                        continue;
                    }
                    $items->put('field.'.$field, $this->item('field.'.$field, self::fieldLabel($field), $log, self::FIELD_AREA[$field] ?? 'basic'));
                }

                continue;
            }

            if (in_array($log->action, self::CREDENTIAL, true)) {
                $key = 'credential.'.$log->entity_id;
                if (! $items->has($key)) {
                    $title = ((array) $log->new_values)['title'] ?? ('#'.$log->entity_id);
                    $items->put($key, $this->item($key, __('m06.changes.credential', ['title' => $title]), $log, 'basic'));
                }

                continue;
            }

            if ($log->action === self::RESTORE) {
                $key = 'restore.'.$log->id;
                $items->put($key, $this->item($key, __('m06.changes.restored', ['rev' => ((array) $log->new_values)['source_rev'] ?? '?']), $log, 'publishlog'));

                continue;
            }

            if (in_array($log->action, self::MEDIA, true)) {
                $key = match ($log->action) {
                    'org.media_created' => 'media.added',
                    'org.media_removed' => 'media.removed',
                    default => 'media.updated',
                };
                if ($items->has($key)) {
                    $items[$key] = ['count' => $items[$key]['count'] + 1] + $items[$key];

                    continue;
                }
                $items->put($key, ['count' => 1] + $this->item($key, '', $log, 'media'));

                continue;
            }

            $kind = self::ENTITY[$log->action];
            $key = $kind.'.'.$log->entity_id;
            if (! $items->has($key)) {
                $items->put($key, $this->item($key, $this->entityLabel($kind, (int) $log->entity_id), $log, ['branch' => 'branches', 'program' => 'programs', 'facility' => 'facilities', 'review' => 'reviews'][$kind]));
            }
        }

        return $items->map(function ($item) {
            if (str_starts_with($item['key'], 'media.')) {
                $item['label'] = $item['key'] === 'media.updated'
                    ? __('m06.changes.media_updated', ['count' => $item['count']])
                    : __('messages.org.ui.change_media_'.($item['key'] === 'media.added' ? 'added' : 'removed'), ['count' => $item['count']]);
            }

            return $item;
        })->values();
    }

    /** تسمية حقل الملف العام: تسميات لوحة التصميم (ملف m06 للغة) ثم التسميات القائمة. */
    public static function fieldLabel(string $field): string
    {
        $key = 'm06.fields.'.$field;

        return \Illuminate\Support\Facades\Lang::has($key) ? __($key) : __('messages.org.field_'.$field);
    }

    private function item(string $key, string $label, AuditLog $log, string $area): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'at' => $log->created_at,
            'by' => $log->user?->name,
            'area' => $area,
        ];
    }

    private function entityLabel(string $kind, int $id): string
    {
        return match ($kind) {
            'branch' => __('messages.org.ui.change_branch', ['name' => Branch::find($id)?->name ?? '#'.$id]),
            'program' => __('messages.org.ui.change_program', ['name' => OrganizationProgram::find($id)?->name ?? '#'.$id]),
            'facility' => __('messages.org.ui.change_facility', ['name' => OrganizationFacility::find($id)?->name ?? '#'.$id]),
            default => __('messages.org.ui.change_review'),
        };
    }

    /** «اليوم 16:10» / «أمس 16:10» / «16 سبتمبر». */
    public static function when(?Carbon $at): string
    {
        if (! $at) {
            return '—';
        }

        return match (true) {
            $at->isToday() => __('messages.org.ui.today_at', ['time' => $at->format('H:i')]),
            $at->isYesterday() => __('messages.org.ui.yesterday_at', ['time' => $at->format('H:i')]),
            default => $at->translatedFormat('j F'),
        };
    }
}
