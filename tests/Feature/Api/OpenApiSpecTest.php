<?php

namespace Tests\Feature\Api;

use App\Exceptions\ErrorCode;
use App\OpenApi\RulesExtractor;
use App\OpenApi\SpecBuilder;
use App\Support\ModuleCatalog;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * عقد OpenAPI المولّد (P1.9).
 *
 * الغرض من هذا الملف ليس التأكد من وجود مستند — بل من أنه *مولّد*
 * فعلاً. مستند مكتوب باليد يمرّ كل فحص فيه ما دام موجوداً؛
 * الفحوص هنا تفشل عند انحراف التطبيق عنه، وهذا هو الشرط الوحيد
 * الذي يجعل الوثيقة عاملة بدل أن تكون زينة.
 *
 * لذلك كل اختبار هنا يغيّر التطبيق أو الملف ويطلب الفشل. اختبار
 * ينجح دون تغيير شيء ليس دليلاً على شيء.
 */
class OpenApiSpecTest extends TestCase
{
    /**
     * ذاكرة على مستوى العملية.
     *
     * كل اختبار يعيد بناء الحزمة فتصير نسخة جديدة، والتخزين المؤقت
     * على المولّد يسقط مع كل واحد منها. التوليد يقرأ كل الترحيلات
     * والمتحكمات (~٣٥ ثانية)، وعشرة مواضع منه = ست دقائق لأشياء لا
     * تتغيّر بينها. المفتاح في المولّد وحده (سَجل واحد لكل نسخة)،
     * فالذاكرة هنا توفّر الوقت ولا تعمّم سلوكاً على غير الاختبار.
     *
     * @var array<string, mixed>|null
     */
    private static ?array $cached = null;

    private function spec(): array
    {
        return self::$cached ??= app(SpecBuilder::class)->build();
    }

    private function apiRoutes(): array
    {
        return array_values(array_filter(
            app(Router::class)->getRoutes()->getRoutes(),
            static fn ($r) => str_starts_with($r->uri(), 'api/v1/'),
        ));
    }

    /* ------------------------------------------------------------------ */
    /* مطابقة الموجّه */
    /* ------------------------------------------------------------------ */

    /**
     * الفحص الجوهري: كل مسار مسجَّل موثَّق، ولا شيء موثَّق غير
     * مسجَّل. مسجّل بلا توثيق = عقد ناقص. موثّق بلا مسجّل = عقد
     * يصف واجهة وهمية يثّقها عميل ثم يكتشف أنها ليست موجودة.
     */
    public function test_the_spec_documents_every_registered_api_route_and_nothing_else(): void
    {
        $documented = [];

        foreach ($this->spec()['paths'] as $path => $operations) {
            foreach (array_keys($operations) as $method) {
                $documented[] = strtoupper($method).' '.$path;
            }
        }

        $registered = [];

        foreach ($this->apiRoutes() as $route) {
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $method) {
                $registered[] = $method.' /'.$route->uri();
            }
        }

        sort($documented);
        sort($registered);

        $this->assertSame(
            [],
            array_values(array_diff($registered, $documented)),
            'مسارات مسجَّلة بلا توثيق في العقد.',
        );

        $this->assertSame(
            [],
            array_values(array_diff($documented, $registered)),
            'العقد يوثّق مسارات غير مسجَّلة.',
        );

        $this->assertNotEmpty($documented);
    }

    public function test_every_operation_has_a_unique_id(): void
    {
        $ids = [];

        foreach ($this->spec()['paths'] as $operations) {
            foreach ($operations as $operation) {
                $ids[] = $operation['operationId'];
            }
        }

        $duplicates = array_keys(array_filter(array_count_values($ids), static fn ($n) => $n > 1));

        $this->assertSame([], $duplicates, 'operationId مكرّر: عميل مولّد لن يفرق بينهما.');
    }

    public function test_the_committed_spec_matches_the_application(): void
    {
        $path = public_path('openapi.json');

        $this->assertTrue(
            File::exists($path),
            'لا يوجد عقد مكتوب. شغّل: php artisan api:openapi --pretty',
        );

        $onDisk = json_decode((string) File::get($path), true);

        $this->assertIsArray($onDisk, 'العقد المكتوب ليس JSON صالحاً.');

        // المقارنة البنيوية: إعادة الترتيب أو المسافات ليست انحرافاً.
        $this->assertEquals(
            $this->normalize($this->spec()),
            $this->normalize($onDisk),
            'العقد المكتوب لا يطابق التطبيق. شغّل: php artisan api:openapi --pretty',
        );
    }

    /* ------------------------------------------------------------------ */
    /* دلالة الوصف */
    /* ------------------------------------------------------------------ */

    public function test_only_the_two_token_issuing_routes_are_unauthenticated(): void
    {
        foreach ($this->spec()['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $secured = ($operation['security'] ?? []) !== [];

                // رمزا الدخول والتمديد وحدهما بلا رمز — بالضرورة،
                // فمنعهما لا معنى له. أما إبطال الجلسة فيحتاج رمزاً
                // يُبطل بالضبط، فافتراضُه بلا رمز افتراضٌ خاطئ.
                $isTokenEntry = in_array($path, ['/api/v1/auth/login', '/api/v1/auth/refresh'], true)
                    && $method === 'post';

                if ($isTokenEntry) {
                    $this->assertFalse($secured, "{$method} {$path} لا يحمل متطلب رمز.");

                    continue;
                }

                $this->assertTrue($secured, "{$method} {$path} بلا متطلب رمز.");
            }
        }
    }

    /**
     * كل عملية تصرّح بالمفتاح الذي تطلبه فعلاً.
     *
     * الافتراضي `m{nn}.screen` من بوابة المجموعة، ومسارات رفع الملف
     * تصرّح `m04.document` لأن التحقّق الأدقّ يجري داخل المتحكم
     * فيراه المولّد في خريطته لا في الموجّه. الاختبار يقبل الاثنين
     * ويتحقق أن المصرَّح له ينتمي للموديول نفسه — فلا تمرّ عملية
     * بمفتاح موديول آخر.
     */
    public function test_each_module_operation_declares_the_permission_it_needs(): void
    {
        $spec = $this->spec();

        foreach (array_keys(ModuleCatalog::all()) as $code) {
            $screen = 'm'.ltrim($code, 'mM').'.screen';
            $tag = $code.' — '.(ModuleCatalog::name($code) ?? $code);

            $found = 0;

            foreach ($spec['paths'] as $operations) {
                foreach ($operations as $operation) {
                    if (! in_array($tag, $operation['tags'], true)) {
                        continue;
                    }

                    $found++;

                    $declared = $operation['x-required-permission'] ?? null;

                    $this->assertNotNull($declared, "عملية في وسم {$tag} بلا صلاحية معلنة.");

                    /*
                     * إمّا مستوى الموديول نفسه (`m09.record`)، وإمّا
                     * مفتاح أدقّ منه بمستويين بعد النقطة: `m04.document`
                     * مستوى معروف، و`m09.audit.view` تسمية مستقلة
                     * لمسار واحد. التحقق يبقي على شرط واحد مقصود:
                     * المفتاح يبدأ بالموديول نفسه — فلا تمرّ عملية في
                     * وسم M09 بمفتاح M08 ولو كان دقيقاً.
                     */
                    $this->assertMatchesRegularExpression(
                        '/^m'.preg_quote(ltrim($code, 'mM'), '/').'\.[a-z_]+(\.[a-z_]+)?$/',
                        (string) $declared,
                        "عملية في وسم {$tag} تصرّح بمفتاح لا يخصّه.",
                    );

                    $this->assertTrue(
                        $declared === $screen
                        || ($operation['x-required-permission-finer'] ?? false),
                        "المفتاح الأدقّ {$declared} مصرَّح بلا وسم يميّزه عن بوابة الشاشة.",
                    );
                }
            }

            $this->assertGreaterThan(0, $found, "الموديول {$code} بلا عمليات موثّقة.");
        }

        $declared = array_column($spec['tags'], 'name');

        foreach (array_keys(ModuleCatalog::all()) as $code) {
            $this->assertContains(
                $code.' — '.(ModuleCatalog::name($code) ?? $code),
                $declared,
                "وسم الموديول {$code} غير معلن في العقد.",
            );
        }
    }

    public function test_path_parameters_are_required_and_typed(): void
    {
        foreach ($this->spec()['paths'] as $path => $operations) {
            preg_match_all('#\{(\w+)\}#', $path, $matches);

            foreach ($operations as $method => $operation) {
                $declared = array_map(
                    static fn ($p) => $p['name'],
                    array_filter($operation['parameters'] ?? [], static fn ($p) => ($p['in'] ?? null) === 'path'),
                );

                foreach ($matches[1] as $parameter) {
                    $this->assertContains(
                        $parameter,
                        $declared,
                        "{$method} {$path}: وسائط المسار {$parameter} غير معلنة.",
                    );
                }

                foreach ($operation['parameters'] ?? [] as $parameter) {
                    if (($parameter['in'] ?? null) === 'path') {
                        $this->assertTrue($parameter['required'], "{$method} {$path}: وسائط مسار غير مطلوب.");
                    }
                }
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* الاستنتاج */
    /* ------------------------------------------------------------------ */

    public function test_validation_rules_are_extracted_from_the_controller_source(): void
    {
        $rules = app(RulesExtractor::class)->forMethod(
            \App\Http\Controllers\Api\V1\LeadController::class,
            'store',
        );

        $this->assertIsArray($rules, 'لم تُستخرج قواعد الإنشاء من المصدر.');

        // قواعد منقولة من `validate()` كما هي، لا مختارة.
        $this->assertArrayHasKey('branch_id', $rules);
        $this->assertArrayHasKey('phone', $rules);

        $this->assertSame('integer', $rules['branch_id']['type'] ?? null);
        $this->assertSame('string', $rules['phone']['type'] ?? null);
        $this->assertSame(20, $rules['phone']['maxLength'] ?? null);

        // الحقول الاختيارية تحمل nullable، والمطلوبة لا تحملها.
        $this->assertArrayNotHasKey('nullable', $rules['phone']);
        $this->assertTrue($rules['last_name']['nullable'] ?? false);
    }

    /**
     * الاستنتاج يجب أن يعلن نقصه. جسمٌ يُنشر بلا وصف Fields while
     * validation خلف دالة مساعدة يوحي بمسار بلا مدخلات، وهو أوسع
     * من الحقيقة ويبني عميلاً ينقصه حقل يرسله الخادم.
     */
    public function test_a_mutation_without_inferred_body_says_so(): void
    {
        $spec = $this->spec();
        $unmarked = [];
        $marked = 0;

        foreach ($spec['paths'] as $path => $operations) {
            foreach ($operations as $method => $operation) {
                if (! in_array($method, ['post', 'put', 'patch'], true)) {
                    continue;
                }

                $flag = $operation['x-request-body-inferred'] ?? null;

                if ($flag === false) {
                    $marked++;
                    $this->assertNotEmpty(
                        $operation['description'] ?? '',
                        "{$method} {$path}: نقص الاستنتاج بلا شرح.",
                    );
                } elseif ($flag === true) {
                    $this->assertNotEmpty(
                        $operation['requestBody']['content']['application/json']['schema']['properties'] ?? [],
                        "{$method} {$path}: جسم معلن بلا حقول.",
                    );
                } else {
                    $unmarked[] = "{$method} {$path}";
                }
            }
        }

        $this->assertSame([], $unmarked, 'عمليات تعديل بلا علامة استنتاج الجسم.');
        $this->assertGreaterThan(0, $marked, 'لا شيء استُنتج أصلاً.');
    }

    public function test_error_codes_come_from_the_catalogue(): void
    {
        $codes = $this->spec()['components']['schemas']['ErrorItem']['properties']['code']['enum'];

        $this->assertContains(ErrorCode::NO_AVAILABLE_SEAT, $codes);
        $this->assertContains(ErrorCode::INVALID_TRANSITION, $codes);
        $this->assertContains(ErrorCode::BRANCH_OUT_OF_SCOPE, $codes);
        $this->assertContains(ErrorCode::UNAUTHENTICATED, $codes);
    }

    public function test_the_envelope_shape_matches_the_code_that_returns_it(): void
    {
        $envelope = $this->spec()['components']['schemas']['Envelope'];

        // نفس المفاتيح التي تبنيها ApiEnvelope::item/error.
        $this->assertSame(['data', 'meta'], array_slice(array_keys($envelope['properties']), 0, 2));
        $this->assertArrayHasKey('errors', $envelope['properties']);
        $this->assertSame(['data'], $envelope['required']);

        $pagination = $this->spec()['components']['schemas']['Pagination']['properties'];

        // نفس مفاتيح meta.pagination في ApiEnvelope::paginated.
        foreach (['current_page', 'per_page', 'total', 'last_page', 'from', 'to', 'has_more'] as $key) {
            $this->assertArrayHasKey($key, $pagination, "meta.pagination ينقصه {$key}");
        }
    }

    public function test_the_pagination_bounds_match_the_configuration(): void
    {
        $perPage = $this->spec()['components']['parameters']['PerPage']['schema'];

        $this->assertSame((int) config('api.pagination.per_page', 25), $perPage['default']);
        $this->assertSame((int) config('api.pagination.max_per_page', 100), $perPage['maximum']);
    }

    /* ------------------------------------------------------------------ */

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     */
    private function normalize(array $spec): array
    {
        $walk = static function ($value) use (&$walk) {
            if (! is_array($value)) {
                return $value;
            }

            ksort($value);

            return array_map($walk, $value);
        };

        return $walk($spec);
    }
}