<?php

namespace App\OpenApi;

use App\Exceptions\ErrorCode;
use App\Services\PermissionScopeService;
use App\Support\ModuleCatalog;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/**
 * بناء مستند OpenAPI من التطبيق نفسه.
 *
 * المصادر الثلاثة، ودرجة الثقة عند كل منها:
 *
 *   1. الموجّه (Router) — موثوق تماماً: المسار والفعليّة ووسائط
 *      المسار والصلاحيات تُقرأ من السجلّ، فيستطيع المستند أن يوثّق
 *      ما هو مسجّل فعلاً. إعادة تسمية مسار تكسر البناء.
 *   2. قواعد `validate()` — مستخرَجة بالمحلّل من المصدر نفسه.
 *   3. مخططات النماذج — مستنتَجة من أعمدة الجدول و`casts`
 *      والعلاقات.
 *
 * والغلاف والأخطاء من `ApiEnvelope` و`ErrorCode` نفسهما، فالكود
 * الذي يردّ فعلاً هو الذي يوصف الردّ.
 */
final class SpecBuilder
{
    /** @var array<int, string> */
    private const HTTP_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

        /** وسم موحّد لمسارات المصادقة. */
    private const AUTH_TAG = 'المصادقة';

    /**
     * مسارات مفتاح صلاحيتها أدقّ من بوابة المجموعة.
     *
     * البوابة على مستوى المجموعة تعطي `m{nn}.screen`، والتحقّق الأدقّ
     * (ssertLevel(..., 'document')) يجري داخل المتحكم فيراه
     * الموجّه ولا يراه. هذه الخريطة تصرّح بالفرق، وتبقى تحت عقد
     * `--check`: إضافة مسار بمفتاح أدقّ بلا سطر هنا تعني مستنداً
     * يوثّق صلاحية أخفّ من الفعلية.
     *
     * @var array<string, string>
     */
    /**
     * مسارات تحت وسم وحدة لا ببوابتها.
     *
     * `activity` بلا `api.module` عمداً (انظر ActivityController):
     * قراءته م09.audit.view لا صلاحية شاشة أي وحدة، وصلاحية
     * الشاشة تُشتق من الوحدة فتجعل الوثيقة تكذب. الوسم هنا
     * يجعل المستند ينسبه إلى M09 فيظهر alongside تبويب
     * التدقيق لا تحت «المصادقة».
     *
     * @var array<string, string>
     */
    private const ROUTE_MODULES = [
        'api.v1.activity.index' => 'M09',
        'api.v1.activity.timeline' => 'M09',
    ];

    private const ROUTE_PERMISSIONS = [
        // كتابة الملف تحتاج m04.document: من يقرأ القائمة لا يرفع.
        'api.v1.applications.documents.file.store' => 'm04.document',
        'api.v1.applications.documents.file.url' => 'm04.document',
        'api.v1.applications.documents.file.destroy' => 'm04.document',

        // سجل النشاط يقرأ سجلات بقية الوحدات، فمفتاحه m09.audit.view
        // لا m09.screen: الفحص يجري بـ assertKey في المتحكم.
        'api.v1.activity.index' => 'm09.audit.view',
        'api.v1.activity.timeline' => 'm09.audit.view',

        // M05 (لوحة التصميم ص 26–27): الاعتماد المالي بمفتاح صريح يُفحص بـ assertKey.
        'api.v1.seats.fee_schedules.approve' => 'm05.finance.manage',
        'api.v1.seats.fee_schedules.publish' => 'm05.finance.manage',
        'api.v1.seats.discounts.approve' => 'm05.finance.manage',
        'api.v1.seats.discounts.link' => 'm05.finance.manage',
        'api.v1.seats.discounts.resolve' => 'm05.finance.manage',
    ];

    /**
     * مسرد الأفعال بالعربية.
     *
     * fallback: الترجمة الآلية باسم المنهج (updateStatus ⇒ "Update
     * status") صحيحة لكنها ضعيفة. المسرد هنا يجعل الوصف مقروءاً
     * لموثّق عربي دون أن يُترجم آلياً إلى نصّ رديء.
     *
     * @var array<string, string>
     */
    private const SUMMARY_GLOSSARY = [
        'index' => 'قائمة',
        'show' => 'تفاصيل',
        'store' => 'إنشاء',
        'update' => 'تعديل',
        'destroy' => 'حذف',
        'filters' => 'مرشّحات وقوائم اختيار',
        'showBranch' => 'تفاصيل فرع',
        'storeBranch' => 'إنشاء فرع',
        'updateBranch' => 'تعديل فرع',
        'showProgram' => 'تفاصيل برنامج',
        'storeProgram' => 'إنشاء برنامج',
        'updateProgram' => 'تعديل برنامج',
        'showFacility' => 'تفاصيل مرفق',
        'storeFacility' => 'إنشاء مرفق',
        'updateFacility' => 'تعديل مرفق',
        'showMedia' => 'تفاصيل وسيط',
        'storeMedia' => 'إضافة وسيط',
        'destroyMedia' => 'حذف وسيط',
        'showReview' => 'تفاصيل مراجعة',
        'storeReview' => 'إضافة مراجعة',
        'updateReviewStatus' => 'تعديل حالة مراجعة',
        'showFollower' => 'تفاصيل متابع',
        'storeFollower' => 'إضافة متابع',
        'destroyFollower' => 'حذف متابع',
        'publish' => 'نشر الملف',
        'unpublish' => 'إلغاء النشر',
        'showPublishLog' => 'سجل النشر',
        'status' => 'تغيير الحالة',
        'complete' => 'إكمال',
        'cancel' => 'إلغاء',
        'inquiries' => 'مراسلات',
        'storeInquiry' => 'تسجيل مراسلة',
        'showDecision' => 'القرار الحالي',
        'decision' => 'تسجيل قرار',
        'storeInterview' => 'جدولة مقابلة',
        'updateDocument' => 'تحديث حالة مستند',
        'storeCapacity' => 'تسجيل سعة',
        'updateCapacity' => 'تعديل سعة',
        'storeFee' => 'تسجيل رسم',
        'register' => 'تسجيل مقعد',
        'showChannel' => 'تفاصيل قناة',
        'toggleChannel' => 'تفعيل أو تعطيل قناة',
        'showTemplate' => 'تفاصيل قالب',
        'storeTemplate' => 'إنشاء قالب',
        'approveTemplate' => 'اعتماد قالب',
        'showDelivery' => 'تفاصيل تسليم',
        'updateDeliveryStatus' => 'تحديث حالة تسليم',
        'send' => 'إرسال رسالة',
        'storeMember' => 'إضافة عضو',
        'updateMember' => 'تعديل عضو',
        'resetMemberPassword' => 'تعيين كلمة مرور عضو',
        'storeRole' => 'إنشاء دور',
        'updateRole' => 'تعديل دور',
        'syncRolePermissions' => 'استبدال صلاحيات دور',
        'destroyRole' => 'حذف دور',
        'storeScope' => 'إضافة نطاق وصول',
        'updateScope' => 'تعديل نطاق وصول',
        'destroyScope' => 'حذف نطاق وصول',
        'storePlan' => 'إنشاء خطة',
        'updatePlan' => 'تعديل خطة',
        'destroyPlan' => 'حذف خطة',
        'subscribe' => 'اشتراك في خطة',
        'updateInvoice' => 'تحديث حالة فاتورة',
        'storeMethod' => 'إضافة وسيلة دفع',
        'defaultMethod' => 'تعيين وسيلة افتراضية',
        'destroyMethod' => 'حذف وسيلة دفع',
        'attribute' => 'إسناد فرصة للحملة',
        'unattribute' => 'إلغاء الإسناد',
        'tabs' => 'تبويبات التقرير',
        'groups' => 'مجموعات الإعدادات',
        'readiness' => 'خطوات الجاهزية',
        'toggleReadiness' => 'تبديل خطوة جاهزية',
        'updateProfile' => 'تحديث ملف المؤسسة',
        'updateGroup' => 'استبدال مجموعة إعدادات',
        'capabilities' => 'الصلاحيات الممنوحة',
        'catalog' => 'كتالوج الموديولات',
        'branches' => 'فروع المستخدم',
        'sessions' => 'الجلسات الفعّالة',
        'revokeSession' => 'إبطال جلسة',
        'login' => 'تسجيل دخول',
        'refresh' => 'تمديد الرمز',
        'logout' => 'تسجيل خروج',
        'logoutAll' => 'إبطال كل الجلسات',
        'kpis' => 'المؤشرات',
        'kpisOnly' => 'المؤشرات وحدها',
        'me' => 'المستخدم الحالي',
    ];

    public function __construct(
        private readonly Router $router,
        private readonly RulesExtractor $rules,
        private readonly SchemaInferrer $schemas,
    ) {}

    /** @var array<string, mixed>|null */
    private ?array $built = null;

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        // التوليد يقرأ كل ملفات الترحيل والمتحكمات — بضع ثوانٍ.
        // في حزمة اختبارات تُبنى عشرة مواضع للمقارنة، فالتخزين المؤقت
        // يوفّر دقيقة كاملة بلا تغيير في النتيجة: البنية واحدة
        // والاختبار لا يقيس الزمن.
        return $this->built ??= $this->assemble();
    }

    /**
     * @return array<string, mixed>
     */
    private function assemble(): array
    {
        $operations = $this->operations();

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'School Finder — Institution Panel API',
                'version' => 'v1',
                'description' => $this->description(),
            ],
            'servers' => [
                ['url' => '/', 'description' => 'المضيف نفسه'],
            ],
            'tags' => $this->tags(),
            'security' => [
                ['bearerAuth' => []],
            ],
            'paths' => $this->groupByPath($operations),
            'components' => [
                'securitySchemes' => [
                    'bearerAuth' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'bearerFormat' => 'first-party token',
                        'description' => 'رمز الوصول من POST /api/v1/auth/login في ترويسة Authorization.',
                    ],
                ],
                'parameters' => $this->sharedParameters(),
                'responses' => $this->sharedResponses(),
                'schemas' => $this->componentSchemas(),
            ],
        ];
    }

    /**
     * كل عملية في المسارات تحت /api/v1.
     *
     * @return array<int, array<string, mixed>>
     */
    public function operations(): array
    {
        $out = [];

        foreach ($this->apiRoutes() as $route) {
            $name = $route->getName();

            if ($name === null) {
                // مسار بلا اسم خارج العقد: إبقاؤه بلا توثيق أفضل من
                // توثيقه باسم مخترع لا يشير إليه شيء.
                continue;
            }

            $action = $this->actionMethod($route);
            $controller = $this->actionController($route);

            if ($action === null || $controller === null) {
                continue;
            }

            $module = $this->moduleOf($route) ?? (self::ROUTE_MODULES[$name] ?? null);
            $secured = $this->requiresToken($route);
            $summary = $this->summary($name);

            foreach (self::HTTP_METHODS as $method) {
                if (! $this->hasMethod($route, $method)) {
                    continue;
                }

                $operation = [
                    'operationId' => $this->operationId($name),
                    'summary' => $summary,
                    'tags' => [$module !== null ? $this->tagName($module) : self::AUTH_TAG],
                    'parameters' => $this->pathParameters($route, $method),
                ];

                if ($module !== null) {
                    $finer = self::ROUTE_PERMISSIONS[$name] ?? null;

                    $operation['x-required-permission'] = $finer
                        ?? PermissionScopeService::permissionKey($module, 'screen');

                    if ($finer !== null) {
                        // وسم صريح: هذا المفتاح أدقّ من بوابة
                        // المجموعة، ومصدره خريطة لا الموجّه.
                        $operation['x-required-permission-finer'] = true;
                    }
                }

                $query = $this->querySchema($controller, $action, $method);

                if ($query !== []) {
                    $operation['parameters'] = array_merge(
                        $operation['parameters'],
                        $this->asQueryParameters($query),
                    );
                }

                if (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
                    $body = $this->requestBody($controller, $action);

                    if ($body !== null) {
                        $operation['requestBody'] = $body;
                        $operation['x-request-body-inferred'] = true;
                    } else {
                        // لا جسم مستنتَج لا يعني «لا جسم»: بعض المسارات
                        // تحقّق عبر دالة مساعدة (`$this->rules()`،
                        // `validateScope()`, `filterIn()`) لا عبر مصفوفة
                        // حرفية. الصمت هنا يوحي بمسار بلا مدخلات وهو
                        // أوسع من الحقيقة، فالغياب يُعلن صراحةً.
                        $operation['x-request-body-inferred'] = false;
                        $operation['description'] = $this->missingBodyNote($action);
                    }
                }

                $operation['responses'] = $this->responses($method, $secured, $module);

                $out[] = [
                    'path' => '/'.$route->uri(),
                    'method' => strtolower($method),
                    'operation' => $operation,
                    'security' => $secured ? [['bearerAuth' => []]] : [],
                ];
            }
        }

        usort($out, static fn ($a, $b) => [$a['path'], $b['method']] <=> [$b['path'], $a['method']]);

        return $out;
    }

    /**
     * @return \Illuminate\Support\Collection<int, RoutingRoute>
     */
    private function apiRoutes()
    {
        return collect($this->router->getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $r) => str_starts_with($r->uri(), 'api/v1/'))
            ->values();
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function groupByPath(array $operations): array
    {
        $paths = [];

        foreach ($operations as $entry) {
            $path = $entry['path'];
            $method = $entry['method'];

            $paths[$path][$method] = $entry['operation'] + ['security' => $entry['security']];
        }

        ksort($paths);

        return $paths;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function pathParameters(RoutingRoute $route, string $method): array
    {
        $out = [];

        foreach ($route->parameterNames() as $parameter) {
            $wheres = $route->wheres;
            $numeric = str_contains((string) ($wheres[$parameter] ?? ''), '\d');

            $out[] = [
                'name' => $parameter,
                'in' => 'path',
                'required' => true,
                'schema' => $numeric ? ['type' => 'integer'] : ['type' => 'string'],
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, mixed>>  $schema
     * @return array<int, array<string, mixed>>
     */
    private function asQueryParameters(array $schema): array
    {
        $out = [];

        foreach ($schema as $field => $definition) {
            $entry = [
                'name' => $field,
                'in' => 'query',
                'required' => ! ($definition['nullable'] ?? false),
                'schema' => $definition,
            ];

            unset($entry['schema']['nullable']);

            $out[] = $entry;
        }

        return $out;
    }

    /**
     * مخطط الاستعلام: من `validate()` إن وُجد، وإلا ترقيم الصفحات
     * القياسي لقوائم المجموعات.
     *
     * @return array<string, array<string, mixed>>
     */
    private function querySchema(string $controller, string $action, string $method): array
    {
        if ($method !== 'GET') {
            return [];
        }

        $rules = $this->rules->forMethod($controller, $action);

        if ($rules !== null) {
            return $rules;
        }

        // GET بلا validate() إمّا تفصيل سجل (لا معاملات) أو قائمة
        // بلا تصفية موصوفة. الترقيم يُضاف للقوائم فقط: وصف per_page
        // على مسار لا يصفّح مدّعً لا صحيح.
        return $action === 'index'
            ? self::sharedQueryParameters()
            : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestBody(string $controller, string $action): ?array
    {
        $rules = $this->rules->forMethod($controller, $action);

        if ($rules === null || $rules === []) {
            return null;
        }

        return [
            'required' => ! $this->allNullable($rules),
            'content' => [
                'application/json' => [
                    'schema' => [
                        'type' => 'object',
                        'properties' => $rules,
                    ],
                ],
            ],
        ];
    }

    /**
     * ملاحظة المسار الذي لا يحمل جسماً مستنتَجاً.
     *
     * التمييز بين «فعل بلا مدخلات» (إبطال جلسة، اعتماد قالب) و«تحقّق
     * عبر دالة لا يراها المحلّل» مهمّ: الأول لا يحتاج تنبيهاً، والثاني
     * نقصٌ في المولّد يُقرأ كـ«المولّد لم يستنتجه» لا كـ«لا مدخلات».
     */
    private function missingBodyNote(string $action): string
    {
        $bodyless = [
            'logout', 'logoutAll', 'approveTemplate', 'defaultMethod',
            'attribute', 'unattribute', 'destroy', 'toggleReadiness',
        ];

        if (in_array($action, $bodyless, true)) {
            return 'فعل بلا جسم: الحالة نتيجة الفعل نفسه لا مدخلات.';
        }

        return 'لم يُستنتج جسم الطلب: التحقّق في هذا المسار يمرّ عبر دالة '
            .'مساعدة لا عبر مصفوفة `validate()` حرفية. الحقول ليست موصوفة هنا.';
    }

    /**
     * @param  array<string, array<string, mixed>>  $rules
     */
    private function allNullable(array $rules): bool
    {
        foreach ($rules as $definition) {
            if (! ($definition['nullable'] ?? false)) {
                return false;
            }
        }

        return $rules !== [];
    }

    /**
     * @return array<string, mixed>
     */
    private function responses(string $method, bool $secured, ?string $module): array
    {
        $ok = $method === 'POST' ? '201' : '200';

        $responses = [
            $ok => [
                'description' => $method === 'POST' ? 'أُنشئ المورد.' : 'نجاح.',
                'content' => [
                    'application/json' => [
                        'schema' => ['$ref' => '#/components/schemas/Envelope'],
                    ],
                ],
            ],
        ];

        if ($secured) {
            $responses['401'] = ['$ref' => '#/components/responses/Unauthenticated'];
        }

        if ($module !== null) {
            $responses['403'] = ['$ref' => '#/components/responses/Forbidden'];
        }

        $responses['422'] = ['$ref' => '#/components/responses/ValidationFailed'];

        if ($method !== 'GET') {
            $responses['404'] = ['$ref' => '#/components/responses/NotFound'];
        }

        $responses['429'] = ['$ref' => '#/components/responses/RateLimited'];
        $responses['500'] = ['$ref' => '#/components/responses/ServerError'];

        return $responses;
    }

    /**
     * @return array<string, mixed>
     */
    private function componentSchemas(): array
    {
        $schemas = [
            'Envelope' => [
                'type' => 'object',
                'description' => 'غلاف الاستجابة الموحّد، كل نقطة نهاية بلا استثناء.',
                'required' => ['data'],
                'properties' => [
                    'data' => ['description' => 'جسم المورد أو القائمة. null في الأخطاء.'],
                    'meta' => [
                        'type' => ['object', 'null'],
                        'description' => 'الترقيم، والعدادات، وما طُبِّق من تصفية.',
                    ],
                    'errors' => [
                        'type' => 'array',
                        'description' => 'قائمة أخطاء — لا يتكرر المفتاح `errors` مع `data`.',
                        'items' => ['$ref' => '#/components/schemas/ErrorItem'],
                    ],
                ],
            ],
            'ErrorItem' => [
                'type' => 'object',
                'required' => ['code', 'messages'],
                'properties' => [
                    'code' => [
                        'type' => 'string',
                        'enum' => $this->errorCodes(),
                        'description' => 'كود ثابت آلي. لا تُحلَّل النصوص العربية.',
                    ],
                    'field' => ['type' => ['string', 'null']],
                    'messages' => [
                        'type' => 'array',
                        'items' => ['type' => 'string'],
                        'description' => 'للعرض. الاعتماد على `code` لا عليها.',
                    ],
                ],
            ],
            'Pagination' => [
                'type' => 'object',
                'description' => 'meta.pagination لكل قائمة مُصفّحة.',
                'properties' => [
                    'current_page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'],
                    'total' => ['type' => 'integer'],
                    'last_page' => ['type' => 'integer'],
                    'from' => ['type' => ['integer', 'null']],
                    'to' => ['type' => ['integer', 'null']],
                    'has_more' => ['type' => 'boolean'],
                ],
            ],
            'TokenPair' => [
                'type' => 'object',
                'properties' => [
                    'token_type' => ['type' => 'string', 'const' => 'Bearer'],
                    'access_token' => ['type' => 'string'],
                    'refresh_token' => [
                        'type' => 'string',
                        'description' => 'يدور مرة واحدة: كل تمديد يُبطل القديم.',
                    ],
                    'expires_in' => ['type' => 'integer'],
                    'refresh_expires_in' => ['type' => 'integer'],
                ],
            ],
        ];

        return array_merge($schemas, $this->modelSchemas());
    }

    /**
     * مخططات الكيانات المستخرجة من الأعمدة و`casts` والعلاقات.
     *
     * @return array<string, array<string, mixed>>
     */
    private function modelSchemas(): array
    {
        $out = [];

        foreach (self::documentedModels() as $model) {
            $name = Str::replaceLast('Model', '', class_basename($model));

            if (! array_key_exists($name, $out)) {
                $out[$name] = $this->schemas->forModel($model);
            }
        }

        ksort($out);

        return $out;
    }

    /**
     * النماذج التي تذكرها موارد الـ API.
     *
     * @return array<int, class-string<\Illuminate\Database\Eloquent\Model>>
     */
    private static function documentedModels(): array
    {
        return [
            \App\Models\Organization::class,
            \App\Models\Branch::class,
            \App\Models\AcademicYear::class,
            \App\Models\User::class,
            \App\Models\Role::class,
            \App\Models\Opportunity::class,
            \App\Models\Inquiry::class,
            \App\Models\Application::class,
            \App\Models\ApplicationDocument::class,
            \App\Models\Interview::class,
            \App\Models\Visit::class,
            \App\Models\Capacity::class,
            \App\Models\Fee::class,
            \App\Models\OrganizationProgram::class,
            \App\Models\OrganizationFacility::class,
            \App\Models\OrganizationMedia::class,
            \App\Models\OrganizationReview::class,
            \App\Models\OrganizationFollower::class,
            \App\Models\OrganizationPublishLog::class,
            \App\Models\AdsCampaign::class,
            \App\Models\CommChannel::class,
            \App\Models\MessageTemplate::class,
            \App\Models\DeliveryLog::class,
            \App\Models\SubscriptionPlan::class,
            \App\Models\Subscription::class,
            \App\Models\Invoice::class,
            \App\Models\PaymentMethod::class,
            \App\Models\AuditLog::class,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function errorCodes(): array
    {
        $reflection = new \ReflectionClass(ErrorCode::class);
        $codes = [];

        foreach ($reflection->getConstants() as $value) {
            if (is_string($value)) {
                $codes[$value] = true;
            }
        }

        return array_keys($codes);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sharedParameters(): array
    {
        return [
            'PerPage' => [
                'name' => 'per_page',
                'in' => 'query',
                'required' => false,
                'schema' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => 100,
                    'default' => (int) config('api.pagination.per_page', 25),
                    'description' => 'حجم الصفحة. خارج المدى 422 لا تصحيح صامت.',
                ],
            ],
            'Page' => [
                'name' => 'page',
                'in' => 'query',
                'required' => false,
                'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function sharedQueryParameters(): array
    {
        return [
            'per_page' => [
                'type' => 'integer',
                'nullable' => true,
                'description' => 'حجم الصفحة (حتى 100).',
            ],
            'page' => ['type' => 'integer', 'nullable' => true],
            'sort' => ['type' => 'string', 'nullable' => true, 'description' => 'عمود الترتيب المسموح.'],
            'sort_dir' => ['type' => 'string', 'nullable' => true, 'enum' => ['asc', 'desc']],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sharedResponses(): array
    {
        $envelope = fn (string $description) => [
            'description' => $description,
            'content' => [
                'application/json' => [
                    'schema' => ['$ref' => '#/components/schemas/Envelope'],
                ],
            ],
        ];

        return [
            'Unauthenticated' => $envelope('لا رمز، أو منتهٍ، أو مبطَل — أو حساب غير نشط أو بريد غير موثّق.'),
            'Forbidden' => $envelope('صلاحية الشاشة أو المستوى، أو السجل خارج نطاق فروع المستخدم.'),
            'NotFound' => $envelope('السجل غير موجود أو لم يُعثر عليه ضمن نطاق المستدعي. لا يكشف وجود سجلّ مستأجر آخر.'),
            'ValidationFailed' => $envelope('قيمة أو مرشّح مرفوض. الخطأ يحمل `code` ثابتاً و`field`.'),
            'RateLimited' => $envelope('تجاوز الحدّ. ترويسة Retry-After ترافق الرد.'),
            'ServerError' => $envelope('خطأ غير متوقع. الغلاف نفسه، والرمز server_error.'),
            'Conflict' => $envelope('مخالفة قاعدة عمل: 409 برمز ثابت (سعة محجوزة، انتقال غير قانوني، …).'),
        ];
    }

    /**
     * @return array<int, array{name: string, description: string}>
     */
    private function tags(): array
    {
        $out = [[
            'name' => self::AUTH_TAG,
            'description' => 'إصدار الرموز وإبطالها. وحدها بلا رمز.',
        ]];

        // `ModuleCatalog::all()` خريطة مُفهرسة بالكود (M01..M12)،
        // لا قائمة عناصر تحمل `code`. قراءة `['code']` منها تعطي
        // nullاً فتُسقط كل وسم صامتاً، والحلقة تمرّ بلا خطأ يُظهر
        // شيئاً.
        foreach (ModuleCatalog::all() as $code => $module) {
            $out[] = [
                'name' => $this->tagName($code),
                'description' => sprintf(
                    '%s — يتطلب %s.',
                    $module['name'] ?? $code,
                    PermissionScopeService::permissionKey($code, 'screen'),
                ),
            ];
        }

        return $out;
    }

    private function tagName(string $module): string
    {
        return $module.' — '.(ModuleCatalog::name($module) ?? $module);
    }

    private function summary(string $routeName): string
    {
        $action = Str::afterLast($routeName, '.');

        $gloss = self::SUMMARY_GLOSSARY[$action] ?? null;

        if ($gloss !== null) {
            return $gloss;
        }

        return Str::of($action)->replace('_', ' ')->ucfirst()->toString();
    }

    private function operationId(string $routeName): string
    {
        return Str::of($routeName)
            ->after('api.v1.')
            ->replace(['.', '-'], ['_', '_'])
            ->snake()
            ->toString();
    }

    private function moduleOf(RoutingRoute $route): ?string
    {
        foreach ($this->middlewareStrings($route) as $middleware) {
            // الصيغة: App\Http\Middleware\EnsureApiModuleAccess:M02
            if (str_contains($middleware, 'EnsureApiModuleAccess:')) {
                return Str::after($middleware, ':') ?: null;
            }
        }

        return null;
    }

    private function requiresToken(RoutingRoute $route): bool
    {
        foreach ($this->middlewareStrings($route) as $middleware) {
            if (str_contains($middleware, 'EnsureApiToken')) {
                return true;
            }
        }

        return false;
    }

    /**
     * أسماء الوسطاء كنصوص.
     *
     * `gatherMiddleware()` على المسار يعيد ألقساماً قد تكون
     * middleware-group لا نصاً، فلا يصلح `str_contains` عليها مباشرة.
     *
     * @return array<int, string>
     */
    private function middlewareStrings(RoutingRoute $route): array
    {
        return array_values(array_filter(
            $this->router->gatherRouteMiddleware($route),
            static fn ($m) => is_string($m),
        ));
    }

    private function hasMethod(RoutingRoute $route, string $method): bool
    {
        return in_array(strtoupper($method), $route->methods(), true);
    }

    private function actionMethod(RoutingRoute $route): ?string
    {
        $action = $route->getAction();

        if (! is_array($action) || ! isset($action['uses'])) {
            return null;
        }

        return Str::afterLast((string) $action['uses'], '@');
    }

    /**
     * @return class-string|null
     */
    private function actionController(RoutingRoute $route): ?string
    {
        $action = $route->getAction();

        if (! is_array($action) || ! isset($action['uses'])) {
            return null;
        }

        $class = Str::beforeLast((string) $action['uses'], '@');

        return class_exists($class) ? $class : null;
    }

    private function description(): string
    {
        $max = (int) config('api.pagination.max_per_page', 100);
        $default = (int) config('api.pagination.per_page', 25);

        return implode("\n\n", [
            'واجهة لوحة المؤسسة تحت `/api/v1`.',

            '**الغلاف.** كل رد — نجاحاً كان أو خطأً — يأتي في `{ data, meta, errors }`.'
            .' `data` هو المورد، و`meta` يحمل الترقيم والعدادات وما طُبِّق من تصفية،'
            .' و`errors` يظهر في الأخطاء وحدها.',

            '**الأخطاء.** كل خطأ يحمل `code` ثابتاً آلياً و`field` عند اختصاصه بحقل.'
            .' العميل يفرّع على `code` ولا يتحلّل النصوص العربية — فهي قابلة للتعريب والتغيير.',

            '**الحالات.** `401` لا رمز، `403` صلاحية أو نطاق، `404` غير موجود أو خارج النطاق،'
            .' `409` مخالفة قاعدة عمل، `422` قيمة أو مرشّح مرفوض، `429` تجاوز حدّ.',

            '**النطاق.** كل قراءة محصورة بنطاق فروع المستخدم المأخوذ من إسناد الدور،'
            .' ومعاملات التصفية تضيق داخل هذا النطاق ولا توسّعه أبداً.',

            "**الترقيم.** \`per_page\` (حتى {$max}) و\`page\`، والحجم الافتراضي {$default}.",

            '**بُني هذا المستند من الشيفرة**: المسارات من الموجّه، وقواعد الحقول من'
            .' `validate()` داخل المتحكمات، وأشكال الكيانات من مخطط الجدول و`casts`،'
            .' والأخطاء من كتالوج `ErrorCode`. أمر التوليد بوضع `--check` يفشل'
            .' إن انحرف أي منها عن التطبيق.',
        ]);
    }
}
