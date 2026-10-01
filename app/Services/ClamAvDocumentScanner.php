<?php

namespace App\Services;

use App\Models\ApplicationDocument;
use App\Services\ClamAvClient;
use Illuminate\Contracts\Container\Container;

/**
 * الممسح الافتراضي: ClamAV عبر clamd إن كان مربوطاً، وإلا `unavailable`.
 *
 * الخيار المُختار هنا ليس «بلا فحص» بل «فحص إن توفّر». السبب أن
 * `null` صامت في أسماء المستندات خطأ مبدئي: عليه تختلف المصادر
 * (فصيلة، إطار) وفي التنزيل معنى مختلف تماماً عن أي مستند آخر.
 * وواجهة `DocumentScanner` تجعل الاستبدال ممكناً بلا لمس منطق
 * التنزيل.
 *
 * لذلك **هذه ليست آمنة للإنتاج بلاclamd**. وضع `quarantine_minutes`
 * على صفر مع غياب الأداة يعني تنزيل كل ملف بلا فحص. لذلك
 * `unavailable` يبقي الملف محبوساً إلى أن يمرّ وقت الحجر، وهو
 * افتراض مغلق: الأسوأ ملف يُقرأ متأخراً، لا ملف يُقرأ فوراً.
 */
class ClamAvDocumentScanner implements DocumentScanner
{
    public function __construct(
        private readonly Container $container,
    ) {}

    public function name(): string
    {
        return 'clamav';
    }

    public function scan(ApplicationDocument $document, string $disk, string $path): DocumentScanResult
    {
        $absolute = $this->absolutePath($disk, $path);

        if ($absolute === null) {
            return DocumentScanResult::unavailable('لم يُعثر على الملف على القرص.');
        }

        /** @var ClamAvClient|null $client */
        $client = $this->container->bound(ClamAvClient::class)
            ? $this->container->make(ClamAvClient::class)
            : null;

        if ($client === null) {
            return DocumentScanResult::unavailable('clamd غير مربوط.');
        }

        $verdict = $client->scanFile($path);

        return match ($verdict) {
            'FOUND' => DocumentScanResult::infected('clamav', $verdict),
            'OK' => DocumentScanResult::clean('clamav'),
            // A broken daemon is not a verdict of safety.
            default => DocumentScanResult::unavailable($verdict),
        };
    }

    private function absolutePath(string $disk, string $path): ?string
    {
        $absolute = \Illuminate\Support\Facades\Storage::disk($disk)->path($path);

        return is_file($absolute) ? $absolute : null;
    }
}
