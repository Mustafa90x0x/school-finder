<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Exceptions\ErrorCode;
use App\Http\Api\ApiEnvelope;
use App\Http\Resources\AuditLogResource;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Invoice;
use App\Models\MessageTemplate;
use App\Models\Opportunity;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * سجل النشاط — V1/GET /activity و /activity/{entityType}/{entityId}.
 *
 * هذا تحقّق من وجود سجل تدقيق بلا واجهة، فمصدر الحقيقة فيه
 * (M09 تبويب audit) كان يقف عند 200 سجل في طلب واحد غير قابل
 * للترقيم ولا للبحث بالمعرّف: لا صفحة ثانية، ولا «ماذا حدث لهذا
 * العميل؟» — وهو السؤال الأهم عند فتح سجل.
 *
 * ليس موديولاً ولا تحت `api.module:*`:
 *
 * 1) المسار تحت أي وحدة سيُعطيه `api.module` صلاحية الشاشة
 *    وحدها (m08.screen مثلاً)، وهي صلاحية تشغيل لا قراءة سجل
 *    تدقيق. سجل النشاط يقرأ ما كتبته وحدات أخرى، فصلاحيته
 *    `m09.audit.view` لا أرقام شاشات الوحدات.
 * 2) العميل يقرأ سجل معرّف من وحدة قد لا يملك المستخدم شاشتها
 *    أصلاً (مدير بلا `m08.screen` يقرأ تقرير تسويق لعميل واحد
 *    أُضيف له). ربط القراءة بوحدة السجل يجعل من يتابع عميلاً
 *    محظوراً عليه ذلك.
 *
 * لذلك المسار تحت group's token لا تحت module، والصلاحية
 * تُفحص بـ assertKey هنا. الطلب مقيد بـ organization_id دائماً.
 */
class ActivityController extends ApiController
{
    /**
     * الكيانات التي يقبلها الخط الزمني، ومفتاح كلٍّ منها في المسار.
     *
     * `entity_type` في الجدول نصّ حرّ يكتبه كل موديول، فلا يقرأ
     * المسار به أبداً: تمرير `App\Models\User` كمعرّف يجعل
     * `resolve()` يبحث في أي جدول باسم حرّ من العميل. القائمة
     * هنا هي الحدّ، وكل مُدخل لها يُترجَم لصنف محدّد قبل
     * البناء — فمفتاح خاطئ أو صنف غير مُدرج 404 لا بحثاً.
     *
     * لا كل موديلات النظام مُدرجة، ولا يجب أن تكون: السجل الذي
     * لا خط زمني له يُقرأ من تبويب audit. المُدرج هنا ما يملك
     * تاريخاً يقرؤه المستخدم: تتبّعه بلغته لا بمعرّفه.
     *
     * `branch_id` ليس في كل هذه الجداول، وcheckRecord يفحصه
     * فقط إن وُجد — فمن بلا فرع ليس خارج نطاق أي فرع.
     */
    private const TIMELINE_ENTITIES = [
        'opportunities' => Opportunity::class,
        'applications' => Application::class,
        'visits' => Visit::class,
        'users' => User::class,
        'message_templates' => MessageTemplate::class,
        'invoices' => Invoice::class,
        'subscriptions' => Subscription::class,
    ];

    /**
     * GET /activity
     *
     * قائمة مرقّمة بخلاف تبويب `audit`: هذا يجيب على «ماذا حدث
     * لكل سجل؟» بعدّاد وتاريخ، فبلا ترقيم تتكرّر الصفحة الأولى
     * على الدوالّ نفسها.
     *
     * بلا `branch_id` في audit_logs فالتصفية بالفرع غير ممكنة
     * على مستوى الصف — تُصفّى الفروع على مستوى الكيان في
     * الخط الزمني، وهذه القائمة مؤسسة فقط.
     */
    public function index(Request $request): JsonResponse
    {
        $this->assertKey($request, 'm09.audit.view', 'M09');

        $request->validate([
            'action' => ['sometimes', 'nullable', 'string', 'max:120'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = $this->orgScopedQuery($request, AuditLog::class);

        /*
         * `filterIn` لا `Rule::in` في `validate`: الأول يُخرج
         * `invalid_filter` على قيمة خارج المجموعة، والثاني يُخرج
         * `invalid_reference` لأنه يقرأها كمرجع غير موجود.
         * السجل ليس مرجعاً في جدول — اسم حدث مكتوب نصّاً — فالكود
         * الأول هو الدقيق، وهو الكود نفسه لبقية الموديولات.
         */
        if ($request->filled('module')) {
            $query->where('module', $this->filterIn($request, 'module', array_keys(config('schoolfinder.modules'))));
        }

        if ($request->filled('action')) {
            $query->where('action', $request->query('action'));
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->date('from')->startOfDay());
        }

        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->date('to')->endOfDay());
        }

        $query = $this->applySearch($request, $query, ['action', 'entity_type', 'entity_id']);

        $paginator = $this->paginateQuery(
            $request,
            $this->applySort($request, $query, ['created_at', 'action', 'module'], 'created_at'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            AuditLogResource::collection($paginator),
            ['scope' => 'organization'],
        );
    }

    /**
     * GET /activity/{entityType}/{entityId}
     *
     * الخط الزمني لسجل بعينه، مرتّباً زمنياً تصاعدياً هنا خلافاً
     * للقائمة: القارئ يمرّر على الزمن ولا يريد «أحدث في الأسفل» بعد
     * 500 صف.
     *
     * فحص النطاق مرّتين لا مرّة: مرة على الكيان نفسه (هل هو لي؟)
     * ومرة على سجلاته (هل كلها داخل المؤسسة؟). الثاني ليس زائداً
     * — `organization_id` في audit_logs يُكتب من الجلسة، فسلّم
     * قديم أو صفّ تُرك بلا مؤسّسة يُعيد سجلات غير مرئية.
     */
    public function timeline(Request $request, string $entityType, string $entityId): JsonResponse
    {
        $this->assertKey($request, 'm09.audit.view', 'M09');

        $modelClass = self::TIMELINE_ENTITIES[$entityType] ?? null;

        if ($modelClass === null) {
            throw ApiException::notFound(ErrorCode::NOT_FOUND, [
                'resource' => 'entity',
                'module' => 'M09',
            ]);
        }

        $record = $modelClass::find($entityId);

        $this->authorizeRecord($request, $record, 'M09', 'entity');

        $morphClass = $record->getMorphClass();

        $paginator = $this->paginateQuery(
            $request,
            AuditLog::query()
                ->where('organization_id', $this->organizationId($request))
                ->where('entity_type', $morphClass)
                ->where('entity_id', (string) $record->getKey())
                ->with('user:id,name,email')
                ->orderBy('created_at')
                ->orderBy('id'),
        );

        return ApiEnvelope::paginated(
            $paginator,
            AuditLogResource::collection($paginator),
            [
                'entity' => [
                    'type' => $entityType,
                    'morph_type' => $morphClass,
                    'id' => (int) $record->getKey(),
                ],
            ],
        );
    }
}