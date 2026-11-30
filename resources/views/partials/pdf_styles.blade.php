{{-- Stylesheet bersama seluruh dokumen PDF resmi Koperasi Karyawan (100% Monokrom Formal) --}}
@php
    $isLandscape = ! empty($landscape);
    $isPadat = ! empty($padat);
@endphp
<style>
    @page {
        margin: {{ $isLandscape ? '1.3cm 1.4cm 1.75cm 1.4cm' : '1.45cm 1.6cm 1.9cm 1.6cm' }};
    }

    body {
        font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
        margin: 0;
        padding: 0;
        background: #ffffff;
        color: #000000;
        font-size: {{ $isPadat ? '7.8pt' : ($isLandscape ? '8.5pt' : '9.2pt') }};
        line-height: 1.42;
    }

    /* Fixed Footer Kompatibel DomPDF (nomor halaman aktif) */
    .pdf-footer {
        position: fixed;
        bottom: -1.15cm;
        left: 0;
        right: 0;
        border-top: 0.75px solid #666666;
        padding-top: 4px;
        font-size: 7.2pt;
        color: #444444;
    }
    .pdf-footer table {
        width: 100%;
        border-collapse: collapse;
    }
    .pdf-footer td {
        border: none;
        padding: 0;
        vertical-align: middle;
    }
    .pdf-footer-right {
        text-align: right;
        white-space: nowrap;
    }
    .page-num:after {
        content: counter(page);
    }

    /* Kop Surat 3 Kolom Simetris + Garis Ganda Resmi */
    .kop-table {
        width: 100%;
        border-collapse: collapse;
    }
    .kop-logo-cell {
        width: {{ $isLandscape ? '56px' : '64px' }};
        vertical-align: middle;
        text-align: left;
        padding: 0;
    }
    .kop-logo-cell img {
        width: {{ $isLandscape ? '48px' : '56px' }};
        height: {{ $isLandscape ? '48px' : '56px' }};
    }
    .kop-logo-fallback {
        width: {{ $isLandscape ? '48px' : '56px' }};
        height: {{ $isLandscape ? '48px' : '56px' }};
        border: 1.5px solid #000000;
        color: #000000;
        text-align: center;
        font-weight: 700;
        font-size: 10pt;
        line-height: {{ $isLandscape ? '48px' : '56px' }};
    }
    .kop-text-cell {
        vertical-align: middle;
        text-align: center;
        padding: 0 8px;
    }
    .kop-spacer-cell {
        width: {{ $isLandscape ? '56px' : '64px' }};
        padding: 0;
    }
    .kop-nama {
        font-size: {{ $isLandscape ? '12.5pt' : '13.5pt' }};
        font-weight: 700;
        margin: 0;
        letter-spacing: 0.8px;
        text-transform: uppercase;
        color: #000000;
    }
    .kop-unit {
        font-size: {{ $isLandscape ? '9.5pt' : '10pt' }};
        font-weight: 700;
        margin: 1px 0 2px 0;
        letter-spacing: 0.4px;
        text-transform: uppercase;
        color: #111111;
    }
    .kop-alamat {
        font-size: 7.5pt;
        color: #333333;
        margin: 0;
        line-height: 1.3;
    }
    .kop-rule {
        border-top: 2.25px solid #000000;
        border-bottom: 0.75px solid #000000;
        height: 2px;
        margin: 7px 0 11px 0;
    }

    /* Header Judul Dokumen */
    .doc-header {
        text-align: center;
        margin-bottom: 11px;
    }
    .doc-title {
        font-size: {{ $isLandscape ? '11pt' : '11.5pt' }};
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.7px;
        margin: 0 0 3px 0;
        color: #000000;
    }
    .doc-meta {
        font-size: 8.5pt;
        color: #222222;
        margin: 0;
    }
    .status-stamp {
        display: inline-block;
        margin-top: 5px;
        padding: 2px 9px;
        border: 1px solid #000000;
        background: #F4F4F4;
        color: #000000;
        font-size: 7.5pt;
        font-weight: 700;
        letter-spacing: 0.6px;
        text-transform: uppercase;
    }

    .pembuka {
        text-align: justify;
        margin: 0 0 10px 0;
        font-size: 8.8pt;
        color: #111111;
    }

    /* Grid 2 Kolom Sejajar */
    .two-col {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        margin-bottom: 10px;
    }
    .two-col-cell {
        width: 48.5%;
        vertical-align: top;
        padding: 0;
    }
    .two-col-gap {
        width: 3%;
        padding: 0;
    }

    /* Judul Seksi */
    .section {
        margin-bottom: 10px;
    }
    .section-bar {
        font-size: 8.2pt;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        color: #000000;
        border-bottom: 1.25px solid #000000;
        padding: 0 0 3px 0;
        margin: 0 0 6px 0;
    }

    /* Tabel Key-Value */
    .kv-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 8.4pt;
    }
    .kv-table td {
        padding: 2.2px 0;
        vertical-align: top;
        border: none;
    }
    .kv-lbl {
        width: 38%;
        color: #333333;
    }
    .kv-sep {
        width: 3%;
        text-align: center;
        color: #333333;
    }
    .kv-val {
        width: 59%;
        color: #000000;
    }
    .kv-bold {
        font-weight: 700;
    }

    /* Kotak Terbilang & Rekening & Catatan */
    .terbilang-box {
        border: 0.75px solid #444444;
        background: #F7F7F7;
        padding: 5px 9px;
        font-size: 8.3pt;
        font-style: italic;
        color: #111111;
        margin-top: 6px;
    }
    .info-box {
        border: 0.75px solid #666666;
        background: #FAFAFA;
        padding: 7px 10px;
    }
    .bank-strip {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .bank-strip td {
        width: 33.33%;
        padding: 1px 6px 1px 0;
        vertical-align: top;
        border: none;
    }
    .bank-lbl {
        font-size: 7.2pt;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #444444;
        margin: 0 0 1px 0;
    }
    .bank-val {
        font-size: 8.6pt;
        font-weight: 700;
        color: #000000;
        margin: 0;
    }
    .notice-box {
        border: 0.75px solid #888888;
        border-left: 2.5px solid #000000;
        background: #FAFAFA;
        padding: 6px 10px;
        font-size: 8pt;
        color: #222222;
        line-height: 1.45;
    }

    /* Tabel Data Resmi (Jadwal, Pelunasan, Laporan) */
    table.data-table {
        width: 100%;
        border-collapse: collapse;
        font-size: {{ $isPadat ? '7.2pt' : ($isLandscape ? '8pt' : '8.2pt') }};
    }
    table.data-table thead {
        display: table-header-group;
    }
    table.data-table tr {
        page-break-inside: avoid;
    }
    table.data-table th,
    table.data-table td {
        border: 0.75px solid #999999;
        padding: {{ $isPadat ? '3.5px 5px' : '4.5px 7px' }};
        vertical-align: top;
    }
    table.data-table th {
        background: #F0F0F0;
        color: #000000;
        font-weight: 700;
        text-transform: uppercase;
        font-size: {{ $isPadat ? '6.8pt' : '7.4pt' }};
        letter-spacing: 0.35px;
        border-top: 1px solid #000000;
        border-bottom: 1.25px solid #000000;
        text-align: left;
    }
    table.data-table tbody tr:nth-child(even) td {
        background: #FAFAFA;
    }
    table.data-table tr.section td {
        background: #EAEAEA !important;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 7.4pt;
        letter-spacing: 0.4px;
        color: #000000;
        border-top: 1px solid #555555;
        border-bottom: 1px solid #555555;
    }
    table.data-table tr.subtotal td {
        background: #F4F4F4 !important;
        font-weight: 700;
        color: #000000;
    }
    table.data-table tfoot td {
        background: #EFEFEF;
        font-weight: 700;
        color: #000000;
        border-top: 1.25px solid #000000;
        border-bottom: 3px double #000000;
    }
    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .text-left { text-align: left !important; }
    .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .keep-together { page-break-inside: avoid; }

    /* Penutup & Blok Tanda Tangan */
    .penutup {
        text-align: justify;
        margin: 8px 0 4px 0;
        font-size: 8.6pt;
        color: #111111;
    }
    .sig-block {
        page-break-inside: avoid;
        margin-top: 14px;
        width: 100%;
    }
    .sig-table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
    }
    .sig-cell {
        text-align: center;
        vertical-align: top;
        padding: 0 8px;
    }
    .sig-place {
        font-size: 8.2pt;
        color: #111111;
        margin-bottom: 2px;
    }
    .sig-role-top {
        font-size: 8.4pt;
        font-weight: 700;
        color: #000000;
        margin-bottom: 4px;
    }
    .sig-space {
        height: 54px;
    }
    .sig-qr {
        margin: 3px auto 4px auto;
    }
    .sig-name {
        display: inline-block;
        min-width: 150px;
        border-top: 1px solid #000000;
        padding-top: 3px;
        font-size: 8.4pt;
        font-weight: 700;
        text-transform: uppercase;
        color: #000000;
    }
    .sig-sub {
        display: block;
        font-size: 7.4pt;
        color: #333333;
        margin-top: 1px;
    }
</style>
