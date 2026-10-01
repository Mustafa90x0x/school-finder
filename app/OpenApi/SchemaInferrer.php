<?php

namespace App\OpenApi;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * استنتاج مخططات JSON من طبقة النماذج.
 *
 * لماذا استنتاج لا كتابة يدوية: 35 مورداً و34 نموذجاً. المخطط
 * المكتوب باليد ينحرف عنimplementationquietly في أول تعديل عمود،
 * ولا شيء في الحزمة يخفض صوته — ينحرف فتنجح الاختبارات وتوثق كذباً.
 * المخطَّط المستنتَج من `casts()` وأعمدة الجدول والت العلاقات لا
 * يستطيع أن ينحرف: إمّاreflectالحقيقة أو يفشل صاخباً.
 *
 * الحدّ الصريح: هذا يستنتج شكل *الكيان*، لا قواعد التحقق. قواعد
 * الحقول مكتوبة مضمّنة داخل المتحكمات (لا Form Requests في هذا
 * المشروع)، فلا آلة تقرؤها. لذلك أجسام الطلبات تُوصف في
 * RouteContracts،/tests و--check يضمنان بقاء الوصف مطابقاً.
 */
final class SchemaInferrer
{
    /** @var array<string, mixed> */
    private array $cache = [];

    public function __construct(
        private readonly MigrationReader $migrations,
    ) {}

    /** @var array<string, string> نوع مقياس ⇒ نوع JSON */
    private const SCALAR_TYPES = [
        'integer' => 'integer',
        'bigint' => 'integer',
        'int' => 'integer',
        'smallint' => 'integer',
        'tinyint' => 'integer',
        'mediumint' => 'integer',
        'boolean' => 'boolean',
        'bool' => 'boolean',
        'float' => 'number',
        'double' => 'number',
        'decimal' => 'number',
        'string' => 'string',
        'text' => 'string',
        'char' => 'string',
        'uuid' => 'string',
        'enum' => 'string',
        'json' => 'object',
        'jsonb' => 'object',
        'date' => 'string',
        'datetime' => 'string',
        'timestamp' => 'string',
    ];

    /**
     * مخطط النموذج الكامل.
     *
     * @param  class-string<Model>  $model
     * @return array<string, mixed>
     */
    public function forModel(string $model): array
    {
        $name = $this->componentName($model);

        return $this->once($name, function () use ($model) {
            /** @var Model $instance */
            $instance = new $model;
            $properties = [];

            foreach ($this->columns($model) as $column) {
                $properties[$column['name']] = $this->propertySchema($model, $column);
            }

            // العلاقات المضمّنة في المورد: المستند يذكرها وإلا كُشف
            // مورّد بلا مورّد.
            foreach ($this->relations($model) as $relation => $related) {
                $properties[$relation] = $this->relationSchema($related);
            }

            ksort($properties);

            return [
                'type' => 'object',
                'description' => $this->describe($model),
                'x-schema-source' => $this->source((new $model)->getTable()),
                'properties' => $properties,
            ];
        });
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<int, array{name: string, type_name: ?string, nullable: bool}>
     */
    private function columns(string $model): array
    {
        /** @var Model $instance */
        $instance = new $model;
        $table = $instance->getTable();

        if (isset($this->cache['columns:'.$table])) {
            return $this->cache['columns:'.$table];
        }

        // الترحيل هو المصدر: لا يتغيّر بتوفّر خادم قاعدة البيانات ولا
        // يتأخر خلف ترحيلات لم تُطبَّق بعد، فالنتيجة واحدة في كل بيئة.
        $columns = $this->migrations->columnsFor($table);

        // احتياط: جدول بلا ترحيل (بنية قديمة، أو اختبار) يُبنى من
        // الحقول القابلة للكتابة، والمصدر يُعلن في المستند.
        if ($columns === []) {
            foreach ($instance->getFillable() as $field) {
                $columns[] = ['name' => $field, 'type_name' => null, 'nullable' => true];
            }
        }

        return $this->cache['columns:'.$table] = $columns;
    }

    /**
     * مصدر الأعمدة المستعمل، لوصف صادق في المستند.
     */
    public function source(string $table): string
    {
        return $this->migrations->tableExists($table) ? 'migrations' : 'fillable-fallback';
    }

    /**
     * @param  class-string<Model>  $model
     * @param  array{name: string, type_name: ?string, nullable: bool}  $column
     * @return array<string, mixed>
     */
    private function propertySchema(string $model, array $column): array
    {
        /** @var Model $instance */
        $instance = new $model;
        $casts = $instance->getCasts();
        $name = $column['name'];
        $cast = $casts[$name] ?? null;

        $schema = ['nullable' => $column['nullable']];

        if ($cast === 'datetime' || $cast === 'date' || $cast === 'immutable_date') {
            $schema['type'] = 'string';
            $schema['format'] = $cast === 'date' ? 'date' : 'date-time';

            return $schema;
        }

        if (is_string($cast) && str_starts_with($cast, 'decimal:')) {
            $schema['type'] = 'number';
            $schema['format'] = 'decimal';

            return $schema;
        }

        if (is_string($cast) && str_starts_with($cast, 'enum:')) {
            $schema['type'] = 'string';
            $schema['enum'] = $this->enumValues($cast);

            return $schema;
        }

        if (in_array($cast, ['array', 'json'], true)) {
            // كل عمود JSON هنا إما قائمة معرّفات (permissions مثلاً) أو
            // مفتاح↔قيمة (branch_scope). الأولاد إمّا نصّية وإمّا عدد
            // صحيح، فالموصوف الأدقّ oneOf بدل التخمين في كليهما.
            $schema['oneOf'] = [
                ['type' => 'array', 'items' => ['type' => 'string']],
                ['type' => 'array', 'items' => ['type' => 'integer']],
                ['type' => 'object'],
            ];

            return $schema;
        }

        if (in_array($cast, ['bool', 'boolean'], true)) {
            $schema['type'] = 'boolean';

            return $schema;
        }

        if (is_string($cast) && str_starts_with($cast, 'encrypted')) {
            $schema['type'] = 'string';
            $schema['writeOnly'] = true;
            $schema['description'] = 'مُعمّى؛ لا قيمة للقراءة.';

            return $schema;
        }

        $type = strtolower((string) $column['type_name']);

        $schema['type'] = self::SCALAR_TYPES[$type] ?? 'string';

        if ($type === 'json' || $type === 'jsonb') {
            unset($schema['type']);
            $schema['oneOf'] = [
                ['type' => 'array', 'items' => ['type' => 'string']],
                ['type' => 'object'],
            ];
        }

        return $schema;
    }

    /**
     * العلاقات المعرَّفة على النموذج، بالانعكاس على توابعه.
     *
     * `getRelations()` على نسخة جديدة يعيد مصفوفة فارغةalways — هي
     * العلاقات *المحمّلة* لا المعرَّفة. الاكتشاف بالانعكاس على
     * توابع public نوعها Relationship هو ما يجعل «branches» تظهر في
     * المستند بلا أن يListsها أحد يدوياً.
     *
     * @param  class-string<Model>  $model
     * @return array<string, class-string<Model>>
     */
    private function relations(string $model): array
    {
        $out = [];

        foreach ((new \ReflectionClass($model))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getNumberOfParameters() > 0) {
                continue;
            }

            $type = $method->getReturnType();

            if (! $type instanceof \ReflectionNamedType || ! is_subclass_of($type->getName(), Relation::class)) {
                continue;
            }

            $related = $this->relatedModelOf($model, $method->getName());

            if ($related !== null) {
                $out[$method->getName()] = $related;
            }
        }

        ksort($out);

        return $out;
    }

    /**
     * النموذج على الطرف الآخر بقراءة المفتاح أجنبي متوقّع بدل
     * تشغيل العلاقة (وهي ستستعلم القاعدة عند materialize).
     *
     * @param  class-string<Model>  $model
     * @return class-string<Model>|null
     */
    private function relatedModelOf(string $model, string $relation)
    {
        try {
            /** @var Model $instance */
            $instance = new $model;
            $related = $instance->{$relation}();

            if (! $related instanceof Relation) {
                return null;
            }

            return get_class($related->getRelated());
        } catch (\Throwable) {
            // علاقة تعتمد على شرط وقت التشغيل (حميّنة داخل closure)
            // لا تُستنتج. غيابها من المستند أفضل من وصف خاطئ.
            return null;
        }
    }

    /**
     * @param  class-string<Model>|string  $related
     * @return array<string, mixed>
     */
    private function relationSchema(string $related): array
    {
        return [
            'type' => 'object',
            'description' => 'علاقة — انظر المكوّن '.$this->componentName($related).'.',
            '$ref' => '#/components/schemas/'.$this->componentName($related),
        ];
    }

    /**
     * اسم المكوّن: OpportunityResource ⇒ Opportunity.
     *
     * @param  class-string<Model>  $model
     */
    private function componentName(string $model): string
    {
        return Str::replaceLast('Model', '', class_basename($model));
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function describe(string $model): string
    {
        $table = (new $model)->getTable();

        return sprintf(
            'صفّ `%s`. %s',
            $table,
            $this->source($table) === 'migrations'
                ? 'أعمدته من ملف الترحيل الذي ينشئه.'
                : 'مولَّد بلا ترحيل لهذا الجدول، فأعمدته الحقول القابلة للكتابة فقط.',
        );
    }

    /**
     * @return array<int, string>
     */
    private function enumValues(string $cast): array
    {
        // enum:status,submitted,decision
        return array_values(array_filter(
            explode(',', Str::after($cast, 'enum:')),
            static fn ($v) => $v !== '',
        ));
    }

    /**
     * @return mixed
     */
    private function once(string $key, callable $build)
    {
        return $this->cache['schema:'.$key] ??= $build();
    }
}
