<?php

namespace App\Exports\Sheets;

use App\Models\AuditLog;
use App\Support\AuditCatalog;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class AuditLogSheet implements Export, FromCollection, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    private const MAX_ROW_DETAIL_STYLES = 1000;

    private int $rowNumber = 0;

    /** @var array<string, array{aksi: string, label: string, kategori: string, kategori_label: string, tingkat: string, tingkat_label: string}> */
    private array $infoCache = [];

    public function __construct(
        private string $title,
        private Collection $logs
    ) {}

    public function collection(): Collection
    {
        return $this->logs;
    }

    public function title(): string
    {
        // Sheet name di Excel maksimal 31 karakter
        return mb_substr($this->title, 0, 31);
    }

    public function headings(): array
    {
        return [
            'No',
            'Waktu (WITA)',
            'Tingkat',
            'Nama Aktor',
            'No. Karyawan',
            'IP Address',
            'Modul / Kategori',
            'Aksi',
            'Keterangan',
            'Perubahan Data (Sebelum -> Sesudah)',
            'User Agent / Perangkat',
        ];
    }

    /**
     * @param  AuditLog  $row
     */
    public function map($row): array
    {
        $this->rowNumber++;

        $aktorNama = $row->user ? $row->user->name : 'Sistem Otomatis';
        $noKaryawan = $row->user?->no_karyawan ?? '-';
        $info = $this->infoCache[$row->aksi] ??= AuditCatalog::info($row->aksi);

        // Format perubahan diff menjadi teks terstruktur yang mudah dibaca di Excel
        $perubahan = [];
        $dataLama = (array) ($row->data_lama ?? []);
        $dataBaru = (array) ($row->data_baru ?? []);
        $keys = array_unique(array_merge(array_keys($dataLama), array_keys($dataBaru)));

        foreach ($keys as $key) {
            $valLama = $dataLama[$key] ?? null;
            $valBaru = $dataBaru[$key] ?? null;

            if ($valLama !== $valBaru) {
                $strLama = is_array($valLama) ? json_encode($valLama, JSON_UNESCAPED_SLASHES) : ($valLama === null ? 'null' : (string) $valLama);
                $strBaru = is_array($valBaru) ? json_encode($valBaru, JSON_UNESCAPED_SLASHES) : ($valBaru === null ? 'null' : (string) $valBaru);
                $perubahan[] = "[{$key}] {$strLama} -> {$strBaru}";
            }
        }

        $teksPerubahan = empty($perubahan) ? '-' : implode("\n", $perubahan);

        return [
            $this->rowNumber,
            $row->created_at ? $row->created_at->format('Y-m-d H:i:s') : '-',
            $info['tingkat_label'],
            self::amankanTeksExcel($aktorNama),
            self::amankanTeksExcel($noKaryawan),
            $row->ip_address ?? '-',
            $info['kategori_label'],
            "{$info['label']} ({$row->aksi})",
            self::amankanTeksExcel($row->keterangan),
            self::amankanTeksExcel($teksPerubahan),
            self::amankanTeksExcel($row->user_agent ?? '-'),
        ];
    }

    /**
     * Cegah Excel formula injection pada sel teks bebas.
     */
    public static function amankanTeksExcel(?string $teks): string
    {
        if ($teks === null || $teks === '' || $teks === '-') {
            return $teks ?? '-';
        }

        if (strpbrk($teks[0], "=+-@\t\r") !== false) {
            return "'".$teks;
        }

        return $teks;
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,   // No
            'B' => 20,  // Waktu
            'C' => 13,  // Tingkat
            'D' => 24,  // Nama Aktor
            'E' => 15,  // No Karyawan
            'F' => 16,  // IP Address
            'G' => 20,  // Modul
            'H' => 34,  // Aksi
            'I' => 45,  // Keterangan
            'J' => 42,  // Perubahan
            'K' => 30,  // User Agent
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = max(1, $this->logs->count() + 1);

        // Header Style (Baris 1)
        $sheet->getStyle('A1:K1')->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size' => 10,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0F1E36'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);

        $sheet->getRowDimension(1)->setRowHeight(28);

        // Per-cell border & horizontal alignment di-apply hanya untuk sheet <= 1000 baris agar dataset besar tidak bottleneck di PhpSpreadsheet
        if ($lastRow > 1 && $this->logs->count() <= self::MAX_ROW_DETAIL_STYLES) {
            $sheet->getStyle("A2:K{$lastRow}")->applyFromArray([
                'font' => ['size' => 9],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_TOP,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['rgb' => 'CBD5E1'],
                    ],
                ],
            ]);

            $sheet->getStyle("A2:C{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("E2:G{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        return [];
    }
}
