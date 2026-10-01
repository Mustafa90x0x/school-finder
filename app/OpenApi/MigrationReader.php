<?php

namespace App\OpenApi;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard as Printer;

/**
 * قراءة أعمدة الجداول من ملفات الترحيل، لا من اتصال حيّ.
 *
 * لماذا لا من قاعدة البيانات: مصدرُ الاستنتاج كان يتغيّر بتوفّر
 * الاتصال. نفس الشيفرة تنتج عقداً مختلفاً على جهاز وعلى آخر،
 * والعقد المكتوب على القرص يصبح بلا معنى خارج الجهاز الذي وُلّد
 * فيه. الأسوأ أن قاعدة بيانات تطوير متأخرة الترحيل تعطي مخططات
 * قديمة وهي تدّعي أنها الحالية.
 *
 * الترحيل هو مصدر الحقيقة: هو ما ينشئ الجدول، وقراءته لا تحتاج
 * خادماً ولا حالة. والنتيجة نفسها تُنتَج في كل بيئة.
 */
final class MigrationReader
{
    /**
     * دوال الأعمدة في Laravel، بأنواعها.
     *
     * @var array<string, string>
     */
    private const COLUMN_TYPES = [
        'id' => 'bigint',
        'increments' => 'integer',
        'bigIncrements' => 'bigint',
        'mediumIncrements' => 'integer',
        'smallIncrements' => 'integer',
        'tinyIncrements' => 'integer',
        'foreignId' => 'bigint',
        'foreignIdFor' => 'bigint',
        'unsignedBigInteger' => 'bigint',
        'integer' => 'integer',
        'bigInteger' => 'bigint',
        'mediumInteger' => 'integer',
        'smallInteger' => 'integer',
        'tinyInteger' => 'integer',
        'unsignedInteger' => 'integer',
        'boolean' => 'boolean',
        'string' => 'string',
        'char' => 'string',
        'text' => 'text',
        'longText' => 'text',
        'mediumText' => 'text',
        'json' => 'json',
        'jsonb' => 'json',
        'uuid' => 'uuid',
        'enum' => 'enum',
        'date' => 'date',
        'dateTime' => 'datetime',
        'timestamp' => 'timestamp',
        'time' => 'time',
        'decimal' => 'decimal',
        'float' => 'float',
        'double' => 'double',
        'year' => 'year',
    ];

        /**
     * دوال بلا اسم صريح، وأعمدتها المشتقّة.
     *
     * @var array<string, array<int, string>>
     */
    private const IMPLICIT_COLUMNS = [
        'id' => ['id'],
        'bigIncrements' => ['id'],
        'mediumIncrements' => ['id'],
        'smallIncrements' => ['id'],
        'tinyIncrements' => ['id'],
        'increments' => ['id'],
        'foreignIdFor' => ['id'],
    ];

    /** @var array<string, array<string, array{name: string, type_name: ?string, nullable: bool}>> */
    private array $cache = [];

    private ?Printer $printer = null;

    public function __construct(
        private readonly string $migrationPath,
    ) {}

    /**
     * أعمدة جدول كما عرّفها الترحيل.
     *
     * @return array<int, array{name: string, type_name: ?string, nullable: bool}>
     */
    public function columnsFor(string $table): array
    {
        if (isset($this->cache[$table])) {
            return $this->cache[$table];
        }

        $columns = [];
        $parser = (new ParserFactory)->createForNewestSupportedVersion();

        foreach ($this->files() as $file) {
            try {
                $ast = $parser->parse((string) file_get_contents($file));
            } catch (\Throwable) {
                continue;
            }

            if ($ast === null) {
                continue;
            }

            foreach ($this->schemaCalls($ast, 'create') as $name => $body) {
                if ($name === $table) {
                    $columns = array_merge($columns, $body);
                }
            }

            // ترحيلات ALTER تضيف أعمدة لجدول قائم: تُقرأ وتُضاف إلى
            // ما سبق لا كبديل عنه.
            foreach ($this->schemaCalls($ast, 'table') as $name => $body) {
                if ($name === $table) {
                    $columns = array_merge($columns, $body);
                }
            }
        }

        return $this->cache[$table] = $columns;
    }

    /**
     * هل من ترحيل ينشئ هذا الجدول أصلاً؟ يفرّق بين «جدول بلا أعمدة
     * مقروءة» و«جدول غير موجود».
     */
    public function tableExists(string $table): bool
    {
        return $this->columnsFor($table) !== [];
    }

    /**
     * كل استدعاءات Schema::create/::table بأجسام الكلامس المغلقة.
     *
     * @param  array<Node>  $ast
     * @return array<string, array<int, array{name: string, type_name: ?string, nullable: bool}>>
     */
    private function schemaCalls(array $ast, string $method): array
    {
        $out = [];

        // مقشِّر جديد لكل استدعاء: حالة NodeFinder لا تُصفَّر بين
        // المرّات، فإعادة استعمال واحد يجعل الثاني يصفر بصمت.
        foreach ((new NodeFinder)->findInstanceOf($ast, Node\Expr\StaticCall::class) as $call) {
            if (! $call->class instanceof Node\Name || $call->class->toString() !== 'Schema') {
                continue;
            }

            if (! $call->name instanceof Node\Identifier || $call->name->toString() !== $method) {
                continue;
            }

            $table = $call->args[0]->value ?? null;

            if (! $table instanceof Node\Scalar\String_) {
                continue;
            }

            $closure = $call->args[1]->value ?? null;

            if (! $closure instanceof Node\Expr\Closure) {
                continue;
            }

            // الدمج لا الإسناد: الملف الواحد قد ينادي `Schema::table`
            // مرتين — `up()` يضيف الأعمدة و`down()` يزيلها. الإسناد
            // يجعل النسخة الثانية (الفارغة) تمحو الأولى، فيضيع عمود
            // أضافته ترحيلة فعلاً. أسماء `drop*` ليست في
            // COLUMN_TYPES فلا تلوّث الدمج.
            $out[$table->value] = array_merge(
                $out[$table->value] ?? [],
                $this->columnsIn($closure),
            );
        }

        return $out;
    }

/**
     * @return array<int, array{name: string, type_name: ?string, nullable: bool}>
     */
    private function columnsIn(Node\Expr\Closure $closure): array
    {
        $out = [];
        $finder = new NodeFinder;

        // تُفحص كل عبارة على حدة: العلامة `nullable()` تخصّ العبارة
        // التي تحويها، لا العمود جملةً. ملف واحد قد يحوي عموداً nullable
        // وآخر غيره، والدمج على مستوى الملف يخلط بينهما.
        foreach ($finder->find($closure, static fn (Node $n) => $n instanceof Node\Stmt) as $statement) {
            $nullable = $this->hasNullable($statement);

            // تعريف العمود استدعاء method لا static: `$table` كائن
            // Blueprint. الاستدعاء الساكن الوحيد هو `Schema::create`.
            foreach ($finder->findInstanceOf($statement, Node\Expr\MethodCall::class) as $call) {
                $name = $call->name instanceof Node\Identifier ? $call->name->toString() : null;

                if ($name === null || ! isset(self::COLUMN_TYPES[$name])) {
                    continue;
                }

                // `$table->index(...)` و`$table->foreign(...)` ليست
                // أعمدة: يُشترط أن تتصل السلسلة بمتغيّر `$table`.
                if (! $this->rootsAtTable($call)) {
                    continue;
                }

                // `$table->foreignId('x')` يسمّي عموده، أما
                // `$table->id()` و`$table->timestamps()` فيُشتق اسماهما.
                $implicit = self::IMPLICIT_COLUMNS[$name] ?? null;

                if ($implicit !== null) {
                    foreach ($implicit as $implicitName) {
                        $out[] = [
                            'name' => $implicitName,
                            'type_name' => self::COLUMN_TYPES[$name],
                            'nullable' => $nullable,
                        ];
                    }

                    continue;
                }

                $column = $call->args[0]->value ?? null;

                if (! $column instanceof Node\Scalar\String_) {
                    continue;
                }

                $out[] = [
                    'name' => $column->value,
                    'type_name' => self::COLUMN_TYPES[$name],
                    'nullable' => $nullable,
                ];
            }
        }

        return $out;
    }

    /**
     * هل سلسلة الاستدعاء تخرج من متغيّر اسمه `table`؟
     *
     * `$table->foreignId('x')->constrained()` تتسلّق إلى `$table`،
     * بينما `$user->id()` داخل الترحيل لا — وقبول الثاني يجعل
     * أسماء أعمدة مستعارة من closure آخر تدخل المستند.
     */
    private function rootsAtTable(Node\Expr\MethodCall $call): bool
    {
        $seen = 0;

        while ($seen++ < 20) {
            if ($call->var instanceof Node\Expr\MethodCall) {
                $call = $call->var;

                continue;
            }

            if ($call->var instanceof Node\Expr\Variable) {
                return (string) $call->var->name === 'table';
            }

            return false;
        }

        return false;
    }

    /**
     * هل العبارة تستدعي `nullable()` في أي موضع منها؟
     *
     * الفحص بالـAST لا بطباعة المصدر: `prettyPrintExpr()` يقبل
     * تعبيرات فقط، وأول ترحيل فيه `foreach` كان يرمي استثناءً
     * ويُسقط المخطط بصمت.
     */
    private function hasNullable(Node\Stmt $statement): bool
    {
        foreach ((new NodeFinder)->findInstanceOf($statement, Node\Expr\MethodCall::class) as $call) {
            if ($call->name instanceof Node\Identifier && $call->name->toString() === 'nullable') {
                return true;
            }
        }

        return false;
    }

    private function printer(): Printer
    {
        return $this->printer ??= new Printer;
    }

    /**
     * هل السلسلة تنتهي بـ `->nullable()`؟
     *
     * العنصر الذي يحمل الاسم هو أول استدعاء، وتتلاه استدعاءات
     * `constrained()` و`index()` و`default()`. البحث في عقدة الاستدعاء
     * ثم في السلاسل المتداخلة يلتقط `nullable()` أينما وردت.
     */
    private function hasNullableFlag(Node\Expr\StaticCall $call): bool
    {
        $seen = 0;

        while ($seen++ < 20) {
            if (! $call->var instanceof Node\Expr\StaticCall) {
                break;
            }

            if ($call->var->name instanceof Node\Identifier && $call->var->name->toString() === 'nullable') {
                return true;
            }

            $call = $call->var;
        }

        return false;
    }

/**
     * @return array<int, string>
     */
    private function files(): array
    {
        $files = glob(rtrim($this->migrationPath, '/\\').'/*.php');

        // الترتيب بالاسم: ملفات الترحيل تحمل بادئة زمنية فترتيبها
        // الأبجدي هو ترتيب التطبيق الفعلي، وأعمدة ALTER تعتمد على
        // وجود جدول أنشأته ترحيلة سبقتها.
        sort($files);

        return $files ?: [];
    }
}
