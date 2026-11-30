{{-- Template PDF formal monokrom Laporan Neraca Skontro 2 sisi bersebelahan (dompdf landscape) --}}
@php
    $rupiah = fn ($n) => is_numeric($n) ? 'Rp '.number_format((float) $n, 0, ',', '.') : $n;
    $kopNama = config('koperasi.nama', 'KOPERASI KARYAWAN');
    $kotaTtd = $kota_ttd ?? config('koperasi.kota_ttd', 'Banjarmasin');
    $tglCetak = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y, H:i').' WITA';
    $tglTtd = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y');
    $bendahara = $bendaharaNama ?? 'Bendahara Koperasi';
    $ketua = $ketuaNama ?? 'Ketua Koperasi';

    $skontro = $hasil['skontro'];
    $ratakanSisi = function (array $sisi): array {
        $rows = [];
        foreach ($sisi['kelompok'] ?? [] as $k) {
            $rows[] = ['type' => 'section', 'label' => $k['judul'], 'nilai' => null];
            foreach ($k['baris'] ?? [] as $b) {
                $rows[] = ['type' => 'data', 'label' => $b['label'], 'nilai' => $b['nilai']];
            }
            if (! empty($k['subtotal'])) {
                $rows[] = ['type' => 'subtotal', 'label' => $k['subtotal']['label'], 'nilai' => $k['subtotal']['nilai']];
            }
        }

        return $rows;
    };

    $kiriRows = $ratakanSisi($skontro['kiri']);
    $kananRows = $ratakanSisi($skontro['kanan']);
    $maxRows = max(count($kiriRows), count($kananRows));

    $kosong = ['type' => 'empty', 'label' => '', 'nilai' => null];
    while (count($kiriRows) < $maxRows) {
        $kiriRows[] = $kosong;
    }
    while (count($kananRows) < $maxRows) {
        $kananRows[] = $kosong;
    }

    $seimbang = (bool) ($skontro['seimbang'] ?? false);
    $selisih = (float) ($skontro['selisih'] ?? 0);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judul }} - {{ $periodeLabel }}</title>
    @include('partials.pdf_styles', ['landscape' => true])
    <style>
        table.skontro {
            width: 100%;
            border-collapse: collapse;
            font-size: 8pt;
            table-layout: fixed;
        }
        table.skontro thead {
            display: table-header-group;
        }
        table.skontro th,
        table.skontro td {
            border: 0.75px solid #999999;
            padding: 3.8px 6px;
        }
        table.skontro th {
            text-transform: uppercase;
            font-size: 7.5pt;
            letter-spacing: 0.4px;
            background: #F0F0F0;
            color: #000000;
            border-top: 1px solid #000000;
            border-bottom: 1.25px solid #000000;
            text-align: left;
        }
        table.skontro td.section {
            background: #EAEAEA;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 7.4pt;
            letter-spacing: 0.4px;
            border-top: 1px solid #555555;
            border-bottom: 1px solid #555555;
        }
        table.skontro td.subtotal {
            background: #F4F4F4;
            font-weight: 700;
        }
        table.skontro td.empty {
            color: transparent;
        }
        table.skontro th.skontro-spacer,
        table.skontro td.skontro-spacer {
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
        }
        table.skontro tfoot td:not(.skontro-spacer) {
            font-weight: 700;
            background: #EFEFEF;
            border-top: 1.25px solid #000000;
            border-bottom: 3px double #000000;
        }
    </style>
</head>
<body>
    <div class="pdf-footer">
        <table>
            <tr>
                <td>{{ $kopNama }} &bull; {{ $judul }} (Per {{ $periodeLabel }}) &bull; Dicetak {{ $tglCetak }}</td>
                <td class="pdf-footer-right">Halaman <span class="page-num"></span></td>
            </tr>
        </table>
    </div>

    @include('partials.kop')

    <div class="doc-header">
        <p class="doc-title">{{ $judul }}</p>
        <p class="doc-meta">Posisi Keuangan Per Tanggal: <strong>{{ $periodeLabel }}</strong></p>
    </div>

    <table class="skontro">
        <colgroup>
            <col style="width: 31%;">
            <col style="width: 17.5%;">
            <col style="width: 3%;">
            <col style="width: 31%;">
            <col style="width: 17.5%;">
        </colgroup>
        <thead>
            <tr>
                <th>{{ $skontro['kiri']['judul'] }}</th>
                <th class="text-right">Nilai (Rp)</th>
                <th class="skontro-spacer">&nbsp;</th>
                <th>{{ $skontro['kanan']['judul'] }}</th>
                <th class="text-right">Nilai (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @for($i = 0; $i < $maxRows; $i++)
                @php
                    $l = $kiriRows[$i];
                    $r = $kananRows[$i];
                    $renderSisi = function (array $item) use ($rupiah): array {
                        if ($item['type'] === 'section') {
                            return ['section', $item['label'], null];
                        }
                        if ($item['type'] === 'empty') {
                            return ['empty', "\u{00A0}", "\u{00A0}"];
                        }
                        $isSubtotal = $item['type'] === 'subtotal';
                        $nilaiText = (! $isSubtotal && (float) $item['nilai'] == 0.0) ? '-' : $rupiah($item['nilai']);

                        return [$isSubtotal ? 'subtotal' : '', $item['label'], $nilaiText];
                    };
                    [$lCls, $lLbl, $lVal] = $renderSisi($l);
                    [$rCls, $rLbl, $rVal] = $renderSisi($r);
                @endphp
                <tr>
                    @if($l['type'] === 'section')
                        <td colspan="2" class="section">{{ $lLbl }}</td>
                    @else
                        <td class="{{ $lCls }}">{{ $lLbl }}</td>
                        <td class="text-right num {{ $lCls }}">{{ $lVal }}</td>
                    @endif

                    <td class="skontro-spacer">&nbsp;</td>

                    @if($r['type'] === 'section')
                        <td colspan="2" class="section">{{ $rLbl }}</td>
                    @else
                        <td class="{{ $rCls }}">{{ $rLbl }}</td>
                        <td class="text-right num {{ $rCls }}">{{ $rVal }}</td>
                    @endif
                </tr>
            @endfor
        </tbody>
        <tfoot>
            <tr>
                <td>{{ $skontro['kiri']['total']['label'] }}</td>
                <td class="text-right num">{{ $rupiah($skontro['kiri']['total']['nilai']) }}</td>
                <td class="skontro-spacer">&nbsp;</td>
                <td>{{ $skontro['kanan']['total']['label'] }}</td>
                <td class="text-right num">{{ $rupiah($skontro['kanan']['total']['nilai']) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="section keep-together" style="margin-top: 9px;">
        <div class="info-box" style="padding: 6px 9px;">
            <table style="width: 100%; border-collapse: collapse; font-size: 8.2pt;">
                <tr>
                    <td style="border: none; padding: 0;">
                        Total Aktiva: <strong>{{ $rupiah($skontro['kiri']['total']['nilai']) }}</strong>
                        &nbsp;&bull;&nbsp;
                        Total Kewajiban &amp; Modal: <strong>{{ $rupiah($skontro['kanan']['total']['nilai']) }}</strong>
                    </td>
                    <td style="border: none; padding: 0; text-align: right; font-weight: 700;">
                        Selisih: {{ $rupiah($selisih) }} &mdash; {{ $seimbang ? 'SEIMBANG' : 'TIDAK SEIMBANG' }}
                    </td>
                </tr>
            </table>
        </div>
    </div>

    @if(! empty($hasil['catatan']))
        <div class="section keep-together" style="margin-top: 7px;">
            <div class="notice-box">{{ $hasil['catatan'] }}</div>
        </div>
    @endif

    <div class="sig-block" style="margin-top: 12px;">
        <table class="sig-table">
            <tr>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Dibuat / Diperiksa oleh</div>
                    <div class="sig-space" style="height: 44px;"></div>
                    <span class="sig-name">{{ $bendahara }}</span>
                    <span class="sig-sub">Bendahara Koperasi</span>
                </td>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Diketahui / Disetujui oleh</div>
                    <div class="sig-space" style="height: 44px;"></div>
                    <span class="sig-name">{{ $ketua }}</span>
                    <span class="sig-sub">Ketua Koperasi</span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
