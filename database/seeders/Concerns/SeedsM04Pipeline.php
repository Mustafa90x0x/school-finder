<?php

namespace Database\Seeders\Concerns;

use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\ApplicationCompletionRequest;
use App\Models\ApplicationDecision;
use App\Models\ApplicationDocument;
use App\Models\ApplicationDocumentVersion;
use App\Models\ApplicationExceptionRecord;
use App\Models\Branch;
use App\Models\Interview;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;

/**
 * M04 — بيانات تجريبية لمسار القبول كاملاً (لوحة التصميم ص 6، 16–23) حتى لا تظهر الطوابير فارغة محلياً.
 * لا تعمل داخل الاختبارات (تبقى أعداد الاختبارات القائمة كما هي)، ولا تتكرر (علامة البريد m04-demo-*).
 * كل القيم توضيحية؛ الشاشات تقرأ الحالات المشتقة منها كما تقرأ أي بيانات حقيقية.
 */
trait SeedsM04Pipeline
{
    protected function seedM04Pipeline(Organization $organization): void
    {
        if (app()->runningUnitTests() || Opportunity::where('organization_id', $organization->id)->where('email', 'like', 'm04-demo-%')->exists()) {
            return;
        }

        $year = AcademicYear::where('organization_id', $organization->id)->where('is_current', true)->first();
        $branches = Branch::where('organization_id', $organization->id)->orderBy('sort')->get();
        $users = User::where('organization_id', $organization->id)->where('is_active', true)->orderBy('id')->get();
        if (! $year || $branches->isEmpty() || $users->isEmpty()) {
            return;
        }
        $u = fn (int $i) => $users[$i % $users->count()]->id;

        // [الاسم، ولي الأمر، الصف، فرع، الحالة، سيناريو]
        $rows = [
            ['جنى طارق النجار', 'طارق النجار', 'الأول الابتدائي', 1, 'draft', 'draft'],
            ['تالا شريف مجدي', 'شريف مجدي', 'الأول الابتدائي', 0, 'submitted', 'submitted'],
            ['مالك رانيا حسين', 'رانيا حسين', 'الأول المتوسط', 1, 'docs_review', 'review'],
            ['ليان محمد سمير', 'محمد سمير', 'الأول الابتدائي', 0, 'docs_review', 'rejected_doc'],
            ['زين أحمد فاروق', 'أحمد فاروق', 'الثاني الابتدائي', 0, 'docs_review', 'ready_eval'],
            ['آدم نورا عادل', 'نورا عادل', 'الأول المتوسط', 1, 'evaluation', 'eval_scheduled'],
            ['علي سامح رشدي', 'سامح رشدي', 'الأول الابتدائي', 1, 'interview', 'no_show'],
            ['نور عمرو شلبي', 'عمرو شلبي', 'الثاني الابتدائي', 0, 'decision', 'ready_decision'],
            ['لمى باسم قنديل', 'باسم قنديل', 'الأول الابتدائي', 1, 'decision', 'ready_decision'],
            ['يوسف هالة منصور', 'هالة منصور', 'الثاني الابتدائي', 0, 'decision', 'accepted'],
            ['مريم أحمد شوقي', 'أحمد شوقي', 'الثاني الابتدائي', 0, 'enrolled', 'enrolled'],
            ['سلمى عادل راضي', 'عادل راضي', 'الأول المتوسط', 0, 'decision', 'rejected'],
            ['آسر خالد عوض', 'خالد عوض', 'الثالث المتوسط', 0, 'withdrawn', 'withdrawn_after_accept'],
            ['فرح وليد عمار', 'وليد عمار', 'الأول الثانوي', 1, 'decision', 'hold_expired'],
        ];

        foreach ($rows as $i => [$student, $guardian, $grade, $b, $status, $scenario]) {
            [$first, $last] = explode(' ', $student, 2);
            $branch = $branches[$b % $branches->count()];
            $at = now()->subDays(20 - $i);

            $lead = Opportunity::create([
                'organization_id' => $organization->id, 'branch_id' => $branch->id, 'academic_year_id' => $year->id,
                'status' => in_array($status, ['decision'], true) ? 'decision' : ($status === 'enrolled' ? 'enrolled' : 'applied'),
                'grade' => $grade, 'first_name' => $first, 'last_name' => $last, 'english_name' => null,
                'phone' => '0100'.str_pad((string) (2000000 + $i * 7919), 7, '0', STR_PAD_LEFT), 'email' => 'm04-demo-'.($i + 1).'@example.test',
                'guardian_name' => $guardian, 'guardian_relation' => $i % 2 ? 'الأب' : 'الأم',
                'source' => collect(config('schoolfinder.opportunity.channels'))->get($i % count(config('schoolfinder.opportunity.channels'))),
                'assigned_to' => $u($i), 'created_by' => $u(0), 'updated_by' => $u(0),
                'last_activity_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ]);

            $app = Application::create([
                'organization_id' => $organization->id, 'opportunity_id' => $lead->id, 'academic_year_id' => $year->id, 'branch_id' => $branch->id,
                'status' => $status, 'grade' => $grade, 'first_name' => $first, 'last_name' => $last,
                'birth_date' => now()->subYears(6 + $i % 8)->subDays($i * 11)->toDateString(),
                'phone' => $lead->phone, 'email' => $lead->email, 'guardian_name' => $guardian, 'guardian_relation' => $lead->guardian_relation,
                'assigned_to' => $u($i), 'last_activity_at' => $at->copy()->addHours(5), 'created_at' => $at, 'updated_at' => $at,
            ]);

            $this->seedM04Documents($app, $scenario, $at, $u(1));
            $this->seedM04Scenario($app, $scenario, $at, $u);
        }
    }

    private function seedM04Documents(Application $app, string $scenario, $at, int $reviewer): void
    {
        foreach (config('schoolfinder.application.documents', []) as $k => $doc) {
            $status = match ($scenario) {
                'draft' => 'missing',
                'submitted' => $doc['required'] && $k < 2 ? 'missing' : ($doc['required'] ? 'submitted' : 'missing'),
                'review' => $doc['required'] ? ($k === 0 ? 'approved' : 'submitted') : ($k === 4 ? 'submitted' : 'missing'),
                'rejected_doc' => $doc['required'] ? ($k === 1 ? 'rejected' : 'approved') : 'missing',
                default => $doc['required'] ? 'approved' : ($k === 4 ? 'submitted' : 'missing'),
            };
            $d = ApplicationDocument::create([
                'organization_id' => $app->organization_id, 'application_id' => $app->id, 'key' => $doc['key'], 'name' => $doc['name'],
                'required' => $doc['required'], 'status' => $status,
                'submitted_at' => $status === 'missing' ? null : $at->copy()->addHours(2 + $k),
                'approved_at' => $status === 'approved' ? $at->copy()->addDay() : null,
                'rejection_reason' => $status === 'rejected' ? 'الصورة غير واضحة' : null,
                'reviewed_by' => in_array($status, ['approved', 'rejected'], true) ? $reviewer : null,
                'reviewed_at' => in_array($status, ['approved', 'rejected'], true) ? $at->copy()->addDay() : null,
            ]);
            if ($status !== 'missing') {
                ApplicationDocumentVersion::create([
                    'organization_id' => $app->organization_id, 'application_id' => $app->id, 'application_document_id' => $d->id, 'version' => 1,
                    'uploaded_at' => $d->submitted_at, 'review_status' => ['approved' => 'approved', 'rejected' => 'rejected'][$status] ?? 'pending',
                    'reviewed_by' => $d->reviewed_by, 'reviewed_at' => $d->reviewed_at, 'rejection_reason' => $d->rejection_reason,
                ]);
            }
            if ($status === 'rejected') {
                ApplicationCompletionRequest::create([
                    'organization_id' => $app->organization_id, 'application_id' => $app->id, 'application_document_id' => $d->id,
                    'note' => 'نسخة أوضح من '.$d->name, 'requested_by' => $reviewer, 'requested_at' => $at->copy()->addDay(),
                ]);
            }
        }
    }

    private function seedM04Scenario(Application $app, string $scenario, $at, \Closure $u): void
    {
        $interview = fn (string $kind, $when, array $extra = []) => Interview::create([
            'organization_id' => $app->organization_id, 'application_id' => $app->id, 'kind' => $kind, 'scheduled_at' => $when,
            'duration_minutes' => 45, 'location' => 'مكتب القبول — '.$app->branch?->name, 'interviewer_id' => $u(1), 'result' => 'pending',
        ] + $extra);
        $done = fn (string $kind, $when, string $outcome) => $interview($kind, $when, [
            'result' => 'completed', 'attended_at' => $when, 'attendance_recorded_by' => $u(1), 'outcome' => $outcome,
            'recommendation' => 'recommended', 'outcome_recorded_by' => $u(1), 'outcome_recorded_at' => $when->copy()->addHour(),
        ]);
        $decide = function (string $type, string $reason, bool $hold = true) use ($app, $at, $u) {
            $decidedAt = $at->copy()->addDays(4);
            $until = $type === 'accept' ? now()->addDays(10) : null;
            $app->update(['decision_type' => $type, 'decided_at' => $decidedAt, 'decided_by' => $u(0),
                'seat_hold_until' => $hold ? $until : null, 'hold_started_at' => $type === 'accept' ? $decidedAt : null]);
            ApplicationDecision::create([
                'organization_id' => $app->organization_id, 'application_id' => $app->id, 'version' => 1, 'decision_type' => $type,
                'reason' => $reason, 'offer_valid_until' => $until, 'decided_by' => $u(0), 'decided_at' => $decidedAt, 'source' => 'manual',
            ]);
        };

        match ($scenario) {
            'eval_scheduled' => [$done('readiness', $at->copy()->addDays(2)->setTime(11, 0), 'مستوفٍ'), $interview('parent_interview', now()->addDays(3)->setTime(10, 0))],
            'no_show' => $interview('parent_interview', $at->copy()->addDays(3)->setTime(13, 0), ['result' => 'no_show', 'attendance_recorded_by' => $u(1)]),
            'ready_decision' => [$done('readiness', $at->copy()->addDays(2)->setTime(9, 0), 'مستوفٍ'), $done('parent_interview', $at->copy()->addDays(2)->setTime(14, 0), 'موصى بالقبول')],
            'accepted' => [$done('readiness', $at->copy()->addDays(2)->setTime(11, 0), 'مستوفٍ'), $done('parent_interview', $at->copy()->addDays(2)->setTime(12, 30), 'موصى بالقبول'),
                $decide('accept', 'استوفى متطلبات القبول المعلنة للصف والعام.')],
            'enrolled' => [$done('parent_interview', $at->copy()->addDays(2)->setTime(9, 30), 'موصى بالقبول'), $decide('accept', 'استوفى متطلبات القبول المعلنة للصف والعام.', false),
                $app->update(['registration_number' => 'SF-'.now()->year.'-'.str_pad((string) $app->id, 4, '0', STR_PAD_LEFT), 'registered_at' => $at->copy()->addDays(6)])],
            'rejected' => [$done('readiness', $at->copy()->addDays(2)->setTime(10, 0), 'غير مستوفٍ'), $decide('reject', 'لم يستوفِ متطلبات التقييم للصف المطلوب.')],
            'withdrawn_after_accept' => [$decide('accept', 'استوفى متطلبات القبول المعلنة للصف والعام.', false),
                ApplicationExceptionRecord::create(['organization_id' => $app->organization_id, 'application_id' => $app->id, 'kind' => 'withdrawal',
                    'reason' => 'انتهى العرض دون رد ولي الأمر واختار مدرسة أخرى.', 'effect' => 'withdrawn', 'recorded_by' => $u(0), 'recorded_at' => $at->copy()->addDays(8)])],
            'hold_expired' => [$decide('accept', 'استوفى متطلبات القبول المعلنة للصف والعام.', false),
                $app->update(['seat_hold_until' => now()->subDays(2), 'hold_expired_at' => now()->subDays(1)])],
            default => null,
        };
    }
}
