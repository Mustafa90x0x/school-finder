<?php

namespace Tests\Support;

use App\Models\ApplicationDocument;
use App\Services\DocumentScanResult;
use App\Services\DocumentScanner;

/**
 * ماسح يُحقن في الاختبارات.
 *
 * clamd عملية خارجية لا تُشغَّل في الحزمة، وربطه في كل اختبار يجعل
 * نتيجة التنزيل رهناً بوجود الخدمة على الجهاز. الفحص نفسه مغطّى في
 * `DocumentScanApiTest`؛ هنا نحتاج صنفاً يُرجع حكماً محدَّداً.
 *
 * صنف باسمه لا anonymous class: الغرض أن يظهر في الاختبار مسمّى.
 */
class FakeDocumentScanner implements DocumentScanner
{
    private DocumentScanResult $result;

    /** @var array<int, ApplicationDocument> */
    public array $scanned = [];

    /** @var array<int, string> القرص:المسار كما رآه الماسح. */
    public array $paths = [];

    public function __construct(?DocumentScanResult $result = null)
    {
        $this->result = $result ?? DocumentScanResult::clean('fake');
    }

    public function verdictAs(string $verdict): self
    {
        $this->result = match ($verdict) {
            DocumentScanResult::INFECTED => DocumentScanResult::infected('fake', 'Eicar-Test-Signature'),
            DocumentScanResult::UNAVAILABLE => DocumentScanResult::unavailable('fake: clamd unreachable'),
            default => DocumentScanResult::clean('fake'),
        };

        return $this;
    }

    public function scan(ApplicationDocument $document, string $disk, string $path): DocumentScanResult
    {
        $this->scanned[] = $document;
        $this->paths[] = $disk.':'.$path;

        return $this->result;
    }

    public function name(): string
    {
        return 'fake';
    }
}
