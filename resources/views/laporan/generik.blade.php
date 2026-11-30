{{-- Template PDF generik formal monokrom untuk seluruh laporan tabel (dompdf) --}}
@php
    $rupiah = fn ($n) => is_numeric($n) ? 'Rp '.number_format((float) $n, 0, ',', '.') : $n;
    $landscape = count($hasil['kolom']) > 6;
    $padat = count($hasil['kolom']) > 8;
    $kopNama = config('koperasi.nama', 'KOPERASI KARYAWAN');
    $kotaTtd = $kota_ttd ?? config('koperasi.kota_ttd', 'Banjarmasin');
    $tglCetak = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y, H:i').' WITA';
    $tglTtd = \Carbon\Carbon::now()->timezone('Asia/Makassar')->locale('id')->translatedFormat('d F Y');
    $bendahara = $bendaharaNama ?? 'Bendahara Koperasi';
    $ketua = $ketuaNama ?? 'Ketua Koperasi';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>{{ $judul }} - {{ $periodeLabel }}</title>
    @include('partials.pdf_styles', ['landscape' => $landscape, 'padat' => $padat])
</head>
<body>
    <div class="pdf-footer">
        <table>
            <tr>
                <td>{{ $kopNama }} &bull; {{ $judul }} ({{ $periodeLabel }}) &bull; Dicetak {{ $tglCetak }}</td>
                <td class="pdf-footer-right">Halaman <span class="page-num"></span></td>
            </tr>
        </table>
    </div>

    @include('partials.kop')

    <div class="doc-header">
        <p class="doc-title">{{ $judul }}</p>
        <p class="doc-meta">Periode: <strong>{{ $periodeLabel }}</strong></p>
    </div>

    @if(count($hasil['rows']) === 0)
        <p style="text-align: center; font-style: italic; color: #444444; margin: 28px 0;">
            Tidak terdapat data transaksi atau catatan pada periode ini.
        </p>
    @else
        <table class="data-table">
            <thead>
                <tr>
                    @foreach($hasil['kolom'] as $i => $label)
                        <th class="{{ in_array($i, $hasil['rataKanan']) ? 'text-right' : '' }}">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($hasil['rows'] as $ri => $row)
                    @if(($hasil['gayaBaris'][$ri] ?? null) === 'section')
                        <tr class="section">
                            <td colspan="{{ count($hasil['kolom']) }}">{{ $row[0] }}</td>
                        </tr>
                    @else
                        @php $isSubtotal = ($hasil['gayaBaris'][$ri] ?? null) === 'subtotal'; @endphp
                        <tr class="{{ $isSubtotal ? 'subtotal' : '' }}">
                            @foreach($row as $i => $cell)
                                @php
                                    $rataKanan = in_array($i, $hasil['rataKanan']);
                                    if ($cell === null) {
                                        $tampil = '';
                                    } elseif ($rataKanan && is_numeric($cell)) {
                                        $tampil = (! $isSubtotal && (float) $cell == 0.0) ? '-' : $rupiah($cell);
                                    } else {
                                        $tampil = $cell;
                                    }
                                @endphp
                                <td class="{{ $rataKanan ? 'text-right num' : '' }}">{{ $tampil }}</td>
                            @endforeach
                        </tr>
                    @endif
                @endforeach
            </tbody>
            @if($hasil['totals'])
                <tfoot>
                    <tr>
                        @foreach($hasil['totals'] as $i => $cell)
                            @php $rataKanan = in_array($i, $hasil['rataKanan']); @endphp
                            <td class="{{ $rataKanan ? 'text-right num' : '' }}">
                                {{ $cell === null ? '' : (is_numeric($cell) && $rataKanan ? $rupiah($cell) : $cell) }}
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    @endif

    @if(! empty($hasil['ringkasan']))
        <div class="section keep-together" style="margin-top: 10px;">
            <div class="info-box">
                <table class="kv-table">
                    @foreach($hasil['ringkasan'] as [$label, $nilai])
                        <tr>
                            <td class="kv-lbl" style="width: 58%;">{{ $label }}</td>
                            <td class="kv-sep">:</td>
                            <td class="kv-val kv-bold text-right">{{ $nilai }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
        </div>
    @endif

    @if(! empty($hasil['catatan']))
        <div class="section keep-together" style="margin-top: 8px;">
            <div class="notice-box">{{ $hasil['catatan'] }}</div>
        </div>
    @endif

    <div class="sig-block">
        <table class="sig-table">
            <tr>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Dibuat / Diperiksa oleh</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $bendahara }}</span>
                    <span class="sig-sub">Bendahara Koperasi</span>
                </td>
                <td class="sig-cell" style="width: 50%;">
                    <div class="sig-place">{{ $kotaTtd }}, {{ $tglTtd }}</div>
                    <div class="sig-role-top">Diketahui / Disetujui oleh</div>
                    <div class="sig-space"></div>
                    <span class="sig-name">{{ $ketua }}</span>
                    <span class="sig-sub">Ketua Koperasi</span>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
