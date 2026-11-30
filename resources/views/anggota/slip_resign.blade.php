<?php
if (! function_exists('formatRupiah')) {
    function formatRupiah($n): string
    {
        return 'Rp '.number_format((float) ($n ?? 0), 0, ',', '.');
    }
}

if (! function_exists('tanggalIndonesia')) {
    function tanggalIndonesia($tgl): string
    {
        if (! $tgl) {
            return '-';
        }
        try {
            return \Carbon\Carbon::parse($tgl)->locale('id')->translatedFormat('d F Y');
        } catch (\Throwable $e) {
            return (string) $tgl;
        }
    }
}

$kopNama = config('koperasi.nama', 'KOPERASI KARYAWAN');
$docNo = $doc_no ?? 'RSGN-DRAFT';
$tglCetak = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y, H:i').' WITA';
$kotaTtd = $kota_ttd ?? config('koperasi.kota_ttd', 'Banjarmasin');
$tglTtd = tanggalIndonesia($settlement['tanggal_proses'] ?? $anggota['tanggal_resign'] ?? null);

$rincian = $settlement['pinjaman_rincian'] ?? [];
$rek = $settlement['rekening_tujuan'] ?? null;
$mode = $settlement['mode'] ?? 'selesai';
$statusPencairan = $settlement['status_pencairan'] ?? null;
$isShortfall = $mode === 'menunggu_pelunasan_akhir' || ($anggota['status'] ?? '') === 'resign_menunggu';

$statusLabel = match (true) {
    $isShortfall => 'STATUS: MENUNGGU PELUNASAN AKHIR',
    $statusPencairan === 'dicairkan' => 'STATUS: SELESAI & DICAIRKAN',
    ($settlement['total_dikembalikan'] ?? 0) > 0 && $statusPencairan === 'menunggu' => 'STATUS: MENUNGGU PENCAIRAN BENDAHARA',
    default => 'STATUS: SELESAI',
};

$pokok = (float) ($settlement['simpanan_pokok_total'] ?? 0);
$wajib = (float) ($settlement['simpanan_wajib_total'] ?? 0);
$tabunganSaldo = (float) ($settlement['kembali_tabungan'] ?? 0);
$tabunganBungaProrata = (float) ($settlement['tabungan_bunga_prorata'] ?? 0);
$subtotalHak = $pokok + $wajib + $tabunganSaldo;

$tagihanPelunasan = (float) ($settlement['tagihan_pelunasan'] ?? 0);
$alokasiPokok = (float) ($settlement['alokasi_dari_pokok'] ?? 0);
$alokasiWajib = (float) ($settlement['alokasi_dari_wajib'] ?? 0);
$terpakaiPelunasan = (float) ($settlement['terpakai_pelunasan'] ?? ($alokasiPokok + $alokasiWajib));
$danaSosial = (float) ($settlement['dana_sosial_hangus'] ?? 0);

$sekretarisNama = $settlement['aktor'] ?? 'Sekretaris Koperasi';
$bendaharaNama = $settlement['dicairkan_oleh'] ?? ($settlement['nama_bendahara'] ?? 'Bendahara Koperasi');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Slip Penyelesaian Keanggotaan - {{ $anggota['nama'] ?? '-' }}</title>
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
        <p class="doc-title">Slip Penyelesaian Keanggotaan &amp; Pengembalian Simpanan</p>
        <p class="doc-meta">Nomor Dokumen: <strong>{{ $docNo }}</strong></p>
        <span class="status-stamp">{{ $statusLabel }}</span>
    </div>

    <p class="pembuka">
        Dengan hormat, sehubungan dengan pengajuan pengunduran diri karyawan dari keanggotaan {{ $kopNama }}, bersama ini disampaikan ikhtisar resmi perhitungan hak simpanan, pelunasan kewajiban pinjaman, serta penyelesaian administrasi keanggotaan sebagai berikut:
    </p>

    <div class="section">
        <div class="section-bar">I. Identitas Karyawan / Anggota</div>
        <table class="two-col" style="margin-bottom: 0;">
            <tr>
                <td class="two-col-cell">
                    <table class="kv-table">
                        <tr><td class="kv-lbl">Nama Lengkap</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $anggota['nama'] ?? '-' }}</td></tr>
                        <tr><td class="kv-lbl">No. Karyawan</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $anggota['no_karyawan'] ?? '-' }}</td></tr>
                        <tr><td class="kv-lbl">Jabatan</td><td class="kv-sep">:</td><td class="kv-val">{{ $anggota['jabatan'] ?? '-' }}</td></tr>
                        <tr><td class="kv-lbl">Cabang / Unit</td><td class="kv-sep">:</td><td class="kv-val">{{ trim(($anggota['cabang'] ?? '-').' / '.($anggota['unit_bisnis'] ?? '-')) }}</td></tr>
                    </table>
                </td>
                <td class="two-col-gap">&nbsp;</td>
                <td class="two-col-cell">
                    <table class="kv-table">
                        <tr><td class="kv-lbl">Dept. / Divisi</td><td class="kv-sep">:</td><td class="kv-val">{{ collect([$anggota['departemen'] ?? null, $anggota['divisi'] ?? null])->filter()->implode(' / ') ?: '-' }}</td></tr>
                        <tr><td class="kv-lbl">Tgl. Bergabung</td><td class="kv-sep">:</td><td class="kv-val">{{ $anggota['tanggal_jadi_anggota'] ?? '-' }}</td></tr>
                        <tr><td class="kv-lbl">Tgl. Efektif Resign</td><td class="kv-sep">:</td><td class="kv-val kv-bold">{{ $anggota['tanggal_resign'] ?? '-' }}</td></tr>
                        <tr><td class="kv-lbl">Alasan Resign</td><td class="kv-sep">:</td><td class="kv-val">{{ $anggota['alasan_resign'] ?? '-' }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    <div class="section">
        <div class="section-bar">II. Ikhtisar Perhitungan Hak &amp; Kewajiban</div>
        <table class="data-table">
            <thead>
                <tr>
                    <th style="width: 48%;">Komponen Perhitungan</th>
                    <th style="width: 30%;">Keterangan</th>
                    <th class="text-right" style="width: 22%;">Jumlah (Rp)</th>
                </tr>
            </thead>
            <tbody>
                <tr class="section">
                    <td colspan="3">A. Hak Simpanan &amp; Tabungan Anggota</td>
                </tr>
                <tr>
                    <td>Simpanan Pokok</td>
                    <td>Akumulasi simpanan pokok</td>
                    <td class="text-right num">{{ formatRupiah($pokok) }}</td>
                </tr>
                <tr>
                    <td>Simpanan Wajib</td>
                    <td>Akumulasi simpanan wajib</td>
                    <td class="text-right num">{{ formatRupiah($wajib) }}</td>
                </tr>
                @if($tabunganSaldo > 0 || ! empty($settlement['tabungan_no_rekening']))
                    <tr>
                        <td>Tabungan Sukarela ({{ $settlement['tabungan_no_rekening'] ?? '-' }})</td>
                        <td>
                            Termasuk bunga pro-rata{{ $tabunganBungaProrata > 0 ? ' '.formatRupiah($tabunganBungaProrata) : '' }}
                        </td>
                        <td class="text-right num">{{ formatRupiah($tabunganSaldo) }}</td>
                    </tr>
                @endif
                <tr class="subtotal">
                    <td colspan="2">Subtotal Hak Simpanan &amp; Tabungan</td>
                    <td class="text-right num">{{ formatRupiah($subtotalHak) }}</td>
                </tr>

                <tr class="section">
                    <td colspan="3">B. Kewajiban &amp; Pelunasan Pinjaman</td>
                </tr>
                @if(count($rincian) > 0)
                    @foreach($rincian as $idx => $r)
                        <tr>
                            <td>Pelunasan Pinjaman #{{ $idx + 1 }}</td>
                            <td>
                                Pokok awal {{ formatRupiah($r['nominal_awal'] ?? 0) }} &bull; Sisa {{ $r['sisa_cicilan'] ?? 0 }}x cicilan
                            </td>
                            <td class="text-right num">({{ formatRupiah($r['sisa_tagihan'] ?? 0) }})</td>
                        </tr>
                    @endforeach
                @else
                    <tr>
                        <td>Kewajiban Pinjaman Aktif</td>
                        <td>Tidak terdapat pinjaman aktif berjalan</td>
                        <td class="text-right num">{{ formatRupiah(0) }}</td>
                    </tr>
                @endif
                @if($tagihanPelunasan > 0)
                    <tr>
                        <td>Alokasi Pemotongan dari Simpanan</td>
                        <td>Pokok {{ formatRupiah($alokasiPokok) }} + Wajib {{ formatRupiah($alokasiWajib) }}</td>
                        <td class="text-right num">({{ formatRupiah($terpakaiPelunasan) }})</td>
                    </tr>
                @endif

                <tr class="section">
                    <td colspan="3">C. Informasi Dana Sosial</td>
                </tr>
                <tr>
                    <td>Akumulasi Dana Sosial</td>
                    <td>Tidak dikembalikan (ketentuan AD/ART Koperasi)</td>
                    <td class="text-right num">{{ formatRupiah($danaSosial) }}</td>
                </tr>
            </tbody>
            <tfoot>
                @if($isShortfall)
                    <tr>
                        <td colspan="2">SISA KEWAJIBAN CICILAN AKHIR (Jatuh Tempo: {{ tanggalIndonesia($settlement['cicilan_akhir_jatuh_tempo'] ?? null) }})</td>
                        <td class="text-right num">{{ formatRupiah($settlement['shortfall'] ?? 0) }}</td>
                    </tr>
                @else
                    <tr>
                        <td colspan="2">TOTAL PENGEMBALIAN BERSIH KEPADA ANGGOTA</td>
                        <td class="text-right num">{{ formatRupiah($settlement['total_dikembalikan'] ?? 0) }}</td>
                    </tr>
                @endif
            </tfoot>
        </table>

        @if($isShortfall)
            <div class="terbilang-box">
                <strong>Keterangan Penyelesaian:</strong> Hak simpanan telah seluruhnya dialokasikan untuk pelunasan sebagian kewajiban pinjaman (Pengembalian tunai: {{ formatRupiah(0) }}). Sisa kewajiban cicilan akhir sebesar <strong>{{ formatRupiah($settlement['shortfall'] ?? 0) }}</strong> diselesaikan melalui Bendahara Koperasi sebelum tanggal {{ tanggalIndonesia($settlement['cicilan_akhir_jatuh_tempo'] ?? null) }}.
            </div>
        @else
            <div class="terbilang-box">
                <strong>Terbilang:</strong> {{ ucfirst(trim((string) ($settlement['terbilang_total'] ?? 'nol'))) }} Rupiah
                @if(($settlement['total_dikembalikan'] ?? 0) > 0)
                    &nbsp;(Rincian: Simpanan Pokok {{ formatRupiah($settlement['kembali_pokok'] ?? 0) }}, Simpanan Wajib {{ formatRupiah($settlement['kembali_wajib'] ?? 0) }}@if($tabunganSaldo > 0), Tabungan {{ formatRupiah($tabunganSaldo) }}@endif)
                @endif
            </div>
        @endif
    </div>

    @if(! $isShortfall && ($rek || ($settlement['total_dikembalikan'] ?? 0) > 0))
        <div class="section keep-together">
            <div class="section-bar">III. Rekening Tujuan &amp; Status Pencairan Dana</div>
            <div class="info-box">
                <table class="bank-strip">
                    <tr>
                        <td>
                            <p class="bank-lbl">Bank Tujuan</p>
                            <p class="bank-val">{{ $rek['nama_bank'] ?? '-' }}</p>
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
                <p style="margin: 5px 0 0 0; font-size: 7.6pt; color: #333333; border-top: 0.75px solid #CCCCCC; padding-top: 4px;">
                    @if($statusPencairan === 'dicairkan')
                        Status Pencairan: <strong>Telah dicairkan</strong> pada tanggal {{ tanggalIndonesia($settlement['tanggal_pencairan'] ?? null) }} oleh {{ $bendaharaNama }}.
                    @elseif(($settlement['total_dikembalikan'] ?? 0) <= 0)
                        Status Pencairan: <strong>Selesai</strong> (tidak terdapat sisa dana yang dikembalikan).
                    @else
                        Status Pencairan: <strong>Menunggu proses pencairan</strong> oleh Bendahara Koperasi melalui kas koperasi.
                    @endif
                </p>
            </div>
        </div>
    @endif

    <div class="section keep-together">
        <div class="notice-box">
            <strong>Keterangan Administrasi Keanggotaan:</strong>
            Berdasarkan ketentuan Anggaran Dasar dan Anggaran Rumah Tangga {{ $kopNama }}, Dana Sosial merupakan dana kebersamaan yang tidak dikembalikan.
            Terhitung mulai tanggal efektif pengunduran diri tersebut di atas, status keanggotaan karyawan yang bersangkutan dinyatakan berakhir dan akses layanan portal anggota ditutup secara otomatis.
        </div>
    </div>

    <p class="penutup">
        Pengurus {{ $kopNama }} mengucapkan terima kasih atas partisipasi dan kontribusi selama menjadi anggota. Demikian slip penyelesaian keanggotaan ini diterbitkan sebagai dokumen resmi administrasi internal perusahaan dan koperasi.
    </p>

    <div class="sig-block">
        <table class="sig-table">
            <tr>
                <td class="sig-cell" style="width: 33.33%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Karyawan / Penerima</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $anggota['nama'] ?? '-' }}</span>
                    <span class="sig-sub">No. Karyawan: {{ $anggota['no_karyawan'] ?? '-' }}</span>
                </td>
                <td class="sig-cell" style="width: 33.33%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Diproses oleh, Sekretaris</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $sekretarisNama }}</span>
                    <span class="sig-sub">Sekretaris Koperasi</span>
                </td>
                <td class="sig-cell" style="width: 33.33%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Dicairkan / Mengetahui</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $bendaharaNama }}</span>
                    <span class="sig-sub">Bendahara Koperasi</span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
