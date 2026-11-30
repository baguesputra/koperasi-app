<?php

namespace App\Http\Controllers;

use App\Exports\ArrayExport;
use App\Exports\NeracaExport;
use App\Laporan\LaporanRegistry;
use App\Models\Anggota;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;

class LaporanController extends Controller
{
    public function index(): Response
    {
        $bolehAudit = Gate::allows('pengaturan.kelola');

        $kelompok = collect(LaporanRegistry::kelompok())
            ->map(fn ($items) => collect($items)
                ->filter(fn ($l) => $bolehAudit || ! ($l['admin_only'] ?? false))
                ->values()
                ->all())
            ->filter(fn ($items) => count($items) > 0)
            ->all();

        return Inertia::render('Laporan/Index', [
            'kelompok' => $kelompok,
        ]);
    }

    public function show(Request $request, string $jenis): Response
    {
        $def = $this->validasi($jenis);
        [$filter, $periodeLabel] = $this->siapkanFilter($request, $def);

        return Inertia::render('Laporan/Show', [
            'laporan' => ['slug' => $jenis, ...collect($def)->except(['data', 'filter', 'periodeDefault'])->all()],
            'filter' => $filter,
            'opsi' => $this->opsi($def),
            'periodeLabel' => $periodeLabel,
            'hasil' => $def['data']($request),
        ]);
    }

    public function pdf(Request $request, string $jenis)
    {
        $def = $this->validasi($jenis);
        [$filter, $periodeLabel] = $this->siapkanFilter($request, $def);
        $hasil = $def['data']($request);

        $view = isset($hasil['skontro']) ? 'laporan.neraca' : 'laporan.generik';
        $orientasi = (isset($hasil['skontro']) || count($hasil['kolom']) > 6) ? 'landscape' : 'portrait';
        $bendaharaNama = Role::where('name', 'bendahara')->where('guard_name', 'web')->exists()
            ? User::role('bendahara')->value('name')
            : null;
        $ketuaNama = Role::where('name', 'ketua_koperasi')->where('guard_name', 'web')->exists()
            ? User::role('ketua_koperasi')->value('name')
            : null;

        return Pdf::loadView($view, [
            'judul' => $def['judul'],
            'periodeLabel' => $periodeLabel,
            'hasil' => $hasil,
            'kota_ttd' => config('koperasi.kota_ttd', 'Banjarmasin'),
            'bendaharaNama' => $bendaharaNama,
            'ketuaNama' => $ketuaNama,
        ])
            ->setPaper('a4', $orientasi)
            ->download($this->namaFile($def['judul'], $periodeLabel).'.pdf');
    }

    public function export(Request $request, string $jenis)
    {
        $def = $this->validasi($jenis);
        [, $periodeLabel] = $this->siapkanFilter($request, $def);
        $hasil = $def['data']($request);
        $namaFile = $this->namaFile($def['judul'], $periodeLabel).'.xlsx';

        if (isset($hasil['skontro'])) {
            return Excel::download(
                new NeracaExport($def['judul'], $periodeLabel, $hasil['skontro'], $hasil['catatan'] ?? null),
                $namaFile
            );
        }

        $rowsExcel = collect($hasil['rows'])->map(function ($row, $i) use ($hasil) {
            if (($hasil['gayaBaris'][$i] ?? null) === 'section') {
                return [$row[0]];
            }

            return array_map(fn ($v) => $v === null ? '' : $v, $row);
        })->all();

        $baris = [
            [$def['judul']],
            ["Periode: {$periodeLabel}"],
            [],
            $hasil['kolom'],
            ...$rowsExcel,
        ];
        if ($hasil['totals']) {
            $baris[] = array_map(fn ($v) => $v === null ? '' : $v, $hasil['totals']);
        }

        return Excel::download(new ArrayExport($baris), $namaFile);
    }

    private function validasi(string $jenis): array
    {
        abort_unless(LaporanRegistry::ada($jenis), 404);

        $def = LaporanRegistry::ambil($jenis);

        abort_unless(
            ! ($def['admin_only'] ?? false) || Gate::allows('pengaturan.kelola'),
            403,
            'Laporan ini hanya tersedia untuk Sekretaris.'
        );

        return $def;
    }

    /** Normalkan semua tipe filter periode menjadi input `dari`/`sampai` (Y-m) + nilai filter untuk frontend. */
    private function siapkanFilter(Request $request, array $def): array
    {
        $tipe = $def['filter']['tipe'];
        $default = collect($def['periodeDefault']())->values();

        switch ($tipe) {
            case 'bulan':
                // M-10: validasi format; input aneh (mis. ?bulan=abc) jatuh ke default, bukan 500.
                $b = $this->periodeValid($request->input('bulan'), 'Y-m', $default->get(0) ?? now()->format('Y-m'));
                $filter = ['bulan' => $b];
                $request->merge(['dari' => $b, 'sampai' => $b]);
                $periodeLabel = Carbon::parse($b.'-01')->locale('id')->translatedFormat('F Y');
                break;

            case 'tahun':
                $yInput = $request->input('tahun');
                $y = (is_numeric($yInput) && (int) $yInput >= 2000 && (int) $yInput <= 2100)
                    ? (int) $yInput
                    : (int) ($default->get(0) ?? now()->format('Y'));
                $filter = ['tahun' => $y];
                // M-10: tulis balik nilai tervalidasi agar closure data membaca tahun yang aman.
                $request->merge(['tahun' => $y, 'dari' => "{$y}-01", 'sampai' => "{$y}-12"]);
                $periodeLabel = "Tahun {$y}";
                break;

            case 'tanggal':
                // M-10: validasi format tanggal (Y-m-d).
                $d = $this->periodeValid($request->input('tanggal'), 'Y-m-d', $default->get(0) ?? now()->format('Y-m-d'));
                $filter = ['tanggal' => $d];
                // M-10: tulis balik nilai tervalidasi agar closure data membaca tanggal yang aman.
                $request->merge(['tanggal' => $d]);
                $periodeLabel = Carbon::parse($d)->locale('id')->translatedFormat('d F Y');
                break;

            default: // rentang / tanpa_periode
                $dari = $default->get(0);
                $sampai = $default->get(1, $default->get(0));
                $filter = [];
                if ($tipe === 'rentang') {
                    // M-10: validasi format rentang (Y-m) agar tidak 500 saat input invalid.
                    $dari = $this->periodeValid($request->input('dari'), 'Y-m', $dari);
                    $sampai = $this->periodeValid($request->input('sampai'), 'Y-m', $sampai);
                    $filter = ['dari' => $dari, 'sampai' => $sampai];
                    $labelDari = $dari ? Carbon::parse($dari.'-01')->locale('id')->translatedFormat('M Y') : null;
                    $labelSampai = $sampai ? Carbon::parse($sampai.'-01')->locale('id')->translatedFormat('M Y') : null;
                    $periodeLabel = $labelSampai && $labelSampai !== $labelDari
                        ? "{$labelDari} – {$labelSampai}"
                        : ($labelDari ?? 'Semua Periode');
                } else {
                    $periodeLabel = 'Semua Periode';
                }
                $request->merge(['dari' => $dari, 'sampai' => $sampai]);
                break;
        }

        foreach ($def['filter']['ekstra'] ?? [] as $ekstra) {
            $nama = is_array($ekstra) ? $ekstra['nama'] : $ekstra;
            $filter[$nama] = $request->input($nama, is_array($ekstra) ? ($ekstra['default'] ?? '') : '');
        }

        if (array_key_exists('semua_periode', $filter)) {
            $aktifSemua = $request->boolean('semua_periode');
            $filter['semua_periode'] = $aktifSemua ? '1' : '';
            if ($aktifSemua) {
                $periodeLabel = 'Semua Periode';
            }
        }

        if (array_key_exists('status_pinjaman', $filter)) {
            $statusVal = $filter['status_pinjaman'];
            if (! is_string($statusVal) || ($statusVal !== '' && ! isset(LaporanRegistry::STATUS_PINJAMAN[$statusVal]))) {
                $filter['status_pinjaman'] = '';
                $request->merge(['status_pinjaman' => '']);
            }
        }

        return [$filter, $periodeLabel];
    }

    /**
     * M-10: Validasi nilai periode sebelum diparse Carbon.
     * Mengembalikan nilai apa adanya bila sesuai format, selain itu fallback ke default.
     */
    private function periodeValid($value, string $format, $fallback)
    {
        if (! is_string($value) || $value === '') {
            return $fallback;
        }

        $parsed = \DateTime::createFromFormat('!'.$format, $value);

        return ($parsed && $parsed->format($format) === $value) ? $value : $fallback;
    }

    /** Opsi select filter tambahan. */
    private function opsi(array $def): array
    {
        $perluCabang = false;
        $perluKantong = false;
        $perluStatusPinjaman = false;
        foreach ($def['filter']['ekstra'] ?? [] as $e) {
            $nama = is_array($e) ? $e['nama'] : $e;
            if ($nama === 'cabang') {
                $perluCabang = true;
            }
            if ($nama === 'kantong') {
                $perluKantong = true;
            }
            if ($nama === 'status_pinjaman') {
                $perluStatusPinjaman = true;
            }
        }

        return [
            'cabang' => $perluCabang
                ? Cache::remember('daftar_cabang', 600, fn () => Anggota::query()->whereNotNull('cabang')->distinct()->orderBy('cabang')->pluck('cabang')->values()->all())
                : null,
            'kantong' => $perluKantong
                ? [
                    'pinjaman' => 'Dana Pinjaman',
                    'dana_sosial' => 'Dana Sosial',
                    'simpanan' => 'Simpanan Anggota',
                    'pengembalian_simpanan' => 'Pengembalian Simpanan',
                ]
                : null,
            'status_pinjaman' => $perluStatusPinjaman ? LaporanRegistry::STATUS_PINJAMAN : null,
        ];
    }

    private function namaFile(string $judul, string $periodeLabel): string
    {
        $nama = strtolower(trim(preg_replace('/^Laporan\s+/i', '', $judul)).' '.$periodeLabel);

        return str_replace([' ', '/', ','], '-', preg_replace('/[^a-z0-9\s\/,]/u', '', $nama));
    }
}
