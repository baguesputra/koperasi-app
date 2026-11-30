<?php

namespace App\Exports;

use App\Exports\Sheets\AuditLogSheet;
use App\Models\AuditLog;
use App\Support\AuditCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithDefaultStyles;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Style;

class AuditLogExport implements Export, WithDefaultStyles, WithMultipleSheets
{
    use Exportable;

    private Collection $logs;

    public function __construct(
        Builder|Collection $data
    ) {
        $this->logs = $data instanceof Builder
            ? $data->with('user:id,name,no_karyawan')->latest('created_at')->latest('id')->get()
            : $data;
    }

    public function defaultStyles(Style $defaultStyle): array
    {
        return [
            'font' => ['size' => 9],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_TOP,
                'wrapText' => true,
            ],
        ];
    }

    /**
     * @return array<int, AuditLogSheet>
     */
    public function sheets(): array
    {
        $sheets = [];

        // Sheet 1: Semua Log sesuai filter aktif
        $sheets[] = new AuditLogSheet('Semua Aktivitas', $this->logs);

        // Kelompokkan log berdasarkan katalog kategori agar konsisten dengan UI dan tidak ada modul tertinggal
        $grupOlehKategori = $this->logs->groupBy(fn (AuditLog $log) => AuditCatalog::kategoriAksi($log->aksi));

        foreach (AuditCatalog::grupSheetExcel() as $namaSheet => $kategoriList) {
            $filtered = collect();
            foreach ($kategoriList as $kat) {
                if ($grupOlehKategori->has($kat)) {
                    $filtered = $filtered->merge($grupOlehKategori->get($kat));
                }
            }

            if ($filtered->isNotEmpty()) {
                $sheets[] = new AuditLogSheet($namaSheet, $filtered->sortByDesc('id')->values());
            }
        }

        return $sheets;
    }
}
