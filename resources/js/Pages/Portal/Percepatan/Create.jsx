import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    AlertCircle,
    ArrowLeft,
    Check,
    CheckCircle2,
    FileText,
    Info,
    Repeat,
    RotateCcw,
    TrendingDown,
    TrendingUp,
} from 'lucide-react';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import PortalModal from '@/Components/ui/PortalModal';
import PortalPageHeader, { PortalTourMobileButton } from '@/Components/ui/PortalPageHeader';
import TextField from '@/Components/ui/TextField';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';
import { useFeatureTour } from '@/Utils/featureTour';

const focusRing =
    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2';

const MIN_KETERANGAN = 10;
const MAKS_KETERANGAN = 500;

const opsi = [
    { tipe: 'percepat', label: 'Percepat Pelunasan', desc: 'Kurangi tenor, cicilan lebih besar per bulan', icon: TrendingDown, iconTone: 'text-emerald-700 bg-emerald-50' },
    { tipe: 'perpanjang', label: 'Perpanjang Tenor', desc: 'Tambah tenor, cicilan lebih ringan per bulan', icon: TrendingUp, iconTone: 'text-sky-700 bg-sky-50' },
    { tipe: 'lunas_total', label: 'Lunas Sekarang', desc: 'Bayar seluruh sisa pokok sekaligus, bunga hanya 1 bulan', icon: CheckCircle2, iconTone: 'text-brand-navy bg-slate-100' },
];

export default function Create({ pinjaman }) {
    const { auth } = usePage().props;
    const startTour = useFeatureTour('ubah-tenor', auth?.user?.id, [
        { element: '[data-tour="tenor-type"]', popover: { title: 'Jenis Perubahan', description: 'Pilih percepat pelunasan, perpanjang tenor, atau lunas sekarang.' } },
        { element: '[data-tour="tenor-form"]', popover: { title: 'Tenor & Simulasi', description: 'Pilih tenor baru dan periksa hasil perhitungannya.' } },
        { element: '[data-tour="tenor-reason"]', popover: { title: 'Alasan Pengajuan', description: 'Tuliskan alasan perubahan tenor minimal 10 karakter.' } },
        { element: '[data-tour="tenor-submit"]', popover: { title: 'Kirim Pengajuan', description: 'Tinjau rincian, lalu konfirmasi pengajuan.' } },
    ]);

    const [tipeDipilih, setTipeDipilih] = useState(null);
    const [preview, setPreview] = useState(null);
    const [loadingPreview, setLoadingPreview] = useState(false);
    const [errorPreview, setErrorPreview] = useState('');
    const [showKonfirmasi, setShowKonfirmasi] = useState(false);

    const { data, setData, post, processing, errors } = useForm({
        tipe: '',
        tenor_baru: '',
        keterangan: '',
    });

    const tipeRef = useRef(null);
    const abortRef = useRef(null);

    const muatPreview = useCallback(async (tipe, tenorBaru) => {
        abortRef.current?.abort();
        const controller = new AbortController();
        abortRef.current = controller;

        setLoadingPreview(true);
        setErrorPreview('');

        try {
            const res = await window.axios.post(
                route('portal.percepatan.preview'),
                { tipe, tenor_baru: tenorBaru },
                { signal: controller.signal }
            );
            setPreview(res.data);
        } catch (e) {
            if (controller.signal.aborted) return;
            setPreview(null);
            setErrorPreview(
                e.response?.data?.message
                ?? e.response?.data?.errors?.tenor_baru?.[0]
                ?? 'Simulasi gagal dimuat. Periksa koneksi Anda lalu coba lagi.'
            );
        } finally {
            if (!controller.signal.aborted) setLoadingPreview(false);
        }
    }, []);

    useEffect(() => {
        if (tipeDipilih === 'lunas_total') {
            muatPreview('lunas_total', null);
        } else {
            abortRef.current?.abort();
            setLoadingPreview(false);
            setPreview(null);
        }
    }, [tipeDipilih, muatPreview]);

    useEffect(() => () => abortRef.current?.abort(), []);

    if (!pinjaman) {
        return (
            <Peringatan
                judul="Tidak ada pinjaman aktif"
                pesan="Anda tidak memiliki pinjaman aktif saat ini."
            />
        );
    }

    if (pinjaman.sudah_pakai_percepatan) {
        return (
            <Peringatan
                judul="Hak perubahan tenor terpakai"
                pesan="Pinjaman ini sudah pernah menggunakan hak perubahan tenor/pelunasan dipercepat."
            />
        );
    }

    const opsiTenorPercepat = Array.from(
        { length: Math.max(pinjaman.tenor_bulan - 1, 0) },
        (_, i) => i + 1
    );
    const opsiTenorPerpanjang = Array.from(
        { length: Math.max(12 - pinjaman.tenor_bulan, 0) },
        (_, i) => pinjaman.tenor_bulan + i + 1
    );

    const opsiTersedia = {
        percepat: opsiTenorPercepat.length > 0,
        perpanjang: opsiTenorPerpanjang.length > 0,
        lunas_total: true,
    };

    function pilihTipe(tipe) {
        if (!opsiTersedia[tipe]) return;
        tipeRef.current = tipe;
        setTipeDipilih(tipe);
        setData({ ...data, tipe, tenor_baru: '' });
        setPreview(null);
        setErrorPreview('');
    }

    function pilihTenor(bulan) {
        setData('tenor_baru', bulan);
        muatPreview(tipeRef.current, bulan);
    }

    const sisaAlasan = Math.max(MIN_KETERANGAN - data.keterangan.trim().length, 0);
    const alasanCukup = data.keterangan.trim().length >= MIN_KETERANGAN;
    const simulasiSiap = Boolean(preview && !loadingPreview && !errorPreview);
    const tenorSiap = tipeDipilih === 'lunas_total' || Boolean(data.tenor_baru);
    const bisaSubmit = alasanCukup && tenorSiap && simulasiSiap;

    const langkah = [
        { label: 'Pilih Jenis', done: Boolean(tipeDipilih), active: !tipeDipilih },
        { label: 'Tenor & Simulasi', done: simulasiSiap, active: Boolean(tipeDipilih) && !simulasiSiap },
        { label: 'Alasan & Kirim', done: false, active: simulasiSiap && alasanCukup },
    ];

    function bukaKonfirmasi(e) {
        e.preventDefault();
        if (!bisaSubmit) return;
        setShowKonfirmasi(true);
    }

    const totalBaru = tipeDipilih === 'lunas_total'
        ? preview?.total_bayar ?? 0
        : (preview?.jadwal ?? []).reduce((s, c) => s + (c.total_bayar ?? 0), 0);
    const cicilanBaru = tipeDipilih === 'lunas_total'
        ? null
        : preview?.jadwal?.[0]?.total_bayar ?? null;
    const tenorBaru = tipeDipilih === 'lunas_total' ? null : Number(data.tenor_baru) || null;

    const tenorInfo = tipeDipilih === 'percepat'
        ? { judul: 'Pilih Tenor Baru', bantuan: `Harus kurang dari tenor saat ini (${pinjaman.tenor_bulan} bulan)`, opsi: opsiTenorPercepat }
        : { judul: 'Pilih Tenor Baru', bantuan: `Harus lebih dari tenor saat ini (${pinjaman.tenor_bulan} bulan)`, opsi: opsiTenorPerpanjang };

    return (
        <AnggotaLayout
            mobileTitle="Perubahan Tenor"
            backHref={route('portal.dashboard')}
            mobileAction={<PortalTourMobileButton onClick={startTour} />}
        >
            <Head title="Ajukan Perubahan Tenor" />

            <PortalPageHeader
                backHref={route('portal.dashboard')}
                backLabel="Batal, kembali ke Beranda"
                breadcrumbs={[
                    { label: 'Beranda', href: route('portal.dashboard') },
                    { label: 'Pinjaman' },
                    { label: 'Ubah Tenor' },
                ]}
                onStartTour={startTour}
                tourLabel="Cara Mengisi"
            />

            <div className="space-y-5">
                {/* Compact Executive Navy Active Loan Hero */}
                <section className="relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-6 shadow-[0_18px_48px_-20px_rgba(13,27,48,0.5)] ring-1 ring-inset ring-white/10">
                    <div className="pointer-events-none absolute -top-20 -right-16 w-64 h-64 rounded-full bg-emerald-400/10 blur-3xl" />

                    <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div>
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-white/10 text-emerald-200 border border-white/15">
                                <Repeat size={12} aria-hidden="true" />
                                HAK PERUBAHAN: 1× PER PINJAMAN
                            </span>
                            <h1 className="text-xl sm:text-2xl font-extrabold tracking-tight mt-2">
                                Ajukan Perubahan Tenor
                            </h1>
                            <p className="text-xs sm:text-sm text-slate-300 mt-1">
                                Percepat pelunasan, perpanjang cicilan, atau lunasi sisa pokok pinjaman aktif Anda.
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-4 sm:gap-6 lg:border-l lg:border-white/10 lg:pl-6 pt-3 lg:pt-0 border-t lg:border-t-0 border-white/10 shrink-0">
                            <div>
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">Nominal</p>
                                <p className="text-sm sm:text-base font-extrabold text-white tabular-nums mt-0.5">
                                    {formatRupiah(pinjaman.nominal)}
                                </p>
                            </div>
                            <div>
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">Tenor Aktif</p>
                                <p className="text-sm sm:text-base font-extrabold text-white tabular-nums mt-0.5">
                                    {pinjaman.tenor_bulan} bln
                                </p>
                            </div>
                            <div>
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">Sisa Cicilan</p>
                                <p className="text-sm sm:text-base font-extrabold text-emerald-300 tabular-nums mt-0.5">
                                    {pinjaman.sisa_angsuran}x
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                    <div className="lg:col-span-2 space-y-5">
                        {/* Stepper */}
                        <ol className="grid grid-cols-3 gap-2 px-1" aria-label="Progres pengajuan perubahan tenor">
                            {langkah.map((s, i) => (
                                <li key={s.label} className="flex flex-col sm:flex-row sm:items-center gap-1.5 sm:gap-2 min-w-0">
                                    <span
                                        aria-current={s.active ? 'step' : undefined}
                                        className={`w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold shrink-0 transition-colors ${
                                            s.done
                                                ? 'bg-brand-green text-white'
                                                : s.active
                                                    ? 'border-2 border-brand-navy text-brand-navy bg-white'
                                                    : 'border-2 border-slate-200 text-slate-400 bg-white'
                                        }`}
                                    >
                                        {s.done ? <Check size={13} aria-hidden="true" /> : i + 1}
                                    </span>

                                    <span className={`text-[11px] sm:text-xs font-semibold leading-tight min-w-0 ${s.active || s.done ? 'text-slate-800' : 'text-slate-500'}`}>
                                        {s.label}
                                    </span>

                                    {i < langkah.length - 1 && (
                                        <span aria-hidden="true" className={`hidden sm:block flex-1 h-0.5 rounded ${s.done ? 'bg-brand-green' : 'bg-slate-200'}`} />
                                    )}
                                </li>
                            ))}
                        </ol>

                        {/* Pilihan Jenis Elevated */}
                        <div data-tour="tenor-type" className="grid grid-cols-1 sm:grid-cols-3 gap-3" role="group" aria-label="Jenis perubahan tenor">
                            {opsi.map((o) => {
                                const Icon = o.icon;
                                const aktif = tipeDipilih === o.tipe;
                                const tersedia = opsiTersedia[o.tipe];
                                return (
                                    <button
                                        key={o.tipe}
                                        type="button"
                                        disabled={!tersedia}
                                        onClick={() => pilihTipe(o.tipe)}
                                        aria-pressed={aktif}
                                        className={`text-left p-4 rounded-2xl border-2 transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed ${focusRing} ${
                                            aktif
                                                ? 'border-brand-navy bg-white shadow-[0_8px_24px_-8px_rgba(15,30,54,0.2)] ring-2 ring-brand-navy/10'
                                                : 'border-slate-200/90 bg-white hover:border-slate-300 shadow-[0_1px_3px_rgba(15,30,54,0.05)]'
                                        }`}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className={`w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0 ${aktif ? 'bg-brand-navy text-white' : o.iconTone}`}>
                                                <Icon size={18} aria-hidden="true" />
                                            </span>
                                            {aktif ? (
                                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-brand-navy text-white">
                                                    Dipilih
                                                </span>
                                            ) : !tersedia ? (
                                                <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500">
                                                    Tidak tersedia
                                                </span>
                                            ) : null}
                                        </div>
                                        <p className="text-sm font-bold text-slate-900 mt-3">{o.label}</p>
                                        <p className="text-xs text-slate-500 mt-1 leading-snug">{o.desc}</p>
                                    </button>
                                );
                            })}
                        </div>

                        {tipeDipilih && (
                            <Card padding="lg">
                                <form data-tour="tenor-form" onSubmit={bukaKonfirmasi} className="space-y-5">
                                    {errorPreview && (
                                        <div role="alert" className="flex items-start gap-2.5 bg-rose-50 border border-rose-200 rounded-xl p-4">
                                            <AlertCircle size={18} aria-hidden="true" className="text-rose-600 shrink-0 mt-0.5" />
                                            <div className="min-w-0 flex-1">
                                                <p className="text-sm text-rose-800">{errorPreview}</p>
                                                <button
                                                    type="button"
                                                    onClick={() => muatPreview(tipeRef.current, data.tenor_baru || null)}
                                                    className={`mt-2 inline-flex items-center gap-1.5 text-xs font-bold text-rose-700 hover:text-rose-900 underline cursor-pointer ${focusRing}`}
                                                >
                                                    <RotateCcw size={13} aria-hidden="true" />
                                                    Coba lagi
                                                </button>
                                            </div>
                                        </div>
                                    )}

                                    {(tipeDipilih === 'percepat' || tipeDipilih === 'perpanjang') && (
                                        <div>
                                            <h2 className="text-base font-bold text-slate-900">{tenorInfo.judul}</h2>
                                            <p className="text-xs sm:text-sm text-slate-500 mt-0.5 mb-3.5">{tenorInfo.bantuan}</p>
                                            <div className="grid grid-cols-3 sm:grid-cols-6 gap-2.5" role="group" aria-label="Pilihan tenor dalam bulan">
                                                {tenorInfo.opsi.map((bulan) => {
                                                    const selected = Number(data.tenor_baru) === bulan;
                                                    return (
                                                        <button
                                                            key={bulan}
                                                            type="button"
                                                            onClick={() => pilihTenor(bulan)}
                                                            aria-pressed={selected}
                                                            className={`min-h-[50px] rounded-xl text-sm font-bold border-2 transition-colors cursor-pointer ${focusRing} ${
                                                                selected
                                                                    ? 'border-brand-navy bg-brand-navy text-white shadow-xs'
                                                                    : 'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:bg-slate-50'
                                                            }`}
                                                        >
                                                            {bulan} bln
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                            {errors.tenor_baru && <p className="text-xs text-rose-600 font-semibold mt-1.5">{errors.tenor_baru}</p>}
                                        </div>
                                    )}

                                    {loadingPreview && (
                                        <div role="status" className="flex items-center gap-2 text-sm text-slate-500">
                                            <div aria-hidden="true" className="w-4 h-4 border-2 border-brand-green border-t-transparent rounded-full animate-spin" />
                                            Menghitung simulasi jadwal baru...
                                        </div>
                                    )}

                                    {preview && !loadingPreview && (
                                        <div className="bg-slate-50 border border-slate-200/80 rounded-2xl p-4 space-y-3.5">
                                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                                <div>
                                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Sisa Pokok</p>
                                                    <p className="text-sm sm:text-base font-bold text-slate-900 tabular-nums mt-0.5">
                                                        {formatRupiah(preview.sisa_pokok)}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                                        {tipeDipilih === 'lunas_total' ? 'Skema Pelunasan' : 'Perubahan Tenor'}
                                                    </p>
                                                    <p className="text-sm sm:text-base font-bold text-slate-900 tabular-nums mt-0.5">
                                                        {tipeDipilih === 'lunas_total'
                                                            ? 'Lunas Sekaligus'
                                                            : `${pinjaman.tenor_bulan} bln → ${tenorBaru} bln`}
                                                    </p>
                                                </div>
                                                <div>
                                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                                                        {tipeDipilih === 'lunas_total' ? 'Total Dibayar' : 'Estimasi Cicilan Baru'}
                                                    </p>
                                                    <p className="text-base font-extrabold text-brand-green-dark tabular-nums mt-0.5">
                                                        {formatRupiah(cicilanBaru ?? totalBaru)}{tipeDipilih !== 'lunas_total' ? '/bln' : ''}
                                                    </p>
                                                </div>
                                            </div>

                                            {tipeDipilih === 'lunas_total' ? (
                                                <div className="bg-white rounded-xl p-3.5 border border-slate-200/80 text-xs sm:text-sm space-y-1.5">
                                                    <div className="flex justify-between">
                                                        <span className="text-slate-500">Bunga (1 bulan)</span>
                                                        <span className="font-semibold text-slate-800 tabular-nums">{formatRupiah(preview.bunga)}</span>
                                                    </div>
                                                    <div className="flex justify-between pt-2 border-t border-slate-100">
                                                        <span className="font-bold text-slate-800">Total Harus Dibayar</span>
                                                        <span className="text-base font-extrabold text-brand-navy tabular-nums">{formatRupiah(preview.total_bayar)}</span>
                                                    </div>
                                                </div>
                                            ) : (
                                                <div className="max-h-48 overflow-y-auto overscroll-contain divide-y divide-slate-100 border border-slate-200/80 rounded-xl bg-white">
                                                    {preview.jadwal?.map((c) => (
                                                        <div key={c.cicilan_ke} className="flex justify-between px-3.5 py-2.5 text-sm">
                                                            <span className="text-slate-500">Cicilan ke-{c.cicilan_ke}</span>
                                                            <span className="font-semibold text-slate-800 tabular-nums">{formatRupiah(c.total_bayar)}</span>
                                                        </div>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    <div>
                                        <div className="flex items-baseline justify-between gap-3 mb-1.5">
                                            <label htmlFor="alasan-perubahan" className="text-xs sm:text-[13px] font-semibold text-slate-700">
                                                Alasan Pengajuan <span className="text-rose-500">*</span>
                                            </label>
                                            <span className={`text-[11px] font-semibold tabular-nums ${alasanCukup ? 'text-brand-green-dark' : 'text-slate-500'}`}>
                                                {data.keterangan.trim().length}/{MAKS_KETERANGAN}
                                            </span>
                                        </div>
                                        <TextField
                                            data-tour="tenor-reason"
                                            id="alasan-perubahan"
                                            as="textarea"
                                            rows={3}
                                            maxLength={MAKS_KETERANGAN}
                                            value={data.keterangan}
                                            invalid={!alasanCukup && data.keterangan.length > 0}
                                            onChange={(e) => setData('keterangan', e.target.value)}
                                            placeholder="Jelaskan alasan Anda mengajukan perubahan ini (minimal 10 karakter)"
                                            aria-describedby="petunjuk-alasan"
                                        />
                                        <p className="text-[11px] mt-1.5 text-slate-500">
                                            {alasanCukup
                                                ? <span className="text-brand-green-dark font-semibold">Minimal 10 karakter terpenuhi.</span>
                                                : `Minimal ${MIN_KETERANGAN} karakter, tersisa ${sisaAlasan} lagi.`}
                                        </p>
                                        <span id="petunjuk-alasan" className="sr-only">
                                            Alasan perubahan tenor, minimal {MIN_KETERANGAN} karakter.
                                        </span>
                                        {errors.keterangan && <p className="text-xs text-rose-600 font-semibold mt-1">{errors.keterangan}</p>}
                                    </div>

                                    {errors.tipe && (
                                        <div role="alert" className="flex items-start gap-2.5 bg-rose-50 border border-rose-200 rounded-xl p-3.5">
                                            <AlertCircle size={18} aria-hidden="true" className="text-rose-600 shrink-0 mt-0.5" />
                                            <p className="text-sm text-rose-800">{errors.tipe}</p>
                                        </div>
                                    )}

                                    {!bisaSubmit && !errors.tipe && (
                                        <div className="flex items-start gap-2.5 bg-slate-50 border border-slate-200/80 rounded-xl p-3.5">
                                            <Info size={16} aria-hidden="true" className="text-slate-500 shrink-0 mt-0.5" />
                                            <p className="text-xs sm:text-sm text-slate-600">
                                                {!tenorSiap
                                                    ? 'Pilih tenor baru untuk melihat simulasi.'
                                                    : !simulasiSiap
                                                        ? 'Tunggu hasil simulasi selesai dimuat.'
                                                        : `Tulis alasan minimal ${MIN_KETERANGAN} karakter untuk melanjutkan.`}
                                            </p>
                                        </div>
                                    )}

                                    <div className="sticky bottom-24 sm:static -mx-1 px-1 pb-1 sm:mx-0 sm:px-0 sm:pb-0 bg-white/95 sm:bg-transparent backdrop-blur pt-2 sm:pt-0">
                                        <Button
                                            type="submit"
                                            variant="primary"
                                            size="lg"
                                            data-tour="tenor-submit"
                                            disabled={processing || !bisaSubmit}
                                            className="w-full"
                                        >
                                            {processing ? 'Mengirim...' : 'Tinjau & Kirim Pengajuan'}
                                        </Button>
                                    </div>
                                </form>
                            </Card>
                        )}
                    </div>

                    <aside className="space-y-4 lg:sticky lg:top-24">
                        <Card padding="lg">
                            <div className="flex items-center gap-2 mb-3.5">
                                <FileText size={17} aria-hidden="true" className="text-brand-navy" />
                                <p className="text-sm font-bold text-slate-900">Proses Pengajuan</p>
                            </div>
                            <ol className="space-y-3">
                                {[
                                    'Anda mengirim permohonan perubahan',
                                    'Ditinjau Bendahara Koperasi',
                                    'Disetujui final oleh Ketua Koperasi',
                                    'Jadwal angsuran otomatis diperbarui',
                                ].map((t, i) => (
                                    <li key={t} className="flex items-start gap-2.5">
                                        <span className="w-5 h-5 rounded-full bg-slate-100 text-brand-navy flex items-center justify-center text-xs font-bold shrink-0">
                                            {i + 1}
                                        </span>
                                        <p className="text-xs sm:text-sm text-slate-600 leading-snug">{t}</p>
                                    </li>
                                ))}
                            </ol>
                        </Card>

                        <Card tone="warning" padding="lg">
                            <div className="flex items-center gap-2 mb-1.5">
                                <Info size={17} aria-hidden="true" className="text-amber-700" />
                                <p className="text-sm font-bold text-amber-900">Ketentuan Penting</p>
                            </div>
                            <p className="text-xs sm:text-sm text-amber-800 leading-relaxed">
                                Hak perubahan tenor maupun pelunasan dipercepat hanya dapat dipakai <strong>satu kali</strong> pada setiap pinjaman aktif.
                            </p>
                        </Card>
                    </aside>
                </div>
            </div>

            <KonfirmasiSheet
                show={showKonfirmasi}
                onClose={() => !processing && setShowKonfirmasi(false)}
                jenis={tipeDipilih}
                tenorLama={pinjaman.tenor_bulan}
                tenorBaru={tenorBaru}
                cicilanBaru={cicilanBaru}
                totalBaru={totalBaru}
                processing={processing}
                errors={errors}
                onKirim={() => {
                    setShowKonfirmasi(false);
                    post(route('portal.percepatan.store'), withIdempotencyKey());
                }}
            />
        </AnggotaLayout>
    );
}

function Peringatan({ judul, pesan }) {
    return (
        <AnggotaLayout mobileTitle="Perubahan Tenor" backHref={route('portal.dashboard')}>
            <Head title="Perubahan Tenor" />
            <div className="max-w-2xl mx-auto">
                <PortalPageHeader
                    backHref={route('portal.dashboard')}
                    breadcrumbs={[
                        { label: 'Beranda', href: route('portal.dashboard') },
                        { label: 'Pinjaman' },
                        { label: 'Ubah Tenor' },
                    ]}
                />
                <Card tone="warning" padding="lg" className="flex items-start gap-3">
                    <AlertCircle size={22} aria-hidden="true" className="text-amber-600 shrink-0 mt-0.5" />
                    <div>
                        <p className="text-base font-bold text-amber-900 mb-1">{judul}</p>
                        <p className="text-sm text-amber-800 leading-relaxed">{pesan}</p>
                    </div>
                </Card>
                <Link href={route('portal.dashboard')} className="sm:hidden inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-brand-navy mt-5">
                    <ArrowLeft size={16} aria-hidden="true" />
                    Kembali ke Beranda
                </Link>
            </div>
        </AnggotaLayout>
    );
}

function KonfirmasiSheet({
    show, onClose, jenis, tenorLama, tenorBaru, cicilanBaru, totalBaru, processing, errors, onKirim,
}) {
    const label = opsi.find((o) => o.tipe === jenis)?.label ?? '-';

    const baris = [
        { k: 'Jenis Perubahan', nilai: label, highlight: false },
        { k: 'Perubahan Tenor', nilai: tenorBaru ? `${tenorLama} bln → ${tenorBaru} bln` : 'Lunas Sekarang', highlight: false },
        { k: cicilanBaru ? 'Cicilan Baru / Bulan' : 'Total Pelunasan', nilai: cicilanBaru ? formatRupiah(cicilanBaru) : formatRupiah(totalBaru), highlight: true },
        { k: 'Total Sisa Dibayar', nilai: formatRupiah(totalBaru), highlight: true },
    ];

    return (
        <PortalModal
            show={show}
            onClose={onClose}
            closeable={!processing}
            maxWidth="md"
            title="Tinjau Pengajuan"
            description={label}
        >
            <div className="px-5 py-4 sm:px-6 sm:py-5 space-y-4">
                <div className="flex items-start gap-2.5 bg-amber-50 border border-amber-200 rounded-xl p-3.5">
                    <Info size={18} aria-hidden="true" className="text-amber-600 shrink-0 mt-0.5" />
                    <p className="text-xs text-amber-800 leading-relaxed">
                        Pengajuan akan ditinjau Bendahara lalu disetujui Ketua Koperasi.
                        Jadwal angsuran Anda berubah setelah disetujui.
                    </p>
                </div>

                <dl className="rounded-xl border border-slate-200/80 divide-y divide-slate-100 bg-white">
                    {baris.map((b) => (
                        <div key={b.k} className="flex items-baseline justify-between gap-3 px-4 py-3">
                            <dt className="text-xs sm:text-sm text-slate-500 shrink-0">{b.k}</dt>
                            <dd className={`text-right tabular-nums ${b.highlight ? 'text-sm sm:text-base font-bold text-slate-900' : 'text-xs sm:text-sm font-semibold text-slate-700'}`}>
                                {b.nilai}
                            </dd>
                        </div>
                    ))}
                </dl>

                {errors.tipe && (
                    <div role="alert" className="flex items-start gap-2.5 bg-rose-50 border border-rose-200 rounded-xl p-3.5">
                        <AlertCircle size={18} aria-hidden="true" className="text-rose-600 shrink-0 mt-0.5" />
                        <p className="text-sm text-rose-800">{errors.tipe}</p>
                    </div>
                )}
            </div>

            <div className="shrink-0 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] sm:px-6 sm:py-4 grid grid-cols-2 gap-2.5">
                <Button
                    type="button"
                    variant="neutral"
                    size="drawer"
                    onClick={onClose}
                    disabled={processing}
                >
                    Kembali
                </Button>
                <Button
                    type="button"
                    variant="primary"
                    size="drawer"
                    onClick={onKirim}
                    disabled={processing}
                >
                    {processing ? 'Mengirim...' : 'Konfirmasi & Kirim'}
                </Button>
            </div>
        </PortalModal>
    );
}
