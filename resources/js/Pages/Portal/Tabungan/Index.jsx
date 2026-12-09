import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    ArrowDownCircle, ArrowUpCircle, CheckCircle2, Clock, Copy, Check,
    Eye, EyeOff, FileText, Info, Landmark, Lock, Percent, ShieldCheck, Upload, Wallet, X, XCircle,
} from 'lucide-react';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import ChipNominal from '@/Components/ui/ChipNominal';
import Drawer from '@/Components/ui/Drawer';
import { DrawerBody, DrawerFooter, DrawerFooterActions, DrawerSection } from '@/Components/ui/DrawerSection';
import FormField from '@/Components/ui/FormField';
import Nominal, { usePrivasiNominal } from '@/Components/ui/Nominal';
import Pagination from '@/Components/ui/Pagination';
import PortalPageHeader from '@/Components/ui/PortalPageHeader';
import Select from '@/Components/ui/Select';
import StatusBadge from '@/Components/ui/StatusBadge';
import CurrencyField from '@/Components/ui/CurrencyField';
import TextField from '@/Components/ui/TextField';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';
import PinCodeInput from '@/Components/security/PinCodeInput';

const jenisLabel = {
    setor: 'Setoran',
    tarik: 'Penarikan',
    bunga: 'Bunga Tabungan',
    koreksi_masuk: 'Koreksi Masuk',
    koreksi_keluar: 'Koreksi Keluar',
    tutup_rekening: 'Penutupan Rekening',
};

const NAMA_BULAN_ID = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

function formatBulanPeriode(ym) {
    if (!ym || typeof ym !== 'string') return '-';
    const match = ym.match(/^(\d{4})-(\d{2})$/);
    if (!match) return ym;
    const nama = NAMA_BULAN_ID[Number(match[2]) - 1];
    return nama ? `${nama} ${match[1]}` : ym;
}

function maskRekening(nomor, tampil) {
    if (!nomor) return '-';
    const teks = String(nomor);
    if (tampil) return teks;
    if (teks.length <= 4) return '••••';
    return `•••• ${teks.slice(-4)}`;
}

export default function Index({
    rekening,
    setting,
    syarat,
    estimasiBunga,
    ringkasanBunga,
    pengajuanList = [],
    riwayatTransaksi,
    riwayatBunga = [],
    rekeningAnggota = [],
    filters = {},
    hasPin = false,
}) {
    const { flash } = usePage().props;
    const [nominalTampil, alihNominal] = usePrivasiNominal();
    const [tab, setTab] = useState('mutasi');
    const [showSetorDrawer, setShowSetorDrawer] = useState(false);
    const [showTarikDrawer, setShowTarikDrawer] = useState(false);
    const [salinBerhasil, setSalinBerhasil] = useState('');
    const [statusDitutup, setStatusDitutup] = useState(false);

    const bukaForm = useForm({ setuju_syarat: false });
    const hariIni = new Date().toISOString().slice(0, 10);

    const setorForm = useForm({
        nominal: '',
        tanggal_transaksi: hariIni,
        bukti: null,
        catatan: '',
    });

    const tarikForm = useForm({
        tutup_rekening: false,
        nominal: '',
        kanal: rekeningAnggota.length > 0 ? 'transfer' : 'tunai',
        rekening_anggota_id: rekeningAnggota.find((r) => r.is_default)?.id ?? rekeningAnggota[0]?.id ?? '',
        catatan: '',
        pin: '',
    });

    function salinTeks(label, teks) {
        if (!teks || !navigator.clipboard) return;
        navigator.clipboard.writeText(teks);
        setSalinBerhasil(label);
        setTimeout(() => setSalinBerhasil(''), 1800);
    }

    function submitBuka(e) {
        e.preventDefault();
        bukaForm.post(route('portal.tabungan.buka'), withIdempotencyKey({ preserveScroll: true }));
    }

    function submitSetor(e) {
        e.preventDefault();
        setorForm.post(route('portal.tabungan.setor'), {
            ...withIdempotencyKey({
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setorForm.reset('nominal', 'bukti', 'catatan');
                    setShowSetorDrawer(false);
                },
            }),
        });
    }

    function submitTarik(e) {
        e.preventDefault();
        tarikForm.post(
            route('portal.tabungan.tarik'),
            withIdempotencyKey({
                preserveScroll: true,
                onSuccess: () => {
                    tarikForm.reset('nominal', 'catatan', 'pin', 'tutup_rekening');
                    setShowTarikDrawer(false);
                },
            })
        );
    }

    function filterJenis(jenis) {
        router.get(route('portal.tabungan.index'), jenis ? { jenis } : {}, { preserveState: true, preserveScroll: true });
    }

    const eyeAction = (
        <button
            type="button"
            onClick={alihNominal}
            aria-label={nominalTampil ? 'Sembunyikan nominal' : 'Tampilkan nominal'}
            className="w-9 h-9 rounded-full flex items-center justify-center text-slate-500 hover:text-brand-navy active:scale-95 transition-all"
        >
            {nominalTampil ? <EyeOff size={18} /> : <Eye size={18} />}
        </button>
    );

    const statusRekening = rekening?.status ?? null;

    return (
        <AnggotaLayout mobileTitle="Tabungan Anggota" backHref={route('portal.dashboard')} mobileAction={eyeAction}>
            <Head title="Tabungan Anggota" />

            <PortalPageHeader
                backHref={route('portal.dashboard')}
                breadcrumbs={[
                    { label: 'Beranda', href: route('portal.dashboard') },
                    { label: 'Tabungan Anggota' },
                ]}
                rightExtra={
                    <button
                        type="button"
                        onClick={alihNominal}
                        aria-pressed={nominalTampil}
                        className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border border-slate-200/95 bg-white text-xs font-semibold text-slate-700 hover:text-brand-navy hover:border-slate-300 shadow-[0_1px_2px_rgba(15,30,54,0.05)] transition-colors cursor-pointer"
                    >
                        {nominalTampil ? <EyeOff size={14} aria-hidden="true" /> : <Eye size={14} aria-hidden="true" />}
                        <span>{nominalTampil ? 'Sembunyikan Nominal' : 'Tampilkan Nominal'}</span>
                    </button>
                }
                className="mb-3.5"
            />

            {flash?.status && !statusDitutup && (
                <div
                    role="status"
                    className="mb-4 rounded-2xl bg-emerald-50/90 border border-emerald-200 px-4 py-3 text-sm font-semibold text-emerald-900 flex items-center justify-between gap-3"
                >
                    <div className="flex items-center gap-2.5 min-w-0">
                        <CheckCircle2 size={18} className="shrink-0 text-brand-green-dark" aria-hidden="true" />
                        <span>{flash.status}</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => setStatusDitutup(true)}
                        aria-label="Tutup pemberitahuan"
                        className="p-1 rounded-lg text-emerald-700 hover:bg-emerald-100 transition-colors shrink-0 cursor-pointer"
                    >
                        <X size={15} />
                    </button>
                </div>
            )}

            {/* STATE 1: BELUM PUNYA REKENING / DITOLAK / DITUTUP */}
            {(!statusRekening || statusRekening === 'ditolak' || statusRekening === 'ditutup') && (
                <div className="space-y-4">
                    {statusRekening === 'ditolak' && (() => {
                        const catatanPenolakan = rekening.catatan_pengurus
                            || rekening.catatan_ketua
                            || rekening.catatan_bendahara
                            || rekening.catatan_admin;
                        return (
                            <div className="rounded-2xl bg-rose-50/90 border border-rose-200 p-4 flex items-start gap-3">
                                <XCircle size={20} className="text-rose-600 shrink-0 mt-0.5" />
                                <div className="text-sm text-rose-900">
                                    <p className="font-bold">Pengajuan Pembukaan Sebelumnya Ditolak</p>
                                    {catatanPenolakan && <p className="mt-1">Catatan Pengurus: {catatanPenolakan}</p>}
                                    <p className="mt-1 text-xs text-rose-700">Anda dapat mengajukan ulang pembukaan rekening di bawah ini.</p>
                                </div>
                            </div>
                        );
                    })()}

                    {statusRekening === 'ditutup' && (
                        <div className="rounded-2xl bg-slate-50 border border-slate-200 p-4 flex items-start gap-3">
                            <Info size={20} className="text-slate-600 shrink-0 mt-0.5" />
                            <div className="text-sm text-slate-700">
                                <p className="font-bold">Rekening Sebelumnya ({rekening.no_rekening}) Telah Ditutup</p>
                                <p className="mt-0.5 text-xs text-slate-500">Ditutup pada {rekening.tanggal_tutup}. Anda dapat mengajukan pembukaan rekening baru kapan saja.</p>
                            </div>
                        </div>
                    )}

                    <section className="pd-band pd-band--compact">
                        <div className="pd-band__header">
                            <span className="pd-band__status-pill">
                                <Percent size={11} aria-hidden="true" />
                                <span>PROGRAM TABUNGAN</span>
                            </span>
                            <span className="px-2.5 py-0.5 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold text-emerald-200 tabular-nums">
                                Bunga {setting.suku_bunga_aktif}% / thn
                            </span>
                        </div>

                        <div className="relative z-[1]">
                            <h1 className="text-lg sm:text-xl font-bold text-white leading-snug">
                                Tabungan Sukarela Berbunga Harian
                            </h1>
                            <p className="text-xs text-slate-300/85 mt-0.5 leading-relaxed">
                                {setting.metode_bunga_label}, dikreditkan otomatis setiap akhir bulan.
                            </p>
                        </div>

                        <div className="relative z-[1] grid grid-cols-2 sm:grid-cols-4 gap-x-4 gap-y-2.5 pt-2.5 border-t border-white/10">
                            <div className="min-w-0">
                                <p className="text-[11px] text-slate-300/75">Minimal Setor</p>
                                <p className="text-sm font-bold text-white tabular-nums mt-0.5">{formatRupiah(setting.min_setor)}</p>
                            </div>
                            <div className="pl-3 border-l border-white/10 sm:pl-4 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Saldo Mengendap</p>
                                <p className="text-sm font-bold text-white tabular-nums mt-0.5">{formatRupiah(setting.saldo_minimal)}</p>
                            </div>
                            <div className="sm:pl-4 sm:border-l sm:border-white/10 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Minimal Tarik</p>
                                <p className="text-sm font-bold text-white tabular-nums mt-0.5">{formatRupiah(setting.min_tarik)}</p>
                            </div>
                            <div className="pl-3 border-l border-white/10 sm:pl-4 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Masa Tunggu Tarik</p>
                                <p className="text-sm font-bold text-emerald-300 tabular-nums mt-0.5">
                                    {(setting.masa_tunggu_tarik_bulan ?? 12) > 0
                                        ? `${setting.masa_tunggu_tarik_bulan ?? 12} Bulan`
                                        : 'Tanpa Tunggu'}
                                </p>
                            </div>
                        </div>

                        {(setting.masa_tunggu_tarik_bulan ?? 12) > 0 && (
                            <p className="relative z-[1] pt-2.5 border-t border-white/10 text-[11px] text-amber-200/90 flex items-center gap-2">
                                <Lock size={13} className="shrink-0 text-amber-300" aria-hidden="true" />
                                <span>
                                    Selama {setting.masa_tunggu_tarik_bulan ?? 12} bulan awal, saldo belum dapat ditarik namun setoran tetap bebas ditambah kapan saja (kecuali resign).
                                </span>
                            </p>
                        )}
                    </section>

                    <Card>
                        <h3 className="text-base font-bold text-slate-800 mb-3 flex items-center gap-2">
                            <ShieldCheck size={18} className="text-brand-green-dark" />
                            Ketentuan Pembukaan Rekening ({syarat?.versi})
                        </h3>
                        <ul className="grid grid-cols-1 md:grid-cols-2 gap-2.5 mb-4">
                            {(syarat?.poin ?? []).map((p, idx) => (
                                <li key={idx} className="rounded-xl bg-slate-50 border border-slate-200/70 p-3">
                                    <p className="text-sm font-semibold text-slate-800">{p.judul}</p>
                                    <p className="text-xs text-slate-600 mt-0.5 leading-relaxed">{p.deskripsi}</p>
                                </li>
                            ))}
                        </ul>

                        {!setting.buka_rekening_aktif ? (
                            <div className="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-sm text-amber-800">
                                Pembukaan rekening tabungan baru sedang ditutup sementara oleh pengurus koperasi.
                            </div>
                        ) : (
                            <form onSubmit={submitBuka} className="space-y-4">
                                <label className="flex items-start gap-3 cursor-pointer rounded-xl border border-slate-200 p-3.5 hover:bg-slate-50 transition-colors">
                                    <input
                                        type="checkbox"
                                        checked={bukaForm.data.setuju_syarat}
                                        onChange={(e) => bukaForm.setData('setuju_syarat', e.target.checked)}
                                        className="mt-0.5 w-4 h-4 rounded border-slate-300 text-brand-green focus:ring-brand-green"
                                    />
                                    <span className="text-sm text-slate-700 leading-relaxed">
                                        Saya telah membaca dan menyetujui seluruh ketentuan Tabungan Anggota Koperasi Karya Mandiri.
                                    </span>
                                </label>
                                {(bukaForm.errors.setuju_syarat || bukaForm.errors.buka) && (
                                    <p className="text-xs font-medium text-red-600">{bukaForm.errors.setuju_syarat || bukaForm.errors.buka}</p>
                                )}
                                <Button type="submit" disabled={bukaForm.processing || !bukaForm.data.setuju_syarat} className="w-full sm:w-auto">
                                    {bukaForm.processing ? 'Mengirim Pengajuan...' : 'Ajukan Pembukaan Tabungan'}
                                </Button>
                            </form>
                        )}
                    </Card>
                </div>
            )}

            {/* STATE 2: PENGAJUAN SEDANG DIPROSES (3 TAHAP) */}
            {['diajukan', 'approved_admin', 'approved_bendahara'].includes(statusRekening) && (
                <Card className="border-amber-200/80">
                    <div className="flex items-start gap-3.5">
                        <span className="w-10 h-10 rounded-xl bg-amber-50 border border-amber-200/70 text-amber-700 flex items-center justify-center shrink-0">
                            <Clock size={20} />
                        </span>
                        <div className="flex-1 min-w-0">
                            <div className="flex items-center gap-2 flex-wrap">
                                <h1 className="text-base font-bold text-slate-800">Pengajuan Pembukaan Rekening Diproses</h1>
                                <StatusBadge status={statusRekening} />
                            </div>
                            <p className="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">
                                Diajukan pada <strong>{rekening.tanggal_pengajuan}</strong> (Sekretaris &rarr; Bendahara &rarr; Ketua Koperasi).
                                Nomor rekening terbit otomatis setelah disetujui Ketua Koperasi.
                            </p>
                            <div className="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                {[
                                    { no: 1, label: 'Verifikasi Sekretaris', selesai: ['approved_admin', 'approved_bendahara'].includes(statusRekening), aktif: statusRekening === 'diajukan' },
                                    { no: 2, label: 'Tinjauan Bendahara', selesai: statusRekening === 'approved_bendahara', aktif: statusRekening === 'approved_admin' },
                                    { no: 3, label: 'Persetujuan Ketua', selesai: false, aktif: statusRekening === 'approved_bendahara' },
                                ].map((step) => (
                                    <div
                                        key={step.label}
                                        className={`px-3 py-2 rounded-xl border text-xs font-semibold flex items-center gap-2 ${
                                            step.selesai
                                                ? 'bg-emerald-50/80 border-emerald-200 text-emerald-800'
                                                : step.aktif
                                                ? 'bg-amber-50/80 border-amber-300 text-amber-900'
                                                : 'bg-slate-50/80 border-slate-200/80 text-slate-400'
                                        }`}
                                    >
                                        <span className={`w-5 h-5 rounded-full inline-flex items-center justify-center text-[11px] font-bold shrink-0 ${
                                            step.selesai
                                                ? 'bg-brand-green text-white'
                                                : step.aktif
                                                ? 'bg-amber-500 text-white'
                                                : 'bg-slate-200 text-slate-500'
                                        }`}>
                                            {step.selesai ? <Check size={12} /> : step.no}
                                        </span>
                                        <span>{step.label}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                </Card>
            )}

            {/* STATE 3: REKENING AKTIF */}
            {statusRekening === 'aktif' && (
                <div className="space-y-4">
                    {/* Compact Hero Card Rekening */}
                    <section className="pd-band pd-band--compact">
                        <div className="pd-band__header flex-wrap">
                            <div className="flex items-center gap-2 min-w-0 flex-wrap">
                                <span className="pd-band__status-pill">
                                    <span className="pd-band__status-dot" aria-hidden="true" />
                                    REKENING AKTIF
                                </span>
                                <span className="font-mono text-xs sm:text-sm font-bold text-white/95 tracking-wide">
                                    {rekening.no_rekening}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => salinTeks('rek', rekening.no_rekening)}
                                    className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-white/10 hover:bg-white/20 text-[11px] font-medium text-slate-200 transition-colors cursor-pointer"
                                    title="Salin nomor rekening"
                                >
                                    {salinBerhasil === 'rek' ? <Check size={11} className="text-emerald-300" /> : <Copy size={11} />}
                                    <span>{salinBerhasil === 'rek' ? 'Tersalin' : 'Salin'}</span>
                                </button>
                            </div>

                            <span className="px-2.5 py-0.5 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold text-emerald-200 tabular-nums">
                                Bunga {setting.suku_bunga_aktif}% / thn
                            </span>
                        </div>

                        <div className="relative z-[1] flex flex-col sm:flex-row sm:items-end justify-between gap-3 pt-1">
                            <div>
                                <p className="text-[11px] font-medium text-slate-300/80 leading-tight">
                                    Saldo Tabungan Saat Ini
                                </p>
                                <p className="mt-0.5 text-2xl sm:text-3xl font-extrabold text-emerald-300 tabular-nums leading-tight">
                                    <Nominal nilai={rekening.saldo} tampil={nominalTampil} />
                                </p>
                            </div>

                            <div className="grid grid-cols-2 sm:flex sm:items-center gap-2 shrink-0">
                                <button
                                    type="button"
                                    onClick={() => setShowSetorDrawer(true)}
                                    className="px-4 min-h-[38px] rounded-xl bg-brand-green hover:bg-brand-green-dark text-white font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-1.5 transition-colors shadow-xs cursor-pointer"
                                >
                                    <ArrowDownCircle size={15} aria-hidden="true" />
                                    <span>Setor</span>
                                </button>
                                {rekening.bisa_tarik !== false ? (
                                    <button
                                        type="button"
                                        onClick={() => setShowTarikDrawer(true)}
                                        className="px-4 min-h-[38px] rounded-xl bg-white/12 border border-white/20 hover:bg-white/20 text-white font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                                    >
                                        <ArrowUpCircle size={15} aria-hidden="true" />
                                        <span>Tarik</span>
                                    </button>
                                ) : (
                                    <button
                                        type="button"
                                        disabled
                                        title={`Penarikan baru dibuka mulai ${rekening.tanggal_bisa_tarik ?? '-'}`}
                                        className="px-3.5 min-h-[38px] rounded-xl bg-white/10 border border-white/10 text-slate-300 font-semibold text-xs sm:text-sm inline-flex items-center justify-center gap-1.5 cursor-not-allowed opacity-75"
                                    >
                                        <Lock size={14} aria-hidden="true" />
                                        <span>Terkunci</span>
                                    </button>
                                )}
                            </div>
                        </div>

                        <div className="relative z-[1] grid grid-cols-2 sm:grid-cols-3 gap-x-4 gap-y-2 pt-2.5 border-t border-white/10">
                            <div className="col-span-2 sm:col-span-1 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Est. Bunga Bulan Ini</p>
                                <p className="text-sm font-bold text-emerald-300 tabular-nums mt-0.5 truncate">
                                    +<Nominal nilai={estimasiBunga?.bunga_bersih ?? 0} tampil={nominalTampil} />
                                    {estimasiBunga?.sudah_diposting ? ' (Masuk)' : ''}
                                </p>
                            </div>
                            <div className="sm:pl-4 sm:border-l sm:border-white/10 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Bunga Tahun Ini</p>
                                <p className="text-sm font-bold text-white tabular-nums mt-0.5 truncate">
                                    <Nominal nilai={ringkasanBunga?.tahun_ini ?? 0} tampil={nominalTampil} />
                                </p>
                            </div>
                            <div className="pl-3 border-l border-white/10 sm:pl-4 min-w-0">
                                <p className="text-[11px] text-slate-300/75">Total Kumulatif</p>
                                <p className="text-sm font-bold text-white tabular-nums mt-0.5 truncate">
                                    <Nominal nilai={ringkasanBunga?.kumulatif ?? 0} tampil={nominalTampil} />
                                </p>
                            </div>
                        </div>
                    </section>

                    {rekening.bisa_tarik === false && (
                        <div className="rounded-xl border border-amber-200/80 bg-amber-50/75 px-3.5 py-2.5 flex items-center gap-2.5 text-xs text-amber-900">
                            <Lock size={14} className="shrink-0 text-amber-600" aria-hidden="true" />
                            <p className="leading-relaxed">
                                Penarikan dibuka mulai <strong>{rekening.tanggal_bisa_tarik}</strong> ({setting.masa_tunggu_tarik_bulan ?? 12} bulan sejak pembukaan{rekening.sisa_hari_kunci_tarik > 0 ? `, tersisa ${rekening.sisa_hari_kunci_tarik} hari` : ''}). Setoran tetap dapat ditambah kapan saja.
                            </p>
                        </div>
                    )}

                    {/* Info Rekening Setoran Koperasi */}
                    <Card padding="sm">
                        <div className="flex flex-wrap items-center justify-between gap-2.5 text-xs sm:text-sm">
                            <div className="flex items-center gap-2.5 min-w-0">
                                <span className="w-8 h-8 rounded-lg bg-slate-100 text-brand-navy inline-flex items-center justify-center shrink-0">
                                    <Landmark size={16} aria-hidden="true" />
                                </span>
                                <div className="min-w-0">
                                    <span className="text-slate-500">Tujuan Transfer Setoran: </span>
                                    <strong className="text-slate-800">{setting.bank_tujuan_nama}</strong>
                                    <span className="mx-1.5 text-slate-300">&bull;</span>
                                    <span className="font-mono font-bold text-brand-navy">{setting.bank_tujuan_rekening}</span>
                                    <span className="mx-1.5 text-slate-300">&bull;</span>
                                    <span className="text-slate-600">a.n. {setting.bank_tujuan_atas_nama}</span>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => salinTeks('tujuan', setting.bank_tujuan_rekening)}
                                className="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-slate-50 border border-slate-200/90 text-xs font-semibold text-brand-navy hover:bg-slate-100 transition-colors shrink-0 cursor-pointer"
                            >
                                {salinBerhasil === 'tujuan' ? <Check size={13} className="text-brand-green-dark" /> : <Copy size={13} />}
                                {salinBerhasil === 'tujuan' ? 'Tersalin' : 'Salin No. Rek'}
                            </button>
                        </div>
                    </Card>

                    {/* Antrean Pengajuan Menunggu / Ditolak Terbaru */}
                    {pengajuanList.length > 0 && (
                        <Card padding="none">
                            <div className="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                                <h2 className="text-sm font-bold text-slate-800">Status Pengajuan Setor &amp; Tarik</h2>
                            </div>
                            <ul className="divide-y divide-slate-100">
                                {pengajuanList.map((p) => (
                                    <li key={p.id} className="px-4 py-3 flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className="text-sm font-semibold text-slate-800">
                                                    {p.jenis === 'setor' ? 'Setor Transfer' : p.jenis === 'tutup_rekening' ? 'Tutup Rekening' : 'Penarikan'}
                                                </span>
                                                <StatusBadge status={p.status} />
                                            </div>
                                            <p className="text-xs text-slate-500 mt-0.5">
                                                Tgl {p.tanggal_transaksi} &bull; Diajukan {p.created_at}
                                            </p>
                                            {p.jenis === 'setor' && p.status !== 'ditolak' && (
                                                <p className="text-xs text-slate-600 mt-1">
                                                    {p.status === 'menunggu' && 'Menunggu verifikasi bukti transfer oleh Bendahara'}
                                                    {p.status === 'disetujui' && 'Setoran telah dibukukan ke saldo tabungan'}
                                                </p>
                                            )}
                                            {p.jenis !== 'setor' && p.status !== 'ditolak' && (
                                                <p className="text-xs text-slate-600 mt-1">
                                                    {p.status === 'menunggu' && 'Menunggu verifikasi Sekretaris (Tahap 1)'}
                                                    {p.status === 'approved_admin' && 'Lolos Sekretaris • Menunggu tinjauan Bendahara (Tahap 2)'}
                                                    {p.status === 'approved_bendahara' && 'Disetujui Bendahara • Menunggu persetujuan Ketua Koperasi (Tahap 3)'}
                                                    {p.status === 'approved_ketua' && 'Disetujui Ketua • Menunggu transfer & unggah bukti Bendahara'}
                                                    {p.status === 'disetujui' && `Dicairkan pada ${p.tanggal_pencairan ?? p.tanggal_transaksi}`}
                                                </p>
                                            )}
                                            {p.status === 'ditolak' && p.catatan_pengurus && (
                                                <p className="text-xs text-red-600 mt-1 font-medium">Alasan: {p.catatan_pengurus}</p>
                                            )}
                                        </div>
                                        <div className="text-right shrink-0">
                                            <p className="text-sm font-bold text-slate-800 tabular-nums">
                                                <Nominal nilai={p.nominal} tampil={nominalTampil} />
                                            </p>
                                            {p.bukti_url && (
                                                <a href={p.bukti_url} target="_blank" rel="noreferrer" className="block text-xs font-semibold text-brand-navy hover:underline">
                                                    Lihat bukti setor
                                                </a>
                                            )}
                                            {p.bukti_pencairan_url && (
                                                <a href={p.bukti_pencairan_url} target="_blank" rel="noreferrer" className="block text-xs font-semibold text-emerald-700 hover:underline">
                                                    Lihat bukti pencairan
                                                </a>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {/* Tab Riwayat */}
                    <div className="flex items-center gap-1 bg-slate-100 p-1 rounded-xl w-full sm:w-fit">
                        <button
                            type="button"
                            onClick={() => setTab('mutasi')}
                            className={`flex-1 sm:flex-none px-4 min-h-[38px] text-sm font-semibold rounded-lg transition-colors cursor-pointer ${
                                tab === 'mutasi' ? 'bg-white text-slate-800 shadow-xs' : 'text-slate-500 hover:text-slate-700'
                            }`}
                        >
                            Riwayat Transaksi
                        </button>
                        <button
                            type="button"
                            onClick={() => setTab('bunga')}
                            className={`flex-1 sm:flex-none px-4 min-h-[38px] text-sm font-semibold rounded-lg transition-colors cursor-pointer ${
                                tab === 'bunga' ? 'bg-white text-slate-800 shadow-xs' : 'text-slate-500 hover:text-slate-700'
                            }`}
                        >
                            Riwayat Bunga ({riwayatBunga.length})
                        </button>
                    </div>

                    {tab === 'mutasi' && (
                        <Card padding="none">
                            <div className="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-sm font-bold text-slate-800">Buku Tabungan</h2>
                                <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="Filter jenis transaksi">
                                    {[
                                        { value: '', label: 'Semua' },
                                        { value: 'setor', label: 'Setoran' },
                                        { value: 'tarik', label: 'Penarikan' },
                                        { value: 'bunga', label: 'Bunga' },
                                    ].map((opt) => {
                                        const aktif = (filters.jenis ?? '') === opt.value;
                                        return (
                                            <button
                                                key={opt.value || 'all'}
                                                type="button"
                                                onClick={() => filterJenis(opt.value)}
                                                className={`px-3 py-1 rounded-full text-xs font-semibold border transition-colors cursor-pointer ${
                                                    aktif
                                                        ? 'bg-brand-navy text-white border-brand-navy shadow-2xs'
                                                        : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300 hover:bg-slate-50'
                                                }`}
                                            >
                                                {opt.label}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>

                            {(!riwayatTransaksi || riwayatTransaksi.data.length === 0) ? (
                                <p className="p-8 text-center text-sm text-slate-400">Belum ada transaksi tabungan.</p>
                            ) : (
                                <>
                                    <ul className="divide-y divide-slate-100">
                                        {riwayatTransaksi.data.map((t) => (
                                            <li key={t.id} className="px-4 py-3 flex items-center justify-between gap-3 hover:bg-[#F2FBF5]/60 transition-colors">
                                                <div className="flex items-start gap-3 min-w-0">
                                                    <span className={`w-9 h-9 rounded-xl flex items-center justify-center shrink-0 mt-0.5 ${t.is_kredit ? 'bg-brand-green-light text-brand-green-dark' : 'bg-rose-50 text-rose-600'}`}>
                                                        {t.is_kredit ? <ArrowDownCircle size={17} /> : <ArrowUpCircle size={17} />}
                                                    </span>
                                                    <div className="min-w-0">
                                                        <div className="flex items-center gap-2 flex-wrap">
                                                            <p className="text-sm font-semibold text-slate-800">{jenisLabel[t.jenis] ?? t.jenis}</p>
                                                            <span className="text-[11px] font-medium px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 capitalize">{t.kanal}</span>
                                                            {t.dibatalkan_pada && <span className="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-red-50 text-red-600">Dibatalkan</span>}
                                                        </div>
                                                        <p className="text-xs text-slate-500 mt-0.5 truncate">{t.keterangan}</p>
                                                        <p className="text-[11px] text-slate-400 mt-0.5">
                                                            {t.no_bukti} &bull; {t.tanggal}
                                                            {t.suku_bunga_snapshot != null && ` • Tarif ${t.suku_bunga_snapshot}%`}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="text-right shrink-0">
                                                    <p className={`text-sm font-bold tabular-nums ${t.is_kredit ? 'text-brand-green-dark' : 'text-rose-600'}`}>
                                                        {t.is_kredit ? '+' : '−'}<Nominal nilai={t.nominal} tampil={nominalTampil} />
                                                    </p>
                                                    <p className="text-[11px] text-slate-500 tabular-nums mt-0.5">
                                                        Saldo <Nominal nilai={t.saldo_sesudah} tampil={nominalTampil} />
                                                    </p>
                                                    {t.bukti_url && (
                                                        <a href={t.bukti_url} target="_blank" rel="noreferrer" className="text-[11px] font-semibold text-brand-navy hover:underline inline-flex items-center gap-1 mt-0.5">
                                                            <FileText size={11} /> Bukti
                                                        </a>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                    <div className="px-4 py-3 border-t border-slate-100">
                                        <Pagination links={riwayatTransaksi.links} />
                                    </div>
                                </>
                            )}
                        </Card>
                    )}

                    {tab === 'bunga' && (
                        <Card padding="none">
                            <div className="px-4 py-3 border-b border-slate-100">
                                <h2 className="text-sm font-bold text-slate-800">Rincian Bunga Bulanan (Snapshot Historis)</h2>
                            </div>
                            {riwayatBunga.length === 0 ? (
                                <p className="p-8 text-center text-sm text-slate-400">Belum ada bunga yang dibukukan. Bunga dikreditkan setiap akhir bulan.</p>
                            ) : (
                                <ul className="divide-y divide-slate-100">
                                    {riwayatBunga.map((b) => (
                                        <li key={b.id} className="px-4 py-3.5 hover:bg-[#F2FBF5]/60 transition-colors">
                                            <div className="flex items-center justify-between gap-3">
                                                <div>
                                                    <p className="text-sm font-bold text-slate-800">{formatBulanPeriode(b.periode)}</p>
                                                    <p className="text-xs text-slate-500 mt-0.5">
                                                        Tarif {b.suku_bunga_snapshot}% / thn &bull; {b.jumlah_hari} hari &bull; Saldo dasar <Nominal nilai={b.saldo_dasar} tampil={nominalTampil} />
                                                    </p>
                                                </div>
                                                <p className="text-sm font-bold text-brand-green-dark tabular-nums">
                                                    +<Nominal nilai={b.bunga_bersih} tampil={nominalTampil} />
                                                </p>
                                            </div>
                                            {b.rincian_tarif?.length > 1 && (
                                                <div className="mt-2 rounded-lg bg-slate-50 border border-slate-100 p-2 text-[11px] text-slate-600 space-y-0.5">
                                                    {b.rincian_tarif.map((seg, idx) => (
                                                        <p key={idx}>
                                                            {seg.dari} s/d {seg.sampai} ({seg.hari} hari): tarif {seg.persentase}% &rarr; {formatRupiah(seg.bunga)}
                                                        </p>
                                                    ))}
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </Card>
                    )}
                </div>
            )}

            {/* DRAWER SETOR TABUNGAN */}
            <Drawer
                show={showSetorDrawer}
                title="Setor Tabungan via Transfer"
                description="Transfer ke rekening koperasi lalu unggah bukti transfer."
                onClose={() => setShowSetorDrawer(false)}
                layout="split"
            >
                <form onSubmit={submitSetor} className="flex-1 min-h-0 flex flex-col">
                    <DrawerBody>
                        <DrawerSection title="Rekening Tujuan Koperasi" icon={Wallet} tone="emerald">
                            <div className="flex items-center justify-between gap-2 text-sm">
                                <div>
                                    <p className="font-bold text-slate-800">{setting.bank_tujuan_nama}</p>
                                    <p className="font-mono text-base font-bold text-brand-navy mt-0.5">{setting.bank_tujuan_rekening}</p>
                                    <p className="text-xs text-slate-500">a.n. {setting.bank_tujuan_atas_nama}</p>
                                </div>
                                <Button type="button" size="sm" variant="neutral" onClick={() => salinTeks('drawer', setting.bank_tujuan_rekening)}>
                                    {salinBerhasil === 'drawer' ? <Check size={14} /> : <Copy size={14} />}
                                    {salinBerhasil === 'drawer' ? 'Disalin' : 'Salin'}
                                </Button>
                            </div>
                        </DrawerSection>

                        <DrawerSection title="Detail Setoran" icon={Upload}>
                            <FormField label="Nominal Setor (Rp)" error={setorForm.errors.nominal || setorForm.errors.setor} hint={`Minimal ${formatRupiah(setting.min_setor)}`} required>
                                <CurrencyField
                                    data-autofocus
                                    value={setorForm.data.nominal}
                                    onChange={(e) => setorForm.setData('nominal', e.target.value)}
                                    placeholder="Contoh: 250.000"
                                    className="font-semibold"
                                    required
                                />
                                <ChipNominal grup="tabungan" nilai={setorForm.data.nominal} onPilih={(v) => setorForm.setData('nominal', v)} />
                            </FormField>

                            <FormField label="Tanggal Transfer" error={setorForm.errors.tanggal_transaksi} required>
                                <TextField
                                    type="date"
                                    max={hariIni}
                                    value={setorForm.data.tanggal_transaksi}
                                    onChange={(e) => setorForm.setData('tanggal_transaksi', e.target.value)}
                                    required
                                />
                            </FormField>

                            <FormField label="Bukti Transfer (JPG/PNG/WEBP/PDF, maks 5 MB)" error={setorForm.errors.bukti} required>
                                <input
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                                    onChange={(e) => setorForm.setData('bukti', e.target.files?.[0] ?? null)}
                                    className="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-brand-navy/10 file:text-brand-navy hover:file:bg-brand-navy/15"
                                    required
                                />
                            </FormField>

                            <FormField label="Catatan (Opsional)" error={setorForm.errors.catatan}>
                                <TextField
                                    as="textarea"
                                    rows={2}
                                    value={setorForm.data.catatan}
                                    onChange={(e) => setorForm.setData('catatan', e.target.value)}
                                    placeholder="Mis. Transfer dari BCA a.n. Budi"
                                />
                            </FormField>
                        </DrawerSection>
                    </DrawerBody>

                    <DrawerFooter>
                        <DrawerFooterActions cols={2} stackOnMobile>
                            <Button type="button" variant="neutral" size="drawer" onClick={() => setShowSetorDrawer(false)}>
                                Batal
                            </Button>
                            <Button type="submit" size="drawer" disabled={setorForm.processing}>
                                {setorForm.processing ? 'Mengirim...' : 'Kirim Bukti Setor'}
                            </Button>
                        </DrawerFooterActions>
                    </DrawerFooter>
                </form>
            </Drawer>

            {/* DRAWER TARIK TABUNGAN */}
            <Drawer
                show={showTarikDrawer}
                title="Ajukan Penarikan Tabungan"
                description={`Saldo saat ini: ${nominalTampil ? formatRupiah(rekening?.saldo ?? 0) : 'Rp ••••••'}`}
                onClose={() => setShowTarikDrawer(false)}
                layout="split"
            >
                <form onSubmit={submitTarik} className="flex-1 min-h-0 flex flex-col">
                    <DrawerBody>
                        <DrawerSection title="Detail Penarikan" icon={ArrowUpCircle}>
                            {!tarikForm.data.tutup_rekening && (
                                <FormField
                                    label="Nominal Penarikan (Rp)"
                                    error={tarikForm.errors.nominal || tarikForm.errors.tarik}
                                    hint={`Min. tarik ${formatRupiah(setting.min_tarik)} • Sisa saldo minimal ${formatRupiah(setting.saldo_minimal)}`}
                                    required
                                >
                                    <CurrencyField
                                        data-autofocus
                                        value={tarikForm.data.nominal}
                                        onChange={(e) => tarikForm.setData('nominal', e.target.value)}
                                        placeholder="Contoh: 100.000"
                                        className="font-semibold"
                                        required
                                    />
                                    <ChipNominal grup="tabungan" nilai={tarikForm.data.nominal} onPilih={(v) => tarikForm.setData('nominal', v)} />
                                </FormField>
                            )}

                            <FormField label="Kanal Pencairan" error={tarikForm.errors.kanal} required>
                                <Select
                                    data-autofocus={tarikForm.data.tutup_rekening ? true : undefined}
                                    value={tarikForm.data.kanal}
                                    onChange={(e) => tarikForm.setData('kanal', e.target.value)}
                                >
                                    <option value="transfer">Transfer ke Rekening Bank Saya</option>
                                    <option value="tunai">Ambil Tunai di Koperasi</option>
                                </Select>
                            </FormField>

                            {tarikForm.data.kanal === 'transfer' && (
                                <FormField
                                    label="Rekening Bank Tujuan"
                                    error={tarikForm.errors.rekening_anggota_id}
                                    hint={rekeningAnggota.length === 0 ? 'Belum ada rekening tersimpan. Tambahkan dulu di menu Profil.' : undefined}
                                    required
                                >
                                    {rekeningAnggota.length > 0 ? (
                                        <Select
                                            value={tarikForm.data.rekening_anggota_id}
                                            onChange={(e) => tarikForm.setData('rekening_anggota_id', e.target.value)}
                                            required
                                        >
                                            {rekeningAnggota.map((r) => (
                                                <option key={r.id} value={r.id}>
                                                    {r.nama_bank} &bull; {maskRekening(r.no_rekening, nominalTampil)} (a.n. {r.atas_nama})
                                                </option>
                                            ))}
                                        </Select>
                                    ) : (
                                        <Link href={route('portal.profil')} className="inline-flex text-xs font-semibold text-brand-navy underline">
                                            Tambah Rekening di Profil Saya →
                                        </Link>
                                    )}
                                </FormField>
                            )}

                            <FormField label="Catatan (Opsional)" error={tarikForm.errors.catatan}>
                                <TextField
                                    as="textarea"
                                    rows={2}
                                    value={tarikForm.data.catatan}
                                    onChange={(e) => tarikForm.setData('catatan', e.target.value)}
                                    placeholder="Keperluan atau catatan tambahan"
                                />
                            </FormField>

                            <label className="flex items-start gap-2.5 cursor-pointer rounded-xl border border-slate-200 p-3 mt-1 mb-3 hover:bg-slate-50">
                                <input
                                    type="checkbox"
                                    checked={tarikForm.data.tutup_rekening}
                                    onChange={(e) => tarikForm.setData('tutup_rekening', e.target.checked)}
                                    className="mt-0.5 w-4 h-4 rounded border-slate-300 text-rose-600 focus:ring-rose-500"
                                />
                                <span className="text-xs sm:text-sm text-slate-700">
                                    <strong>Tutup Rekening</strong> — tarik seluruh saldo beserta bunga berjalan pro-rata hingga hari pencairan.
                                </span>
                            </label>

                            {hasPin && (
                                <FormField label="PIN Keamanan (6 Digit)" error={tarikForm.errors.pin} required>
                                    <div className="flex justify-center pt-1">
                                        <PinCodeInput
                                            value={tarikForm.data.pin}
                                            onChange={(val) => tarikForm.setData('pin', val)}
                                            invalid={Boolean(tarikForm.errors.pin)}
                                            disabled={tarikForm.processing}
                                            size="sm"
                                            ariaLabel="PIN Keamanan 6 Digit"
                                        />
                                    </div>
                                </FormField>
                            )}
                        </DrawerSection>
                    </DrawerBody>

                    <DrawerFooter>
                        <DrawerFooterActions cols={2} stackOnMobile>
                            <Button type="button" variant="neutral" size="drawer" onClick={() => setShowTarikDrawer(false)}>
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant={tarikForm.data.tutup_rekening ? 'danger' : 'primary'}
                                size="drawer"
                                disabled={tarikForm.processing || (tarikForm.data.kanal === 'transfer' && rekeningAnggota.length === 0)}
                            >
                                {tarikForm.processing ? 'Mengirim...' : tarikForm.data.tutup_rekening ? 'Ajukan Tutup Rekening' : 'Ajukan Penarikan'}
                            </Button>
                        </DrawerFooterActions>
                    </DrawerFooter>
                </form>
            </Drawer>
        </AnggotaLayout>
    );
}
