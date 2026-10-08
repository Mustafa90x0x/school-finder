<?php

namespace App\Services;

use App\Exceptions\DomainRuleViolation;
use App\Models\AcademicYear;
use App\Models\Application;
use App\Models\Branch;
use App\Models\DataImport;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M11 S10 — استيراد CSV بخمس خطوات: القالب ← رفع الملف ← مطابقة الأعمدة ← معاينة الأخطاء ← الاعتماد.
 *
 * - لا يُكتب أي سجل قبل الاعتماد؛ المعاينة تحسب سبباً مكتوباً لكل صف مرفوض.
 * - كل صف يُتحقق من الفرع (نطاق المستخدم) والسياق والتكرار والصلاحية قبل الحفظ.
 * - الكتابة تمر عبر خدمات الموديول نفسها (OpportunityService / ApplicationService / OrgService)
 *   فتبقى قواعدها وسجل تدقيقها كما في الإدخال اليدوي.
 * - XLSX غير مدعوم: لا مكتبة جداول في المشروع، فيُرفض الملف بسبب صريح بدل قراءة خاطئة.
 */
class DataImportService
{
    public const MAX_ROWS = 5000;

    public const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private OpportunityService $opportunities,
        private ApplicationService $applications,
        private OrgService $org,
        private AuditLogService $audit,
    ) {
    }

    /**
     * أعمدة كل قالب. required = لا يُقبل الصف بدونه.
     *
     * @return array<string, array<string, array{required:bool}>>
     */
    public function templates(): array
    {
        return [
            'leads' => [
                'branch' => ['required' => true],
                'first_name' => ['required' => true],
                'last_name' => ['required' => false],
                'english_name' => ['required' => false],
                'birth_date' => ['required' => false],
                'phone' => ['required' => true],
                'email' => ['required' => false],
                'guardian_name' => ['required' => false],
                'guardian_relation' => ['required' => false],
                'grade' => ['required' => false],
                'academic_year' => ['required' => false],
                'source' => ['required' => true],
                'notes' => ['required' => false],
            ],
            'applications' => [
                'lead_reference' => ['required' => true],
                'academic_year' => ['required' => true],
                'grade' => ['required' => false],
            ],
            'branches' => [
                'name' => ['required' => true],
                'code' => ['required' => true],
                'phone' => ['required' => false],
                'email' => ['required' => false],
                'address' => ['required' => false],
            ],
        ];
    }

    /** صلاحية كل كيان: [موديول، مستوى]. */
    public function permissionFor(string $entity): array
    {
        return match ($entity) {
            'leads' => ['M02', 'record'],
            'applications' => ['M04', 'record'],
            default => ['M06', 'record'],
        };
    }

    public function canImport(User $user, string $entity): bool
    {
        if (! $user->can('m11.settings.manage')) {
            return false;
        }
        [$module, $level] = $this->permissionFor($entity);

        if ($entity === 'branches' && ! PermissionScopeService::coversAllBranches($user, $user->organization_id)) {
            // إنشاء فرع جديد يتجاوز أي نطاق فروع محدود.
            return false;
        }

        return PermissionScopeService::can($user, $module, $level);
    }

    /** ملف القالب: صف العناوين فقط (مفاتيح الأعمدة)، بترميز UTF-8. */
    public function templateCsv(string $entity): string
    {
        $columns = array_keys($this->templates()[$entity]);

        return "\xEF\xBB\xBF".implode(',', $columns)."\n";
    }

    /* ------------------------------------------------------------------ */
    /* 1–2: رفع الملف وقراءته                                                */
    /* ------------------------------------------------------------------ */

    public function upload(User $user, string $entity, UploadedFile $file): DataImport
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if ($extension === 'xlsx' || $extension === 'xls') {
            throw ValidationException::withMessages(['file' => __('m11.import.xlsx_unsupported')]);
        }
        if ($extension !== 'csv' && $extension !== 'txt') {
            throw ValidationException::withMessages(['file' => __('m11.import.csv_only')]);
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => __('m11.import.too_large')]);
        }

        $content = (string) file_get_contents($file->getRealPath());
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('m11.import.not_utf8')]);
        }

        $lines = preg_split('/\r\n|\n|\r/', $content);
        $lines = array_values(array_filter($lines, fn ($l) => trim($l) !== ''));
        if (count($lines) < 2) {
            throw ValidationException::withMessages(['file' => __('m11.import.empty_file')]);
        }

        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $headers = array_map(fn ($h) => trim((string) $h), str_getcsv($lines[0], $delimiter));
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            $cells = str_getcsv($line, $delimiter);
            $rows[] = array_map(fn ($c) => trim((string) $c), $cells);
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('m11.import.too_many_rows', ['max' => number_format(self::MAX_ROWS)])]);
        }

        $import = DataImport::create([
            'organization_id' => $user->organization_id,
            'user_id' => $user->id,
            'entity' => $entity,
            'filename' => mb_substr($file->getClientOriginalName(), 0, 191),
            'status' => 'preview',
            'total_rows' => count($rows),
            'headers' => $headers,
            'mapping' => $this->autoMapping($entity, $headers),
            'rows' => $rows,
        ]);

        return $this->validateImport($user, $import);
    }

    /** مطابقة تلقائية: اسم العمود = مفتاح القالب أو تسميته العربية. */
    public function autoMapping(string $entity, array $headers): array
    {
        $mapping = [];
        foreach (array_keys($this->templates()[$entity]) as $column) {
            $label = __('m11.import.columns.'.$column);
            foreach ($headers as $index => $header) {
                $h = mb_strtolower(trim($header));
                if ($h === $column || $h === mb_strtolower($label)) {
                    $mapping[$column] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }

    /* ------------------------------------------------------------------ */
    /* 3: مطابقة الأعمدة                                                      */
    /* ------------------------------------------------------------------ */

    /** @param  array<string, mixed>  $mapping عمود القالب ← فهرس عمود الملف (أو فارغ) */
    public function remap(User $user, DataImport $import, array $mapping): DataImport
    {
        $this->assertPreview($user, $import);

        $columns = $this->templates()[$import->entity];
        $count = count($import->headers ?? []);
        $clean = [];
        foreach ($mapping as $column => $index) {
            if (! isset($columns[$column])) {
                throw ValidationException::withMessages(['mapping' => __('m11.import.unknown_column', ['column' => $column])]);
            }
            if ($index === '' || $index === null) {
                continue;
            }
            if (! is_numeric($index) || (int) $index < 0 || (int) $index >= $count) {
                throw ValidationException::withMessages(['mapping' => __('m11.import.bad_mapping')]);
            }
            $clean[$column] = (int) $index;
        }
        if (count($clean) !== count(array_unique($clean))) {
            throw ValidationException::withMessages(['mapping' => __('m11.import.duplicate_mapping')]);
        }

        $import->forceFill(['mapping' => $clean, 'mapping_confirmed' => true])->save();

        return $this->validateImport($user, $import);
    }

    /* ------------------------------------------------------------------ */
    /* 4: معاينة الأخطاء                                                      */
    /* ------------------------------------------------------------------ */

    public function validateImport(User $user, DataImport $import): DataImport
    {
        $columns = $this->templates()[$import->entity];
        $mapping = $import->mapping ?? [];
        $errors = [];
        $valid = 0;

        $missingRequired = array_keys(array_filter($columns, fn ($c, $k) => $c['required'] && ! array_key_exists($k, $mapping), ARRAY_FILTER_USE_BOTH));

        $context = $this->context($user, $import->entity);
        $seen = [];

        foreach ($import->rows ?? [] as $i => $cells) {
            $record = [];
            foreach ($mapping as $column => $index) {
                $record[$column] = $cells[$index] ?? '';
            }

            $rowErrors = [];
            foreach ($missingRequired as $column) {
                $rowErrors[] = __('m11.import.errors.column_unmapped', ['column' => __('m11.import.columns.'.$column)]);
            }
            if ($rowErrors === []) {
                [$rowErrors, $fingerprint] = $this->checkRow($import->entity, $record, $context);
                if ($rowErrors === [] && $fingerprint !== null) {
                    if (isset($seen[$fingerprint])) {
                        $rowErrors[] = __('m11.import.errors.duplicate_in_file', ['row' => $seen[$fingerprint] + 2]);
                    } else {
                        $seen[$fingerprint] = $i;
                    }
                }
            }

            if ($rowErrors === []) {
                $valid++;
            } else {
                $errors[(string) $i] = $rowErrors;
            }
        }

        $import->forceFill([
            'valid_rows' => $valid,
            'rejected_rows' => count($import->rows ?? []) - $valid,
            'row_errors' => $errors,
        ])->save();

        return $import;
    }

    /** بيانات مرجعية للتحقق تُحمَّل مرة واحدة لكل عملية. */
    private function context(User $user, string $entity): array
    {
        $orgId = $user->organization_id;
        $branches = Branch::where('organization_id', $orgId)->get(['id', 'name', 'code']);
        $allowed = PermissionScopeService::coversAllBranches($user, $orgId)
            ? $branches->pluck('id')->all()
            : array_values(array_map('intval', PermissionScopeService::branchScope($user, $orgId) ?? []));

        return [
            'org_id' => $orgId,
            'branches' => $branches,
            'allowed' => $allowed,
            'years' => AcademicYear::where('organization_id', $orgId)->get(['id', 'name', 'code']),
            'channels' => config('schoolfinder.opportunity.channels'),
            'relations' => config('schoolfinder.opportunity.relations'),
        ];
    }

    private function findBranch(array $context, string $value): ?Branch
    {
        $v = mb_strtolower(trim($value));

        return $context['branches']->first(fn ($b) => mb_strtolower((string) $b->code) === $v || mb_strtolower($b->name) === $v || (string) $b->id === $v);
    }

    private function findYear(array $context, string $value): ?AcademicYear
    {
        $v = mb_strtolower(trim($value));

        return $context['years']->first(fn ($y) => mb_strtolower((string) $y->code) === $v || mb_strtolower($y->name) === $v || (string) $y->id === $v);
    }

    private function findChannel(array $context, string $value): ?string
    {
        $v = mb_strtolower(trim($value));
        foreach ($context['channels'] as $channel) {
            if ($v === $channel || $v === mb_strtolower((string) __('messages.leads.channels.'.$channel))) {
                return $channel;
            }
        }

        return null;
    }

    private function validDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value)->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * يتحقق من صف ويعيد [أخطاء، بصمة التكرار داخل الملف].
     *
     * @return array{0: array<int, string>, 1: ?string}
     */
    private function checkRow(string $entity, array $r, array $context): array
    {
        $e = [];
        $req = fn (string $col) => trim((string) ($r[$col] ?? '')) === ''
            ? __('m11.import.errors.required', ['column' => __('m11.import.columns.'.$col)])
            : null;

        if ($entity === 'leads') {
            foreach (['branch', 'first_name', 'phone', 'source'] as $col) {
                if ($msg = $req($col)) {
                    $e[] = $msg;
                }
            }
            $branch = filled($r['branch'] ?? '') ? $this->findBranch($context, $r['branch']) : null;
            if (filled($r['branch'] ?? '') && ! $branch) {
                $e[] = __('m11.import.errors.branch_unknown', ['value' => $r['branch']]);
            } elseif ($branch && ! in_array($branch->id, $context['allowed'], true)) {
                $e[] = __('m11.import.errors.branch_out_of_scope', ['value' => $branch->name]);
            }
            if (filled($r['source'] ?? '') && ! $this->findChannel($context, $r['source'])) {
                $e[] = __('m11.import.errors.source_unknown', ['value' => $r['source']]);
            }
            if (filled($r['academic_year'] ?? '') && ! $this->findYear($context, $r['academic_year'])) {
                $e[] = __('m11.import.errors.year_unknown', ['value' => $r['academic_year']]);
            }
            if (filled($r['birth_date'] ?? '') && ! $this->validDate($r['birth_date'])) {
                $e[] = __('m11.import.errors.date_format', ['column' => __('m11.import.columns.birth_date')]);
            }
            if (filled($r['email'] ?? '') && ! filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
                $e[] = __('m11.import.errors.email');
            }
            if (filled($r['phone'] ?? '') && (mb_strlen($r['phone']) > 20 || ! preg_match('/^[0-9+\-\s()]+$/', $r['phone']))) {
                $e[] = __('m11.import.errors.phone');
            }
            if (filled($r['guardian_relation'] ?? '') && ! in_array($r['guardian_relation'], $context['relations'], true)) {
                $e[] = __('m11.import.errors.relation_unknown', ['value' => $r['guardian_relation']]);
            }
            foreach (['first_name' => 60, 'last_name' => 60, 'english_name' => 80, 'guardian_name' => 80, 'grade' => 40, 'notes' => 2000] as $col => $max) {
                if (mb_strlen((string) ($r[$col] ?? '')) > $max) {
                    $e[] = __('m11.import.errors.too_long', ['column' => __('m11.import.columns.'.$col), 'max' => $max]);
                }
            }

            if ($e === []) {
                // منع التكرار: نفس الهاتف + نفس اسم الطفل في المؤسسة = فرصة قائمة تُقترح للدمج.
                $existing = Opportunity::where('organization_id', $context['org_id'])
                    ->where('phone', $r['phone'])
                    ->where('first_name', $r['first_name'])
                    ->first(['id', 'created_at']);
                if ($existing) {
                    $e[] = __('m11.import.errors.duplicate_existing', ['reference' => $existing->reference]);
                }
            }

            return [$e, mb_strtolower(trim($r['phone'] ?? '').'|'.trim($r['first_name'] ?? ''))];
        }

        if ($entity === 'applications') {
            foreach (['lead_reference', 'academic_year'] as $col) {
                if ($msg = $req($col)) {
                    $e[] = $msg;
                }
            }
            $opportunity = filled($r['lead_reference'] ?? '') ? $this->findOpportunity($context, $r['lead_reference']) : null;
            if (filled($r['lead_reference'] ?? '') && ! $opportunity) {
                $e[] = __('m11.import.errors.lead_unknown', ['value' => $r['lead_reference']]);
            } elseif ($opportunity && ! in_array($opportunity->branch_id, $context['allowed'], true)) {
                $e[] = __('m11.import.errors.lead_out_of_scope', ['value' => $r['lead_reference']]);
            }
            $year = filled($r['academic_year'] ?? '') ? $this->findYear($context, $r['academic_year']) : null;
            if (filled($r['academic_year'] ?? '') && ! $year) {
                $e[] = __('m11.import.errors.year_unknown', ['value' => $r['academic_year']]);
            }
            if (mb_strlen((string) ($r['grade'] ?? '')) > 40) {
                $e[] = __('m11.import.errors.too_long', ['column' => __('m11.import.columns.grade'), 'max' => 40]);
            }
            if ($e === [] && $opportunity && $year
                && Application::where('organization_id', $context['org_id'])->where('opportunity_id', $opportunity->id)->where('academic_year_id', $year->id)->exists()) {
                $e[] = __('m11.import.errors.application_exists');
            }

            return [$e, $opportunity && $year ? $opportunity->id.'|'.$year->id : null];
        }

        // branches
        foreach (['name', 'code'] as $col) {
            if ($msg = $req($col)) {
                $e[] = $msg;
            }
        }
        if (filled($r['code'] ?? '') && ! preg_match('/^[A-Za-z0-9_-]{1,20}$/', $r['code'])) {
            $e[] = __('m11.import.errors.code_format');
        }
        if (mb_strlen((string) ($r['name'] ?? '')) > 120) {
            $e[] = __('m11.import.errors.too_long', ['column' => __('m11.import.columns.name'), 'max' => 120]);
        }
        if (filled($r['email'] ?? '') && ! filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
            $e[] = __('m11.import.errors.email');
        }
        if (filled($r['code'] ?? '') && $context['branches']->first(fn ($b) => strtoupper((string) $b->code) === strtoupper($r['code']))) {
            $e[] = __('m11.import.errors.branch_code_exists', ['value' => strtoupper($r['code'])]);
        }

        return [$e, strtoupper(trim($r['code'] ?? ''))];
    }

    private function findOpportunity(array $context, string $value): ?Opportunity
    {
        $value = trim($value);
        $id = preg_match('/^L-\d{4}-(\d+)$/i', $value, $m) ? (int) $m[1] : (ctype_digit($value) ? (int) $value : null);
        if (! $id) {
            return null;
        }

        return Opportunity::where('organization_id', $context['org_id'])->find($id);
    }

    /* ------------------------------------------------------------------ */
    /* 5: الاعتماد                                                           */
    /* ------------------------------------------------------------------ */

    public function commit(User $user, DataImport $import): DataImport
    {
        $this->assertPreview($user, $import);

        // إعادة التحقق لحظة الاعتماد: قد تتغير البيانات بين المعاينة والاعتماد.
        $import = $this->validateImport($user, $import);
        if ($import->valid_rows === 0) {
            throw ValidationException::withMessages(['import' => __('m11.import.nothing_valid')]);
        }

        $context = $this->context($user, $import->entity);
        $mapping = $import->mapping ?? [];
        $errors = $import->row_errors ?? [];
        $imported = 0;

        DB::transaction(function () use ($user, $import, $context, $mapping, &$errors, &$imported) {
            foreach ($import->rows ?? [] as $i => $cells) {
                if (isset($errors[(string) $i])) {
                    continue;
                }
                $r = [];
                foreach ($mapping as $column => $index) {
                    $r[$column] = trim((string) ($cells[$index] ?? ''));
                }
                try {
                    $this->writeRow($user, $import->entity, $r, $context);
                    $imported++;
                } catch (DomainRuleViolation|ValidationException $e) {
                    $errors[(string) $i] = collect($e->errors())->flatten()->all();
                }
            }
        });

        $import->forceFill([
            'status' => 'committed',
            'imported_rows' => $imported,
            'rejected_rows' => count($import->rows ?? []) - $imported,
            'row_errors' => $errors,
            'committed_at' => now(),
        ])->save();

        $this->audit->log(
            'settings.import_committed',
            'M11',
            $import->getMorphClass(),
            $import->id,
            null,
            ['entity' => $import->entity, 'imported' => $imported, 'rejected' => $import->rejected_rows, 'file' => $import->filename],
            $user->id,
            $user->organization_id,
        );

        return $import;
    }

    private function writeRow(User $user, string $entity, array $r, array $context): void
    {
        if ($entity === 'leads') {
            $this->opportunities->create($user, [
                'branch_id' => $this->findBranch($context, $r['branch'])->id,
                'academic_year_id' => filled($r['academic_year'] ?? '') ? $this->findYear($context, $r['academic_year'])?->id : null,
                'grade' => $r['grade'] ?? null,
                'first_name' => $r['first_name'],
                'last_name' => ($r['last_name'] ?? '') ?: null,
                'english_name' => ($r['english_name'] ?? '') ?: null,
                'birth_date' => ($r['birth_date'] ?? '') ?: null,
                'phone' => $r['phone'],
                'email' => ($r['email'] ?? '') ?: null,
                'guardian_name' => ($r['guardian_name'] ?? '') ?: null,
                'guardian_relation' => ($r['guardian_relation'] ?? '') ?: null,
                'source' => $this->findChannel($context, $r['source']),
                'notes' => ($r['notes'] ?? '') ?: null,
            ]);

            return;
        }

        if ($entity === 'applications') {
            $data = [
                'opportunity_id' => $this->findOpportunity($context, $r['lead_reference'])->id,
                'academic_year_id' => $this->findYear($context, $r['academic_year'])->id,
            ];
            if (filled($r['grade'] ?? '')) {
                $data['grade'] = $r['grade'];
            }
            $this->applications->createDraft($user, $data);

            return;
        }

        $this->org->createBranch($user, [
            'name' => $r['name'],
            'code' => $r['code'],
            'phone' => ($r['phone'] ?? '') ?: null,
            'email' => ($r['email'] ?? '') ?: null,
            'address' => ($r['address'] ?? '') ?: null,
            'is_active' => true,
        ]);
    }

    public function discard(User $user, DataImport $import): DataImport
    {
        $this->assertPreview($user, $import);
        $import->forceFill(['status' => 'discarded', 'rows' => null])->save();

        return $import;
    }

    /** تقرير الأخطاء: رقم الصف في الملف + بيانات الصف + السبب. */
    public function errorReportCsv(DataImport $import): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_merge([__('m11.import.report_row'), __('m11.import.report_reason')], $import->headers ?? []));
        foreach ($import->row_errors ?? [] as $i => $reasons) {
            fputcsv($out, array_merge([(int) $i + 2, implode(' • ', (array) $reasons)], $import->rows[(int) $i] ?? []));
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return (string) $csv;
    }

    private function assertPreview(User $user, DataImport $import): void
    {
        if ($import->organization_id !== $user->organization_id) {
            abort(404);
        }
        if ($import->status !== 'preview') {
            throw ValidationException::withMessages(['import' => __('m11.import.not_preview')]);
        }
    }
}
