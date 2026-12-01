import AnggotaLayout from '@/Layouts/AnggotaLayout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import {
    ArrowLeft,
    Calendar,
    Check,
    CheckCircle2,
    ChevronRight,
    Copy,
    CreditCard,
    Info,
    KeyRound,
    Landmark,
    Lock,
    LogOut,
    MessageCircle,
    Pencil,
    Plus,
    ShieldCheck,
    Sparkles,
    Star,
    Trash2,
    X,
} from 'lucide-react';
import UbahPinDrawer from '@/Components/security/UbahPinDrawer';
import Button from '@/Components/ui/Button';
import Card from '@/Components/ui/Card';
import FotoAnggota from '@/Components/ui/FotoAnggota';
import { usePrivacy } from '@/Contexts/PrivacyContext';
import HapusRekeningModal from '@/Pages/Portal/Partials/HapusRekeningModal';
import RekeningInlineForm from '@/Pages/Portal/Partials/RekeningInlineForm';

function salinKeClipboard(text) {
    if (!text) return Promise.resolve(false);
    if (typeof navigator !== 'undefined' && navigator.clipboard?.writeText) {
        return navigator.clipboard.writeText(String(text)).then(() => true).catch(() => false);
    }
    if (typeof document === 'undefined') return Promise.resolve(false);
    try {
        const el = document.createElement('textarea');
        el.value = String(text);
        el.setAttribute('readonly', '');
        el.style.position = 'fixed';
        el.style.opacity = '0';
        document.body.appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);
        return Promise.resolve(ok);
    } catch {
        return Promise.resolve(false);
    }
}

function FieldRingkas({ label, value, mono = false, colSpan = 1, copyKey = null, copiedKey = null, onCopy = null }) {
    const isCopied = Boolean(copyKey && copiedKey === copyKey);

    return (
        <div className={colSpan === 2 ? 'sm:col-span-2' : ''}>
            <dt className="text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                {label}
            </dt>
            <dd className={`mt-1 text-sm font-semibold text-slate-800 break-words flex items-center gap-2 ${mono ? 'font-mono' : ''}`}>
                <span className="min-w-0 break-words">{value || '-'}</span>
                {value && copyKey && onCopy && (
                    <button
                        type="button"
                        onClick={() => onCopy(value, copyKey)}
                        title={`Salin ${label}`}
                        className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-slate-200 bg-white text-[11px] font-sans font-semibold text-slate-500 hover:text-brand-navy hover:border-slate-300 transition-colors cursor-pointer shrink-0"
                    >
                        {isCopied ? <Check size={11} className="text-brand-green-dark" /> : <Copy size={11} />}
                        <span className={isCopied ? 'text-brand-green-dark' : ''}>
                            {isCopied ? 'Tersalin' : 'Salin'}
                        </span>
                    </button>
                )}
            </dd>
        </div>
    );
}

export default function Profil({ anggota, rekening = [], shuTerbaru = null }) {
    const { auth, flash } = usePage().props;
    const { lockScreen } = usePrivacy();

    const roles = auth?.user?.roles ?? [];
    const isPengurus = roles.some((r) =>
        ['super_admin', 'sekretaris', 'admin', 'bendahara', 'ketua_koperasi', 'pengawas'].includes(r)
    );
    const hasPin = Boolean(auth?.user?.has_pin);
    const statusAnggota = anggota?.status ?? auth?.user?.anggota_status ?? 'aktif';
    const isAktif = statusAnggota === 'aktif';

    const [copiedKey, setCopiedKey] = useState(null);
    const [statusDitutup, setStatusDitutup] = useState(false);
    const [showTambahRekening, setShowTambahRekening] = useState(false);
    const [editingRekeningId, setEditingRekeningId] = useState(null);
    const [rekeningHapus, setRekeningHapus] = useState(null);
    const [prosesDefaultId, setProsesDefaultId] = useState(null);
    const [prosesHapus, setProsesHapus] = useState(false);
    const [showPinDrawer, setShowPinDrawer] = useState(false);
    const rekeningCardRef = useRef(null);

    useEffect(() => {
        setStatusDitutup(false);
    }, [flash?.status]);

    async function handleCopy(text, key) {
        const ok = await salinKeClipboard(text);
        if (!ok) return;
        setCopiedKey(key);
        window.setTimeout(() => {
            setCopiedKey((curr) => (curr === key ? null : curr));
        }, 1800);
    }

    function bukaTambahRekening() {
        setEditingRekeningId(null);
        setShowTambahRekening(true);
        rekeningCardRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function toggleTambahRekening() {
        setEditingRekeningId(null);
        setShowTambahRekening((v) => !v);
    }

    function bukaEditRekening(item) {
        setShowTambahRekening(false);
        setEditingRekeningId(item.id);
    }

    function jadikanDefault(id) {
        setProsesDefaultId(id);
        router.put(
            route('portal.profil.rekening.default', id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setProsesDefaultId(null),
            }
        );
    }

    function konfirmasiHapusRekening() {
        if (!rekeningHapus || prosesHapus) return;
        setProsesHapus(true);
        router.delete(route('portal.profil.rekening.destroy', rekeningHapus.id), {
            preserveScroll: true,
            onSuccess: () => setRekeningHapus(null),
            onFinish: () => setProsesHapus(false),
        });
    }

    const rekeningUtama = rekening.find((r) => r.is_default) ?? rekening[0] ?? null;
    const statusBadgeHero = isAktif
        ? { label: 'Anggota Aktif', dot: 'bg-emerald-400', wrap: 'bg-emerald-400/15 text-emerald-100 border-emerald-300/25' }
        : statusAnggota === 'resign'
            ? { label: 'Nonaktif (Resign)', dot: 'bg-rose-400', wrap: 'bg-rose-400/15 text-rose-100 border-rose-300/25' }
            : { label: 'Belum Aktif', dot: 'bg-amber-400', wrap: 'bg-amber-400/15 text-amber-100 border-amber-300/25' };

    return (
        <AnggotaLayout mobileTitle="Profil Saya" backHref={route('portal.dashboard')}>
            <Head title="Profil Anggota" />

            <Link
                href={route('portal.dashboard')}
                className="hidden sm:inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-brand-navy mb-4 transition-colors"
            >
                <ArrowLeft size={16} aria-hidden="true" />
                Kembali ke Beranda
            </Link>

            {flash?.status && !statusDitutup && (
                <div
                    role="status"
                    className="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50/90 px-4 py-3 flex items-center justify-between gap-3 text-sm font-semibold text-emerald-900"
                >
                    <div className="flex items-center gap-2.5 min-w-0">
                        <CheckCircle2 size={18} className="text-brand-green-dark shrink-0" aria-hidden="true" />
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

            <div className="space-y-5 sm:space-y-6">
                {/* =====================================================
                    1. EXECUTIVE NAVY MEMBER IDENTITY HERO (OPSI 1)
                ====================================================== */}
                <section className="relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-7 shadow-[0_18px_48px_-20px_rgba(13,27,48,0.5)] ring-1 ring-inset ring-white/10">
                    <div className="pointer-events-none absolute -top-20 -right-16 w-64 h-64 rounded-full bg-emerald-400/10 blur-3xl" />

                    <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
                        <div className="flex items-start sm:items-center gap-4 sm:gap-5 min-w-0">
                            <FotoAnggota
                                nama={anggota?.nama}
                                fotoUrl={anggota?.foto_url}
                                ukuran="xl"
                                className="ring-2 ring-white/25 shadow-lg"
                            />

                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className={`inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold border ${statusBadgeHero.wrap}`}>
                                        <span className={`w-1.5 h-1.5 rounded-full ${statusBadgeHero.dot}`} />
                                        {statusBadgeHero.label}
                                    </span>
                                    {isPengurus && (
                                        <span className="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-white/12 text-slate-100 border border-white/15">
                                            Pengurus Koperasi
                                        </span>
                                    )}
                                </div>

                                <h1 className="text-xl sm:text-2xl font-extrabold text-white tracking-tight truncate mt-2">
                                    {anggota?.nama}
                                </h1>

                                <p className="text-xs sm:text-sm text-slate-300 font-medium truncate mt-0.5">
                                    {[anggota?.jabatan || 'Anggota', anggota?.perusahaan].filter(Boolean).join(' • ')}
                                </p>

                                <div className="flex flex-wrap items-center gap-2 mt-3">
                                    {anggota?.no_karyawan && (
                                        <button
                                            type="button"
                                            onClick={() => handleCopy(anggota.no_karyawan, 'hero-nik')}
                                            title="Salin NIK"
                                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/15 border border-white/15 text-xs font-mono text-slate-100 transition-colors cursor-pointer"
                                        >
                                            <span className="text-slate-300 font-sans">NIK</span>
                                            <span className="font-semibold">{anggota.no_karyawan}</span>
                                            {copiedKey === 'hero-nik' ? (
                                                <Check size={12} className="text-emerald-300" />
                                            ) : (
                                                <Copy size={12} className="text-slate-300" />
                                            )}
                                        </button>
                                    )}
                                    {anggota?.no_anggota && (
                                        <button
                                            type="button"
                                            onClick={() => handleCopy(anggota.no_anggota, 'hero-no-anggota')}
                                            title="Salin Nomor Anggota"
                                            className="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/15 border border-white/15 text-xs font-mono text-slate-100 transition-colors cursor-pointer"
                                        >
                                            <span className="text-slate-300 font-sans">No. Anggota</span>
                                            <span className="font-semibold">{anggota.no_anggota}</span>
                                            {copiedKey === 'hero-no-anggota' ? (
                                                <Check size={12} className="text-emerald-300" />
                                            ) : (
                                                <Copy size={12} className="text-slate-300" />
                                            )}
                                        </button>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex sm:flex-row lg:flex-col items-start sm:items-center lg:items-end justify-between lg:justify-center border-t lg:border-t-0 lg:border-l border-white/10 pt-3.5 lg:pt-0 lg:pl-6 gap-2 shrink-0">
                            <span className="text-[10px] sm:text-[11px] font-semibold text-slate-300/80 uppercase tracking-wider">
                                Sumber Data Akun
                            </span>
                            <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-white bg-white/10 px-3 py-1.5 rounded-xl border border-white/15">
                                <ShieldCheck size={14} className="text-emerald-300 shrink-0" aria-hidden="true" />
                                Terverifikasi HRIS GATE
                            </span>
                            {anggota?.gate_synced_at && (
                                <span className="text-[11px] text-slate-300/80 hidden lg:inline">
                                    Sinkron: {anggota.gate_synced_at}
                                </span>
                            )}
                        </div>
                    </div>
                </section>

                {/* =====================================================
                    2. ACCOUNT READINESS STRIP (4 KOLOM TERPADU)
                ====================================================== */}
                <Card padding="none" className="overflow-hidden">
                    <div className="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x-0 sm:divide-x divide-slate-200/80">
                        <div className="p-4 sm:px-5 sm:py-4 border-r lg:border-r-0 border-slate-200/80">
                            <div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <Calendar size={13} className="text-brand-navy shrink-0" aria-hidden="true" />
                                <span>Masa Keanggotaan</span>
                            </div>
                            <p className="text-sm sm:text-base font-bold text-slate-900 mt-1.5 truncate">
                                {anggota?.lama_keanggotaan_label || '-'}
                            </p>
                            <p className="text-xs text-slate-500 mt-0.5 truncate">
                                {anggota?.tanggal_jadi_anggota ? `Sejak ${anggota.tanggal_jadi_anggota}` : 'Tanggal belum tercatat'}
                            </p>
                        </div>

                        <div className="p-4 sm:px-5 sm:py-4">
                            <div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <MessageCircle size={13} className="text-brand-green-dark shrink-0" aria-hidden="true" />
                                <span>WhatsApp Notifikasi</span>
                            </div>
                            <p className={`text-sm sm:text-base font-bold mt-1.5 truncate ${anggota?.no_hp ? 'text-slate-900 font-mono' : 'text-amber-700'}`}>
                                {anggota?.no_hp || 'Belum terdaftar'}
                            </p>
                            <p className="text-xs text-slate-500 mt-0.5 truncate">
                                {anggota?.no_hp ? 'Info pencairan & alert PIN' : 'Lengkapi melalui HRIS'}
                            </p>
                        </div>

                        <div className="p-4 sm:px-5 sm:py-4 border-r lg:border-r-0 border-slate-200/80">
                            <div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <Landmark size={13} className="text-sky-700 shrink-0" aria-hidden="true" />
                                <span>Rekening Utama</span>
                            </div>
                            {rekeningUtama ? (
                                <>
                                    <p className="text-sm sm:text-base font-bold text-slate-900 mt-1.5 truncate">
                                        {rekeningUtama.nama_bank} <span className="font-mono text-slate-600">•••• {String(rekeningUtama.no_rekening).slice(-4)}</span>
                                    </p>
                                    <p className="text-xs text-slate-500 mt-0.5 truncate">
                                        a.n. {rekeningUtama.atas_nama}
                                    </p>
                                </>
                            ) : (
                                <>
                                    <p className="text-sm font-bold text-amber-700 mt-1.5">Belum diatur</p>
                                    <button
                                        type="button"
                                        onClick={bukaTambahRekening}
                                        className="text-xs font-semibold text-brand-green-dark hover:underline mt-0.5 cursor-pointer"
                                    >
                                        Atur sekarang &rarr;
                                    </button>
                                </>
                            )}
                        </div>

                        <div className="p-4 sm:px-5 sm:py-4">
                            <div className="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                <KeyRound size={13} className="text-brand-navy shrink-0" aria-hidden="true" />
                                <span>PIN Keamanan</span>
                            </div>
                            <p className={`text-sm sm:text-base font-bold mt-1.5 ${hasPin ? 'text-brand-green-dark' : 'text-amber-700'}`}>
                                {hasPin ? 'Aktif (6 Digit)' : 'Belum Diatur'}
                            </p>
                            <button
                                type="button"
                                onClick={() => setShowPinDrawer(true)}
                                className="text-xs font-semibold text-brand-navy hover:underline mt-0.5 cursor-pointer"
                            >
                                {hasPin ? 'Ubah PIN' : 'Atur PIN'} &rarr;
                            </button>
                        </div>
                    </div>
                </Card>

                {/* =====================================================
                    3. MAIN GRID: KEPEGAWAIAN (7) & REKENING + KEAMANAN (5)
                ====================================================== */}
                <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
                    {/* KIRI (7 cols): Informasi Kepegawaian & Keanggotaan */}
                    <Card padding="lg" className="lg:col-span-7 flex flex-col justify-between">
                        <div>
                            <div className="flex items-center justify-between gap-2 pb-4 border-b border-slate-100">
                                <div>
                                    <h2 className="text-base font-bold text-slate-900">
                                        Informasi Kepegawaian &amp; Keanggotaan
                                    </h2>
                                    <p className="text-xs text-slate-500 mt-0.5">
                                        Struktur penempatan kerja, masa keanggotaan, dan kontak terdaftar
                                    </p>
                                </div>
                                <span className="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600 shrink-0">
                                    Read-only
                                </span>
                            </div>

                            <div className="space-y-6 mt-5">
                                <div>
                                    <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3.5">
                                        Penempatan &amp; Organisasi
                                    </h3>
                                    <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
                                        <FieldRingkas label="Perusahaan" value={anggota?.perusahaan} />
                                        <FieldRingkas label="Unit Bisnis" value={anggota?.unit_bisnis} />
                                        <FieldRingkas label="Cabang" value={anggota?.cabang} />
                                        <FieldRingkas label="Departemen" value={anggota?.departemen} />
                                        <FieldRingkas label="Divisi" value={anggota?.divisi} />
                                        <FieldRingkas label="Jabatan" value={anggota?.jabatan} />
                                    </dl>
                                </div>

                                <div className="pt-5 border-t border-slate-100">
                                    <h3 className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3.5">
                                        Keanggotaan &amp; Kontak
                                    </h3>
                                    <dl className="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
                                        <FieldRingkas label="Mulai Bekerja" value={anggota?.tanggal_mulai_kerja} />
                                        <FieldRingkas label="Menjadi Anggota" value={anggota?.tanggal_jadi_anggota} />
                                        <FieldRingkas label="Masa Keanggotaan" value={anggota?.lama_keanggotaan_label} />
                                        <FieldRingkas
                                            label="Email Kantor / Akun"
                                            value={anggota?.email}
                                            copyKey="email"
                                            copiedKey={copiedKey}
                                            onCopy={handleCopy}
                                        />
                                        <FieldRingkas
                                            label="No. WhatsApp / HP"
                                            value={anggota?.no_hp}
                                            mono
                                            copyKey="no_hp"
                                            copiedKey={copiedKey}
                                            onCopy={handleCopy}
                                        />
                                        <FieldRingkas label="Alamat Domisili" value={anggota?.alamat} colSpan={2} />
                                    </dl>
                                </div>
                            </div>
                        </div>

                        <div className="mt-6 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                            <div className="flex items-start gap-2">
                                <Info size={15} className="text-slate-400 shrink-0 mt-0.5" aria-hidden="true" />
                                <p className="leading-relaxed">
                                    Data kepegawaian dan kontak disinkronkan terpusat melalui <strong>HRIS GATE</strong>. Hubungi tim HR bila ada perubahan data.
                                </p>
                            </div>
                            {anggota?.gate_synced_at && (
                                <span className="text-[11px] text-slate-500 lg:hidden">
                                    Sinkron terakhir: {anggota.gate_synced_at}
                                </span>
                            )}
                        </div>
                    </Card>

                    {/* KANAN (5 cols): Rekening Pencairan & Keamanan Akun */}
                    <div className="lg:col-span-5 space-y-5">
                        {/* Kartu A: Rekening Pencairan (Hybrid Inline Add / Edit) */}
                        <div ref={rekeningCardRef}>
                            <Card padding="lg">
                                <div className="flex items-start justify-between gap-3 pb-4 border-b border-slate-100">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <h2 className="text-base font-bold text-slate-900">Rekening Pencairan</h2>
                                            <span className="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 tabular-nums">
                                                {rekening.length}
                                            </span>
                                        </div>
                                        <p className="text-xs text-slate-500 mt-0.5">
                                            Tujuan transfer pencairan pinjaman, tabungan, dan SHU
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant={showTambahRekening ? 'neutral' : 'primary'}
                                        size="sm"
                                        onClick={toggleTambahRekening}
                                        className="shrink-0"
                                    >
                                        {showTambahRekening ? <X size={14} aria-hidden="true" /> : <Plus size={14} aria-hidden="true" />}
                                        <span>{showTambahRekening ? 'Tutup' : 'Tambah'}</span>
                                    </Button>
                                </div>

                                <div
                                    className={`grid transition-[grid-template-rows,opacity] duration-250 ease-out ${
                                        showTambahRekening ? 'grid-rows-[1fr] opacity-100 mt-4' : 'grid-rows-[0fr] opacity-0'
                                    }`}
                                >
                                    <div className="overflow-hidden min-h-0">
                                        {showTambahRekening && (
                                            <RekeningInlineForm
                                                defaultAtasNama={anggota?.nama ?? ''}
                                                totalRekening={rekening.length}
                                                onCancel={() => setShowTambahRekening(false)}
                                                onSuccess={() => setShowTambahRekening(false)}
                                            />
                                        )}
                                    </div>
                                </div>

                                {rekening.length === 0 ? (
                                    !showTambahRekening && (
                                        <div className="mt-4 text-center py-8 px-4 rounded-2xl bg-slate-50/70 border border-dashed border-slate-200">
                                            <div className="w-11 h-11 rounded-full bg-white border border-slate-200 text-slate-400 flex items-center justify-center mx-auto mb-2.5 shadow-2xs">
                                                <CreditCard size={19} aria-hidden="true" />
                                            </div>
                                            <p className="text-sm font-bold text-slate-700">Belum Ada Rekening Terdaftar</p>
                                            <p className="text-xs text-slate-500 mt-1 max-w-xs mx-auto leading-relaxed">
                                                Tambahkan rekening bank pribadi agar proses pencairan pinjaman, tabungan, maupun SHU berjalan lancar.
                                            </p>
                                            <Button
                                                type="button"
                                                variant="primary"
                                                size="sm"
                                                onClick={bukaTambahRekening}
                                                className="mt-4"
                                            >
                                                <Plus size={14} aria-hidden="true" />
                                                <span>Tambah Rekening Pertama</span>
                                            </Button>
                                        </div>
                                    )
                                ) : (
                                    <div className="mt-4 space-y-3">
                                        {rekening.map((r) => {
                                            if (editingRekeningId === r.id) {
                                                return (
                                                    <RekeningInlineForm
                                                        key={r.id}
                                                        rekening={r}
                                                        defaultAtasNama={anggota?.nama ?? ''}
                                                        totalRekening={rekening.length}
                                                        onCancel={() => setEditingRekeningId(null)}
                                                        onSuccess={() => setEditingRekeningId(null)}
                                                    />
                                                );
                                            }

                                            const isCopied = copiedKey === `rek-${r.id}`;
                                            const isSettingDefault = prosesDefaultId === r.id;

                                            return (
                                                <div
                                                    key={r.id}
                                                    className={`p-4 rounded-2xl border transition-colors ${
                                                        r.is_default
                                                            ? 'border-emerald-300/90 bg-gradient-to-br from-emerald-50/45 via-white to-white ring-1 ring-emerald-500/10'
                                                            : 'border-slate-200/90 bg-white hover:border-slate-300'
                                                    }`}
                                                >
                                                    <div className="flex items-start justify-between gap-2.5">
                                                        <div className="flex items-center gap-2.5 min-w-0">
                                                            <div
                                                                className={`w-9 h-9 rounded-xl flex items-center justify-center shrink-0 ${
                                                                    r.is_default
                                                                        ? 'bg-brand-green text-white shadow-xs'
                                                                        : 'bg-slate-100 text-slate-600'
                                                                }`}
                                                            >
                                                                <Landmark size={17} aria-hidden="true" />
                                                            </div>
                                                            <div className="min-w-0">
                                                                <div className="flex items-center gap-2 flex-wrap">
                                                                    <p className="text-sm font-bold text-slate-900 uppercase tracking-wide truncate">
                                                                        {r.nama_bank}
                                                                    </p>
                                                                    {r.is_default && (
                                                                        <span className="inline-flex items-center gap-1 text-[10px] font-bold text-brand-green-dark bg-emerald-100/80 border border-emerald-200/80 px-2 py-0.5 rounded-full shrink-0">
                                                                            <Star size={10} className="fill-current" aria-hidden="true" />
                                                                            Utama
                                                                        </span>
                                                                    )}
                                                                </div>
                                                                <p className="text-xs text-slate-500 mt-0.5 truncate">
                                                                    a.n. <span className="font-semibold text-slate-700">{r.atas_nama}</span>
                                                                </p>
                                                            </div>
                                                        </div>

                                                        <button
                                                            type="button"
                                                            onClick={() => handleCopy(r.no_rekening, `rek-${r.id}`)}
                                                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-[11px] font-semibold text-slate-600 hover:text-brand-navy hover:border-slate-300 transition-colors cursor-pointer shrink-0"
                                                        >
                                                            {isCopied ? (
                                                                <>
                                                                    <Check size={12} className="text-brand-green-dark" />
                                                                    <span className="text-brand-green-dark">Tersalin</span>
                                                                </>
                                                            ) : (
                                                                <>
                                                                    <Copy size={12} />
                                                                    <span>Salin</span>
                                                                </>
                                                            )}
                                                        </button>
                                                    </div>

                                                    <p className="mt-3 font-mono text-base font-bold text-slate-900 tracking-wider">
                                                        {r.no_rekening}
                                                    </p>

                                                    <div className="mt-3 pt-2.5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                                                        <div>
                                                            {!r.is_default && (
                                                                <button
                                                                    type="button"
                                                                    disabled={isSettingDefault}
                                                                    onClick={() => jadikanDefault(r.id)}
                                                                    className="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-amber-200 bg-amber-50/70 text-xs font-semibold text-amber-800 hover:bg-amber-100/80 transition-colors disabled:opacity-50 cursor-pointer"
                                                                >
                                                                    <Star size={12} aria-hidden="true" />
                                                                    <span>{isSettingDefault ? 'Memproses...' : 'Jadikan Utama'}</span>
                                                                </button>
                                                            )}
                                                        </div>

                                                        <div className="flex items-center gap-1.5">
                                                            <button
                                                                type="button"
                                                                onClick={() => bukaEditRekening(r)}
                                                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 transition-colors cursor-pointer"
                                                            >
                                                                <Pencil size={12} aria-hidden="true" />
                                                                <span>Edit</span>
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => setRekeningHapus(r)}
                                                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-rose-200 bg-rose-50/70 text-xs font-semibold text-rose-700 hover:bg-rose-100/80 transition-colors cursor-pointer"
                                                            >
                                                                <Trash2 size={12} aria-hidden="true" />
                                                                <span>Hapus</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </Card>
                        </div>

                        {/* Kartu B: Keamanan & Akses Akun */}
                        <Card padding="lg">
                            <div className="pb-4 border-b border-slate-100">
                                <h2 className="text-base font-bold text-slate-900">Keamanan &amp; Akses Akun</h2>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    Proteksi PIN 6-digit dan kontrol sesi perangkat
                                </p>
                            </div>

                            <div className="divide-y divide-slate-100 mt-2">
                                <div className="py-3.5 first:pt-2 flex items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <p className="text-sm font-semibold text-slate-900">PIN Keamanan 6-Digit</p>
                                            <span
                                                className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                                    hasPin
                                                        ? 'bg-emerald-50 text-brand-green-dark border-emerald-200/80'
                                                        : 'bg-amber-50 text-amber-800 border-amber-200/80'
                                                }`}
                                            >
                                                {hasPin ? 'Aktif' : 'Belum Diatur'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">
                                            Digunakan untuk kunci layar &amp; tanda tangan pengajuan mandiri.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="neutral"
                                        size="sm"
                                        onClick={() => setShowPinDrawer(true)}
                                        className="shrink-0"
                                    >
                                        <KeyRound size={14} aria-hidden="true" />
                                        <span>{hasPin ? 'Ubah PIN' : 'Atur PIN'}</span>
                                    </Button>
                                </div>

                                {hasPin && (
                                    <div className="py-3.5 flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-sm font-semibold text-slate-900">Kunci Layar Cepat</p>
                                            <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">
                                                Kunci layar segera saat meninggalkan perangkat tanpa logout.
                                            </p>
                                        </div>
                                        <Button
                                            type="button"
                                            variant="neutral"
                                            size="sm"
                                            onClick={lockScreen}
                                            className="shrink-0"
                                        >
                                            <Lock size={14} aria-hidden="true" />
                                            <span>Kunci</span>
                                        </Button>
                                    </div>
                                )}

                                <div className="py-3.5 last:pb-0">
                                    <p className="text-sm font-semibold text-slate-900">Autentikasi Terpusat GATE</p>
                                    <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">
                                        Kata sandi akun dikelola langsung melalui sistem Single Sign-On HRIS GATE.
                                    </p>
                                </div>
                            </div>
                        </Card>
                    </div>
                </div>

                {/* =====================================================
                    4. BANTUAN, NAVIGASI & SESI AKUN
                ====================================================== */}
                <Card padding="lg" className="space-y-4">
                    <div>
                        <h2 className="text-base font-bold text-slate-900">Bantuan, Navigasi &amp; Sesi Akun</h2>
                        <p className="text-xs text-slate-500 mt-0.5">
                            Panduan layanan koperasi, perpindahan panel pengurus, dan keluar akun
                        </p>
                    </div>

                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        {shuTerbaru && (
                            <Link
                                href={route('portal.riwayat', { tab: 'shu' })}
                                className="group flex items-center justify-between p-4 rounded-xl border border-slate-200/90 bg-white hover:border-slate-300 transition-colors"
                            >
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="w-10 h-10 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center shrink-0">
                                        <Sparkles size={18} aria-hidden="true" />
                                    </div>
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <p className="text-sm font-bold text-slate-900 truncate">
                                                Pembagian SHU {shuTerbaru.tahun_buku}
                                            </p>
                                            <span
                                                className={`px-2 py-0.5 rounded-full text-[10px] font-bold border ${
                                                    shuTerbaru.butuh_aksi
                                                        ? 'bg-amber-50 text-amber-800 border-amber-200'
                                                        : shuTerbaru.status_bayar === 'sudah'
                                                            ? 'bg-emerald-50 text-brand-green-dark border-emerald-200'
                                                            : 'bg-sky-50 text-sky-700 border-sky-200'
                                                }`}
                                            >
                                                {shuTerbaru.butuh_aksi
                                                    ? 'Pilih Sekarang'
                                                    : shuTerbaru.status_bayar === 'sudah'
                                                        ? 'Sudah Disalurkan'
                                                        : 'Menunggu Cair'}
                                            </span>
                                        </div>
                                        <p className="text-xs text-slate-500 mt-0.5 truncate">
                                            Lihat rincian &amp; atur penyaluran SHU Anda
                                        </p>
                                    </div>
                                </div>
                                <ChevronRight size={16} className="text-slate-400 group-hover:text-slate-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                            </Link>
                        )}

                        <button
                            type="button"
                            onClick={() => window.dispatchEvent(new CustomEvent('open-panduan'))}
                            className="group flex items-center justify-between p-4 rounded-xl border border-slate-200/90 bg-white hover:border-slate-300 transition-colors text-left cursor-pointer"
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-10 h-10 rounded-xl bg-emerald-50 text-brand-green-dark flex items-center justify-center shrink-0">
                                    <Info size={18} aria-hidden="true" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-sm font-bold text-slate-900 truncate">
                                        Tata Cara &amp; Syarat Pinjaman
                                    </p>
                                    <p className="text-xs text-slate-500 mt-0.5 truncate">
                                        Panduan eligibilitas, limit, dan tenor
                                    </p>
                                </div>
                            </div>
                            <ChevronRight size={16} className="text-slate-400 group-hover:text-slate-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                        </button>

                        {isPengurus && (
                            <Link
                                href={route('dashboard')}
                                className="group flex items-center justify-between p-4 rounded-xl border border-slate-200/90 bg-white hover:border-slate-300 transition-colors"
                            >
                                <div className="flex items-center gap-3 min-w-0">
                                    <div className="w-10 h-10 rounded-xl bg-slate-100 text-brand-navy flex items-center justify-center shrink-0">
                                        <ShieldCheck size={18} aria-hidden="true" />
                                    </div>
                                    <div className="min-w-0">
                                        <p className="text-sm font-bold text-slate-900 truncate">
                                            Dashboard Pengurus
                                        </p>
                                        <p className="text-xs text-slate-500 mt-0.5 truncate">
                                            Akses panel manajemen pengurus &amp; kas
                                        </p>
                                    </div>
                                </div>
                                <ChevronRight size={16} className="text-slate-400 group-hover:text-slate-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                            </Link>
                        )}

                        <button
                            type="button"
                            onClick={() => router.post(route('logout'))}
                            className="group flex items-center justify-between p-4 rounded-xl border border-rose-200/80 bg-rose-50/40 hover:bg-rose-50 hover:border-rose-300 transition-colors text-left cursor-pointer"
                        >
                            <div className="flex items-center gap-3 min-w-0">
                                <div className="w-10 h-10 rounded-xl bg-rose-100/80 text-rose-700 flex items-center justify-center shrink-0">
                                    <LogOut size={18} aria-hidden="true" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-sm font-bold text-rose-800 truncate">
                                        Keluar dari Akun
                                    </p>
                                    <p className="text-xs text-rose-700/80 mt-0.5 truncate">
                                        Akhiri sesi Koperasi App di perangkat ini
                                    </p>
                                </div>
                            </div>
                            <ChevronRight size={16} className="text-rose-400 group-hover:text-rose-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                        </button>
                    </div>
                </Card>
            </div>

            <HapusRekeningModal
                rekening={rekeningHapus}
                totalRekening={rekening.length}
                onClose={() => setRekeningHapus(null)}
                onConfirm={konfirmasiHapusRekening}
                processing={prosesHapus}
            />

            <UbahPinDrawer
                show={showPinDrawer}
                onClose={() => setShowPinDrawer(false)}
                hasPin={hasPin}
                presentation="modal"
            />
        </AnggotaLayout>
    );
}
