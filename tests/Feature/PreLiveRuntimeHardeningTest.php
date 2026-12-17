<?php

namespace Tests\Feature;

use App\Jobs\KirimWaJob;
use App\Models\WaLog;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class PreLiveRuntimeHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_filesystem_disk_menonaktifkan_serve_signed_url(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
    }

    public function test_trusted_proxies_dapat_dikonfigurasi_dan_menghormati_forwarded_headers(): void
    {
        $this->assertNull(config('trustedproxy.proxies'));

        Route::middleware('web')->get('/_test/proxy-ip', function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'secure' => $request->isSecure(),
            ]);
        });

        config(['trustedproxy.proxies' => '*']);

        $res = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.55',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('/_test/proxy-ip')
            ->assertOk();

        $res->assertJsonPath('ip', '203.0.113.55');
        $res->assertJsonPath('secure', true);
    }

    public function test_kirim_wa_job_memiliki_tries_backoff_dan_timeout_sesuai_hardening(): void
    {
        $job = new KirimWaJob('08123456789', null, 'tes', 'pesan');

        $this->assertSame(3, $job->tries);
        $this->assertSame([10, 60], $job->backoff);
        $this->assertSame(30, $job->timeout);
    }

    public function test_kirim_wa_job_menahan_file_sementara_saat_retry_worker_dan_hapus_saat_final(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('wa/retry-doc.pdf', 'PDF-RETRY-DATA');

        Http::fake(fn () => throw new ConnectionException('gateway timeout'));

        // Simulasi percobaan ke-1 di worker (attempts = 1 < tries = 3): harus lempar exception dan file tetap ada
        $queueJob1 = Mockery::mock(QueueJob::class);
        $queueJob1->shouldReceive('attempts')->andReturn(1);
        $queueJob1->shouldReceive('isDeleted')->andReturn(false);

        $job = new KirimWaJob('08123456789', null, 'tes_retry', 'Pesan retry', [
            'path' => 'wa/retry-doc.pdf',
            'filename' => 'retry-doc.pdf',
        ]);
        $job->setJob($queueJob1);

        $threw = false;
        try {
            $job->handle();
        } catch (ConnectionException) {
            $threw = true;
        }

        $this->assertTrue($threw, 'KirimWaJob harus rethrow agar queue worker dapat melakukan retry.');
        Storage::disk('local')->assertExists('wa/retry-doc.pdf');
        $this->assertDatabaseCount('wa_logs', 0);

        // Simulasi percobaan terakhir (attempts = 3 == tries): catat WaLog gagal & hapus temp file
        $queueJob3 = Mockery::mock(QueueJob::class);
        $queueJob3->shouldReceive('attempts')->andReturn(3);
        $queueJob3->shouldReceive('isDeleted')->andReturn(false);
        $job->setJob($queueJob3);

        $job->handle();

        Storage::disk('local')->assertMissing('wa/retry-doc.pdf');
        $log = WaLog::sole();
        $this->assertSame('gagal', $log->status);
    }

    public function test_kirim_wa_job_failed_method_membersihkan_file_tersisa(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('wa/fatal-doc.pdf', 'PDF-FATAL');

        $job = new KirimWaJob('08123456789', null, 'tes_fatal', 'Pesan fatal', [
            'path' => 'wa/fatal-doc.pdf',
            'filename' => 'fatal-doc.pdf',
        ]);

        $job->failed(new \RuntimeException('Worker killed'));

        Storage::disk('local')->assertMissing('wa/fatal-doc.pdf');
    }
}
