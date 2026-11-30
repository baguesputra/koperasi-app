import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Check, Copy, Download, ExternalLink, Printer } from 'lucide-react';

function formatRupiah(n) {
    return 'Rp ' + Number(n ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
}

export default function CetakBukti({ pinjaman, angsuran, totals, kota_ttd }) {
    const [tersalin, setTersalin] = useState(false);

    function handlePrint() {
        window.print();
    }

    async function salinTautan() {
        try {
            await navigator.clipboard.writeText(verificationUrl);
            setTersalin(true);
            setTimeout(() => setTersalin(false), 2000);
        } catch {
            setTersalin(false);
        }
    }

    const anggota = pinjaman.anggota ?? {};
    const rek = pinjaman.rekening ?? {};
    const docNo = pinjaman.nomor_dokumen ?? `PJM-${pinjaman.id}`;
    const tglCetak = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const tglTtd = pinjaman.tanggal_cair || tglCetak;
    const kota = kota_ttd ?? 'Banjarmasin';
    const ketuaNama = pinjaman.disetujui_oleh_ketua_nama ?? 'Ketua Koperasi';
    const verificationUrl = pinjaman.verification_url ?? `${window.location.origin}/verifikasi/bukti/${pinjaman.id}`;
    const downloadUrl = route('pinjaman.cetak-bukti', { pinjaman: pinjaman.id, download: 1 });
    const statusPinjaman = String(pinjaman.status ?? 'aktif').toLowerCase();
    const statusLabel = statusPinjaman === 'lunas' ? 'STATUS: LUNAS' : 'STATUS: AKTIF';

    return (
        <>
            <Head title={`Bukti Pencairan & Perjanjian Pinjaman - ${anggota.nama ?? '-'}`} />

            <style>{`
                @media print {
                    body { background: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
                    .no-print { display: none !important; }
                    .print-area { box-shadow: none !important; border: none !important; border-radius: 0 !important; padding: 0 !important; max-width: none !important; }
                    @page { margin: 1.45cm 1.6cm; }
                }
                .doc-sans { font-family: 'Plus Jakarta Sans', 'DejaVu Sans', ui-sans-serif, system-ui, sans-serif; color: #000; }
            `}</style>

            <div className="doc-sans min-h-screen bg-slate-50 py-6 sm:py-8 px-4">
                <div className="max-w-4xl mx-auto no-print mb-4 flex flex-wrap justify-between items-center gap-3">
                    <div>
                        <h1 className="text-base font-bold text-slate-900">Pratinjau Dokumen Resmi Pinjaman</h1>
                        <p className="text-xs text-slate-500">Format monokrom standar administrasi internal koperasi</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <a
                            href={downloadUrl}
                            className="inline-flex items-center gap-2 px-4 py-2 bg-white border border-slate-300 text-slate-800 text-sm font-semibold rounded-xl hover:bg-slate-100 transition-colors"
                        >
                            <Download size={15} aria-hidden="true" />
                            Unduh PDF Resmi
                        </a>
                        <button
                            type="button"
                            onClick={handlePrint}
                            className="inline-flex items-center gap-2 px-4 py-2 bg-brand-navy text-white text-sm font-semibold rounded-xl hover:bg-brand-navy/90 transition-colors"
                        >
                            <Printer size={15} aria-hidden="true" />
                            Cetak
                        </button>
                    </div>
                </div>

                <div className="print-area max-w-4xl mx-auto bg-white p-6 sm:p-10 border border-slate-300 shadow-sm text-[12.5px] leading-[1.45] text-black">
                    {/* Kop Surat 3 Kolom Simetris */}
                    <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                        <tbody>
                            <tr>
                                <td style={{ width: '68px', verticalAlign: 'middle', textAlign: 'left' }}>
                                    <img src="/images/logo.png" alt="Logo Koperasi" width="58" height="58" style={{ width: '58px', height: '58px', objectFit: 'contain' }} />
                                </td>
                                <td style={{ verticalAlign: 'middle', textAlign: 'center', padding: '0 8px' }}>
                                    <h2 style={{ fontSize: '15pt', fontWeight: 700, margin: 0, letterSpacing: '0.8px', textTransform: 'uppercase', color: '#000' }}>
                                        KOPERASI KARYAWAN
                                    </h2>
                                    <p style={{ fontSize: '10.5pt', fontWeight: 700, margin: '2px 0', letterSpacing: '0.4px', textTransform: 'uppercase', color: '#111' }}>
                                        KARYA MANDIRI DUTA MALL BANJARMASIN
                                    </p>
                                    <p style={{ fontSize: '8.5pt', color: '#333', margin: 0 }}>
                                        Jalan Jenderal Ahmad Yani KM 2 No. 98, Melayu
                                    </p>
                                </td>
                                <td style={{ width: '68px' }}>&nbsp;</td>
                            </tr>
                        </tbody>
                    </table>
                    <div style={{ borderTop: '2.5px solid #000', borderBottom: '1px solid #000', height: '3px', margin: '8px 0 14px 0' }} />

                    {/* Judul Dokumen */}
                    <div style={{ textAlign: 'center', marginBottom: '14px' }}>
                        <p style={{ fontSize: '12pt', fontWeight: 700, margin: '0 0 3px 0', textTransform: 'uppercase', letterSpacing: '0.7px', color: '#000' }}>
                            Bukti Pencairan &amp; Perjanjian Pinjaman Anggota
                        </p>
                        <p style={{ fontSize: '9.5pt', color: '#222', margin: 0 }}>
                            Nomor Dokumen: <strong>{docNo}</strong>
                        </p>
                        <span style={{ display: 'inline-block', marginTop: '6px', padding: '2px 10px', border: '1px solid #000', background: '#F4F4F4', color: '#000', fontSize: '8pt', fontWeight: 700, letterSpacing: '0.6px' }}>
                            {statusLabel}
                        </span>
                    </div>

                    <p style={{ textAlign: 'justify', marginBottom: '12px', color: '#111' }}>
                        Dengan hormat, berdasarkan permohonan fasilitas pinjaman karyawan yang telah disetujui secara berjenjang oleh Pengurus Koperasi, bersama ini diterbitkan bukti pencairan dana beserta jadwal kewajiban angsuran dengan rincian sebagai berikut:
                    </p>

                    {/* Grid 2 Kolom */}
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6 mb-3">
                        <div>
                            <JudulBagian>I. Identitas Karyawan / Anggota</JudulBagian>
                            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                                <tbody>
                                    <KvRow label="Nama Lengkap" value={anggota.nama ?? '-'} bold />
                                    <KvRow label="No. Karyawan" value={anggota.no_karyawan ?? '-'} bold />
                                    {anggota.no_anggota && <KvRow label="No. Anggota" value={anggota.no_anggota} />}
                                    <KvRow label="Jabatan" value={anggota.jabatan ?? '-'} />
                                    <KvRow label="Cabang / Unit" value={`${anggota.cabang ?? '-'} / ${anggota.unit_bisnis ?? '-'}`} />
                                    {(anggota.departemen || anggota.divisi) && (
                                        <KvRow label="Dept. / Divisi" value={[anggota.departemen, anggota.divisi].filter(Boolean).join(' / ') || '-'} />
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <div>
                            <JudulBagian>II. Ringkasan Fasilitas Pinjaman</JudulBagian>
                            <table style={{ width: '100%', borderCollapse: 'collapse' }}>
                                <tbody>
                                    <KvRow label="Nominal Pokok" value={formatRupiah(pinjaman.nominal)} bold />
                                    <KvRow label="Jangka Waktu" value={`${pinjaman.tenor_bulan} Bulan`} bold />
                                    <KvRow label="Suku Bunga" value={`${pinjaman.persentase_bunga}% per bulan (Menurun)`} />
                                    <KvRow label="Tgl. Pengajuan" value={pinjaman.tanggal_pengajuan || '-'} />
                                    <KvRow label="Tgl. Pencairan" value={pinjaman.tanggal_cair || '-'} bold />
                                    <KvRow label="Keperluan" value={pinjaman.keperluan || '-'} />
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div style={{ border: '1px solid #444', background: '#F7F7F7', padding: '6px 10px', fontStyle: 'italic', marginBottom: '14px' }}>
                        <strong>Terbilang:</strong> {pinjaman.terbilang} Rupiah
                    </div>

                    {/* Rekening Tujuan */}
                    <div style={{ marginBottom: '14px' }}>
                        <JudulBagian>III. Rekening Tujuan Pencairan</JudulBagian>
                        <div style={{ border: '1px solid #666', background: '#FAFAFA', padding: '8px 12px' }}>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                <div>
                                    <p style={{ fontSize: '7.5pt', textTransform: 'uppercase', letterSpacing: '0.4px', color: '#444', margin: 0 }}>Bank Tujuan</p>
                                    <p style={{ fontWeight: 700, margin: '2px 0 0 0' }}>{rek.bank || '-'}</p>
                                </div>
                                <div>
                                    <p style={{ fontSize: '7.5pt', textTransform: 'uppercase', letterSpacing: '0.4px', color: '#444', margin: 0 }}>Nomor Rekening</p>
                                    <p style={{ fontWeight: 700, margin: '2px 0 0 0' }}>{rek.no_rekening || '-'}</p>
                                </div>
                                <div>
                                    <p style={{ fontSize: '7.5pt', textTransform: 'uppercase', letterSpacing: '0.4px', color: '#444', margin: 0 }}>Atas Nama</p>
                                    <p style={{ fontWeight: 700, margin: '2px 0 0 0' }}>{rek.atas_nama || '-'}</p>
                                </div>
                            </div>
                            {pinjaman.dicairkan_oleh_nama && (
                                <p style={{ margin: '6px 0 0 0', paddingTop: '6px', borderTop: '1px solid #CCC', fontSize: '8pt', color: '#333' }}>
                                    Dana telah ditransfer / dicairkan oleh Bendahara Koperasi: <strong>{pinjaman.dicairkan_oleh_nama}</strong> pada tanggal {pinjaman.tanggal_cair || '-'}.
                                </p>
                            )}
                        </div>
                    </div>

                    {/* Jadwal Angsuran */}
                    <div style={{ marginBottom: '14px' }}>
                        <JudulBagian>IV. Jadwal Pembayaran Angsuran</JudulBagian>
                        <table style={{ width: '100%', borderCollapse: 'collapse', fontSize: '11.5px' }}>
                            <thead>
                                <tr>
                                    <Th align="center">Ke-</Th>
                                    <Th align="left">Tanggal Jatuh Tempo</Th>
                                    <Th align="right">Angsuran Pokok</Th>
                                    <Th align="right">Bunga</Th>
                                    <Th align="right">Total Angsuran</Th>
                                    <Th align="center">Status</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {angsuran.map((a, idx) => (
                                    <tr key={a.cicilan_ke} style={{ background: idx % 2 === 1 ? '#FAFAFA' : '#FFF' }}>
                                        <Td center>{a.cicilan_ke}</Td>
                                        <Td>{a.tanggal_jatuh_tempo}</Td>
                                        <Td align="right">{formatRupiah(a.nominal_pokok)}</Td>
                                        <Td align="right">{formatRupiah(a.nominal_bunga)}</Td>
                                        <Td align="right" bold>{formatRupiah(a.total_bayar)}</Td>
                                        <Td center>{a.status === 'lunas' ? 'Lunas' : 'Terjadwal'}</Td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot>
                                <tr style={{ background: '#EFEFEF', fontWeight: 700, borderTop: '1.5px solid #000', borderBottom: '3px double #000' }}>
                                    <Td center colSpan={2}>TOTAL KEWAJIBAN ANGSURAN</Td>
                                    <Td align="right">{formatRupiah(totals.pokok)}</Td>
                                    <Td align="right">{formatRupiah(totals.bunga)}</Td>
                                    <Td align="right">{formatRupiah(totals.angsuran)}</Td>
                                    <Td center>{angsuran.length}x</Td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div style={{ border: '1px solid #888', borderLeft: '3px solid #000', background: '#FAFAFA', padding: '7px 10px', fontSize: '11.5px', color: '#222', marginBottom: '12px' }}>
                        <strong>Ketentuan &amp; Pernyataan Peminjam:</strong>{' '}
                        Angsuran dibayarkan setiap bulan paling lambat pada tanggal jatuh tempo melalui pemotongan gaji (<em>payroll</em>) atau transfer rutin sesuai ketentuan Koperasi Karyawan.
                        Keterlambatan pembayaran maupun penyelesaian pengunduran diri sebelum pinjaman lunas tunduk pada Anggaran Dasar dan Anggaran Rumah Tangga (AD/ART) yang berlaku.
                    </div>

                    <p style={{ textAlign: 'justify', marginBottom: '16px', color: '#111' }}>
                        Demikian bukti pencairan dan jadwal angsuran pinjaman ini dibuat dengan sebenarnya sebagai dokumen resmi administrasi internal antara karyawan/anggota dan Koperasi Karyawan.
                    </p>

                    <div style={{ display: 'table', width: '100%', marginTop: '18px' }}>
                        <div style={{ display: 'table-row' }}>
                            <div style={{ display: 'table-cell', width: '50%', textAlign: 'center', verticalAlign: 'top' }}>
                                <div style={{ fontSize: '11.5px', color: '#111' }}>{kota}, {tglTtd}</div>
                                <div style={{ fontSize: '11.5px', fontWeight: 700, marginBottom: '4px' }}>Penerima / Peminjam</div>
                                <div style={{ height: '64px' }} />
                                <span style={{ fontSize: '11.5px', fontWeight: 700, borderTop: '1px solid #000', paddingTop: '4px', display: 'inline-block', minWidth: '170px', textTransform: 'uppercase' }}>
                                    {anggota.nama ?? '-'}
                                </span>
                                <span style={{ fontSize: '10.5px', color: '#333', marginTop: '2px', display: 'block' }}>
                                    No. Karyawan: {anggota.no_karyawan ?? '-'}
                                </span>
                            </div>
                            <div style={{ display: 'table-cell', width: '50%', textAlign: 'center', verticalAlign: 'top' }}>
                                <div style={{ fontSize: '11.5px', color: '#111' }}>{kota}, {tglTtd}</div>
                                <div style={{ fontSize: '11.5px', fontWeight: 700, marginBottom: '4px' }}>Menyetujui, Ketua Koperasi</div>
                                <div style={{ height: '64px', display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: '10.5px', color: '#555', fontStyle: 'italic' }}>
                                    [QR Verifikasi tercetak pada PDF resmi]
                                </div>
                                <span style={{ fontSize: '11.5px', fontWeight: 700, borderTop: '1px solid #000', paddingTop: '4px', display: 'inline-block', minWidth: '170px', textTransform: 'uppercase' }}>
                                    {ketuaNama}
                                </span>
                                <span style={{ fontSize: '10.5px', color: '#333', marginTop: '2px', display: 'block' }}>
                                    Ketua Koperasi
                                </span>
                            </div>
                        </div>
                    </div>

                    <div style={{ textAlign: 'center', marginTop: '18px', paddingTop: '6px', borderTop: '1px solid #666', fontSize: '10.5px', color: '#444' }}>
                        Koperasi Karyawan &bull; Dokumen Resmi {docNo} &bull; Dicetak {tglCetak}
                    </div>

                    <div className="no-print mt-5 rounded-xl border border-slate-200 bg-slate-50 p-4">
                        <p className="text-sm font-bold text-slate-700 mb-1">Tautan verifikasi keaslian</p>
                        <p className="text-xs text-slate-500 mb-2 break-all">{verificationUrl}</p>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={salinTautan}
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-100"
                            >
                                {tersalin ? <Check size={14} /> : <Copy size={14} />}
                                {tersalin ? 'Tersalin' : 'Salin tautan'}
                            </button>
                            <a
                                href={verificationUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-100"
                            >
                                <ExternalLink size={14} />
                                Buka verifikasi
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

function JudulBagian({ children }) {
    return (
        <div style={{ fontSize: '11px', fontWeight: 700, color: '#000', textTransform: 'uppercase', letterSpacing: '0.5px', borderBottom: '1.5px solid #000', paddingBottom: '3px', marginBottom: '6px' }}>
            {children}
        </div>
    );
}

function KvRow({ label, value, bold = false }) {
    return (
        <tr>
            <td style={{ width: '38%', padding: '2.5px 0', color: '#333', verticalAlign: 'top' }}>{label}</td>
            <td style={{ width: '4%', padding: '2.5px 0', color: '#333', textAlign: 'center', verticalAlign: 'top' }}>:</td>
            <td style={{ width: '58%', padding: '2.5px 0', color: '#000', fontWeight: bold ? 700 : 400, verticalAlign: 'top' }}>{value}</td>
        </tr>
    );
}

function Th({ children, align }) {
    return (
        <th style={{ border: '1px solid #999', borderTop: '1px solid #000', borderBottom: '1.5px solid #000', background: '#F0F0F0', padding: '5px 7px', textAlign: align ?? 'left', fontSize: '10.5px', fontWeight: 700, textTransform: 'uppercase', letterSpacing: '0.35px', color: '#000' }}>
            {children}
        </th>
    );
}

function Td({ children, align, center, colSpan, bold = false }) {
    return (
        <td colSpan={colSpan} style={{ border: '1px solid #999', padding: '5px 7px', color: '#000', fontWeight: bold ? 700 : 400, textAlign: center ? 'center' : (align ?? 'left'), fontVariantNumeric: 'tabular-nums' }}>
            {children}
        </td>
    );
}
