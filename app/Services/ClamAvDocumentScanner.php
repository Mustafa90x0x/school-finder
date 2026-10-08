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
 * السلوك الفعلي مغلق تماماً (fail-closed): `DocumentFileService::signedUrl`
 * لا يفتح إلا ملفاً نتيجته `clean`. فإن لم يكن clamd متاحاً تكون النتيجة
 * `unavailable` ويبقى الملف مقفلاً **دائماً** — لا يُفرج عنه بانقضاء
 * `quarantine_minutes` (الحجر مهلة إضافية فوق الفحص لا بديل عنه).
 * لذلك يلزم clamd في الإنتاج (SF_CLAMAV_HOST) — راجع docs/DEPLOYMENT.md.
 * (Repair Phase 0 / DB-12: صُحّح هذا التعليق؛ كان يقول إن الملف يُفرج
 * عنه بعد الحجر، وهذا غير صحيح.)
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

        // Repair Phase 0 (DB-12): clamd receives the file bytes over INSTREAM,
        // so the client must open the absolute path on this server. Passing the
        // disk-relative path made every scan fail ("cannot stat file") and kept
        // every document locked even with clamd running.
        $verdict = $client->scanFile($absolute);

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
