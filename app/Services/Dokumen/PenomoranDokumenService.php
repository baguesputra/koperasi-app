<?php

namespace App\Services\Dokumen;

use App\Models\PenomoranDokumen;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PenomoranDokumenService
{
    public const JENIS_PINJAMAN = 'KOP-PJM';

    public const JENIS_RESIGN = 'KOP-RSGN';

    public const JENIS_PENGHAPUSAN_PINJAMAN = 'KOP-PHPS';

    public const JENIS_REKENING_TABUNGAN = 'TAB';

    public const JENIS_BUNGA_TABUNGAN = 'BNG-TAB';

    public const JENIS_JKM = 'JKM';

    public const JENIS_JKK = 'JKK';

    public const JENIS_JNK = 'JNK';

    private const ROMAWI = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public function berikutnya(string $jenis, Carbon $tanggal): string
    {
        return DB::transaction(function () use ($jenis, $tanggal) {
            PenomoranDokumen::insertOrIgnore([
                'jenis' => $jenis,
                'tahun' => $tanggal->year,
                'terakhir' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = PenomoranDokumen::where('jenis', $jenis)
                ->where('tahun', $tanggal->year)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->increment('terakhir');

            return sprintf(
                '%03d/%s/%s/%d',
                $counter->terakhir,
                $jenis,
                self::ROMAWI[$tanggal->month],
                $tanggal->year
            );
        });
    }

    public function rekeningTabunganBerikutnya(Carbon $tanggal): string
    {
        return DB::transaction(function () use ($tanggal) {
            PenomoranDokumen::insertOrIgnore([
                'jenis' => self::JENIS_REKENING_TABUNGAN,
                'tahun' => $tanggal->year,
                'terakhir' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = PenomoranDokumen::where('jenis', self::JENIS_REKENING_TABUNGAN)
                ->where('tahun', $tanggal->year)
                ->lockForUpdate()
                ->firstOrFail();

            $counter->increment('terakhir');

            return sprintf('TAB-%d-%04d', $tanggal->year, $counter->terakhir);
        });
    }

    public function resetTahunan(string $jenis, int $tahun): void
    {
        PenomoranDokumen::updateOrCreate(
            ['jenis' => $jenis, 'tahun' => $tahun],
            ['terakhir' => 0]
        );
    }
}
