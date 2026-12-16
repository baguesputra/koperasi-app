<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ShuTransferBatchExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithStyles, WithTitle
{
    private int $dataCount = 0;

    /**
     * @param  Collection<int, array<string, mixed>>  $items
     */
    public function __construct(
        private int $tahunBuku,
        private Collection $items,
        private string $labelJudul = 'Siap Transfer',
    ) {
        $this->dataCount = $this->items->count();
    }

    public function title(): string
    {
        return "Transfer SHU {$this->tahunBuku}";
    }

    public function headings(): array
    {
        return [
            'No',
            'No. Karyawan',
            'Nama Anggota',
            'Cabang',
            'Nama Bank',
            'No. Rekening',
            'Atas Nama',
            'Nominal SHU (Rp)',
            'Status Pilihan',
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'F'], true) && $cell->getRow() > 1 && $value !== null && $value !== '') {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function array(): array
    {
        $rows = [];
        $no = 1;
        $total = 0.0;

        foreach ($this->items as $item) {
            $nominal = (float) ($item['shu_bersih'] ?? 0);
            $total += $nominal;
            $rekNomor = (string) ($item['rekening_nomor'] ?? '');
            $statusLabel = match ($item['pilihan_anggota'] ?? 'belum') {
                'cairkan' => ! empty($item['pilihan_otomatis']) ? 'Cairkan (Otomatis)' : 'Siap Dicairkan',
                default => 'Belum Memilih',
            };
            if ($rekNomor === '') {
                $statusLabel .= ' — Rekening Kosong';
            }

            $rows[] = [
                $no++,
                ExcelSanitizer::teks($item['no_karyawan'] ?? null, preserveEmpty: true),
                ExcelSanitizer::teks($item['nama'] ?? null, preserveEmpty: true),
                ExcelSanitizer::teks($item['cabang'] ?? '-'),
                ExcelSanitizer::teks($item['rekening_bank'] ?? '-'),
                ExcelSanitizer::teks($rekNomor, preserveEmpty: true),
                ExcelSanitizer::teks($item['rekening_atas_nama'] ?? '-'),
                $nominal,
                $statusLabel,
            ];
        }

        $rows[] = [
            '',
            '',
            "TOTAL ({$this->labelJudul}: {$this->dataCount} anggota)",
            '',
            '',
            '',
            '',
            round($total, 2),
            '',
        ];

        return $rows;
    }

    public function columnFormats(): array
    {
        return [
            'B' => NumberFormat::FORMAT_TEXT,
            'F' => NumberFormat::FORMAT_TEXT,
            'H' => '#,##0',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $this->dataCount + 2;

        $sheet->getStyle('A1:I1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 10],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0'],
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN],
            ],
        ]);

        if ($this->dataCount > 0) {
            $sheet->getStyle("A2:I{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle('A2:A'.($lastRow - 1))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $sheet->getStyle("A{$lastRow}:I{$lastRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'F1F5F9'],
            ],
        ]);

        return [];
    }
}
