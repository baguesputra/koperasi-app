import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    Check,
    Clock,
    Eye,
    EyeOff,
    FileText,
    Lock,
    Phone,
    ShieldCheck,
    Wallet,
} from 'lucide-react';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import CurrencyField from '@/Components/ui/CurrencyField';
import FormField from '@/Components/ui/FormField';
import Nominal, { usePrivasiNominal } from '@/Components/ui/Nominal';
import PortalModal from '@/Components/ui/PortalModal';
import PortalPageHeader, { PortalTourMobileButton } from '@/Components/ui/PortalPageHeader';
import TextField from '@/Components/ui/TextField';
import PinCodeInput from '@/Components/security/PinCodeInput';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';
import { useFeatureTour } from '@/Utils/featureTour';

const BANK_POPULER = ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'BTN', 'Permata'];
const KEPERLUAN_PRESET = ['Biaya Pendidikan', 'Kesehatan', 'Renovasi Rumah', 'Kebutuhan Keluarga', 'Modal Usaha'];

const focusRing =
    'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2';

export default function Create({
    bisaAjukan,
    alasanTidakBisa,
    limitMaksimal,
    limitTersedia,
    sisaAngsuranAktif,
    cicilanPokokAktif,
    bolehAjukanLimit = false,
    tabelTenor = [],
    rekeningTersimpan = [],
    poinSyarat = [],
    versiSyarat = '',
    modeEdit = false,
    pinjamanEdit = null,
    jadwalAwal = [],
    tenorMaksimalAwal = null,
    totalDibayarAwal = 0,
}) {
    const { auth } = usePage().props;
    const [nominalTampil, alihNominal] = usePrivasiNominal();

    const rekeningCocok = modeEdit && pinjamanEdit
        ? rekeningTersimpan.find(
            (r) => r.no_rekening === pinjamanEdit.snapshot_no_rekening && r.nama_bank === pinjamanEdit.snapshot_bank,
        ) ?? rekeningTersimpan.find((r) => r.no_rekening === pinjamanEdit.snapshot_no_rekening)
        : null;

    const [nominal, setNominal] = useState(() => (modeEdit && pinjamanEdit ? String(pinjamanEdit.nominal) : ''));
    const [nominalValid, setNominalValid] = useState(() => Boolean(modeEdit && pinjamanEdit && tenorMaksimalAwal));
    const [tenorMaksimal, setTenorMaksimal] = useState(() => (modeEdit ? tenorMaksimalAwal : null));
    const [tenorDipilih, setTenorDipilih] = useState(() => (modeEdit && pinjamanEdit ? pinjamanEdit.tenor_bulan : null));
    const [jadwal, setJadwal] = useState(() => (modeEdit ? jadwalAwal : []));
    const [totalDibayar, setTotalDibayar] = useState(() => (modeEdit ? totalDibayarAwal : 0));
    const [error, setError] = useState('');
    const [loadingNominal, setLoadingNominal] = useState(false);
    const [loadingSubmit, setLoadingSubmit] = useState(false);

    const [keperluan, setKeperluan] = useState(() => (modeEdit && pinjamanEdit ? (pinjamanEdit.keperluan ?? '') : ''));
    const [rekeningMode, setRekeningMode] = useState(() => {
        if (modeEdit && pinjamanEdit) {
            return rekeningCocok ? 'tersimpan' : 'baru';
        }
        return rekeningTersimpan.length > 0 ? 'tersimpan' : 'baru';
    });
    const [rekeningId, setRekeningId] = useState(() => {
        if (modeEdit && rekeningCocok) {
            return rekeningCocok.id;
        }
        return rekeningTersimpan.find((r) => r.is_default)?.id ?? rekeningTersimpan[0]?.id ?? null;
    });
    const [namaBank, setNamaBank] = useState(() => (modeEdit && pinjamanEdit && !rekeningCocok ? (pinjamanEdit.snapshot_bank ?? '') : ''));
    const [noRekening, setNoRekening] = useState(() => (modeEdit && pinjamanEdit && !rekeningCocok ? (pinjamanEdit.snapshot_no_rekening ?? '') : ''));
    const [atasNama, setAtasNama] = useState(() => (
        modeEdit && pinjamanEdit && !rekeningCocok
            ? (pinjamanEdit.snapshot_atas_nama ?? '')
            : (rekeningTersimpan.length === 0 ? (auth?.user?.name ?? '') : '')
    ));

    const [showModalPersetujuan, setShowModalPersetujuan] = useState(false);
    const [setujuSyarat, setSetujuSyarat] = useState(false);
    const [pinTransaksi, setPinTransaksi] = useState('');
    const [pinError, setPinError] = useState('');

    const didMountRef = useRef(false);
    const tenorRef = useRef(null);
    const ringkasanRef = useRef(null);

    const startFeatureTour = useFeatureTour('pinjaman', auth?.user?.id, [
        { element: '[data-tour="pinjaman-saldo"]', popover: { title: 'Saldo & Plafon Pinjaman', description: 'Lihat saldo pinjaman yang siap diajukan beserta plafon maksimal keanggotaan Anda.' } },
        { element: '[data-tour="pinjaman-nominal"]', popover: { title: 'Nominal Pinjaman', description: 'Masukkan nominal pinjaman sesuai saldo pinjaman tersedia.' } },
        { element: '[data-tour="pinjaman-tenor"]', waitForElement: 30000, popover: { title: 'Tenor Cicilan', description: 'Isi nominal, tunggu validasi, lalu pilih lama cicilan.' } },
        { element: '[data-tour="pinjaman-summary"]', waitForElement: 30000, popover: { title: 'Ringkasan Pengajuan', description: 'Isi keperluan dan rekening pencairan.' } },
        { element: '[data-tour="pinjaman-review"]', popover: { title: 'Tinjau Pengajuan', description: 'Klik tombol ini untuk membuka syarat. Tour tidak mengirim pengajuan.', onNextClick: (_, __, { driver }) => { document.querySelector('[data-tour="pinjaman-review"]')?.click(); window.setTimeout(() => driver.moveNext(), 0); } } },
        { element: '[data-tour="pinjaman-terms"]', waitForElement: 30000, popover: { title: 'Syarat Pengajuan', description: 'Baca syarat, centang persetujuan, lalu lanjutkan ke PIN.' } },
        { element: '[data-tour="pinjaman-terms-check"]', waitForElement: 30000, popover: { title: 'Persetujuan', description: 'Centang persetujuan untuk menampilkan kolom PIN.', onNextClick: (_, __, { driver }) => { document.querySelector('[data-tour="pinjaman-terms-check"]')?.click(); window.setTimeout(() => driver.moveNext(), 0); } } },
        { element: '[data-tour="pinjaman-pin"]', waitForElement: 30000, popover: { title: 'PIN Transaksi', description: 'Masukkan PIN 6 digit.' } },
        { element: '[data-tour="pinjaman-submit"]', popover: { title: 'Kirim Pengajuan', description: 'Tour selesai di sini. Jangan tekan tombol ini jika hanya ingin melihat alurnya.' } },
    ]);

    if (!bisaAjukan) {
        return (
            <AnggotaLayout mobileTitle="Ajukan Pinjaman" backHref={route('portal.dashboard')}>
                <Head title="Ajukan Pinjaman" />
                <div className="max-w-2xl mx-auto">
                    <PortalPageHeader backHref={route('portal.dashboard')} />
                    <Card tone="warning" padding="lg" className="flex items-start gap-3">
                        <AlertCircle className="text-amber-600 shrink-0 mt-0.5" size={22} aria-hidden="true" />
                        <div>
                            <p className="text-base font-bold text-amber-900 mb-1">Belum bisa mengajukan pinjaman</p>
                            <p className="text-sm text-amber-800 leading-relaxed">{alasanTidakBisa}</p>
                        </div>
                    </Card>
                    <Link
                        href={route('portal.dashboard')}
                        className="sm:hidden inline-flex items-center gap-1.5 text-sm font-semibold text-slate-600 hover:text-brand-navy mt-5"
                    >
                        <ArrowLeft size={16} aria-hidden="true" />
                        Kembali ke Beranda
                    </Link>
                </div>
            </AnggotaLayout>
        );
    }

    useEffect(() => {
        if (modeEdit && !didMountRef.current) {
            didMountRef.current = true;
            return undefined;
        }

        if (!nominal || Number(nominal) <= 0) {
            setNominalValid(false);
            setTenorMaksimal(null);
            setTenorDipilih(null);
            setJadwal([]);
            return undefined;
        }

        setError('');
        const timeout = setTimeout(async () => {
            setLoadingNominal(true);
            try {
                const res = await window.axios.post(route('portal.pinjaman.cek-nominal'), {
                    nominal,
                    ...(modeEdit && pinjamanEdit ? { pinjaman_id: pinjamanEdit.id } : {}),
                });
                const maksTenorBaru = res.data.tenor_maksimal;
                setTenorMaksimal(maksTenorBaru);
                setNominalValid(true);

                if (tenorDipilih && tenorDipilih <= maksTenorBaru) {
                    const simRes = await window.axios.post(route('portal.pinjaman.simulasi'), {
                        nominal,
                        tenor_bulan: tenorDipilih,
                    });
                    setJadwal(simRes.data.jadwal);
                    setTotalDibayar(simRes.data.total_dibayar);
                } else {
                    setTenorDipilih(null);
                    setJadwal([]);
                    setTotalDibayar(0);
                    setTimeout(() => tenorRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
                }
            } catch (e) {
                setNominalValid(false);
                setTenorMaksimal(null);
                setError(e.response?.data?.pesan ?? 'Terjadi kesalahan, coba lagi.');
            } finally {
                setLoadingNominal(false);
            }
        }, 550);

        return () => clearTimeout(timeout);
    }, [nominal]);

    async function pilihTenor(bulan) {
        setTenorDipilih(bulan);
        try {
            const res = await window.axios.post(route('portal.pinjaman.simulasi'), {
                nominal, tenor_bulan: bulan,
            });
            setJadwal(res.data.jadwal);
            setTotalDibayar(res.data.total_dibayar);
            setTimeout(() => ringkasanRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 100);
        } catch {
            setError('Terjadi kesalahan menghitung simulasi.');
        }
    }

    function submitPengajuan() {
        setError('');
        setPinTransaksi('');
        setPinError('');
        setShowModalPersetujuan(true);
        setSetujuSyarat(false);
    }

    function kirimPengajuan() {
        if (!setujuSyarat) return;
        if (pinTransaksi.length !== 6) {
            setPinError('Masukkan 6 digit PIN keamanan Anda.');
            return;
        }

        setLoadingSubmit(true);
        setPinError('');

        const targetUrl = modeEdit && pinjamanEdit
            ? route('portal.pinjaman.update', pinjamanEdit.id)
            : route('portal.pinjaman.store');
        const payload = {
            nominal,
            tenor_bulan: tenorDipilih,
            keperluan,
            rekening_mode: rekeningMode,
            rekening_id: rekeningId,
            nama_bank: namaBank,
            no_rekening: noRekening,
            atas_nama: atasNama,
            persetujuan: true,
            pin: pinTransaksi,
        };
        const options = withIdempotencyKey({
            onError: (errors) => {
                if (errors.pin) {
                    setPinError(errors.pin);
                    setPinTransaksi('');
                } else {
                    setError(Object.values(errors)[0] ?? 'Terjadi kesalahan, coba lagi.');
                    setShowModalPersetujuan(false);
                    setSetujuSyarat(false);
                }
                setLoadingSubmit(false);
            },
            onFinish: () => {
                setLoadingSubmit(false);
            },
        });

        if (modeEdit && pinjamanEdit) {
            router.put(targetUrl, payload, options);
        } else {
            router.post(targetUrl, payload, options);
        }
    }

    const opsiTenor = tenorMaksimal ? Array.from({ length: tenorMaksimal }, (_, i) => i + 1) : [];

    const tanggaTenor = useMemo(() => {
        const rungs = [];
        (tabelTenor || []).forEach((t) => {
            const tenor = Number(t.tenor_maksimal_bulan);
            const terakhir = rungs[rungs.length - 1];
            if (terakhir && terakhir.tenor === tenor) {
                terakhir.nominal_max = Number(t.nominal_max);
            } else {
                rungs.push({
                    nominal_min: Number(t.nominal_min),
                    nominal_max: Number(t.nominal_max),
                    tenor,
                });
            }
        });
        return rungs;
    }, [tabelTenor]);

    const nominalAngka = Math.max(0, Number(nominal || 0));
    const nominalValidUntukRail = nominalAngka > 0 && nominalAngka <= (limitTersedia || 0) ? nominalAngka : 0;

    const pilihanNominalCepat = useMemo(() => {
        const max = Math.floor(Number(limitTersedia || 0));
        if (max <= 0) return [];
        const kandidat = [
            Math.floor((max * 0.25) / 50_000) * 50_000,
            Math.floor((max * 0.5) / 50_000) * 50_000,
            Math.floor((max * 0.75) / 50_000) * 50_000,
            max,
        ].filter((v) => v >= 100_000 || v === max);

        return [...new Set(kandidat)].filter((v) => v > 0 && v <= max);
    }, [limitTersedia]);

    const ringkasanLengkap = Boolean(
        keperluan.trim().length >= 5
        && (rekeningMode === 'tersimpan' ? rekeningId : (namaBank.trim() && noRekening.trim() && atasNama.trim()))
    );

    const langkahProgres = [
        { label: 'Nominal & Tenor', done: Boolean(nominalValid && tenorDipilih), active: !(nominalValid && tenorDipilih) },
        { label: 'Keperluan & Rekening', done: Boolean(nominalValid && tenorDipilih && ringkasanLengkap), active: Boolean(nominalValid && tenorDipilih && !ringkasanLengkap) },
        { label: 'Syarat & PIN', done: false, active: Boolean(nominalValid && tenorDipilih && ringkasanLengkap) },
    ];

    return (
        <AnggotaLayout
            mobileTitle={modeEdit ? 'Ubah Pengajuan' : 'Ajukan Pinjaman'}
            backHref={route('portal.dashboard')}
            mobileAction={!modeEdit ? <PortalTourMobileButton onClick={startFeatureTour} /> : null}
        >
            <Head title={modeEdit ? 'Ubah Pengajuan Pinjaman' : 'Ajukan Pinjaman'} />

            <PortalPageHeader
                backHref={route('portal.dashboard')}
                backLabel="Batal, kembali ke Beranda"
                onStartTour={!modeEdit ? startFeatureTour : null}
                tourLabel="Cara Mengisi"
            />

            {modeEdit && pinjamanEdit && (
                <div className={`mb-5 rounded-2xl border p-4 sm:p-5 flex items-start gap-3 ${
                    pinjamanEdit.akan_reset_verifikasi
                        ? 'bg-amber-50 border-amber-200'
                        : 'bg-sky-50/70 border-sky-200'
                }`}>
                    <AlertCircle className={`shrink-0 mt-0.5 ${pinjamanEdit.akan_reset_verifikasi ? 'text-amber-600' : 'text-sky-600'}`} size={20} />
                    <div>
                        <p className={`text-sm font-bold ${pinjamanEdit.akan_reset_verifikasi ? 'text-amber-900' : 'text-slate-900'}`}>
                            Mengubah Pengajuan Pinjaman #{pinjamanEdit.id}
                        </p>
                        <p className={`text-xs sm:text-sm mt-1 leading-relaxed ${pinjamanEdit.akan_reset_verifikasi ? 'text-amber-800' : 'text-slate-600'}`}>
                            {pinjamanEdit.akan_reset_verifikasi
                                ? 'Pengajuan Anda sudah melewati pemeriksaan awal. Menyimpan perubahan akan mereset status verifikasi kembali ke tahap awal agar nominal/tenor baru ditinjau ulang secara lengkap.'
                                : 'Perbarui nominal, tenor, keperluan, atau rekening tujuan pencairan sebelum diverifikasi pengurus.'}
                        </p>
                    </div>
                </div>
            )}

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
                <div className="lg:col-span-2 space-y-5">
                    {/* Kartu Saldo & Plafon Pinjaman (Navy Hero) */}
                    <section data-tour="pinjaman-saldo" className="pd-band">
                        <div className="pd-band__header">
                            <span className="pd-band__status-pill">
                                <span className="pd-band__status-dot" aria-hidden="true" />
                                {sisaAngsuranAktif > 0 ? 'RELOAN LEBIH AWAL' : 'SALDO PINJAMAN'}
                            </span>

                            <button
                                type="button"
                                onClick={alihNominal}
                                aria-label={nominalTampil ? 'Sembunyikan saldo' : 'Tampilkan saldo'}
                                title={nominalTampil ? 'Sembunyikan saldo' : 'Tampilkan saldo'}
                                className="pd-band__toggle pd-focus"
                            >
                                {nominalTampil ? <EyeOff size={13} aria-hidden="true" /> : <Eye size={13} aria-hidden="true" />}
                                <span className="pd-band__toggle-label">
                                    {nominalTampil ? 'Sembunyikan' : 'Tampilkan'}
                                </span>
                            </button>
                        </div>

                        <div className="pd-band__figures">
                            <div className="pd-band__figure">
                                <p className="pd-band__label">Total Saldo Pinjaman</p>
                                <p className="pd-band__value pd-band__value--accent">
                                    <Nominal nilai={limitTersedia} tampil={nominalTampil} />
                                </p>
                                <p className="pd-band__note">
                                    {nominalValidUntukRail > 0 ? (
                                        <>
                                            Sisa setelah pengajuan:{' '}
                                            <Nominal
                                                nilai={Math.max(0, (limitTersedia || 0) - nominalValidUntukRail)}
                                                tampil={nominalTampil}
                                            />
                                        </>
                                    ) : (
                                        'Saldo siap diajukan saat ini'
                                    )}
                                </p>
                            </div>

                            <div className="pd-band__figure pd-band__figure--end">
                                <p className="pd-band__label">Plafon Maksimal Anda</p>
                                <p className="pd-band__value">
                                    <Nominal nilai={limitMaksimal} tampil={nominalTampil} />
                                </p>
                                <p className="pd-band__note">
                                    {sisaAngsuranAktif > 0 ? (
                                        <>
                                            Dikurangi {sisaAngsuranAktif}x pokok aktif (
                                            <Nominal
                                                nilai={sisaAngsuranAktif * cicilanPokokAktif}
                                                tampil={nominalTampil}
                                            />
                                            )
                                        </>
                                    ) : !modeEdit && bolehAjukanLimit ? (
                                        <Link
                                            href={route('portal.pengajuan-limit.create')}
                                            className="inline-flex items-center gap-1 text-emerald-300 hover:text-emerald-200 font-semibold transition-colors"
                                        >
                                            <span>Ajukan tambah limit</span>
                                            <ArrowRight size={12} aria-hidden="true" />
                                        </Link>
                                    ) : (
                                        'Sesuai masa keanggotaan & limit aktif'
                                    )}
                                </p>
                            </div>
                        </div>
                    </section>

                    {/* Stepper Progres 3 Langkah */}
                    <ol className="grid grid-cols-3 gap-2 px-1" aria-label="Tahapan pengajuan pinjaman">
                        {langkahProgres.map((s, i) => (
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
                                <span className={`text-[11px] sm:text-xs font-semibold leading-tight min-w-0 truncate ${s.active || s.done ? 'text-slate-800' : 'text-slate-500'}`}>
                                    {s.label}
                                </span>
                                {i < langkahProgres.length - 1 && (
                                    <span aria-hidden="true" className={`hidden sm:block flex-1 h-0.5 rounded ${s.done ? 'bg-brand-green' : 'bg-slate-200'}`} />
                                )}
                            </li>
                        ))}
                    </ol>

                    {error && (
                        <div role="alert" className="flex items-start gap-2.5 bg-rose-50 border border-rose-200 rounded-2xl p-4">
                            <AlertCircle className="text-rose-600 shrink-0 mt-0.5" size={18} aria-hidden="true" />
                            <p className="text-sm font-medium text-rose-800">{error}</p>
                        </div>
                    )}

                    <Card padding="lg">
                        <h1 className="text-base sm:text-lg font-bold text-slate-900">Berapa nominal yang ingin dipinjam?</h1>
                        <p className="text-xs sm:text-sm text-slate-500 mt-1 mb-4 leading-relaxed">
                            {sisaAngsuranAktif > 0
                                ? `Pengajuan lebih awal (Reloan): sisa ${sisaAngsuranAktif} cicilan pokok aktif sudah diperhitungkan pada saldo pinjaman tersedia.`
                                : 'Masukkan nominal sesuai kebutuhan Anda hingga batas Total Saldo Pinjaman di atas.'}
                        </p>

                        <CurrencyField
                            size="xl"
                            data-tour="pinjaman-nominal"
                            value={nominal}
                            onChange={(e) => setNominal(e.target.value)}
                            placeholder="0"
                            autoFocus
                            suffix={
                                loadingNominal ? (
                                    <div className="w-5 h-5 border-2 border-brand-green border-t-transparent rounded-full animate-spin pointer-events-none" />
                                ) : nominalValid ? (
                                    <Check className="text-brand-green pointer-events-none" size={22} />
                                ) : null
                            }
                        />

                        {pilihanNominalCepat.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 mt-3.5">
                                <span className="text-xs font-semibold text-slate-500 mr-0.5">Pilih cepat:</span>
                                {pilihanNominalCepat.map((angka) => {
                                    const isMax = angka === Math.floor(Number(limitTersedia || 0));
                                    const active = Number(nominal) === angka;
                                    return (
                                        <button
                                            key={angka}
                                            type="button"
                                            onClick={() => setNominal(String(angka))}
                                            className={`px-3 py-1.5 rounded-full text-xs font-semibold border transition-colors cursor-pointer ${
                                                active
                                                    ? 'bg-brand-navy text-white border-brand-navy shadow-2xs'
                                                    : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-slate-300 hover:bg-slate-100'
                                            }`}
                                        >
                                            {isMax ? `Maks (${formatRupiah(angka)})` : formatRupiah(angka)}
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </Card>

                    {nominalValid && tenorMaksimal && (
                        <div data-tour="pinjaman-tenor" ref={tenorRef}>
                            <Card padding="lg" className="animate-in fade-in slide-in-from-top-2 duration-300">
                                <h2 className="text-base font-bold text-slate-900">Pilih lama cicilan (tenor)</h2>
                                <p className="text-xs sm:text-sm text-slate-500 mt-1 mb-4">
                                    Tenor maksimal untuk nominal ini: <strong className="text-slate-700">{tenorMaksimal} bulan</strong>
                                </p>

                                <div className="grid grid-cols-3 sm:grid-cols-6 gap-2.5">
                                    {opsiTenor.map((bulan) => {
                                        const selected = tenorDipilih === bulan;
                                        return (
                                            <button
                                                key={bulan}
                                                type="button"
                                                onClick={() => pilihTenor(bulan)}
                                                className={`py-2.5 min-h-[50px] rounded-xl text-sm font-bold border-2 transition-colors cursor-pointer ${focusRing} ${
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
                            </Card>
                        </div>
                    )}

                    {tenorDipilih && jadwal.length > 0 && (
                        <div data-tour="pinjaman-summary" ref={ringkasanRef}>
                            <Card padding="lg" className="animate-in fade-in slide-in-from-top-2 duration-300">
                                <StepRingkasan
                                    nominal={nominal}
                                    tenorDipilih={tenorDipilih}
                                    jadwal={jadwal}
                                    totalDibayar={totalDibayar}
                                    keperluan={keperluan}
                                    setKeperluan={setKeperluan}
                                    rekeningTersimpan={rekeningTersimpan}
                                    rekeningMode={rekeningMode}
                                    setRekeningMode={(mode) => {
                                        setRekeningMode(mode);
                                        if (mode === 'baru' && !atasNama && auth?.user?.name) {
                                            setAtasNama(auth.user.name);
                                        }
                                    }}
                                    rekeningId={rekeningId}
                                    setRekeningId={setRekeningId}
                                    namaBank={namaBank}
                                    setNamaBank={setNamaBank}
                                    noRekening={noRekening}
                                    setNoRekening={setNoRekening}
                                    atasNama={atasNama}
                                    setAtasNama={setAtasNama}
                                    onSubmit={submitPengajuan}
                                    loading={loadingSubmit}
                                    labelSubmit={modeEdit ? 'Simpan Perubahan Pengajuan' : 'Tinjau Syarat & Ajukan'}
                                />
                            </Card>
                        </div>
                    )}
                </div>

                {/* Sidebar Kanan Ramping (Tanpa Navy Ganda) */}
                <div className="space-y-4 lg:sticky lg:top-24">
                    {tanggaTenor.length > 0 && (
                        <section data-tour="plafon-rules" className="pd-card">
                            <div className="pd-card__head">
                                <div>
                                    <h2>Ketentuan pinjaman</h2>
                                    <p className="pd-card__note">
                                        Batas nominal dan tenor maksimal
                                    </p>
                                </div>
                            </div>

                            <ol className="pd-ladder">
                                {tanggaTenor.map((r, i) => {
                                    const isCurrentLimit =
                                        limitMaksimal > 0 &&
                                        limitMaksimal >= r.nominal_min &&
                                        limitMaksimal <= r.nominal_max;
                                    const isInputInRung =
                                        nominalValidUntukRail > 0 &&
                                        nominalValidUntukRail >= r.nominal_min &&
                                        nominalValidUntukRail <= r.nominal_max;

                                    return (
                                        <li
                                            key={i}
                                            className={`pd-rung ${
                                                isInputInRung || isCurrentLimit ? 'pd-rung--active' : ''
                                            }`.trim()}
                                        >
                                            <span className="pd-rung__nominal">
                                                <span>
                                                    {formatRupiah(r.nominal_min)}
                                                    {r.nominal_max > r.nominal_min ? (
                                                        <>
                                                            {' '}
                                                            &ndash; {formatRupiah(r.nominal_max)}
                                                        </>
                                                    ) : null}
                                                </span>
                                                {isInputInRung ? (
                                                    <span className="pd-rung__badge">Pilihan Anda</span>
                                                ) : isCurrentLimit ? (
                                                    <span className="pd-rung__badge">Limit Anda</span>
                                                ) : null}
                                            </span>
                                            <span className="pd-rung__tenor">
                                                Maks. {r.tenor} bulan
                                            </span>
                                        </li>
                                    );
                                })}
                            </ol>

                            <p className="pd-card__foot">
                                Pengajuan diproses berjenjang oleh Sekretaris, Bendahara, hingga Ketua Koperasi.
                            </p>
                        </section>
                    )}

                    <Card padding="lg" className="space-y-4">
                        <div>
                            <div className="flex items-center gap-2">
                                <ShieldCheck size={17} className="text-brand-green-dark shrink-0" aria-hidden="true" />
                                <p className="text-sm font-bold text-slate-900">Alur Persetujuan</p>
                            </div>
                            <ol className="space-y-2.5 mt-3">
                                {[
                                    'Diverifikasi awal oleh Sekretaris',
                                    'Ditinjau oleh Bendahara Koperasi',
                                    'Disetujui final oleh Ketua Koperasi',
                                    'Dana dicairkan & jadwal cicilan aktif',
                                ].map((tahap, idx) => (
                                    <li key={tahap} className="flex items-center gap-2.5 text-xs text-slate-600">
                                        <span className="w-5 h-5 rounded-full bg-slate-100 text-brand-navy font-bold flex items-center justify-center shrink-0">
                                            {idx + 1}
                                        </span>
                                        <span>{tahap}</span>
                                    </li>
                                ))}
                            </ol>
                        </div>

                        <div className="pt-3.5 border-t border-slate-100 space-y-2.5 text-xs text-slate-500">
                            <p className="flex items-start gap-2">
                                <Clock size={14} className="text-amber-600 shrink-0 mt-0.5" aria-hidden="true" />
                                <span>Lama peninjauan mengikuti antrean pengajuan yang masuk.</span>
                            </p>
                            <p className="flex items-start gap-2">
                                <Phone size={14} className="text-brand-navy shrink-0 mt-0.5" aria-hidden="true" />
                                <span>Hubungi pengurus koperasi bila memerlukan bantuan status pengajuan.</span>
                            </p>
                        </div>
                    </Card>
                </div>
            </div>

            <PortalModal
                show={showModalPersetujuan}
                onClose={() => !loadingSubmit && setShowModalPersetujuan(false)}
                closeable={!loadingSubmit}
                maxWidth="lg"
                title="Persetujuan Syarat & Ketentuan"
                description={`Versi ${versiSyarat} • Berlaku efektif per ${new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}`}
                badge={
                    <span className="w-8 h-8 rounded-lg bg-emerald-50 text-brand-green-dark hidden sm:inline-flex items-center justify-center">
                        <FileText size={16} aria-hidden="true" />
                    </span>
                }
            >
                <div data-tour="pinjaman-terms" className="flex-1 min-h-0 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5">
                    <div className="bg-amber-50 border border-amber-200 rounded-xl p-3.5 mb-4 flex items-start gap-2.5">
                        <ShieldCheck size={18} className="text-amber-600 shrink-0 mt-0.5" aria-hidden="true" />
                        <p className="text-xs text-amber-800 leading-relaxed">
                            Mohon membaca keseluruhan ketentuan berikut secara cermat sebelum melanjutkan.
                            Dengan menekan tombol <strong>&ldquo;Otorisasi &amp; Kirim Pengajuan&rdquo;</strong>,
                            Anda menyatakan telah membaca, memahami, dan menyetujui seluruh ketentuan yang berlaku.
                        </p>
                    </div>

                    <div className="space-y-2.5">
                        {poinSyarat.map((p, i) => (
                            <div key={i} className="border border-slate-200/80 rounded-xl p-4 bg-white">
                                <div className="flex items-start gap-3">
                                    <div className="w-7 h-7 rounded-lg bg-brand-navy text-white flex items-center justify-center text-sm font-bold shrink-0">
                                        {i + 1}
                                    </div>
                                    <div className="flex-1 min-w-0">
                                        <p className="text-sm font-bold text-slate-900">{p.judul}</p>
                                        <p className="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">{p.deskripsi}</p>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </div>

                <div className="shrink-0 border-t border-slate-100 bg-slate-50/75 px-5 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))] sm:px-6 space-y-4">
                    <label htmlFor="persetujuan-sk" className="flex items-start gap-3 cursor-pointer group">
                        <input
                            id="persetujuan-sk"
                            data-tour="pinjaman-terms-check"
                            type="checkbox"
                            checked={setujuSyarat}
                            onChange={(e) => {
                                setSetujuSyarat(e.target.checked);
                                if (!e.target.checked) {
                                    setPinTransaksi('');
                                    setPinError('');
                                }
                            }}
                            className="mt-0.5 w-5 h-5 rounded border-slate-300 text-brand-green focus:ring-2 focus:ring-brand-green/40 cursor-pointer shrink-0"
                        />
                        <span className="text-xs sm:text-sm text-slate-700 leading-relaxed">
                            Saya menyatakan telah <span className="font-semibold">membaca, memahami, dan menyetujui</span> seluruh
                            syarat dan ketentuan pinjaman sebagaimana tercantum di atas.
                        </span>
                    </label>

                    {setujuSyarat && (
                        <div className="p-4 rounded-2xl bg-white border border-slate-200/90 space-y-2">
                            <div className="flex items-center justify-between gap-2">
                                <label htmlFor="pin-transaksi-input" className="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                                    <Lock size={14} className="text-brand-green-dark" aria-hidden="true" />
                                    PIN Keamanan Transaksi (6 Digit)
                                </label>
                                <span className={`text-[11px] font-semibold tabular-nums ${pinTransaksi.length === 6 ? 'text-brand-green-dark' : 'text-slate-500'}`}>
                                    {pinTransaksi.length}/6
                                </span>
                            </div>
                            <p className="text-[11px] text-slate-500 leading-relaxed">
                                Ketik 6 digit PIN akun Anda sebagai tanda tangan pengesahan pengajuan pinjaman.
                            </p>
                            <div className="flex justify-center pt-1">
                                <PinCodeInput
                                    id="pin-transaksi-input"
                                    dataTour="pinjaman-pin"
                                    value={pinTransaksi}
                                    onChange={(val) => {
                                        setPinTransaksi(val);
                                        setPinError('');
                                    }}
                                    invalid={Boolean(pinError)}
                                    autoFocus
                                    size="sm"
                                    accent="green"
                                    ariaLabel="PIN Keamanan Transaksi 6 Digit"
                                />
                            </div>
                            {pinError && (
                                <p role="alert" className="text-xs text-rose-600 font-semibold text-center pt-0.5">
                                    {pinError}
                                </p>
                            )}
                        </div>
                    )}

                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <Button
                            type="button"
                            variant="neutral"
                            size="drawer"
                            onClick={() => setShowModalPersetujuan(false)}
                            disabled={loadingSubmit}
                        >
                            Kembali
                        </Button>
                        <Button
                            type="button"
                            variant="primary"
                            size="drawer"
                            data-tour="pinjaman-submit"
                            onClick={kirimPengajuan}
                            disabled={!setujuSyarat || pinTransaksi.length !== 6 || loadingSubmit}
                            className="sm:col-span-2"
                        >
                            {loadingSubmit
                                ? 'Menyimpan...'
                                : modeEdit
                                    ? 'Otorisasi & Simpan Perubahan'
                                    : 'Otorisasi & Kirim Pengajuan'}
                        </Button>
                    </div>
                </div>
            </PortalModal>
        </AnggotaLayout>
    );
}

function StepRingkasan({
    nominal,
    tenorDipilih,
    jadwal,
    totalDibayar,
    keperluan,
    setKeperluan,
    rekeningTersimpan,
    rekeningMode,
    setRekeningMode,
    rekeningId,
    setRekeningId,
    namaBank,
    setNamaBank,
    noRekening,
    setNoRekening,
    atasNama,
    setAtasNama,
    onSubmit,
    loading,
    labelSubmit = 'Ajukan Sekarang',
}) {
    const cicilanBulanan = jadwal?.[0]?.total_bayar ?? 0;
    const bisaSubmit = keperluan.trim().length >= 5
        && (rekeningMode === 'tersimpan' ? rekeningId : (namaBank.trim() && noRekening.trim() && atasNama.trim()));

    return (
        <div className="space-y-5">
            <div>
                <h2 className="text-base font-bold text-slate-900">Ringkasan &amp; Tujuan Pencairan</h2>
                <p className="text-xs text-slate-500 mt-0.5">Periksa estimasi cicilan dan pilih rekening tujuan dana</p>
            </div>

            {/* Hero Simulasi 3 Metrik */}
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-2xl bg-slate-50 border border-slate-200/80 p-4">
                <div>
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Estimasi Cicilan / Bln</p>
                    <p className="text-base sm:text-lg font-extrabold text-brand-green-dark tabular-nums mt-0.5">
                        {formatRupiah(cicilanBulanan)}
                    </p>
                </div>
                <div>
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Pinjaman &amp; Tenor</p>
                    <p className="text-sm sm:text-base font-bold text-slate-900 tabular-nums mt-0.5">
                        {formatRupiah(nominal)} &bull; {tenorDipilih} bln
                    </p>
                </div>
                <div>
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Total Pengembalian</p>
                    <p className="text-sm sm:text-base font-bold text-brand-navy tabular-nums mt-0.5">
                        {formatRupiah(totalDibayar)}
                    </p>
                </div>
            </div>

            <div>
                <p className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Simulasi Jadwal Angsuran</p>
                <div className="divide-y divide-slate-100 max-h-44 overflow-y-auto border border-slate-200/80 rounded-xl bg-white">
                    {jadwal.map((c) => (
                        <div key={c.cicilan_ke} className="flex items-center justify-between px-4 py-2.5 text-sm">
                            <span className="text-slate-500">Cicilan ke-{c.cicilan_ke}</span>
                            <span className="font-semibold text-slate-800 tabular-nums">{formatRupiah(c.total_bayar)}</span>
                        </div>
                    ))}
                </div>
            </div>

            <div>
                <div className="flex flex-wrap items-center gap-1.5 mb-2.5">
                    <span className="text-[11px] font-semibold text-slate-500 mr-0.5">Keperluan umum:</span>
                    {KEPERLUAN_PRESET.map((preset) => (
                        <button
                            key={preset}
                            type="button"
                            onClick={() => setKeperluan(preset)}
                            className={`px-2.5 py-1 rounded-full text-[11px] font-semibold border transition-colors cursor-pointer ${
                                keperluan === preset
                                    ? 'bg-brand-navy text-white border-brand-navy'
                                    : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                            }`}
                        >
                            {preset}
                        </button>
                    ))}
                </div>

                <FormField label="Keperluan Peminjaman" required hint="Minimal 5 karakter.">
                    <TextField
                        as="textarea"
                        rows={2}
                        value={keperluan}
                        onChange={(e) => setKeperluan(e.target.value)}
                        placeholder="Contoh: Biaya pendidikan anak semester ini"
                    />
                </FormField>
            </div>

            <div>
                <label className="block text-xs sm:text-[13px] font-semibold text-slate-700 mb-2">
                    Rekening Tujuan Pencairan <span className="text-rose-500">*</span>
                </label>

                {rekeningTersimpan.length > 0 && (
                    <div className="space-y-2 mb-3">
                        {rekeningTersimpan.map((r) => (
                            <label
                                key={r.id}
                                className={`flex items-center justify-between gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors ${
                                    rekeningMode === 'tersimpan' && rekeningId === r.id
                                        ? 'border-brand-green bg-emerald-50/45 ring-1 ring-brand-green/25'
                                        : 'border-slate-200 bg-white hover:border-slate-300'
                                }`}
                            >
                                <div className="flex items-center gap-3 min-w-0">
                                    <input
                                        type="radio"
                                        checked={rekeningMode === 'tersimpan' && rekeningId === r.id}
                                        onChange={() => { setRekeningMode('tersimpan'); setRekeningId(r.id); }}
                                        className="w-4 h-4 text-brand-green shrink-0"
                                    />
                                    <div className="min-w-0">
                                        <p className="text-sm font-bold text-slate-900 truncate">
                                            {r.nama_bank} &bull; <span className="font-mono">{r.no_rekening}</span>
                                        </p>
                                        <p className="text-xs text-slate-500 truncate">a.n. {r.atas_nama}</p>
                                    </div>
                                </div>
                                {r.is_default && (
                                    <span className="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-brand-green-dark shrink-0">
                                        Utama
                                    </span>
                                )}
                            </label>
                        ))}

                        <label
                            className={`flex items-center gap-3 p-3.5 rounded-xl border cursor-pointer transition-colors ${
                                rekeningMode === 'baru'
                                    ? 'border-brand-green bg-emerald-50/45 ring-1 ring-brand-green/25'
                                    : 'border-slate-200 bg-white hover:border-slate-300'
                            }`}
                        >
                            <input
                                type="radio"
                                checked={rekeningMode === 'baru'}
                                onChange={() => setRekeningMode('baru')}
                                className="w-4 h-4 text-brand-green shrink-0"
                            />
                            <p className="text-sm font-semibold text-slate-800">Gunakan rekening baru</p>
                        </label>
                    </div>
                )}

                {(rekeningMode === 'baru' || rekeningTersimpan.length === 0) && (
                    <div className="space-y-3 p-4 bg-slate-50/80 border border-slate-200/80 rounded-2xl">
                        <div>
                            <p className="text-[11px] font-semibold text-slate-500 mb-1.5">Pilih Cepat Bank</p>
                            <div className="flex flex-wrap gap-1.5">
                                {BANK_POPULER.map((b) => {
                                    const active = namaBank.trim().toLowerCase() === b.toLowerCase();
                                    return (
                                        <button
                                            key={b}
                                            type="button"
                                            onClick={() => setNamaBank(b)}
                                            className={`px-2 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${
                                                active
                                                    ? 'bg-brand-navy text-white border-brand-navy'
                                                    : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300'
                                            }`}
                                        >
                                            {b}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <FormField label="Nama Bank" required>
                            <TextField
                                size="sm"
                                value={namaBank}
                                onChange={(e) => setNamaBank(e.target.value)}
                                placeholder="Nama Bank (contoh: BCA, BRI, Mandiri)"
                            />
                        </FormField>

                        <FormField label="Nomor Rekening" required>
                            <TextField
                                size="sm"
                                inputMode="numeric"
                                value={noRekening}
                                onChange={(e) => setNoRekening(e.target.value)}
                                placeholder="Masukkan nomor rekening"
                                className="font-mono tracking-wide"
                            />
                        </FormField>

                        <FormField label="Nama Pemilik Rekening (a.n.)" required hint="Rekening ini akan otomatis tersimpan untuk pengajuan berikutnya.">
                            <TextField
                                size="sm"
                                value={atasNama}
                                onChange={(e) => setAtasNama(e.target.value)}
                                placeholder="Sesuai buku tabungan / m-banking"
                            />
                        </FormField>
                    </div>
                )}
            </div>

            <div className="sticky bottom-24 sm:static -mx-1 px-1 pb-1 sm:mx-0 sm:px-0 sm:pb-0 bg-white/95 sm:bg-transparent backdrop-blur pt-2 sm:pt-0">
                <Button
                    type="button"
                    variant="primary"
                    size="lg"
                    data-tour="pinjaman-review"
                    onClick={onSubmit}
                    disabled={loading || !bisaSubmit}
                    className="w-full"
                >
                    <Wallet size={17} aria-hidden="true" />
                    <span>{loading ? 'Mengirim...' : labelSubmit}</span>
                </Button>
            </div>
        </div>
    );
}
