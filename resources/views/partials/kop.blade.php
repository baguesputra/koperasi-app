{{-- Kop surat resmi simetris 3 kolom + garis ganda monokrom --}}
@php
    $kopNama = $kopNama ?? config('koperasi.nama', 'KOPERASI KARYAWAN');
    $kopUnit = $kopUnit ?? config('koperasi.unit', 'KARYA MANDIRI DUTA MALL BANJARMASIN');
    $kopAlamat = $kopAlamat ?? config('koperasi.alamat', 'Jalan Jenderal Ahmad Yani KM 2 No. 98, Melayu');
    $kopKontak = $kopKontak ?? trim(collect([config('koperasi.telepon'), config('koperasi.email')])->filter()->join(' | '));
    if (! isset($logoBase64)) {
        $logoPath = public_path('images/logo.png');
        $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath)) : '';
    }
@endphp
<table class="kop-table">
    <tr>
        <td class="kop-logo-cell">
            @if(! empty($logoBase64))
                <img src="{{ $logoBase64 }}" alt="Logo Koperasi" />
            @else
                <div class="kop-logo-fallback">KOP</div>
            @endif
        </td>
        <td class="kop-text-cell">
            <h1 class="kop-nama">{{ $kopNama }}</h1>
            <p class="kop-unit">{{ $kopUnit }}</p>
            <p class="kop-alamat">{{ $kopAlamat }}</p>
            @if(! empty($kopKontak))
                <p class="kop-alamat">{{ $kopKontak }}</p>
            @endif
        </td>
        <td class="kop-spacer-cell">&nbsp;</td>
    </tr>
</table>
<div class="kop-rule"></div>
