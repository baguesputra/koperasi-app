<?php

namespace App\Jobs;

use App\Models\WaLog;
use App\Services\Wa\Gateway\WaGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class KirimWaJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    public function __construct(
        private ?string $noHp,
        private ?int $anggotaId,
        private string $event,
        private string $pesan,
        private ?array $dokumen = null, // ['path' => path-di-storage, 'filename' => nama-file]
    ) {}

    public function handle(): void
    {
        $hapusDokumen = true;

        try {
            $nomor = self::normalisasi($this->noHp);

            if (! $nomor) {
                WaLog::create([
                    'anggota_id' => $this->anggotaId,
                    'penerima' => $this->noHp ?? '-',
                    'event' => $this->event,
                    'pesan' => $this->pesan,
                    'status' => 'dilewati',
                    'error' => 'Nomor HP tidak tersedia/tidak valid',
                ]);

                return;
            }

            $gateway = app(WaGateway::class);

            if ($this->dokumen) {
                $gateway->sendDocument(
                    $nomor,
                    $this->dokumen['filename'],
                    base64_encode(Storage::disk('local')->get($this->dokumen['path'])),
                    $this->pesan,
                    $this->dokumen['mimetype'] ?? 'application/pdf',
                );
            } else {
                $gateway->sendText($nomor, $this->pesan);
            }

            WaLog::create([
                'anggota_id' => $this->anggotaId,
                'penerima' => $nomor,
                'event' => $this->event,
                'pesan' => $this->pesan,
                'status' => 'terkirim',
            ]);
        } catch (ConnectionException|RequestException|RuntimeException $e) {
            if ($this->job !== null && ! ($this->job instanceof SyncJob) && $this->attempts() < $this->tries) {
                $hapusDokumen = false;

                throw $e;
            }

            if (isset($nomor)) {
                $this->catatGagal($nomor, $e->getMessage());
            } else {
                report($e);
            }
        } finally {
            if ($hapusDokumen && $this->dokumen) {
                Storage::disk('local')->delete($this->dokumen['path']);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        if ($this->dokumen && Storage::disk('local')->exists($this->dokumen['path'])) {
            Storage::disk('local')->delete($this->dokumen['path']);
        }
    }

    private function catatGagal(string $nomor, string $error): void
    {
        WaLog::create([
            'anggota_id' => $this->anggotaId,
            'penerima' => $nomor,
            'event' => $this->event,
            'pesan' => $this->pesan,
            'status' => 'gagal',
            'error' => mb_substr($error, 0, 1000),
        ]);
    }

    public static function normalisasi(?string $noHp): ?string
    {
        $digits = preg_replace('/\D/', '', $noHp ?? '');

        if ($digits === '' || strlen($digits) < 8) {
            return null;
        }

        return match (true) {
            str_starts_with($digits, '62') => $digits,
            str_starts_with($digits, '0') => '62'.substr($digits, 1),
            str_starts_with($digits, '8') => '62'.$digits,
            default => null,
        };
    }
}
