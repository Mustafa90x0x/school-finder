<?php

namespace App\Console\Commands;

use App\OpenApi\SpecBuilder;
use Illuminate\Console\Command;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\File;

/**
 * توليد عقد OpenAPI من التطبيق نفسه.
 *
 * `--check` هو الوضع المهم: لا يكتب بل يقارن بما هو مكتوب على القرص
 * ويخرج بغير صفر إن اختلف. هذا ما يجعل المستند وثيقة لا نسخة
 * منحرفة — يدخل CI فيفشل البناء عند أي تغيير في المسارات أو قواعد
 * الحقول دون إعادة توليد.
 *
 * الكتابة إلى `public/` مقصودة: الملف وثيقة عامة لا تحتاج مصادقة،
 * ووجودها في جذر الويب يجعل أدوات التوثيق والـ SDK generators تصل
 * إليها بلا خطوة بناء. ما لا يصل إليها: `public/openapi.json`
 * يصف المسارات والحقول لا البيانات.
 */
class BuildOpenApiSpec extends Command
{
    protected $signature = 'api:openapi
                            {--check : لا تكتب؛ قارن بالنسخة على القرص واخرج بغير صفر عند اختلاف}
                            {--path= : مسار بديل للملف الهدف}
                            {--pretty : تنسيق مقروء (الافتراضي مضغوط)}';

    protected $description = 'توليد عقد OpenAPI 3.1 من المسارات وقواعد التحقق ومخططات النماذج';

    public function handle(SpecBuilder $builder, Router $router): int
    {
        $path = $this->option('path') ?: public_path('openapi.json');

        $spec = $builder->build();

        $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $json = json_encode($spec, $this->option('pretty') ? $flags : 0);

        if ($json === false) {
            $this->error('تعذّر ترميز المستند: '.json_last_error_msg());

            return self::FAILURE;
        }

        if ($this->option('check')) {
            return $this->check($path, $json, $spec);
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $json.PHP_EOL);

        $this->info(sprintf(
            'كُتب العقد: %s (%d مسار، %d عملية).',
            $path,
            count($spec['paths']),
            $this->operationCount($spec),
        ));

        return self::SUCCESS;
    }

    /**
     * مقارنة مع النسخة المكتوبة.
     *
     * @param  array<string, mixed>  $spec
     */
    private function check(string $path, string $fresh, array $spec): int
    {
        if (! File::exists($path)) {
            $this->error("لا يوجد عقد مكتوب على القرص: {$path}. شغّل: php artisan api:openapi");

            return self::FAILURE;
        }

        $onDisk = json_decode((string) File::get($path), true);

        if (! is_array($onDisk)) {
            $this->error("الملف على القرص ليس JSON صالح: {$path}");

            return self::FAILURE;
        }

        if ($this->equivalent($onDisk, $spec)) {
            $this->info(sprintf(
                'العقد مطابق للتطبيق (%d مسار، %d عملية).',
                count($spec['paths']),
                $this->operationCount($spec),
            ));

            return self::SUCCESS;
        }

        $this->error('العقد المكتوب لا يطابق التطبيق. التفاصيل:');

        foreach ($this->differences($onDisk, $spec) as $line) {
            $this->line('  - '.$line);
        }

        $this->newLine();
        $this->comment("لتحديثه: php artisan api:openapi --pretty");

        return self::FAILURE;
    }

/**
     * مقارنة بنيوية لا نصّية: مسافة بادئة أو ترتيب مفتاح لا يُعدّ
     * انحرافاً، وإلا صار `--check` يصرخ على تغيير غير ذي معنى.
     *
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function equivalent(array $a, array $b): bool
    {
        return $this->differences($a, $b) === [];
    }

    /**
     * الفروق بنيوياً بين نسختين من المستند.
     *
     * المعاملات `mixed` لا `array`: التكرار ينزل إلى القيم النصّية
     * (رقم إصدار، مفتاح تعداد)، فقيود النوع تكسر المقارنة عند أول
     * سطر نصّي وبعده تعطي فروقاً كاذبة.
     *
     * @return array<int, string>
     */
    private function differences(mixed $a, mixed $b, string $path = ''): array
    {
        $out = [];

        if (is_array($a) !== is_array($b)) {
            return [$this->label($path).' تغيّر النوع.'];
        }

        if (! is_array($a)) {
            // الأرقام تُقارن عددياً: JSON يكتب 1900.0 بلا كسر عشري
            // فيقرأه المفكّك عدداً صحيحاً، والمقارنة الصارمة ستمت
            // وتُبلّغ عن انحراف غير موجود.
            if (is_numeric($a) && is_numeric($b)) {
                return (float) $a == (float) $b ? [] : [$this->label($path).' قيمة مختلفة.'];
            }

            return $a === $b ? [] : [$this->label($path).' قيمة مختلفة.'];
        }

        foreach (array_keys($b) as $key) {
            if (! array_key_exists($key, $a)) {
                $out[] = $this->label($path.'.'.$key).' أُضيف.';
                continue;
            }

            $out = array_merge($out, $this->differences($a[$key], $b[$key], $path.'.'.$key));
        }

        foreach (array_keys($a) as $key) {
            if (! array_key_exists($key, $b)) {
                $out[] = $this->label($path.'.'.$key).' حُذف.';
            }
        }

        return $out;
    }

    private function label(string $path): string
    {
        return ltrim($path, '.') ?: '(الجذر)';
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function operationCount(array $spec): int
    {
        $count = 0;

        foreach ($spec['paths'] as $operations) {
            $count += count($operations);
        }

        return $count;
    }
}
