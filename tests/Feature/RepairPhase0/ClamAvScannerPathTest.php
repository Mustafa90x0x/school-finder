<?php

namespace Tests\Feature\RepairPhase0;

use App\Models\ApplicationDocument;
use App\Services\ClamAvClient;
use App\Services\ClamAvDocumentScanner;
use App\Services\DocumentScanResult;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Repair Phase 0 — DB-12: the ClamAV scanner must hand clamd the absolute
 * path of the stored file; otherwise every scan fails and documents stay
 * locked even with clamd running. Fail-closed behaviour is unchanged.
 */
class ClamAvScannerPathTest extends TestCase
{
    private function fakeClient(string $verdictForReadableFile): ClamAvClient
    {
        return new class($verdictForReadableFile) extends ClamAvClient
        {
            public ?string $received = null;

            public function __construct(private readonly string $verdict) {}

            public function scanFile(string $absolutePath): string
            {
                $this->received = $absolutePath;

                return is_file($absolutePath) ? $this->verdict : 'ERROR: cannot stat file';
            }
        };
    }

    private function storedFile(): array
    {
        Storage::fake('local');
        Storage::disk('local')->put('documents/9/probe.pdf', '%PDF-1.4 probe');

        return ['local', 'documents/9/probe.pdf'];
    }

    public function test_scanner_passes_the_absolute_path_and_reports_clean(): void
    {
        [$disk, $path] = $this->storedFile();
        $client = $this->fakeClient('OK');
        $this->app->instance(ClamAvClient::class, $client);

        $result = $this->app->make(ClamAvDocumentScanner::class)->scan(new ApplicationDocument, $disk, $path);

        $this->assertSame(Storage::disk($disk)->path($path), $client->received);
        $this->assertSame(DocumentScanResult::CLEAN, $result->verdict);
    }

    public function test_infected_files_are_still_reported_infected(): void
    {
        [$disk, $path] = $this->storedFile();
        $this->app->instance(ClamAvClient::class, $this->fakeClient('FOUND'));

        $result = $this->app->make(ClamAvDocumentScanner::class)->scan(new ApplicationDocument, $disk, $path);

        $this->assertTrue($result->isInfected());
    }

    public function test_unreachable_clamd_stays_fail_closed(): void
    {
        [$disk, $path] = $this->storedFile();
        // Real client pointed at a closed port: no daemon → unavailable, never clean.
        $this->app->instance(ClamAvClient::class, new ClamAvClient('127.0.0.1:1', 1));

        $result = $this->app->make(ClamAvDocumentScanner::class)->scan(new ApplicationDocument, $disk, $path);

        $this->assertTrue($result->isUnavailable());
        $this->assertNotSame(DocumentScanResult::CLEAN, $result->verdict);
    }
}
