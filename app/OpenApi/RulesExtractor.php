<?php

namespace App\OpenApi;

use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard as Printer;

/**
 * استخراج قواعد التحقق من شيفرة المتحكمات إلى مخططات JSON.
 *
 * هذه هي المرحلة التي تجعل العقد «مولّداً من الشيفرة» بمعنى
 * حقيقي لا شكلي. قواعد الحقول في هذا المشروع مضمّنة داخل
 * المتحكمات — لا Form Requests ولا DTO — فمستند مكتوب يدوياً
 * وحده لا يستطيع معرفتها. القارئ هنا يقرأها من المصدر نفسه،
 * فهي لا تنحرف عن التنفيذ: تُعاد مع كل توليد.
 *
 * الحدّ صريح ولا يُخفى: التحقق المخصّص داخل الدوال
 * (`assertLevel`، `filterId`، قواعد النطاق) ليس `validate()`
 * فلا يراه المحلّل. نقصٌ في الاستنتاج يُسجَّل كحقيقة في
 * OperationDoc::$notInferred، ولا يُملأ بالتخمين.
 */
final class RulesExtractor
{
    /** @var array<string, array<string, array<string, mixed>>> المفتاح: اسم المتحكم المختصر */
    private array $cache = [];

    private ?Printer $printer = null;

    /**
     * قواعد كل منهج في متحكم: methodName => [field => json schema].
     *
     * @param  class-string  $controller
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function forController(string $controller): array
    {
        $key = class_basename($controller);

        return $this->cache[$key] ??= $this->parse($controller);
    }

    /**
     * أوّل استدعاء validate() في منهج بعينه، أو null.
     *
     * @param  class-string  $controller
     * @return array<string, array<string, mixed>>|null
     */
    public function forMethod(string $controller, string $method): ?array
    {
        return $this->forController($controller)[$method] ?? null;
    }

    /**
     * @param  class-string  $controller
     * @return array<string, array<string, mixed>>
     */
    private function parse(string $controller): array
    {
        $file = $this->fileFor($controller);

        if (! is_file($file)) {
            return [];
        }

        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $ast = $parser->parse((string) file_get_contents($file));

        if ($ast === null) {
            return [];
        }

        $finder = new NodeFinder;

        // المنهجيات مفهرسة بالاسم: حلّ قواعد مسار يحتاج قراءة منهج
        // آخر في الصنف نفسه (`$request->validate($this->rules(...))`).
        $methods = [];

        foreach ($finder->findInstanceOf($ast, Node\Stmt\ClassMethod::class) as $method) {
            $methods[$method->name->toString()] = $method;
        }

        $found = [];

        foreach ($methods as $name => $method) {
            $rules = $this->resolve($method, $methods, 0);

            if ($rules !== []) {
                $found[$name] = $rules;
            }
        }

        return $found;
    }

    /**
     * قواعد منهج، متبعاً دالةً مساعدة في الصنف نفسه عند الحاجة.
     *
     * ثلاثة أشكال في هذا المشروع:
     *
     *   1. `$request->validate([...])`       — مصفوفة حرفية. مباشر.
     *   2. `$request->validate($this->x())` — الدالة **تعيد** المصفوفة.
     *   3. `$this->validateScope($request)`  — الدالة نفسها تستدعي
     *      `validate`، فلا وجود لـ`validate` في جسم المسار.
     *
     * بلا (2) و(3) كانت اثنتا عشرة عملية بلا أجسام موصوفة. والحل
     * ليس تخمينَ أسماء الحقول من اسم المسار، بل قراءة القاعدة من
     * مكان كتابتها — وهو ما يجعل الوصف ينتج عن التنفيذ.
     *
     * @param  array<string, Node\Stmt\ClassMethod>  $methods
     * @return array<string, array<string, mixed>>
     */
    private function resolve(Node\Stmt\ClassMethod $method, array $methods, int $depth): array
    {
        // عمق محدود: صنف يستدعي دالة تستدعي أخرى بلا نهاية يعني
        // تصحيحاً منطقياً لا قواعد تحقّق، ولو تتبّعناه لانتهينا.
        if ($depth > 2) {
            return [];
        }

        $finder = new NodeFinder;
        $arg = $this->validateArgument($method, $finder);

        if ($arg === null) {
            foreach ($this->thisCalls($method, $finder) as $called) {
                if (! isset($methods[$called])) {
                    continue;
                }

                $rules = $this->resolve($methods[$called], $methods, $depth + 1);

                if ($rules !== []) {
                    return $rules;
                }
            }

            return [];
        }

        // الشكل (2): الوسيط استدعاء على `$this`، فالحقول في ما
        // تعيده تلك الدالة لا في الاستدعاء.
        if ($arg instanceof Node\Expr\MethodCall && $this->isThisCall($arg)) {
            $called = $arg->name instanceof Node\Identifier ? $arg->name->toString() : null;

            if ($called === null || ! isset($methods[$called])) {
                return [];
            }

            $returned = $this->returnedArray($methods[$called]);

            return $returned === null ? [] : $this->rulesToSchema($returned);
        }

        // `$request->validate($rules)` حيث `$rules` متغيّر محلي: القاعدة
        // في إسناده لا عند الاستدعاء.
        if ($arg instanceof Node\Expr\Variable) {
            return $this->rulesFromLocal((string) $arg->name, $method);
        }

        return $this->rulesToSchema($arg);
    }

    /**
     * مصفوفة قواعد بُنيت في متغيّر: الأساس ثم الإضافات.
     *
     * `$rules = [...]` ومن بعد `$rules['k'] = [...]`.يُجمعان.
     * وقواعد متغيّر يُبنى في `foreach` لا تُحسم، فالحقول التي تدخل
     * عبره تبقى غير موصوفة — والسكوت أصدق من تخمين.
     *
     * @return array<string, array<string, mixed>>
     */
    private function rulesFromLocal(string $name, Node\Stmt\ClassMethod $method): array
    {
        $schema = [];

        foreach ($method->stmts as $stmt) {
            // `$rules = [...]` عبارة ن تصبح في الشجرة
            // `Stmt\Expression` حول `Expr\Assign`، لا `Assign` عارية.
            // الفحص على العقدة الخارجية يُفوّت كل الإسنادات بصمت.
            $expr = $stmt instanceof Node\Stmt\Expression ? $stmt->expr : $stmt;

            if (! $expr instanceof Node\Expr\Assign) {
                continue;
            }

            // `$rules = [...]`
            if ($expr->var instanceof Node\Expr\Variable
                && (string) $expr->var->name === $name
                && $expr->expr instanceof Node\Expr\Array_) {
                $schema = array_merge($schema, $this->rulesToSchema($expr->expr));

                continue;
            }

            // `$rules['k'] = [...]`
            if (! $expr->var instanceof Node\Expr\ArrayDimFetch) {
                continue;
            }

            $dim = $expr->var->var;

            if (! $dim instanceof Node\Expr\Variable || (string) $dim->name !== $name) {
                continue;
            }

            $key = $expr->var->dim;
            $field = $key instanceof Node\Scalar\String_ ? $key->value : null;
            $rules = $this->ruleStrings($expr->expr);

            if ($field !== null && $rules !== null) {
                $schema[$field] = $this->schemaFor($rules);
            }
        }

        return $schema;
    }

    /**
     * وسيط أول استدعاء `validate` على `$request`، أو null.
     *
     * شرطان لا واحد: اسم الاستدعاء قد يكون تعبيراً (استدعاء
     * ديناميكي) فـ`toString` على Expr ترمي، واسم المتغيّر قد يكون
     * نصّاً وقد يكون عقدة فيُقارَن نصّياً ليتحمل الشكلين.
     */
    private function validateArgument(Node\Stmt\ClassMethod $method, NodeFinder $finder): ?Node
    {
        $calls = $finder->find(
            $method,
            static fn (Node $n) => $n instanceof Node\Expr\MethodCall
                && $n->name instanceof Node\Identifier
                && $n->name->toString() === 'validate'
                && $n->var instanceof Node\Expr\Variable
                && (string) $n->var->name === 'request',
        );

        // أول استدعاء فقط: المسار قد يجمع `validate` لبيانات الطلب
        // وآخر لأمر فرعي، والعقد يصف العملية الواحدة.
        if ($calls === []) {
            return null;
        }

        $arg = $calls[0]->args[0] ?? null;

        return $arg?->value;
    }

    /**
     * أسماء الدوال التي يستدعيها المنهج على `$this`.
     *
     * @return array<int, string>
     */
    private function thisCalls(Node\Stmt\ClassMethod $method, NodeFinder $finder): array
    {
        $out = [];

        foreach ($finder->findInstanceOf($method, Node\Expr\MethodCall::class) as $call) {
            if ($this->isThisCall($call) && $call->name instanceof Node\Identifier) {
                $out[] = $call->name->toString();
            }
        }

        return array_values(array_unique($out));
    }

    private function isThisCall(Node\Expr\MethodCall $call): bool
    {
        return $call->var instanceof Node\Expr\Variable
            && (string) $call->var->name === 'this';
    }

    /**
     * أول `return [ ... ]` في المنهج — مصفوفة قواعد حرفية.
     */
    private function returnedArray(Node\Stmt\ClassMethod $method): ?Node
    {
        foreach ($method->stmts as $stmt) {
            if (! $stmt instanceof Node\Stmt\Return_) {
                continue;
            }

            $expr = $stmt->expr;

            if ($expr instanceof Node\Expr\Array_) {
                return $expr;
            }
        }

        return null;
    }

/**
     * قواعد متغيّر محلي، مجمّعة من إسنادِه ومن إضافاته اللاحقة.
     *
     * `$rules = ['a' => [...]]` ثم `$rules['b'] = [...]`: القاعدة
     * الأولى وحدها ناقصة، والحقل المضاف بعدها هو جزءٌ من العقد.
     * تجاهلُه يجعل المستند ينقص حقولاً يرفضها الخادم فعلاً.
 *
 * @param  array<string, array<string, mixed>>  $resolved
 * @return array<string, array<string, mixed>>
 */
private function rulesToSchema(Node $node): array
{
    if (! $node instanceof Node\Expr\Array_) {
        return [];
    }

    $properties = [];

    foreach ($node->items as $item) {
        if ($item === null || $item->key === null) {
            continue;
        }

        $field = $this->keyName($item->key);
        $rules = $this->ruleStrings($item->value);

        if ($field !== null && $rules !== null) {
            $properties[$field] = $this->schemaFor($rules);
        }
    }

    return $properties;
}

    /**
     * قواعد الحقل كنصوص.
     *
     * ليست كلها نصوصاً حرفية: `Rule::in($branchIds)` استدعاء دالة
     * تُقيَّم وقت التشغيل. لا يمكن استخراج قيمتها، لكن إسقاطها يُسقط
     * الحقل كله — فالعميل يرى حقلاً بلا قاعدة بدل أن يرى قاعدة
     * موصوفة-Itself. لذلك تُطبع كعبارة وتُحفظ كما هي.
     *
     * @return array<int, string>|null
     */
    private function ruleStrings(Node $node): ?array
    {
        if ($node instanceof Node\Scalar\String_) {
            return [$node->value];
        }

        if (! $node instanceof Node\Expr\Array_) {
            return null;
        }

        $out = [];

        foreach ($node->items as $item) {
            if ($item === null) {
                continue;
            }

            if ($item->value instanceof Node\Scalar\String_) {
                $out[] = $item->value->value;
                continue;
            }

            $out[] = 'expr:'.$this->printer()->prettyPrintExpr($item->value);
        }

        return $out;
    }

    private function printer(): Printer
    {
        return $this->printer ??= new Printer;
    }

    /**
     * @param  array<int, string>  $rules
     * @return array<string, mixed>
     */
    private function schemaFor(array $rules): array
    {
        $schema = [];
        $min = null;
        $max = null;

        foreach ($rules as $rule) {
            // استدعاءات القواعد تُطبع بنسخة `expr:` قبل التقسيم عند
            // النقطتين، وإلا قُصَّ `Rule::in(...)` عند نقطته الأولى
            // فصار اسماً وهمياً.
            if (str_starts_with($rule, 'expr:')) {
                $schema['x-rule-expression'] = Str::after($rule, 'expr:');
                $schema['description'] ??= 'قاعدة تُقيَّم وقت التشغيل — قيمها من config() ولا تُقرأ وقت التوليد.';

                continue;
            }

            $name = $rule;
            $parameter = null;

            if (str_contains($rule, ':')) {
                [$name, $parameter] = explode(':', $rule, 2);
            }

            switch ($name) {
                case 'required':
                    break;
                case 'nullable':
                case 'sometimes':
                case 'present':
                    $schema['nullable'] = true;
                    break;
                case 'string':
                    $schema['type'] = 'string';
                    break;
                case 'integer':
                    $schema['type'] = 'integer';
                    break;
                case 'numeric':
                    $schema['type'] = 'number';
                    break;
                case 'boolean':
                    $schema['type'] = 'boolean';
                    break;
                case 'array':
                    $schema['type'] = 'array';
                    break;
                case 'file':
                    $schema['type'] = 'string';
                    $schema['format'] = 'binary';
                    break;
                case 'in':
                    $schema['enum'] = array_map('trim', explode(',', (string) $parameter));
                    break;
                case 'between':
                    $bounds = array_map('floatval', explode(',', (string) $parameter));
                    $schema['type'] = 'number';
                    $schema['minimum'] = $bounds[0] ?? null;
                    $schema['maximum'] = $bounds[1] ?? null;
                    break;
                case 'digits':
                    $schema['type'] = 'integer';
                    break;
                case 'min':
                    $min = (int) $parameter;
                    break;
                case 'max':
                    $max = (int) $parameter;
                    break;
                case 'email':
                    $schema['type'] = 'string';
                    $schema['format'] = 'email';
                    break;
                case 'date':
                    $schema['type'] = 'string';
                    $schema['format'] = 'date-time';
                    break;
                case 'date_format':
                    $schema['type'] = 'string';
                    $schema['format'] = (string) $parameter;
                    break;
                case 'url':
                    $schema['type'] = 'string';
                    $schema['format'] = 'uri';
                    break;
                case 'exists':
                    $schema['description'] = 'معرّف موجود مسبقاً.';
                    break;
                case 'unique':
                    $schema['description'] = 'قيمة فريدة.';
                    break;
                case 'confirmed':
                    $schema['description'] = 'يُرسل مرتين بنفس القيمة.';
                    break;
                default:
                    // قاعدة خارج القائمة تُنقل صريحةً بدل إسقاطها:
                    // تظهر للمطوّر أن الاستنتاج يحتاج مراجعة.
                    $schema['x-rule'] = $name;

                    if ($parameter !== null) {
                        $schema['x-rule-parameter'] = $parameter;
                    }
            }
        }

        // min/max يحدّان الطول أو العدد أو القيمة بحسب النوع
        // المحلول. وضعهما معاً بلا تمييز ينتج `maxItems` على نصّ،
        // وهو وصف خاطئ يربح مدقّق المخططات.
        if ($min !== null) {
            $schema[($schema['type'] ?? null) === 'array' ? 'minItems' : 'minimum'] = $min;
        }

        if ($max !== null) {
            $schema[($schema['type'] ?? null) === 'array' ? 'maxItems' : 'maxLength'] = $max;
        }

        return $schema;
    }

    private function keyName(Node\Expr $key): ?string
    {
        if ($key instanceof Node\Scalar\String_) {
            return $key->value;
        }

        if ($key instanceof Node\Scalar\Int_) {
            return (string) $key->value;
        }

        return null;
    }

    /**
     * مسار الملف نسبةً إلى `app/`، بتقسيم namespace على `App\`.
     *
     * `App\Http\Controllers\Api\V1\LeadController` ⇒
     * `app/Http/Controllers/Api/V1/LeadController.php`. إسقاط
     * `App\Http\Controllers\` وحده ينتج مساراً غير موجود، فيفشل
     * الصمت ويبقى المستند بلا أجسام طلبات.
     *
     * @param  class-string  $controller
     */
    private function fileFor(string $controller): string
    {
        $relative = str_replace('\\', '/', Str::after($controller, 'App\\'));

        return app_path($relative.'.php');
    }
}
