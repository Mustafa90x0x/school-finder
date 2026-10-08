<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Models\AdmissionFormField;
use App\Models\DataImport;
use App\Models\DataRequest;
use App\Services\AdmissionFieldService;
use App\Services\DataImportService;
use App\Services\DataRequestService;
use App\Services\IntegrationStatusService;
use App\Services\PermissionScopeService;
use App\Services\SettingsConflictException;
use App\Services\SettingsPageService;
use App\Services\StructureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * M11 — شاشات الإعدادات حسب لوحة التصميم (pages) بجانب عقد المجموعات القديم s01…s11 (بلا تغيير).
 *
 * - PATCH /settings/pages/{page} حفظ جزئي: الحقول المرسلة فقط؛ `loaded_at` (ثوانٍ) يفعّل كشف
 *   التعارض فيرد 409 settings_conflict بالقيم الحالية بدل الكتابة فوقها.
 * - الكتابة كلها بـ m11.settings.manage؛ الاستيراد يحتاج أيضاً صلاحية سجل الموديول الهدف.
 */
class SettingsPageController extends ApiController
{
    public function __construct(private readonly SettingsPageService $pages)
    {
    }

    private function manage(Request $request): void
    {
        $this->assertKey($request, 'm11.settings.manage', 'M11');
    }

    private function canManage(Request $request): bool
    {
        return PermissionScopeService::canKey($request->user(), 'm11.settings.manage');
    }

    private function assertPage(string $page): void
    {
        if (! $this->pages->isPage($page)) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'settings_page', 'module' => 'M11', 'page' => $page]);
        }
    }

    /** GET /settings/pages */
    public function index(Request $request): JsonResponse
    {
        return ApiEnvelope::item([
            'pages' => collect(SettingsPageService::PAGES)->map(fn ($p) => [
                'key' => $p,
                'title' => __('settings_tabs.'.$p),
                'editable_keys' => $this->pages->editableKeys($p),
            ])->values()->all(),
            'legacy_tabs' => SettingsPageService::LEGACY_TABS,
        ], ['can_manage' => $this->canManage($request)]);
    }

    /** GET /settings/pages/{page} */
    public function show(Request $request, string $page): JsonResponse
    {
        $this->assertPage($page);
        if ($page === 'security') {
            $this->manage($request);
        }

        $org = $request->user()->organization;
        $values = $this->pages->values($org, $page);

        $rows = collect($this->pages->rows()[$page] ?? [])->map(function ($row, $key) use ($values, $page) {
            $lang = __('m11.rows.'.$page.'.'.$key);

            return [
                'key' => $key,
                'title' => is_array($lang) ? $lang[0] : $key,
                'fields' => $row['fields'],
                'extra_fields' => $row['extra'] ?? [],
                'readonly_fields' => $row['readonly'] ?? [],
                'adopted' => $this->pages->rowAdopted($values, $row),
                'enforced' => $row['enforced'] ?? null,
                'needs_decision' => ($row['bracket'] ?? false) && ! $this->pages->rowAdopted($values, $row) || ($row['locked'] ?? null) === 'needs_decision',
                'locked_reason' => isset($row['locked']) ? __('m11.locked.'.$row['locked']) : null,
            ];
        })->values()->all();

        $fields = [];
        foreach ($values as $key => $v) {
            $def = $this->pages->field($key);
            $fields[] = [
                'key' => $key,
                'label' => $this->pages->label($key),
                'type' => $def['type'],
                'group' => $def['group'],
                'options' => $def['options'] ?? null,
                'min' => $def['min'] ?? null,
                'max' => $def['max'] ?? null,
                'value' => $v['value'],
                'adopted' => $v['adopted'],
                'updated_at' => $v['updated_at'],
                'editable' => in_array($key, $this->pages->editableKeys($page), true),
            ];
        }

        $extra = match ($page) {
            'structure' => ['items' => app(StructureService::class)->items($request->user())->map(fn ($i) => [
                'kind' => $i['kind'], 'id' => $i['model']->id, 'name' => $i['name'], 'status' => $i['status'], 'scope' => $i['scope'], 'editable' => $i['editable'],
            ])->values()->all()],
            'admissions' => [
                'version' => $this->pages->currentVersion($org, 'admissions')?->only(['version', 'effective_from', 'created_by', 'changed_keys']),
                'base_fields' => collect(AdmissionFieldService::BASE_FIELDS)->map(fn ($f) => ['group' => $f[0], 'field' => $f[1], 'type' => $f[2], 'rule' => $f[3]])->all(),
                'extra_fields' => AdmissionFormField::where('organization_id', $org->id)->orderBy('sort')->orderBy('id')->get(),
                'extra_fields_cap' => app(AdmissionFieldService::class)->cap(),
            ],
            'attribution' => ['definition_version' => config('schoolfinder.attribution.definition_version')],
            'integrations' => ['integrations' => app(IntegrationStatusService::class)->all($org)],
            'import' => ['imports' => DataImport::where('organization_id', $org->id)->latest('id')->limit(10)->get()->makeHidden(['rows', 'row_errors'])],
            default => [],
        };

        return ApiEnvelope::item([
            'page' => $page,
            'rows' => $rows,
            'fields' => $fields,
        ] + $extra, [
            'can_manage' => $this->canManage($request),
            'loaded_at' => now()->timestamp,
        ]);
    }

    /** PATCH /settings/pages/{page} */
    public function update(Request $request, string $page): JsonResponse
    {
        $this->manage($request);
        $this->assertPage($page);

        $request->validate(['loaded_at' => ['nullable', 'integer']]);

        try {
            $saved = $this->pages->update(
                $request->user(),
                $request->user()->organization,
                $page,
                $request->except(['loaded_at']),
                $request->filled('loaded_at') ? (int) $request->input('loaded_at') : null,
            );
        } catch (SettingsConflictException $e) {
            throw ApiException::conflict('settings_conflict', ['conflicts' => $e->conflicts]);
        }

        return ApiEnvelope::item(['page' => $page, 'saved' => $saved], ['loaded_at' => now()->timestamp]);
    }

    /* ---------------- حقول القبول الإضافية ---------------- */

    public function storeField(Request $request): JsonResponse
    {
        $this->manage($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(AdmissionFormField::KINDS)],
            'is_required' => ['sometimes', 'boolean'],
            'visible_to_guardian' => ['sometimes', 'boolean'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return ApiEnvelope::created(app(AdmissionFieldService::class)->create($request->user(), $data));
    }

    private function field(Request $request, int $id): AdmissionFormField
    {
        $field = AdmissionFormField::where('organization_id', $request->user()->organization_id)->find($id);
        if (! $field) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'admission_field', 'module' => 'M11']);
        }

        return $field;
    }

    public function updateField(Request $request, int $id): JsonResponse
    {
        $this->manage($request);
        $field = $this->field($request, $id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'kind' => ['sometimes', Rule::in(AdmissionFormField::KINDS)],
            'is_required' => ['sometimes', 'boolean'],
            'visible_to_guardian' => ['sometimes', 'boolean'],
            'branch_id' => ['sometimes', 'nullable', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        return ApiEnvelope::item(app(AdmissionFieldService::class)->update($request->user(), $field, $data));
    }

    public function destroyField(Request $request, int $id): JsonResponse
    {
        $this->manage($request);
        app(AdmissionFieldService::class)->delete($request->user(), $this->field($request, $id));

        return ApiEnvelope::ok();
    }

    /* ---------------- الاستيراد ---------------- */

    private function import(Request $request, int $id): DataImport
    {
        $import = DataImport::where('organization_id', $request->user()->organization_id)->find($id);
        if (! $import) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'data_import', 'module' => 'M11']);
        }
        $this->assertImport($request, $import->entity);

        return $import;
    }

    private function assertImport(Request $request, string $entity): void
    {
        if (! app(DataImportService::class)->canImport($request->user(), $entity)) {
            [$module, $level] = app(DataImportService::class)->permissionFor($entity);
            throw ApiException::forbidden(ErrorCode::NO_MODULE_PERMISSION, [
                'reason' => ErrorCode::NO_MODULE_PERMISSION,
                'module' => 'M11',
                'required_permission' => ['m11.settings.manage', PermissionScopeService::permissionKey($module, $level)],
            ]);
        }
    }

    private function importPayload(DataImport $import): array
    {
        return $import->makeHidden(['rows'])->toArray();
    }

    /** POST /settings/imports (multipart: entity, file) */
    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'entity' => ['required', Rule::in(DataImport::ENTITIES)],
            'file' => ['required', 'file', 'max:5120'],
        ]);
        $this->assertImport($request, $data['entity']);

        $import = app(DataImportService::class)->upload($request->user(), $data['entity'], $request->file('file'));

        return ApiEnvelope::created($this->importPayload($import));
    }

    public function showImport(Request $request, int $id): JsonResponse
    {
        return ApiEnvelope::item($this->importPayload($this->import($request, $id)));
    }

    public function remap(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);
        $request->validate(['mapping' => ['required', 'array']]);

        return ApiEnvelope::item($this->importPayload(app(DataImportService::class)->remap($request->user(), $import, $request->input('mapping'))));
    }

    public function commit(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);

        return ApiEnvelope::item($this->importPayload(app(DataImportService::class)->commit($request->user(), $import)));
    }

    public function discard(Request $request, int $id): JsonResponse
    {
        $import = $this->import($request, $id);

        return ApiEnvelope::item($this->importPayload(app(DataImportService::class)->discard($request->user(), $import)));
    }

    /* ---------------- طلبات البيانات ---------------- */

    public function dataRequests(Request $request): JsonResponse
    {
        $this->manage($request);
        $allowed = StructureService::allowedBranchIds($request->user());

        $rows = DataRequest::where('organization_id', $request->user()->organization_id)
            ->where(fn ($q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $allowed))
            ->latest('id')->limit(100)->get();

        return ApiEnvelope::collection($rows);
    }

    public function storeDataRequest(Request $request): JsonResponse
    {
        $this->manage($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(DataRequest::TYPES)],
            'opportunity_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return ApiEnvelope::created(app(DataRequestService::class)->create($request->user(), $data));
    }

    public function reviewDataRequest(Request $request, int $id): JsonResponse
    {
        $this->manage($request);
        $row = DataRequest::where('organization_id', $request->user()->organization_id)->find($id);
        if (! $row) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, ['resource' => 'data_request', 'module' => 'M11']);
        }
        $data = $request->validate([
            'action' => ['required', Rule::in(['approve', 'reject', 'resolve'])],
            'review_note' => ['required', 'string', 'max:2000'],
        ]);

        return ApiEnvelope::item(app(DataRequestService::class)->review($request->user(), $row, $data['action'], $data['review_note']));
    }

    /** GET /settings/integrations */
    public function integrations(Request $request): JsonResponse
    {
        return ApiEnvelope::collection(app(IntegrationStatusService::class)->all($request->user()->organization));
    }
}
