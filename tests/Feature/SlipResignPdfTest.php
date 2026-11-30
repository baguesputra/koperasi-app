<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Services\Anggota\ResignService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatDataUji;
use Tests\TestCase;

class SlipResignPdfTest extends TestCase
{
    use MembuatDataUji;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_slip_resign_terunduh_sebagai_pdf(): void
    {
        $anggota = $this->buatAnggota('TOP-900001');
        $aktor = $this->masuk('ADM-000001');

        app(ResignService::class)->proses($anggota, 'Pindah kerja', now()->format('Y-m-d'), $aktor);
        $anggota->refresh();

        $res = $this->get(route('anggota.slip-resign', $anggota));

        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $res->assertHeader('content-disposition', 'attachment; filename=slip-resign-'.$anggota->no_karyawan.'.pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_slip_resign_ditolak_untuk_anggota_belum_resign(): void
    {
        $anggota = $this->buatAnggota('TOP-900002');
        $this->masuk('ADM-000001');

        $this->get(route('anggota.slip-resign', $anggota))->assertNotFound();
    }

    public function test_data_slip_memuat_snapshot_settlement(): void
    {
        $anggota = $this->buatAnggota('TOP-900003');
        $aktor = $this->masuk('ADM-000001');

        app(ResignService::class)->proses($anggota, 'Pindah kerja', now()->format('Y-m-d'), $aktor);

        $data = Anggota::find($anggota->id)->dataSlipResign();

        $this->assertSame($anggota->no_karyawan, $data['anggota']['no_karyawan']);
        $this->assertArrayNotHasKey('no_anggota', $data['anggota']);
        $this->assertArrayHasKey('total_dikembalikan', $data['settlement']);
        $this->assertArrayHasKey('mode', $data['settlement']);
        $this->assertArrayHasKey('rekening_tujuan', $data['settlement']);
        $this->assertArrayHasKey('nama_bendahara', $data['settlement']);
        $this->assertMatchesRegularExpression('#^\d{3}/KOP-RSGN/[IVX]+/\d{4}$#', $data['doc_no']);
    }

    public function test_slip_resign_pdf_mendukung_mode_menunggu_pelunasan_dan_rekening_pencairan(): void
    {
        $anggota = $this->buatAnggota('TOP-900004');
        $anggota->update([
            'status' => 'resign_menunggu',
            'tanggal_resign' => now(),
            'alasan_resign' => 'Mengundurkan diri baik-baik',
            'resign_snapshot_bank' => 'BCA',
            'resign_snapshot_no_rekening' => '1234567890',
            'resign_snapshot_atas_nama' => $anggota->nama,
            'resigned_settlement_json' => [
                'mode' => 'menunggu_pelunasan_akhir',
                'simpanan_pokok_total' => 50_000,
                'simpanan_wajib_total' => 90_000,
                'dana_sosial_hangus' => 10_000,
                'tagihan_pelunasan' => 500_000,
                'alokasi_dari_pokok' => 50_000,
                'alokasi_dari_wajib' => 90_000,
                'terpakai_pelunasan' => 140_000,
                'shortfall' => 360_000,
                'cicilan_akhir_jatuh_tempo' => now()->addMonth()->format('Y-m-d'),
                'kembali_pokok' => 0,
                'kembali_wajib' => 0,
                'total_dikembalikan' => 0,
                'aktor' => 'Sekretaris Koperasi',
                'doc_no' => '099/KOP-RSGN/XI/2026',
            ],
        ]);

        $this->masuk('ADM-000001');
        $res = $this->get(route('anggota.slip-resign', $anggota));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }
}
