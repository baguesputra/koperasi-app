import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CheckCircle2, Clock, Lock, ShieldCheck, TrendingUp, XCircle } from 'lucide-react';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import CurrencyField from '@/Components/ui/CurrencyField';
import FormField from '@/Components/ui/FormField';
import PortalPageHeader, { PortalTourMobileButton } from '@/Components/ui/PortalPageHeader';
import TextField from '@/Components/ui/TextField';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';
import { useFeatureTour } from '@/Utils/featureTour';

const ALASAN_PRESET = ['Biaya Pendidikan', 'Renovasi Rumah', 'Kebutuhan Keluarga', 'Keperluan Mendesak'];
const MIN_KETERANGAN = 10;
const MAKS_KETERANGAN = 500;

const statusStyle = {
    diajukan: 'bg-amber-50 text-amber-800 border-amber-200',
    approved_bendahara: 'bg-sky-50 text-sky-700 border-sky-200',
    disetujui: 'bg-emerald-50 text-brand-green-dark border-emerald-200',
    ditolak: 'bg-rose-50 text-rose-700 border-rose-200',
};

const statusIcon = { diajukan: Clock, approved_bendahara: Clock, disetujui: CheckCircle2, ditolak: XCircle };
const statusLabel = { diajukan: 'Menunggu Bendahara', approved_bendahara: 'Menunggu Ketua', disetujui: 'Disetujui', ditolak: 'Ditolak' };

export default function Create({
    limitSaatIni,
    bolehAjukan = true,
    alasanTerkunci = null,
    statusBadge = 'tersedia',
    riwayat = [],
}) {
    const { auth } = usePage().props;
    const startTour = useFeatureTour('tambah-limit', auth?.user?.id, [
        { element: '[data-tour="limit-current"]', popover: { title: 'Limit Pinjaman Saat Ini', description: 'Lihat batas pinjaman aktif Anda saat ini serta status kelayakan pengajuan kenaikan limit.' } },
        { element: '[data-tour="limit-request"]', popover: { title: 'Nominal Limit Baru', description: 'Ketik nominal total limit pinjaman baru yang Anda inginkan (harus lebih tinggi dari limit saat ini).' } },
        { element: '[data-tour="limit-reason"]', popover: { title: 'Alasan Pengajuan', description: 'Jelaskan alasan membutuhkan kenaikan limit minimal 10 karakter.' } },
        { element: '[data-tour="limit-submit"]', popover: { title: 'Kirim Pengajuan', description: 'Kirim untuk ditinjau Bendahara lalu diputuskan final oleh Ketua Koperasi.' } },
    ]);

    const { data, setData, post, processing, errors, clearErrors, reset } = useForm({
        limit_diminta: '',
        keterangan: '',
    });

    const [errorKebijakan, setErrorKebijakan] = useState(null);
    const [sedangCekNominal, setSedangCekNominal] = useState(false);
    const [nominalTerverifikasi, setNominalTerverifikasi] = useState(false);

    const adaPengajuanMenunggu = riwayat.some((r) => ['diajukan', 'approved_bendahara'].includes(r.status));
    const tidakBisaMengajukan = !bolehAjukan || adaPengajuanMenunggu;

    const nominalDiminta = Number(data.limit_diminta || 0);
    const tidakLebihBesar = Boolean(data.limit_diminta && nominalDiminta > 0 && nominalDiminta <= limitSaatIni);
    const melebihiKebijakan = Boolean(errorKebijakan);
    const selisihKenaikan = nominalDiminta > limitSaatIni && nominalTerverifikasi && !melebihiKebijakan
        ? nominalDiminta - limitSaatIni
        : 0;
    const pesanErrorNominal = errors.limit_diminta
        || errorKebijakan
        || (tidakLebihBesar ? `Harus lebih besar dari limit Anda saat ini (${formatRupiah(limitSaatIni)}).` : null);
    const alasanCukup = data.keterangan.trim().length >= MIN_KETERANGAN;

    useEffect(() => {
        if (tidakBisaMengajukan || !data.limit_diminta || nominalDiminta <= 0 || tidakLebihBesar) {
            setErrorKebijakan(null);
            setNominalTerverifikasi(false);
            setSedangCekNominal(false);
            return undefined;
        }

        const controller = new AbortController();
        setErrorKebijakan(null);
        setNominalTerverifikasi(false);
        setSedangCekNominal(true);

        const timer = setTimeout(async () => {
            try {
                const res = await window.axios.post(
                    route('portal.pengajuan-limit.cek-nominal'),
                    { limit_diminta: nominalDiminta },
                    { signal: controller.signal },
                );
                if (res.data?.valid) {
                    setErrorKebijakan(null);
                    setNominalTerverifikasi(true);
                } else {
                    setErrorKebijakan(res.data?.pesan || 'Nominal yang diajukan melebihi batas kebijakan koperasi.');
                    setNominalTerverifikasi(false);
                }
            } catch (err) {
                if (err?.code === 'ERR_CANCELED') {
                    return;
                }
                setErrorKebijakan(null);
                setNominalTerverifikasi(true);
            } finally {
                if (!controller.signal.aborted) {
                    setSedangCekNominal(false);
                }
            }
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [data.limit_diminta, nominalDiminta, limitSaatIni, tidakLebihBesar, tidakBisaMengajukan]);

    const statusPengajuanHero = adaPengajuanMenunggu
        ? { label: 'Sedang Diproses', badgeClass: 'bg-amber-400/20 text-amber-200 border-amber-300/30' }
        : !bolehAjukan && statusBadge === 'maksimal'
            ? { label: 'Batas Maksimal', badgeClass: 'bg-white/15 text-slate-200 border-white/25' }
            : !bolehAjukan
                ? { label: 'Belum Tersedia', badgeClass: 'bg-amber-400/20 text-amber-200 border-amber-300/30' }
                : { label: 'Siap Diajukan', badgeClass: 'bg-emerald-400/20 text-emerald-200 border-emerald-300/30' };

    function submit(e) {
        e.preventDefault();
        if (tidakBisaMengajukan || sedangCekNominal || melebihiKebijakan || tidakLebihBesar || !nominalDiminta || !alasanCukup) {
            return;
        }
        post(route('portal.pengajuan-limit.store'), withIdempotencyKey({ onSuccess: () => reset() }));
    }

    return (
        <AnggotaLayout
            mobileTitle="Pengajuan Limit"
            backHref={route('portal.dashboard')}
            mobileAction={<PortalTourMobileButton onClick={startTour} />}
        >
            <Head title="Ajukan Tambah Limit" />

            <PortalPageHeader
                backHref={route('portal.dashboard')}
                backLabel="Kembali ke Beranda"
                breadcrumbs={[
                    { label: 'Beranda', href: route('portal.dashboard') },
                    { label: 'Pinjaman' },
                    { label: 'Tambah Limit' },
                ]}
                onStartTour={startTour}
                tourLabel="Cara Mengisi"
            />

            <div className="space-y-5">
                {/* Executive Navy Limit Hero */}
                <section
                    data-tour="limit-current"
                    className="relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-7 shadow-[0_18px_48px_-20px_rgba(13,27,48,0.5)] ring-1 ring-inset ring-white/10"
                >
                    <div className="pointer-events-none absolute -top-20 -right-16 w-64 h-64 rounded-full bg-emerald-400/10 blur-3xl" />

                    <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                        <div>
                            <span className="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-white/10 text-emerald-200 border border-white/15">
                                <TrendingUp size={12} aria-hidden="true" />
                                PENGAJUAN KENAIKAN LIMIT
                            </span>
                            <h1 className="text-xl sm:text-2xl font-extrabold tracking-tight mt-2">
                                Ajukan Tambah Limit Pinjaman
                            </h1>
                            <p className="text-xs sm:text-sm text-slate-300 mt-1 max-w-xl leading-relaxed">
                                Ajukan penyesuaian batas pinjaman sesuai kebutuhan Anda. Setiap permohonan akan ditinjau oleh Pengurus Koperasi.
                            </p>
                        </div>

                        <div className="grid grid-cols-2 gap-4 sm:gap-6 lg:border-l lg:border-white/10 lg:pl-6 pt-3 lg:pt-0 border-t lg:border-t-0 border-white/10 shrink-0">
                            <div>
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">
                                    Limit Saat Ini
                                </p>
                                <p className="text-lg sm:text-xl font-extrabold text-emerald-300 tabular-nums mt-0.5">
                                    {formatRupiah(limitSaatIni)}
                                </p>
                            </div>
                            {selisihKenaikan > 0 ? (
                                <div>
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">
                                        Usulan Kenaikan
                                    </p>
                                    <p className="text-lg sm:text-xl font-extrabold text-white tabular-nums mt-0.5">
                                        +{formatRupiah(selisihKenaikan)}
                                    </p>
                                </div>
                            ) : (
                                <div>
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-300/80">
                                        Status Pengajuan
                                    </p>
                                    <span className={`mt-1.5 inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border ${statusPengajuanHero.badgeClass}`}>
                                        {statusPengajuanHero.label}
                                    </span>
                                </div>
                            )}
                        </div>
                    </div>
                </section>

                <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                    {/* Form Kiri (7 cols) */}
                    <Card padding="lg" className="lg:col-span-7">
                        {tidakBisaMengajukan ? (
                            statusBadge === 'maksimal' ? (
                                <div className="flex items-start gap-3 bg-slate-50 border border-slate-200 rounded-2xl p-4">
                                    <Lock className="text-slate-600 shrink-0 mt-0.5" size={20} aria-hidden="true" />
                                    <div>
                                        <p className="text-sm font-bold text-slate-900">
                                            Batas Limit Maksimal Tercapai
                                        </p>
                                        <p className="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">
                                            {alasanTerkunci || 'Limit pinjaman Anda telah mencapai batas maksimal yang berlaku saat ini.'}
                                        </p>
                                    </div>
                                </div>
                            ) : adaPengajuanMenunggu ? (
                                <div className="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-2xl p-4">
                                    <Clock className="text-amber-600 shrink-0 mt-0.5" size={20} aria-hidden="true" />
                                    <div>
                                        <p className="text-sm font-bold text-amber-900">
                                            Pengajuan Limit Sedang Diproses
                                        </p>
                                        <p className="text-xs sm:text-sm text-amber-800 mt-1 leading-relaxed">
                                            Anda masih memiliki pengajuan kenaikan limit yang menunggu keputusan Bendahara atau Ketua Koperasi. Statusnya tercantum pada panel Riwayat.
                                        </p>
                                    </div>
                                </div>
                            ) : (
                                <div className="flex items-start gap-3 bg-amber-50 border border-amber-200 rounded-2xl p-4">
                                    <Lock className="text-amber-700 shrink-0 mt-0.5" size={20} aria-hidden="true" />
                                    <div>
                                        <p className="text-sm font-bold text-amber-900">
                                            Pengajuan Tambah Limit Belum Tersedia
                                        </p>
                                        <p className="text-xs sm:text-sm text-amber-800 mt-1 leading-relaxed">
                                            {alasanTerkunci}
                                        </p>
                                    </div>
                                </div>
                            )
                        ) : (
                            <form onSubmit={submit} className="space-y-5">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">Formulir Permohonan Limit Baru</h2>
                                    <p className="text-xs text-slate-500 mt-0.5">
                                        Isi nominal total limit baru yang Anda harapkan (di atas {formatRupiah(limitSaatIni)})
                                    </p>
                                </div>

                                <div>
                                    <FormField
                                        label="Total Limit yang Diminta"
                                        required
                                        error={pesanErrorNominal}
                                    >
                                        <CurrencyField
                                            id="limit-diminta"
                                            data-tour="limit-request"
                                            size="xl"
                                            value={data.limit_diminta}
                                            invalid={Boolean(pesanErrorNominal)}
                                            onChange={(e) => {
                                                clearErrors('limit_diminta');
                                                setData('limit_diminta', e.target.value);
                                            }}
                                            placeholder="0"
                                        />
                                    </FormField>

                                    {selisihKenaikan > 0 && !pesanErrorNominal && (
                                        <p className="mt-1.5 text-xs font-semibold text-brand-green-dark tabular-nums">
                                            Usulan kenaikan sebesar +{formatRupiah(selisihKenaikan)} dari limit Anda saat ini.
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <div className="flex flex-wrap items-center gap-1.5 mb-2.5">
                                        <span className="text-[11px] font-semibold text-slate-500 mr-0.5">Contoh alasan:</span>
                                        {ALASAN_PRESET.map((preset) => (
                                            <button
                                                key={preset}
                                                type="button"
                                                onClick={() => setData('keterangan', `${preset} — membutuhkan penyesuaian limit pinjaman.`)}
                                                className="px-2.5 py-1 rounded-full text-[11px] font-semibold border border-slate-200 bg-white text-slate-600 hover:border-slate-300 transition-colors cursor-pointer"
                                            >
                                                {preset}
                                            </button>
                                        ))}
                                    </div>

                                    <div className="flex items-baseline justify-between gap-2 mb-1.5">
                                        <label htmlFor="keterangan" className="text-xs sm:text-[13px] font-semibold text-slate-700">
                                            Alasan / Keterangan <span className="text-rose-500">*</span>
                                        </label>
                                        <span className={`text-[11px] font-semibold tabular-nums ${alasanCukup ? 'text-brand-green-dark' : 'text-slate-500'}`}>
                                            {data.keterangan.trim().length}/{MAKS_KETERANGAN}
                                        </span>
                                    </div>
                                    <TextField
                                        id="keterangan"
                                        data-tour="limit-reason"
                                        as="textarea"
                                        rows={4}
                                        maxLength={MAKS_KETERANGAN}
                                        value={data.keterangan}
                                        invalid={Boolean(errors.keterangan)}
                                        onChange={(e) => setData('keterangan', e.target.value)}
                                        placeholder="Jelaskan alasan Anda membutuhkan kenaikan limit pinjaman (minimal 10 karakter)"
                                    />
                                    <div className="mt-1.5 flex items-center justify-between text-[11px]">
                                        <span className={alasanCukup ? 'text-brand-green-dark font-semibold' : 'text-slate-500'}>
                                            {alasanCukup ? 'Minimal 10 karakter terpenuhi.' : 'Minimal 10 karakter.'}
                                        </span>
                                        {errors.keterangan && (
                                            <span role="alert" className="font-semibold text-rose-600">{errors.keterangan}</span>
                                        )}
                                    </div>
                                </div>

                                <div className="sticky bottom-24 sm:static -mx-1 px-1 pb-1 sm:mx-0 sm:px-0 sm:pb-0 bg-white/95 sm:bg-transparent backdrop-blur pt-2 sm:pt-0">
                                    <Button
                                        type="submit"
                                        variant="primary"
                                        size="lg"
                                        data-tour="limit-submit"
                                        disabled={processing || sedangCekNominal || melebihiKebijakan || tidakLebihBesar || !nominalDiminta || !alasanCukup}
                                        className="w-full"
                                    >
                                        {processing ? 'Mengirim...' : 'Kirim Pengajuan Limit'}
                                    </Button>
                                </div>
                            </form>
                        )}
                    </Card>

                    {/* Kanan (5 cols): Riwayat & Alur Persetujuan */}
                    <div className="lg:col-span-5 space-y-5">
                        <Card padding="lg">
                            <div className="pb-3.5 border-b border-slate-100 flex items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">Riwayat Pengajuan</h2>
                                    <p className="text-xs text-slate-500 mt-0.5">Catatan permohonan kenaikan limit Anda</p>
                                </div>
                                <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 tabular-nums">
                                    {riwayat.length}
                                </span>
                            </div>

                            {riwayat.length === 0 ? (
                                <p className="text-xs sm:text-sm text-slate-500 text-center py-8">
                                    Belum ada riwayat pengajuan kenaikan limit.
                                </p>
                            ) : (
                                <div className="divide-y divide-slate-100 mt-2">
                                    {riwayat.map((r) => {
                                        const Icon = statusIcon[r.status] ?? Clock;
                                        return (
                                            <div key={r.id} className="py-3.5 first:pt-2 last:pb-0 space-y-1.5">
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="text-sm sm:text-base font-bold text-slate-900 tabular-nums">
                                                        {formatRupiah(r.limit_diminta)}
                                                    </p>
                                                    <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${statusStyle[r.status] ?? 'bg-slate-100 text-slate-700 border-slate-200'}`}>
                                                        <Icon size={12} aria-hidden="true" />
                                                        {statusLabel[r.status] ?? r.status}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-slate-500">{r.tanggal_pengajuan}</p>
                                                {(r.limit_disetujui_bendahara || r.limit_disetujui) && (
                                                    <p className="text-xs text-slate-600 bg-slate-50 rounded-lg px-2.5 py-1.5 border border-slate-200/70">
                                                        Diminta {formatRupiah(r.limit_diminta)}
                                                        {r.limit_disetujui_bendahara ? ` → Bendahara ${formatRupiah(r.limit_disetujui_bendahara)}` : ''}
                                                        {r.limit_disetujui ? ` → Final ${formatRupiah(r.limit_disetujui)}` : ''}
                                                    </p>
                                                )}
                                                {r.catatan_bendahara && (
                                                    <p className="text-xs text-slate-600 italic">&ldquo;Bendahara: {r.catatan_bendahara}&rdquo;</p>
                                                )}
                                                {r.catatan_ketua && (
                                                    <p className="text-xs text-slate-600 italic">&ldquo;Ketua: {r.catatan_ketua}&rdquo;</p>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </Card>

                        <Card padding="lg" className="space-y-3">
                            <div className="flex items-center gap-2">
                                <ShieldCheck size={17} className="text-brand-navy shrink-0" aria-hidden="true" />
                                <h3 className="text-sm font-bold text-slate-900">Alur Persetujuan 2 Tahap</h3>
                            </div>
                            <ol className="space-y-2.5 text-xs text-slate-600">
                                <li className="flex items-start gap-2.5">
                                    <span className="w-5 h-5 rounded-full bg-slate-100 text-brand-navy font-bold flex items-center justify-center shrink-0">1</span>
                                    <span>Bendahara meninjau usulan nominal dan memberikan rekomendasi limit.</span>
                                </li>
                                <li className="flex items-start gap-2.5">
                                    <span className="w-5 h-5 rounded-full bg-slate-100 text-brand-navy font-bold flex items-center justify-center shrink-0">2</span>
                                    <span>Ketua Koperasi menetapkan keputusan final. Nominal disetujui bisa berbeda dari usulan awal.</span>
                                </li>
                            </ol>
                        </Card>
                    </div>
                </div>
            </div>
        </AnggotaLayout>
    );
}
