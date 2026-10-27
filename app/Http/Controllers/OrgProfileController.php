<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\OrganizationCredential;
use App\Models\OrganizationFacility;
use App\Models\OrganizationFollower;
use App\Models\OrganizationMedia;
use App\Models\OrganizationProgram;
use App\Models\OrganizationPublishLog;
use App\Models\OrganizationReview;
use App\Services\AuditLogService;
use App\Services\OrgInsightService;
use App\Services\OrgProfileService;
use App\Services\OrgService;
use App\Services\OrgVersionService;
use App\Services\PermissionScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * M06 — إجراءات ملف المؤسسة الجديدة (لوحة التصميم ص 28–37).
 *
 * كل إجراء: (1) السجل من مؤسسة المستخدم، (2) m06.record للكتابة (الشاشة وحدها لا تكفي)،
 * m06.export للتصدير، m06.publish (أو المدير العام) لقرار المراجعة، (3) نطاق الفروع في الخدمة،
 * (4) القاعدة في الخدمة وخرقها يعود بالخطأ إلى الشاشة نفسها.
 */
class OrgProfileController extends Controller
{
    public function __construct(
        private OrgProfileService $profile,
        private OrgVersionService $versions,
    ) {}

    /* ------------------------------------------------------------------ */
    /* البوابة                                                              */
    /* ------------------------------------------------------------------ */

    private function gate(Request $request, $record = null, string $level = 'record'): ?Response
    {
        $user = $request->user();

        if ($record !== null && (int) $record->organization_id !== (int) $user->organization_id) {
            return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.record', 'record' => true], 403);
        }

        if (! PermissionScopeService::can($user, 'M06', $level)) {
            return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => PermissionScopeService::permissionKey('M06', $level)], 403);
        }

        return null;
    }

    public static function canApprove($user): bool
    {
        return $user->isSuperAdmin() || PermissionScopeService::canKey($user, 'm06.publish');
    }

    private function attempt(callable $action, string $message, string $bag = 'm06'): RedirectResponse|Response
    {
        try {
            $action();
        } catch (ValidationException $e) {
            if ($e instanceof \App\Exceptions\DomainRuleViolation && $e->httpStatus === 403) {
                return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.record', 'record' => true, 'outOfScope' => true], 403);
            }

            return back()->withErrors($e->errors(), $bag)->withInput()
                ->with('sf_toast', ['type' => 'error', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return back()->with('sf_toast', ['type' => 'success', 'message' => $message]);
    }

    /* ------------------------------------------------------------------ */
    /* البيانات الأساسية (S02)                                               */
    /* ------------------------------------------------------------------ */

    public function updateBasics(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }

        $data = $request->validateWithBag('m06', [
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'display_languages' => ['required', Rule::in(config('m06.display_languages'))],
            'about' => ['nullable', 'string', 'max:4000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'about_en' => ['nullable', 'string', 'max:4000'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:120'],
            'website' => ['nullable', 'string', 'max:160'],
            'social_links' => ['nullable', 'array', 'max:6'],
            'social_links.*' => ['nullable', 'url', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'original' => ['nullable', 'string', 'max:20000'],
        ]);

        $original = json_decode(base64_decode((string) ($data['original'] ?? ''), true) ?: 'null', true);
        unset($data['original']);
        $data['social_links'] = $data['social_links'] ?? [];

        $org = Organization::findOrFail($request->user()->organization_id);
        if (is_array($original) && ($conflicts = $this->profile->conflicts($org, $data, $original)) !== []) {
            return back()->withInput()->with('m06_conflict', $conflicts);
        }

        return $this->attempt(fn () => $this->profile->updateBasics($request->user(), $data, is_array($original) ? $original : null), __('m06.basics.saved'));
    }

    public function uploadLogo(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06', [
            'logo' => ['required', 'file', 'mimes:'.implode(',', config('m06.media.logo_mimes')), 'max:'.(int) config('m06.media.max_image_kb')],
        ]);

        return $this->attempt(fn () => $this->profile->setLogo($request->user(), $data['logo']), __('m06.basics.logo_saved'));
    }

    public function storeCredential(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_credential', [
            'title' => ['required', 'string', 'max:160'],
            'issuer' => ['nullable', 'string', 'max:160'],
            'expires_at' => ['nullable', 'date'],
            'proof_url' => ['nullable', 'url', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->profile->addCredential($request->user(), $data), __('m06.credentials.added'));
    }

    public function destroyCredential(Request $request, OrganizationCredential $credential): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $credential)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->profile->removeCredential($request->user(), $credential), __('m06.credentials.removed'));
    }

    /* ------------------------------------------------------------------ */
    /* الفروع (S03)                                                         */
    /* ------------------------------------------------------------------ */

    public function updateBranchPublic(Request $request, Branch $branch): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $branch)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_branch_'.$branch->id, [
            'public_description' => ['nullable', 'string', 'max:2000'],
            'public_description_en' => ['nullable', 'string', 'max:2000'],
            'reception_hours' => ['nullable', 'string', 'max:160'],
            'cover_media_id' => ['nullable', 'integer'],
        ]);

        return $this->attempt(fn () => $this->profile->updateBranchPublic($request->user(), $branch, $data), __('m06.branches.saved'), 'm06_branch_'.$branch->id);
    }

    /* ------------------------------------------------------------------ */
    /* البرامج (S04)                                                        */
    /* ------------------------------------------------------------------ */

    public static function programRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'stage' => ['required', Rule::in(OrgService::stages())],
            'curriculum' => ['nullable', 'string', 'max:120'],
            'languages' => ['nullable', 'string', 'max:120'],
            'admission_status' => ['required', Rule::in(array_keys(config('m06.admission_statuses')))],
            // ثلاث حالات: '0'|'1' قيمة؛ غياب الحقل = null (لم يُنشر) — §6.2:
            // كلُّ ما يسقط من الاشتقاق يُكتب مصدرُه، والمجهول لا يُصنَّع.
            'online_application_enabled' => ['nullable', Rule::in([0, 1, '0', '1', true, false])],
            'grades' => ['nullable', 'string', 'max:500'],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
            'description' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function updateProgram(Request $request, OrganizationProgram $program): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $program)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_program_'.$program->id, self::programRules());
        $data['branch_ids'] = $data['branch_ids'] ?? [];
        $data['is_active'] = $request->boolean('is_active');
        // ثلاث حالات: غياب الحقل في الطلب = سحب النشر (null)؛ صفحة الويب تُرسل الصفحة كاملة.
        $data['online_application_enabled'] = $request->exists('online_application_enabled')
            ? $request->boolean('online_application_enabled')
            : null;

        return $this->attempt(fn () => $this->profile->saveProgram($request->user(), $program, $data), __('m06.programs.saved'), 'm06_program_'.$program->id);
    }

    public function moveProgram(Request $request, OrganizationProgram $program): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $program)) {
            return $deny;
        }
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        return $this->attempt(fn () => $this->profile->moveProgram($request->user(), $program, $data['direction']), __('m06.programs.moved'));
    }

    public function updateAdmissionPolicy(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_policy', ['admission_policy' => ['nullable', 'string', 'max:4000']]);

        return $this->attempt(fn () => $this->profile->updateAdmissionPolicy($request->user(), $data['admission_policy'] ?? null), __('m06.programs.policy_saved'), 'm06_policy');
    }

    /* ------------------------------------------------------------------ */
    /* المرافق والخدمات (S05)                                                */
    /* ------------------------------------------------------------------ */

    public static function facilityRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::in(config('m06.facility_kinds'))],
            'type' => ['required', Rule::in(array_keys(OrgService::serviceTypes()))],
            'branch_ids' => ['nullable', 'array'],
            'branch_ids.*' => ['integer'],
            'status' => ['required', Rule::in(['active', 'maintenance', 'unavailable'])],
            'status_note' => ['nullable', 'string', 'max:80'],
            'capacity' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function updateFacility(Request $request, OrganizationFacility $facility): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $facility)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_facility_'.$facility->id, self::facilityRules());
        $data['branch_ids'] = $data['branch_ids'] ?? [];

        return $this->attempt(fn () => $this->profile->saveFacility($request->user(), $facility, $data), __('m06.services.saved'), 'm06_facility_'.$facility->id);
    }

    /* ------------------------------------------------------------------ */
    /* الوسائط (S06)                                                        */
    /* ------------------------------------------------------------------ */

    public static function mediaFileRule(): array
    {
        $mimes = [...config('m06.media.image_mimes'), ...config('m06.media.video_mimes')];

        return ['required', 'file', 'mimes:'.implode(',', $mimes), 'max:'.(int) config('m06.media.max_video_kb'),
            function ($attr, $file, $fail) {
                if ($file instanceof \Illuminate\Http\UploadedFile && OrgProfileService::mediaTypeFor($file) === 'photo'
                    && $file->getSize() / 1024 > (int) config('m06.media.max_image_kb')) {
                    $fail(__('m06.media.too_large'));
                }
            }];
    }

    public function uploadMedia(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_upload', [
            'file' => self::mediaFileRule(),
            'title' => ['nullable', 'string', 'max:160'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->profile->uploadMedia($request->user(), $data['file'], $data), __('m06.media.uploaded'), 'm06_upload');
    }

    public function replaceMedia(Request $request, OrganizationMedia $media): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $media)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_media_'.$media->id, ['file' => self::mediaFileRule()]);

        return $this->attempt(fn () => $this->profile->replaceMedia($request->user(), $media, $data['file']), __('m06.media.replaced'), 'm06_media_'.$media->id);
    }

    public function updateMedia(Request $request, OrganizationMedia $media): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $media)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_media_'.$media->id, [
            'title' => ['nullable', 'string', 'max:160'],
            'alt_text' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(fn () => $this->profile->updateMediaMeta($request->user(), $media, $data), __('m06.media.updated'), 'm06_media_'.$media->id);
    }

    public function setCover(Request $request, OrganizationMedia $media): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $media)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->profile->setCover($request->user(), $media), __('m06.media.cover_set'));
    }

    public function moveMedia(Request $request, OrganizationMedia $media): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $media)) {
            return $deny;
        }
        $data = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]]);

        return $this->attempt(fn () => $this->profile->moveMedia($request->user(), $media, $data['direction']), __('m06.media.moved'));
    }

    /* ------------------------------------------------------------------ */
    /* المراجعات (S08)                                                      */
    /* ------------------------------------------------------------------ */

    public function replyReview(Request $request, OrganizationReview $review): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $review)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_review_'.$review->id, ['reply' => ['required', 'string', 'max:2000']]);

        return $this->attempt(fn () => $this->profile->replyReview($request->user(), $review, $data['reply']), __('m06.reviews.replied'), 'm06_review_'.$review->id);
    }

    public function flagReview(Request $request, OrganizationReview $review): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $review)) {
            return $deny;
        }
        $data = $request->validateWithBag('m06_flag_'.$review->id, ['reason' => ['required', 'string', 'max:1000']]);

        return $this->attempt(fn () => $this->profile->flagReview($request->user(), $review, $data['reason']), __('m06.reviews.flagged'), 'm06_flag_'.$review->id);
    }

    public function exportReviews(Request $request): Response
    {
        if ($deny = $this->gate($request, null, 'export')) {
            return $deny;
        }
        $user = $request->user();
        $scope = OrgInsightService::scopeIds($user);
        $reviews = OrganizationReview::with('branch:id,name')->where('organization_id', $user->organization_id)
            ->when($scope !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $scope)->orWhereNull('branch_id')))
            ->latest('id')->get();

        app(AuditLogService::class)->log('org.reviews_exported', 'M06', null, null, null, ['count' => $reviews->count()], $user->id, $user->organization_id);

        // لا يُصدَّر اسم صاحب المراجعة: ما يُعرض عنه يتبع سياسة المنصة.
        return $this->csv('reviews', ['date', 'branch', 'rating', 'comment', 'reply', 'flagged'], $reviews->map(fn ($r) => [
            $r->created_at?->format('Y-m-d'), $r->branch?->name, $r->rating, $r->comment, $r->reply_text, $r->flagged_at ? __('m06.yes') : __('m06.no'),
        ]));
    }

    /* ------------------------------------------------------------------ */
    /* المتابعون (S09) — تصدير مجمع فقط                                        */
    /* ------------------------------------------------------------------ */

    public function exportFollowers(Request $request): Response
    {
        if ($deny = $this->gate($request, null, 'export')) {
            return $deny;
        }
        $user = $request->user();
        $org = Organization::findOrFail($user->organization_id);
        $insights = app(OrgInsightService::class)->followerInsights($org, $user);

        app(AuditLogService::class)->log('org.followers_exported', 'M06', null, null, null, ['aggregated' => true], $user->id, $user->organization_id);

        $rows = collect($insights['series'])->map(fn ($p) => [__('m06.followers.export_month'), $p['month']->format('Y-m'), $p['count']])
            ->concat($insights['stages']->map(fn ($s) => [__('m06.followers.export_stage'), __('messages.org.stages.'.$s['stage']), $s['percent'].'%']))
            ->concat($insights['branches']->map(fn ($b) => [__('m06.followers.export_branch'), $b['name'], $b['percent'].'%']));

        return $this->csv('followers', ['metric', 'key', 'value'], $rows);
    }

    /* ------------------------------------------------------------------ */
    /* مسار المراجعة والإصدارات (S07/S10)                                     */
    /* ------------------------------------------------------------------ */

    public function withdrawReview(Request $request): RedirectResponse|Response
    {
        if ($deny = $this->gate($request)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->versions->withdrawReview($request->user(), null), __('m06.publish.withdrawn'));
    }

    public function returnReview(Request $request): RedirectResponse|Response
    {
        if (! self::canApprove($request->user())) {
            return response()->view('errors.permission', ['module' => 'M06', 'requiredPermission' => 'm06.publish'], 403);
        }
        $data = $request->validateWithBag('m06_return', ['reason' => ['required', 'string', 'max:1000']]);

        return $this->attempt(fn () => $this->versions->returnForChanges($request->user(), $data['reason']), __('m06.publish.returned'), 'm06_return');
    }

    public function restoreVersion(Request $request, OrganizationPublishLog $log): RedirectResponse|Response
    {
        if ($deny = $this->gate($request, $log)) {
            return $deny;
        }

        return $this->attempt(fn () => $this->versions->restore($request->user(), $log), __('m06.versions.restored', ['rev' => $log->rev]));
    }

    public function exportVersions(Request $request): Response
    {
        if ($deny = $this->gate($request, null, 'export')) {
            return $deny;
        }
        $user = $request->user();
        $logs = OrganizationPublishLog::with('author:id,name')->where('organization_id', $user->organization_id)->latest('id')->get();

        app(AuditLogService::class)->log('org.versions_exported', 'M06', null, null, null, ['count' => $logs->count()], $user->id, $user->organization_id);

        return $this->csv('versions', ['rev', 'action', 'changes', 'note', 'by', 'at'], $logs->map(fn ($l) => [
            $l->rev, $l->action_label, $l->changes_summary, $l->note, $l->author?->name, $l->created_at?->format('Y-m-d H:i'),
        ]));
    }

    /* ------------------------------------------------------------------ */

    private function csv(string $name, array $columns, $rows): Response
    {
        return response()->streamDownload(function () use ($columns, $rows, $name) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map(fn ($c) => __("m06.export.{$name}.{$c}"), $columns));
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "organization-{$name}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
