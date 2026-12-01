import { Link, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    AlertTriangle,
    ArrowRight,
    CheckCircle2,
    Landmark,
    PiggyBank,
    Sparkles,
    X,
} from 'lucide-react';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import FormField from '@/Components/ui/FormField';
import Nominal from '@/Components/ui/Nominal';
import PortalModal from '@/Components/ui/PortalModal';
import TextField from '@/Components/ui/TextField';
import PinCodeInput from '@/Components/security/PinCodeInput';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';

const BANK_POPULER = ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'BTN', 'Permata'];

export default function ShuNotifikasiCard({
    shuAnggota,
    rekeningTersimpan = [],
    tabungan = null,
    userHasPin = false,
    nominalTampil = true,
    variant = 'slim',
    defaultAtasNama = '',
}) {
    const [modalOpen, setModalOpen] = useState(false);
    const [pilihanModal, setPilihanModal] = useState('cairkan'); // 'cairkan' | 'tabungkan'
    const [rekeningMode, setRekeningMode] = useState(rekeningTersimpan.length > 0 ? 'tersimpan' : 'baru');
    const [rekeningId, setRekeningId] = useState(rekeningTersimpan[0]?.id ? String(rekeningTersimpan[0].id) : '');
    const [namaBank, setNamaBank] = useState('');
    const [noRekening, setNoRekening] = useState('');
    const [atasNama, setAtasNama] = useState(defaultAtasNama ?? '');
    const [pin, setPin] = useState('');
    const [errorMsg, setErrorMsg] = useState('');
    const [tabunganWarn, setTabunganWarn] = useState(false);
    const [submitting, setSubmitting] = useState(false);

    const dismissKey = shuAnggota?.detail_id
        ? `koperasi.dismissed-shu-strip.${shuAnggota.detail_id}`
        : null;

    const [stripDismissed, setStripDismissed] = useState(() => {
        if (!dismissKey || typeof window === 'undefined') return false;
        try {
            return sessionStorage.getItem(dismissKey) === '1';
        } catch {
            return false;
        }
    });

    useEffect(() => {
        if (rekeningTersimpan.length > 0) {
            setRekeningMode('tersimpan');
            setRekeningId(String(rekeningTersimpan[0].id));
        } else {
            setRekeningMode('baru');
            setRekeningId('');
        }
    }, [rekeningTersimpan]);

    if (!shuAnggota) {
        return null;
    }

    const tabunganAktif = tabungan?.status === 'aktif';
    const sudahSalur = shuAnggota.status_bayar === 'sudah';
    const ditabungkan = sudahSalur && shuAnggota.metode_penyaluran === 'tabungan';
    const siapDicairkan = !sudahSalur && shuAnggota.pilihan_anggota === 'cairkan';
    const belumMemilih = !sudahSalur && shuAnggota.pilihan_anggota === 'belum';
    const perluLengkapiRekening = siapDicairkan && !shuAnggota.rekening_nomor;
    const butuhAksi = belumMemilih || perluLengkapiRekening;

    // Pada mode slim di Dashboard, SHU yang sudah selesai disalurkan otomatis hilang agar tidak membebani layout.
    if (variant === 'slim' && sudahSalur) {
        return null;
    }

    if (variant === 'slim' && !butuhAksi && stripDismissed) {
        return null;
    }

    function tutupStripSementara() {
        setStripDismissed(true);
        if (dismissKey && typeof window !== 'undefined') {
            try {
                sessionStorage.setItem(dismissKey, '1');
            } catch {
                // abaikan storage error
            }
        }
    }

    function bukaModal(modeAwal = 'cairkan') {
        setErrorMsg('');
        setTabunganWarn(false);
        setPin('');

        if (modeAwal === 'tabungkan' && !tabunganAktif) {
            setTabunganWarn(true);
            if (variant === 'full') {
                return;
            }
            setPilihanModal('cairkan');
        } else {
            setPilihanModal(modeAwal);
        }

        if (rekeningTersimpan.length > 0) {
            setRekeningMode('tersimpan');
            setRekeningId(String(rekeningTersimpan[0].id));
        } else {
            setRekeningMode('baru');
            setNamaBank('');
            setNoRekening('');
            setAtasNama(defaultAtasNama ?? '');
        }

        setModalOpen(true);
    }

    function gantiPilihanDiModal(mode) {
        setErrorMsg('');
        setTabunganWarn(false);
        setPilihanModal(mode);
    }

    function submitPilihan(e) {
        e.preventDefault();
        if (submitting) return;

        if (pilihanModal === 'tabungkan' && !tabunganAktif) {
            setErrorMsg('Rekening tabungan aktif belum tersedia. Silakan pilih cairkan ke rekening bank.');
            return;
        }

        if (userHasPin && pin.length !== 6) {
            setErrorMsg('Masukkan 6 digit PIN keamanan terlebih dahulu.');
            return;
        }

        if (pilihanModal === 'cairkan') {
            if (rekeningMode === 'tersimpan' && !rekeningId) {
                setErrorMsg('Pilih salah satu rekening bank tujuan.');
                return;
            }
            if (rekeningMode === 'baru' && (!namaBank.trim() || !noRekening.trim() || !atasNama.trim())) {
                setErrorMsg('Nama bank, nomor rekening, dan atas nama wajib diisi.');
                return;
            }
        }

        setSubmitting(true);
        setErrorMsg('');

        const payload = {
            pilihan: pilihanModal,
            ...(pilihanModal === 'cairkan'
                ? {
                    rekening_mode: rekeningMode,
                    rekening_id: rekeningMode === 'tersimpan' ? Number(rekeningId) : null,
                    nama_bank: rekeningMode === 'baru' ? namaBank.trim() : null,
                    no_rekening: rekeningMode === 'baru' ? noRekening.trim() : null,
                    atas_nama: rekeningMode === 'baru' ? atasNama.trim() : null,
                }
                : {}),
            ...(userHasPin ? { pin } : {}),
        };

        router.post(
            route('portal.shu.pilih', shuAnggota.detail_id),
            payload,
            withIdempotencyKey({
                preserveScroll: true,
                onSuccess: () => {
                    setModalOpen(false);
                    setPin('');
                },
                onError: (errors) => {
                    setErrorMsg(
                        errors.pin
                        ?? errors.shu
                        ?? errors.nama_bank
                        ?? errors.no_rekening
                        ?? errors.atas_nama
                        ?? errors.rekening_id
                        ?? Object.values(errors)[0]
                        ?? 'Gagal menyimpan pilihan penyaluran SHU.'
                    );
                },
                onFinish: () => setSubmitting(false),
            })
        );
    }

    const badgeInfo = ditabungkan
        ? { label: 'Masuk Tabungan', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' }
        : sudahSalur
            ? { label: 'Sudah Dicairkan', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' }
            : siapDicairkan
                ? {
                    label: shuAnggota.pilihan_otomatis ? 'Siap Dicairkan (Otomatis)' : 'Siap Dicairkan',
                    cls: 'bg-sky-50 text-sky-700 border-sky-200',
                }
                : { label: 'Menunggu Pilihan Anda', cls: 'bg-amber-50 text-amber-800 border-amber-200' };

    return (
        <>
            {variant === 'slim' ? (
                <section
                    aria-label={`Pemberitahuan SHU Tahun Buku ${shuAnggota.tahun_buku}`}
                    className={`rounded-2xl border px-4 py-3 shadow-[0_2px_10px_-4px_rgba(15,30,54,0.08)] flex flex-col sm:flex-row sm:items-center justify-between gap-3 ${
                        butuhAksi
                            ? 'border-amber-200/90 bg-gradient-to-r from-amber-50/80 via-white to-white'
                            : 'border-sky-200/85 bg-gradient-to-r from-sky-50/70 via-white to-white'
                    }`}
                >
                    <div className="flex items-start sm:items-center gap-3 min-w-0">
                        <span
                            className={`w-9 h-9 rounded-xl inline-flex items-center justify-center shrink-0 ${
                                butuhAksi
                                    ? 'bg-brand-navy text-white'
                                    : 'bg-sky-100 text-sky-700'
                            }`}
                        >
                            <Sparkles size={16} aria-hidden="true" />
                        </span>

                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                <p className="text-xs sm:text-sm font-bold text-[#0F1E36]">
                                    SHU Tahun {shuAnggota.tahun_buku}
                                </p>
                                <span className="text-slate-300" aria-hidden="true">&bull;</span>
                                <span className="text-xs sm:text-sm font-extrabold text-brand-green-dark tabular-nums">
                                    <Nominal nilai={shuAnggota.shu_bersih} tampil={nominalTampil} />
                                </span>
                                <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border ${badgeInfo.cls}`}>
                                    {badgeInfo.label}
                                </span>
                            </div>

                            <p className="text-xs text-slate-600 mt-0.5 leading-snug">
                                {perluLengkapiRekening ? (
                                    'Lengkapi rekening bank tujuan agar dana SHU bisa segera dicairkan Bendahara.'
                                ) : belumMemilih ? (
                                    <>
                                        Pilih cairkan ke bank atau masukkan ke tabungan
                                        {shuAnggota.batas_pilihan_label ? ` sebelum ${shuAnggota.batas_pilihan_label}.` : '.'}
                                    </>
                                ) : (
                                    <>
                                        Tujuan: <strong className="text-slate-800">{shuAnggota.rekening_bank} {shuAnggota.rekening_nomor}</strong> &bull; Menunggu pencairan Bendahara.
                                    </>
                                )}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2 shrink-0 self-end sm:self-center">
                        <Link
                            href={route('portal.riwayat', { tab: 'shu' })}
                            className="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-600 hover:text-brand-navy hover:bg-slate-100/80 transition-colors"
                        >
                            Rincian
                        </Link>
                        <Button
                            type="button"
                            variant={butuhAksi ? 'secondary' : 'neutral'}
                            size="sm"
                            onClick={() => bukaModal(perluLengkapiRekening ? 'cairkan' : 'cairkan')}
                        >
                            {perluLengkapiRekening ? 'Lengkapi Rekening' : belumMemilih ? 'Pilih Penyaluran' : 'Ubah'}
                        </Button>
                        {!butuhAksi && (
                            <button
                                type="button"
                                onClick={tutupStripSementara}
                                aria-label="Sembunyikan info SHU"
                                title="Tutup sementara"
                                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer"
                            >
                                <X size={14} />
                            </button>
                        )}
                    </div>
                </section>
            ) : (
                <Card padding="none" className="overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2.5 bg-gradient-to-r from-brand-navy/[0.03] via-white to-emerald-50/40">
                        <div className="flex items-center gap-2.5 min-w-0">
                            <span className="w-9 h-9 rounded-xl bg-brand-navy text-white inline-flex items-center justify-center shrink-0">
                                <Sparkles size={17} aria-hidden="true" />
                            </span>
                            <div className="min-w-0">
                                <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                                    Pembagian Sisa Hasil Usaha (SHU)
                                </p>
                                <h2 className="text-sm sm:text-base font-bold text-[#0F1E36] truncate">
                                    SHU Tahun Buku {shuAnggota.tahun_buku}
                                </h2>
                            </div>
                        </div>

                        <span className={`inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold border ${badgeInfo.cls}`}>
                            {badgeInfo.label}
                        </span>
                    </div>

                    <div className="p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                        <div className="min-w-0 space-y-2">
                            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <span className="text-xs font-semibold text-slate-500">Total Hak SHU Bersih:</span>
                                <span className="text-2xl font-extrabold text-[#0F1E36] tabular-nums">
                                    <Nominal nilai={shuAnggota.shu_bersih} tampil={nominalTampil} />
                                </span>
                            </div>

                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500">
                                <span>
                                    Jasa Simpanan: <strong className="text-slate-700"><Nominal nilai={shuAnggota.shu_modal} tampil={nominalTampil} /></strong>
                                </span>
                                <span aria-hidden="true">&bull;</span>
                                <span>
                                    Jasa Transaksi Pinjaman: <strong className="text-slate-700"><Nominal nilai={shuAnggota.shu_transaksi} tampil={nominalTampil} /></strong>
                                </span>
                            </div>

                            {!sudahSalur && shuAnggota.batas_pilihan_label && (
                                <p className="text-xs text-slate-500">
                                    Batas pemilihan: <strong className="text-slate-700">{shuAnggota.batas_pilihan_label}</strong>{' '}
                                    (jika melewati tenggat, SHU otomatis ditetapkan dicairkan ke rekening bank).
                                </p>
                            )}
                        </div>

                        <div className="flex flex-col sm:flex-row sm:items-center gap-2.5 shrink-0">
                            {belumMemilih && (
                                <>
                                    <button
                                        type="button"
                                        onClick={() => bukaModal('cairkan')}
                                        className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl bg-brand-navy text-white text-sm font-semibold hover:bg-brand-navy-light transition-colors cursor-pointer pd-focus"
                                    >
                                        <Landmark size={16} aria-hidden="true" />
                                        Cairkan ke Rekening Bank
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => bukaModal('tabungkan')}
                                        className="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-emerald-600/35 bg-emerald-50 text-emerald-800 text-sm font-semibold hover:bg-emerald-100/80 transition-colors cursor-pointer pd-focus"
                                    >
                                        <PiggyBank size={16} aria-hidden="true" />
                                        Masukkan ke Tabungan
                                    </button>
                                </>
                            )}

                            {siapDicairkan && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <button
                                        type="button"
                                        onClick={() => bukaModal('cairkan')}
                                        className="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs sm:text-sm font-semibold hover:bg-slate-50 transition-colors cursor-pointer pd-focus"
                                    >
                                        <Landmark size={15} aria-hidden="true" />
                                        {perluLengkapiRekening ? 'Lengkapi Rekening Tujuan' : 'Ubah Rekening'}
                                    </button>
                                    {tabunganAktif && (
                                        <button
                                            type="button"
                                            onClick={() => bukaModal('tabungkan')}
                                            className="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl border border-emerald-600/30 bg-emerald-50 text-emerald-800 text-xs sm:text-sm font-semibold hover:bg-emerald-100/80 transition-colors cursor-pointer pd-focus"
                                        >
                                            <PiggyBank size={15} aria-hidden="true" />
                                            Pindah ke Tabungan
                                        </button>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>

                    {tabunganWarn && !tabunganAktif && (
                        <div className="mx-5 mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs text-amber-900">
                            <div className="flex items-start gap-2">
                                <AlertTriangle size={15} className="text-amber-600 shrink-0 mt-0.5" aria-hidden="true" />
                                <span>
                                    Rekening tabungan aktif belum tersedia. Silakan buka rekening tabungan terlebih dahulu, atau pilih{' '}
                                    <strong>Cairkan ke Rekening Bank</strong>.
                                </span>
                            </div>
                            <Link
                                href={route('portal.tabungan.index')}
                                className="inline-flex items-center gap-1 font-bold text-amber-950 hover:underline shrink-0"
                            >
                                Buka Tabungan <ArrowRight size={13} aria-hidden="true" />
                            </Link>
                        </div>
                    )}

                    {siapDicairkan && (
                        <div className={`mx-5 mb-4 rounded-xl border px-4 py-2.5 text-xs flex flex-wrap items-center justify-between gap-2 ${
                            perluLengkapiRekening
                                ? 'border-amber-200 bg-amber-50 text-amber-900'
                                : 'border-sky-200 bg-sky-50/70 text-sky-900'
                        }`}>
                            {perluLengkapiRekening ? (
                                <span className="flex items-center gap-1.5">
                                    <AlertTriangle size={14} className="shrink-0" aria-hidden="true" />
                                    SHU ditetapkan cair otomatis karena melewati batas pilihan, namun rekening bank tujuan belum terdaftar. Mohon klik <strong>Lengkapi Rekening Tujuan</strong>.
                                </span>
                            ) : (
                                <span>
                                    Tujuan pencairan: <strong>{shuAnggota.rekening_bank} {shuAnggota.rekening_nomor}</strong>{' '}
                                    {shuAnggota.rekening_atas_nama ? `(a.n. ${shuAnggota.rekening_atas_nama})` : ''} &bull; Menunggu pencairan Bendahara.
                                </span>
                            )}
                        </div>
                    )}

                    {sudahSalur && (
                        <div className="mx-5 mb-4 rounded-xl border border-emerald-200 bg-emerald-50/75 px-4 py-2.5 text-xs text-emerald-900 flex flex-wrap items-center justify-between gap-2">
                            <div className="flex items-center gap-2">
                                <CheckCircle2 size={15} className="text-emerald-700 shrink-0" aria-hidden="true" />
                                {ditabungkan ? (
                                    <span>
                                        Dana SHU telah otomatis dikreditkan ke saldo Tabungan Anda pada{' '}
                                        <strong>{shuAnggota.tanggal_penyaluran || '-'}</strong>.
                                    </span>
                                ) : (
                                    <span>
                                        SHU telah dicairkan pada <strong>{shuAnggota.tanggal_penyaluran || '-'}</strong> melalui{' '}
                                        <strong>
                                            {shuAnggota.metode_penyaluran === 'tunai'
                                                ? 'Tunai / Kas Kecil'
                                                : `Transfer ${shuAnggota.rekening_bank ?? ''} ${shuAnggota.rekening_nomor ?? ''}`}
                                        </strong>
                                        {shuAnggota.kode_batch ? ` (${shuAnggota.kode_batch})` : ''}.
                                    </span>
                                )}
                            </div>
                            {ditabungkan && (
                                <Link
                                    href={route('portal.tabungan.index')}
                                    className="inline-flex items-center gap-1 font-bold text-emerald-800 hover:underline shrink-0"
                                >
                                    Lihat Tabungan <ArrowRight size={13} aria-hidden="true" />
                                </Link>
                            )}
                        </div>
                    )}
                </Card>
            )}

            <PortalModal
                show={modalOpen}
                onClose={() => !submitting && setModalOpen(false)}
                closeable={!submitting}
                maxWidth="md"
                title={`Penyaluran SHU Tahun ${shuAnggota.tahun_buku}`}
                description={`Nominal bersih hak Anda: ${formatRupiah(shuAnggota.shu_bersih)}`}
            >
                <form onSubmit={submitPilihan} className="flex-1 min-h-0 flex flex-col">
                    <div className="flex-1 min-h-0 overflow-y-auto px-5 py-4 sm:px-6 sm:py-5 space-y-4">
                        {errorMsg && (
                            <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                                {errorMsg}
                            </div>
                        )}

                        {!perluLengkapiRekening && (
                            <div className="grid grid-cols-2 gap-2 p-1 rounded-xl bg-slate-100">
                                <button
                                    type="button"
                                    onClick={() => gantiPilihanDiModal('cairkan')}
                                    className={`inline-flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                                        pilihanModal === 'cairkan'
                                            ? 'bg-white text-brand-navy shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900'
                                    }`}
                                >
                                    <Landmark size={14} aria-hidden="true" />
                                    <span>Cairkan ke Bank</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={() => gantiPilihanDiModal('tabungkan')}
                                    className={`inline-flex items-center justify-center gap-1.5 py-2 px-3 rounded-lg text-xs font-bold transition-colors cursor-pointer ${
                                        pilihanModal === 'tabungkan'
                                            ? 'bg-white text-brand-green-dark shadow-2xs'
                                            : 'text-slate-600 hover:text-slate-900'
                                    }`}
                                >
                                    <PiggyBank size={14} aria-hidden="true" />
                                    <span>Masuk Tabungan</span>
                                </button>
                            </div>
                        )}

                        {pilihanModal === 'tabungkan' ? (
                            tabunganAktif ? (
                                <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 p-4 space-y-2 text-xs text-slate-700">
                                    <div className="flex justify-between gap-3">
                                        <span>Rekening Tabungan</span>
                                        <strong className="text-slate-900 font-mono">{tabungan?.no_rekening}</strong>
                                    </div>
                                    <div className="flex justify-between gap-3">
                                        <span>Saldo Saat Ini</span>
                                        <span className="tabular-nums">{formatRupiah(tabungan?.saldo ?? 0)}</span>
                                    </div>
                                    <div className="flex justify-between gap-3">
                                        <span>Penambahan SHU</span>
                                        <span className="tabular-nums font-semibold text-emerald-700">+{formatRupiah(shuAnggota.shu_bersih)}</span>
                                    </div>
                                    <div className="pt-2 border-t border-emerald-200/80 flex justify-between gap-3 text-sm font-bold text-emerald-900">
                                        <span>Saldo Setelah Masuk</span>
                                        <span className="tabular-nums">{formatRupiah((tabungan?.saldo ?? 0) + shuAnggota.shu_bersih)}</span>
                                    </div>
                                    <p className="text-[11px] text-emerald-800 pt-1">
                                        Dana SHU akan langsung ditambahkan ke saldo tabungan Anda secara otomatis tanpa menunggu proses transfer.
                                    </p>
                                </div>
                            ) : (
                                <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 space-y-2 text-xs text-amber-900">
                                    <div className="flex items-start gap-2">
                                        <AlertTriangle size={15} className="text-amber-600 shrink-0 mt-0.5" aria-hidden="true" />
                                        <span>
                                            Anda belum memiliki rekening tabungan sukarela yang aktif. Silakan buka tabungan terlebih dahulu atau pilih metode <strong>Cairkan ke Bank</strong>.
                                        </span>
                                    </div>
                                    <Link
                                        href={route('portal.tabungan.index')}
                                        className="inline-flex items-center gap-1 font-bold text-amber-950 hover:underline"
                                    >
                                        Buka Menu Tabungan <ArrowRight size={13} aria-hidden="true" />
                                    </Link>
                                </div>
                            )
                        ) : (
                            <div className="space-y-3">
                                {rekeningTersimpan.length > 0 && (
                                    <div className="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            onClick={() => setRekeningMode('tersimpan')}
                                            className={`px-3 py-2 rounded-xl border text-xs font-semibold transition-colors cursor-pointer ${
                                                rekeningMode === 'tersimpan'
                                                    ? 'bg-brand-navy text-white border-brand-navy'
                                                    : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                            }`}
                                        >
                                            Rekening Tersimpan
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setRekeningMode('baru')}
                                            className={`px-3 py-2 rounded-xl border text-xs font-semibold transition-colors cursor-pointer ${
                                                rekeningMode === 'baru'
                                                    ? 'bg-brand-navy text-white border-brand-navy'
                                                    : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300'
                                            }`}
                                        >
                                            Input Rekening Baru
                                        </button>
                                    </div>
                                )}

                                {rekeningMode === 'tersimpan' && rekeningTersimpan.length > 0 ? (
                                    <div className="space-y-2 max-h-48 overflow-y-auto pr-1">
                                        {rekeningTersimpan.map((r) => (
                                            <label
                                                key={r.id}
                                                className={`flex items-start gap-2.5 p-3 rounded-xl border cursor-pointer transition-colors ${
                                                    String(r.id) === rekeningId
                                                        ? 'border-brand-navy bg-slate-50'
                                                        : 'border-slate-200 hover:border-slate-300'
                                                }`}
                                            >
                                                <input
                                                    type="radio"
                                                    name="shu_rekening_id"
                                                    value={r.id}
                                                    checked={String(r.id) === rekeningId}
                                                    onChange={(e) => setRekeningId(e.target.value)}
                                                    className="mt-0.5 text-brand-navy focus:ring-brand-navy"
                                                />
                                                <div className="text-xs min-w-0">
                                                    <p className="font-bold text-slate-800">
                                                        {r.nama_bank} &bull; <span className="font-mono">{r.no_rekening}</span>
                                                    </p>
                                                    <p className="text-slate-500">a.n. {r.atas_nama}</p>
                                                </div>
                                            </label>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="space-y-2.5">
                                        {rekeningTersimpan.length === 0 && (
                                            <p className="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2">
                                                Belum ada rekening tersimpan. Isi rekening tujuan transfer (otomatis disimpan untuk transaksi berikutnya).
                                            </p>
                                        )}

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
                                                disabled={submitting}
                                                placeholder="Contoh: BCA, BRI, Mandiri"
                                                onChange={(e) => setNamaBank(e.target.value)}
                                            />
                                        </FormField>

                                        <FormField label="Nomor Rekening" required>
                                            <TextField
                                                size="sm"
                                                inputMode="numeric"
                                                value={noRekening}
                                                disabled={submitting}
                                                placeholder="Masukkan nomor rekening bank"
                                                className="font-mono tracking-wide"
                                                onChange={(e) => setNoRekening(e.target.value)}
                                            />
                                        </FormField>

                                        <FormField label="Atas Nama Pemilik Rekening" required>
                                            <TextField
                                                size="sm"
                                                value={atasNama}
                                                disabled={submitting}
                                                placeholder="Sesuai buku tabungan / rekening"
                                                onChange={(e) => setAtasNama(e.target.value)}
                                            />
                                        </FormField>
                                    </div>
                                )}
                            </div>
                        )}

                        {userHasPin && (
                            <div className="pt-1 space-y-1.5">
                                <label htmlFor="pin-shu-input" className="block text-xs font-semibold text-slate-700 text-center">
                                    PIN Keamanan (6 Digit) <span className="text-rose-500">*</span>
                                </label>
                                <div className="flex justify-center">
                                    <PinCodeInput
                                        id="pin-shu-input"
                                        value={pin}
                                        onChange={(val) => {
                                            setPin(val);
                                            setErrorMsg('');
                                        }}
                                        invalid={Boolean(errorMsg)}
                                        disabled={submitting}
                                        size="sm"
                                        ariaLabel="PIN Keamanan 6 Digit untuk otorisasi penyaluran SHU"
                                    />
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="shrink-0 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] sm:px-6 sm:py-4 grid grid-cols-2 gap-2.5">
                        <Button
                            type="button"
                            variant="neutral"
                            size="drawer"
                            onClick={() => setModalOpen(false)}
                            disabled={submitting}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            variant="secondary"
                            size="drawer"
                            disabled={submitting || (pilihanModal === 'tabungkan' && !tabunganAktif) || (userHasPin && pin.length !== 6)}
                        >
                            {submitting
                                ? 'Memproses...'
                                : pilihanModal === 'tabungkan'
                                    ? 'Masukkan Tabungan'
                                    : 'Simpan Pilihan'}
                        </Button>
                    </div>
                </form>
            </PortalModal>
        </>
    );
}
