<?php
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

if (! function_exists('formatRupiah')) {
    function formatRupiah($n): string
    {
        return 'Rp '.number_format((float) ($n ?? 0), 0, ',', '.');
    }
}

$kopNama = config('koperasi.nama', 'KOPERASI KARYAWAN');
$kopUnit = config('koperasi.unit', 'KARYA MANDIRI DUTA MALL BANJARMASIN');
$anggota = $pinjaman['anggota'];
$rek = $pinjaman['rekening'] ?? [];

$ketuaNama = $pinjaman['disetujui_oleh_ketua_nama'] ?? 'Ketua Koperasi';
$bendaharaPencair = $pinjaman['dicairkan_oleh_nama'] ?? null;
$docNo = $pinjaman['nomor_dokumen'] ?? ('PJM-'.$pinjaman['id']);
$statusPinjaman = strtolower((string) ($pinjaman['status'] ?? 'aktif'));
$statusLabel = match ($statusPinjaman) {
    'lunas' => 'STATUS: LUNAS',
    default => 'STATUS: AKTIF',
};

$tglCetak = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y, H:i').' WITA';
$kotaTtd = $kota_ttd ?? config('koperasi.kota_ttd', 'Banjarmasin');
$tglTtd = $pinjaman['tanggal_cair'] ?: \Carbon\Carbon::now()->locale('id')->translatedFormat('d F Y');

$verificationUrl = $pinjaman['verification_url'] ?? route('verifikasi.bukti', ['pinjaman' => $pinjaman['id']]);
try {
    $qrCode = new QrCode($verificationUrl, new Encoding('UTF-8'), ErrorCorrectionLevel::Medium, 180, 0);
    $qrPngBase64 = base64_encode((new PngWriter)->write($qrCode)->getString());
} catch (\Throwable $e) {
    $qrPngBase64 = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Bukti Pencairan &amp; Perjanjian Pinjaman - {{ $anggota['nama'] ?? '-' }}</title>
    @include('partials.pdf_styles')
</head>
<body>
    <div class="pdf-footer">
        <table>
            <tr>
                <td>{{ $kopNama }} &bull; Dokumen Resmi {{ $docNo }} &bull; Dicetak {{ $tglCetak }}</td>
                <td class="pdf-footer-right">Halaman <span class="page-num"></span></td>
            </tr>
        </table>
    </div>

    @include('partials.kop')

    <div class="doc-header">
        <p class="doc-title">Bukti Pencairan &amp; Perjanjian Pinjaman Anggota</p>
        <p class="doc-meta">Nomor Dokumen: <strong>{{ $docNo }}</strong></p>
        <span class="status-stamp">{{ $statusLabel }}</span>
    </div>

    <p class="pembuka">
        Dengan hormat, berdasarkan permohonan fasilitas pinjaman karyawan yang telah disetujui secara berjenjang oleh Pengurus Koperasi, bersama ini diterbitkan bukti pencairan dana beserta jadwal kewajiban angsuran dengan rincian sebagai berikut:
    </p>

    <table class="two-col">
        <tr>
            <td class="two-col-cell">
                <div class="section-bar">I. Identitas Karyawan / Anggota</div>
                <table class="kv-table">
                    <tr><td class="kv-lbl">Nama Lengkap</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $anggota['nama'] ?? '-' }}</td></tr>
                    <tr><td class="kv-lbl">No. Karyawan</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $anggota['no_karyawan'] ?? '-' }}</td></tr>
                    @if(! empty($anggota['no_anggota']))
                        <tr><td class="kv-lbl">No. Anggota</td><td class="kv-sep">:</td><td class="kv-val">{{ $anggota['no_anggota'] }}</td></tr>
                    @endif
                    <tr><td class="kv-lbl">Jabatan</td><td class="kv-sep">:</td><td class="kv-val">{{ $anggota['jabatan'] ?? '-' }}</td></tr>
                    <tr><td class="kv-lbl">Cabang / Unit</td><td class="kv-sep">:</td><td class="kv-val">{{ trim(($anggota['cabang'] ?? '-').' / '.($anggota['unit_bisnis'] ?? '-')) }}</td></tr>
                    @if(! empty($anggota['departemen']) || ! empty($anggota['divisi']))
                        <tr><td class="kv-lbl">Dept. / Divisi</td><td class="kv-sep">:</td><td class="kv-val">{{ collect([$anggota['departemen'] ?? null, $anggota['divisi'] ?? null])->filter()->implode(' / ') ?: '-' }}</td></tr>
                    @endif
                </table>
            </td>
            <td class="two-col-gap">&nbsp;</td>
            <td class="two-col-cell">
                <div class="section-bar">II. Ringkasan Fasilitas Pinjaman</div>
                <table class="kv-table">
                    <tr><td class="kv-lbl">Nominal Pokok</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ formatRupiah($pinjaman['nominal'] ?? 0) }}</td></tr>
                    <tr><td class="kv-lbl">Jangka Waktu</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $pinjaman['tenor_bulan'] ?? 0 }} Bulan</td></tr>
                    <tr><td class="kv-lbl">Suku Bunga</td><td class="kv-sep">:</td><td class="kv-val">{{ $pinjaman['persentase_bunga'] ?? 0 }}% per bulan (Menurun)</td></tr>
                    <tr><td class="kv-lbl">Tgl. Pengajuan</td><td class="kv-sep">:</td><td class="kv-val">{{ $pinjaman['tanggal_pengajuan'] ?? '-' }}</td></tr>
                    <tr><td class="kv-lbl">Tgl. Pencairan</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $pinjaman['tanggal_cair'] ?? '-' }}</td></tr>
                    <tr><td class="kv-lbl">Keperluan</td><td class="kv-sep">:</td><td class="kv-val">{{ $pinjaman['keperluan'] ?: '-' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="terbilang-box">
            <strong>Terbilang:</strong> {{ ucfirst(trim((string) ($pinjaman['terbilang'] ?? '-'))) }} Rupiah
        </div>
    </div>

    <div class="section keep-together">
        <div class="section-bar">III. Rekening Tujuan Pencairan</div>
        <div class="info-box">
            <table class="bank-strip">
                <tr>
                    <td>
                        <p class="bank-lbl">Bank Tujuan</p>
                        <p class="bank-val">{{ $rek['bank'] ?? '-' }}</p>
                    </td>
                    <td>
                        <p class="bank-lbl">Nomor Rekening</p>
                        <p class="bank-val">{{ $rek['no_rekening'] ?? '-' }}</p>
                    </td>
                    <td>
                        <p class="bank-lbl">Atas Nama</p>
                        <p class="bank-val">{{ $rek['atas_nama'] ?? '-' }}</p>
                    </td>
                </tr>
            </table>
            @if(! empty($bendaharaPencair))
                <p style="margin: 5px 0 0 0; font-size: 7.6pt; color: #333333; border-top: 0.75px solid #CCCCCC; padding-top: 4px;">
                    Dana telah ditransfer / dicairkan oleh Bendahara Koperasi: <strong>{{ $bendaharaPencair }}</strong> pada tanggal {{ $pinjaman['tanggal_cair'] ?? '-' }}.
                </p>
            @endif
        </div>
    </div>

    <div class="section">
        <div class="section-bar">IV. Jadwal Pembayaran Angsuran</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th class="text-center" style="width: 7%;">Ke-</th>
                    <th style="width: 24%;">Tanggal Jatuh Tempo</th>
                    <th class="text-right" style="width: 19%;">Angsuran Pokok</th>
                    <th class="text-right" style="width: 17%;">Bunga</th>
                    <th class="text-right" style="width: 20%;">Total Angsuran</th>
                    <th class="text-center" style="width: 13%;">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($angsuran as $a)
                    @php
                        $stAngsuran = ($a['status'] ?? 'belum_bayar') === 'lunas' ? 'Lunas' : 'Terjadwal';
                    @endphp
                    <tr>
                        <td class="text-center num">{{ $a['cicilan_ke'] }}</td>
                        <td>{{ $a['tanggal_jatuh_tempo'] }}</td>
                        <td class="text-right num">{{ formatRupiah($a['nominal_pokok']) }}</td>
                        <td class="text-right num">{{ formatRupiah($a['nominal_bunga']) }}</td>
                        <td class="text-right num" style="font-weight: 700;">{{ formatRupiah($a['total_bayar']) }}</td>
                        <td class="text-center">{{ $stAngsuran }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" class="text-center">TOTAL KEWAJIBAN ANGSURAN</td>
                    <td class="text-right num">{{ formatRupiah($totals['pokok'] ?? 0) }}</td>
                    <td class="text-right num">{{ formatRupiah($totals['bunga'] ?? 0) }}</td>
                    <td class="text-right num">{{ formatRupiah($totals['angsuran'] ?? 0) }}</td>
                    <td class="text-center">{{ count($angsuran) }}x</td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="section keep-together">
        <div class="notice-box">
            <strong>Ketentuan &amp; Pernyataan Peminjam:</strong>
            Angsuran dibayarkan setiap bulan paling lambat pada tanggal jatuh tempo melalui pemotongan gaji (<em>payroll</em>) atau transfer rutin sesuai ketentuan Koperasi Karyawan.
            Keterlambatan pembayaran maupun penyelesaian pengunduran diri sebelum pinjaman lunas tunduk pada Anggaran Dasar dan Anggaran Rumah Tangga (AD/ART) yang berlaku.
        </div>
    </div>

    <p class="penutup">
        Demikian bukti pencairan dan jadwal angsuran pinjaman ini dibuat dengan sebenarnya sebagai dokumen resmi administrasi internal antara karyawan/anggota dan {{ $kopNama }}.
    </p>

    <div class="sig-block">
        <table class="sig-table">
            <tr>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Penerima / Peminjam</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $anggota['nama'] ?? '-' }}</span>
                    <span class="sig-sub">No. Karyawan: {{ $anggota['no_karyawan'] ?? '-' }}</span>
                </td>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Menyetujui, Ketua Koperasi</div>
                    <div class="sig-qr">
                        <img src="data:image/png;base64,{{ $qrPngBase64 }}" width="74" height="74" alt="QR Verifikasi" />
                    </div>
                    <span class="sig-name">{{ $ketuaNama }}</span>
                    <span class="sig-sub">Pindai QR untuk verifikasi keaslian dokumen</span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
