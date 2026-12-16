<?php

namespace Tests\Feature;

use App\Exports\ArrayExport;
use App\Exports\ExcelSanitizer;
use App\Exports\ShuTransferBatchExport;
use Tests\TestCase;

class HardeningAddonGelombangBTest extends TestCase
{
    public function test_excel_sanitizer_menetralkan_payload_formula_dan_menjaga_nilai_valid(): void
    {
        $this->assertSame("'=SUM(A1)", ExcelSanitizer::sel('=SUM(A1)'));
        $this->assertSame("'+cmd|'/C calc'!A0", ExcelSanitizer::sel("+cmd|'/C calc'!A0"));
        $this->assertSame("'-2+3", ExcelSanitizer::sel('-2+3'));
        $this->assertSame("'@SUM(1,2)", ExcelSanitizer::sel('@SUM(1,2)'));
        $this->assertSame("' =1+1", ExcelSanitizer::sel(' =1+1'));
        $this->assertSame("'\t=1+1", ExcelSanitizer::sel("\t=1+1"));

        $this->assertSame('-', ExcelSanitizer::sel('-'));
        $this->assertSame('—', ExcelSanitizer::sel('—'));
        $this->assertSame('-150000', ExcelSanitizer::sel('-150000'));
        $this->assertSame(250000, ExcelSanitizer::sel(250000));
        $this->assertSame(125000.5, ExcelSanitizer::sel(125000.5));
        $this->assertNull(ExcelSanitizer::sel(null));

        $export = new ArrayExport([
            ['Nama', 'Saldo'],
            ['=IMPORTXML("http://evil.test","//a")', 500000],
            ['Budi Santoso', '-100000'],
        ]);

        $rows = $export->array();
        $this->assertSame("'=IMPORTXML(\"http://evil.test\",\"//a\")", $rows[1][0]);
        $this->assertSame(500000, $rows[1][1]);
        $this->assertSame('Budi Santoso', $rows[2][0]);
        $this->assertSame('-100000', $rows[2][1]);
    }

    public function test_shu_transfer_batch_export_menetralkan_formula_injection_input_anggota(): void
    {
        $export = new ShuTransferBatchExport(2026, collect([
            [
                'no_karyawan' => 'TOP-001',
                'nama' => '=HYPERLINK("http://evil.test","Klik")',
                'cabang' => 'Banjarmasin',
                'rekening_bank' => '+CMD|foo',
                'rekening_nomor' => '1234567890',
                'rekening_atas_nama' => '@Attacker',
                'shu_bersih' => 1500000.0,
                'pilihan_anggota' => 'cairkan',
                'pilihan_otomatis' => false,
            ],
        ]));

        $rows = $export->array();
        $this->assertSame('TOP-001', $rows[0][1]);
        $this->assertSame("'=HYPERLINK(\"http://evil.test\",\"Klik\")", $rows[0][2]);
        $this->assertSame("'+CMD|foo", $rows[0][4]);
        $this->assertSame('1234567890', $rows[0][5]);
        $this->assertSame("'@Attacker", $rows[0][6]);
        $this->assertSame(1500000.0, $rows[0][7]);
    }

    public function test_dompdf_config_menonaktifkan_php_javascript_remote_dan_http(): void
    {
        $options = config('dompdf.options');

        $this->assertFalse($options['enable_php']);
        $this->assertFalse($options['enable_javascript']);
        $this->assertFalse($options['enable_remote']);
        $this->assertArrayHasKey('data://', $options['allowed_protocols']);
        $this->assertArrayHasKey('file://', $options['allowed_protocols']);
        $this->assertArrayNotHasKey('http://', $options['allowed_protocols']);
        $this->assertArrayNotHasKey('https://', $options['allowed_protocols']);
    }
}
