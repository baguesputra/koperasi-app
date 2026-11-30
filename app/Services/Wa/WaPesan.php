<?php

namespace App\Services\Wa;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Str;

class WaPesan
{
    public static function rupiah(float|int|string|null $angka): string
    {
        return 'Rp '.number_format((float) $angka, 0, ',', '.');
    }

    public static function tanggal(Carbon|DateTimeInterface|string|null $tanggal): string
    {
        if ($tanggal === null || $tanggal === '') {
            return '-';
        }

        return Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
    }

    public static function bulanTahun(Carbon|DateTimeInterface|string|null $tanggal): string
    {
        if ($tanggal === null || $tanggal === '') {
            return '-';
        }

        return Carbon::parse($tanggal)->locale('id')->translatedFormat('F Y');
    }

    public static function waktuWita(Carbon|DateTimeInterface|string|null $waktu = null): string
    {
        $carbon = $waktu !== null && $waktu !== ''
            ? Carbon::parse($waktu)
            : now();

        return $carbon->copy()->setTimezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y, H:i').' WITA';
    }

    /**
     * Format daftar pasangan label-nilai menjadi baris rincian seragam.
     *
     * @param  array<string, string|int|float|null>  $items
     */
    public static function rincian(array $items): string
    {
        $baris = [];
        foreach ($items as $label => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            $baris[] = "• {$label} : {$nilai}";
        }

        return implode("\n", $baris);
    }

    /**
     * Bungkus isi pesan dengan kop resmi koperasi, perihal, tujuan (Yth. Bapak/Ibu),
     * salam pembuka, serta penutup yang formal dan ringkas.
     */
    public static function susun(
        ?string $nama,
        ?string $noKaryawan,
        string $isi,
        ?string $perihal = null,
        ?string $jabatan = null,
        bool $ringkas = false,
    ): string {
        $namaKop = strtoupper(trim((string) config('koperasi.nama', 'KOPERASI KARYAWAN')));
        $unitKop = strtoupper(trim((string) config('koperasi.unit', 'KARYA MANDIRI DUTA MALL BANJARMASIN')));
        $unitTtd = Str::title(strtolower($unitKop));

        $blok = [
            "*{$namaKop}*\n*{$unitKop}*\n──────────────────────────"
            .($perihal ? "\n*PERIHAL: ".strtoupper(trim($perihal)).'*' : ''),
        ];

        if ($nama) {
            $tujuan = "Yth. Bapak/Ibu {$nama}";
            if ($jabatan) {
                $tujuan .= "\nJabatan : {$jabatan}";
            } elseif ($noKaryawan) {
                $tujuan .= "\nNo. Karyawan : {$noKaryawan}";
            }
            $blok[] = $tujuan;
        }

        $blok[] = "Dengan hormat,\n\n".trim($isi);

        if ($ringkas) {
            $blok[] = "Hormat kami,\n*Pengurus Koperasi Karyawan*\n\n_Pesan otomatis Sistem Informasi Koperasi Karyawan._";
        } else {
            $blok[] = "Hormat kami,\n*Pengurus Koperasi Karyawan*\n{$unitTtd}\n\n_Pesan otomatis Sistem Informasi Koperasi Karyawan. Mohon tidak membalas._";
        }

        return implode("\n\n", $blok);
    }
}
