import { useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarClock,
    Check,
    ChevronDown,
    ChevronUp,
    Download,
    ExternalLink,
    Search,
    Send,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import Card from '@/Components/ui/Card';
import Button from '@/Components/ui/Button';
import TextField from '@/Components/ui/TextField';
import FormField from '@/Components/ui/FormField';
import Select from '@/Components/ui/Select';
import { formatRupiah } from '@/Utils/formatCurrency';
import { withIdempotencyKey } from '@/Utils/idempotency';

/**
 * Tab penyaluran & pembayaran SHU: aktif setelah Final.
 * Meliputi:
 * 1. Pengaturan Tenggat Pilihan & Pencairan Gelombang (Batch) SHU Anggota + Export Excel Transfer
 * 2. Riwayat Gelombang Pencairan SHU
 * 3. Pembayaran Komponen SHU & Pengelola (Pengurus, Pengawas, Pendidikan, Sosial, Wilker, Custom)
 */
export default function BayarTab({
    periode,
    ringkasan,
    komponenBayar = [],
    penyaluran = { antrean: [], batches: [] },
    akun,
    setAkun,
    tanggal,
    setTanggal,
    bisaKelola = true,
}) {
    const hariIni = new Date().toISOString().slice(0, 10);
    const [bukaRincian, setBukaRincian] = useState({});
    const [bukaBatch, setBukaBatch] = useState({});

    // Tenggat pilihan anggota
    const [batasPilihan, setBatasPilihan] = useState(periode.batas_pilihan_at ?? '');
    const [savingBatas, setSavingBatas] = useState(false);

    useEffect(() => {
        setBatasPilihan(periode.batas_pilihan_at ?? '');
    }, [periode.batas_pilihan_at]);

    // Filter antrean batch SHU anggota
    const antrean = penyaluran?.antrean ?? [];
    const batches = penyaluran?.batches ?? [];
    const [cari, setCari] = useState('');
    const [filterStatus, setFilterStatus] = useState('semua');
    const [filterBank, setFilterBank] = useState('');
    const [filterCabang, setFilterCabang] = useState('');
    const [selectedIds, setSelectedIds] = useState([]);

    // Modal pencairan gelombang
    const [modalBatchOpen, setModalBatchOpen] = useState(false);
    const [batchAkun, setBatchAkun] = useState(akun || 'bank');
    const [batchTanggal, setBatchTanggal] = useState(tanggal || hariIni);
    const [batchBukti, setBatchBukti] = useState(null);
    const [batchCatatan, setBatchCatatan] = useState('');
    const [batchError, setBatchError] = useState('');
    const [submittingBatch, setSubmittingBatch] = useState(false);

    useEffect(() => {
        setSelectedIds((prev) => prev.filter((id) => antrean.some((a) => a.id === id)));
    }, [antrean]);

    const daftarBank = useMemo(() => {
        const unik = new Set();
        antrean.forEach((a) => {
            if (a.rekening_bank) unik.add(a.rekening_bank);
        });
        return Array.from(unik).sort();
    }, [antrean]);

    const daftarCabang = useMemo(() => {
        const unik = new Set();
        antrean.forEach((a) => {
            if (a.cabang && a.cabang !== '-') unik.add(a.cabang);
        });
        return Array.from(unik).sort();
    }, [antrean]);

    const antreanTampil = useMemo(() => {
        const q = cari.trim().toLowerCase();
        return antrean.filter((a) => {
            if (filterStatus === 'siap_dicairkan' && a.pilihan_anggota !== 'cairkan') return false;
            if (filterStatus === 'belum' && a.pilihan_anggota !== 'belum') return false;
            if (filterBank && (a.rekening_bank ?? '') !== filterBank) return false;
            if (filterCabang && (a.cabang ?? '') !== filterCabang) return false;
            if (!q) return true;
            return (
                (a.nama ?? '').toLowerCase().includes(q)
                || (a.no_karyawan ?? '').toLowerCase().includes(q)
                || (a.rekening_nomor ?? '').toLowerCase().includes(q)
            );
        });
    }, [antrean, cari, filterStatus, filterBank, filterCabang]);

    const selectedItems = useMemo(
        () => antrean.filter((a) => selectedIds.includes(a.id)),
        [antrean, selectedIds]
    );
    const totalSelectedNominal = useMemo(
        () => selectedItems.reduce((sum, item) => sum + (item.shu_bersih || 0), 0),
        [selectedItems]
    );

    const semuaTampilTerpilih = antreanTampil.length > 0 && antreanTampil.every((a) => selectedIds.includes(a.id));

    if (!periode.is_final) {
        return (
            <Card>
                <p className="text-base font-bold text-slate-800">Penyaluran &amp; pembayaran terkunci</p>
                <p className="text-sm text-slate-500 mt-0.5">
                    Status saat ini: <strong>{periode.status}</strong>. Penyaluran SHU anggota maupun komponen dibuka setelah
                    periode Diajukan, dibahas meeting, lalu difinalisasi.
                </p>
            </Card>
        );
    }

    const stats = ringkasan.penyaluran ?? {
        belum_memilih: 0,
        belum_memilih_nominal: 0,
        siap_dicairkan: 0,
        siap_dicairkan_nominal: 0,
        siap_tanpa_rekening: 0,
        sudah_dicairkan: 0,
        sudah_dicairkan_nominal: 0,
        sudah_ditabungkan: 0,
        sudah_ditabungkan_nominal: 0,
    };

    function toggleSelectAll() {
        if (semuaTampilTerpilih) {
            const tampilSet = new Set(antreanTampil.map((a) => a.id));
            setSelectedIds((prev) => prev.filter((id) => !tampilSet.has(id)));
        } else {
            const gabungan = new Set([...selectedIds, ...antreanTampil.map((a) => a.id)]);
            setSelectedIds(Array.from(gabungan));
        }
    }

    function toggleSelectRow(id) {
        setSelectedIds((prev) => (prev.includes(id) ? prev.filter((item) => item !== id) : [...prev, id]));
    }

    function simpanBatasPilihan(e) {
        e.preventDefault();
        setSavingBatas(true);
        router.put(
            route('shu.batas-pilihan', periode.id),
            { batas_pilihan_at: batasPilihan || null },
            {
                preserveScroll: true,
                onFinish: () => setSavingBatas(false),
            }
        );
    }

    function terapkanDefaultMassal() {
        if (!confirm(`Tetapkan pilihan Cairkan ke rekening bank untuk ${stats.belum_memilih} anggota yang belum memilih?`)) return;
        router.post(
            route('shu.terapkan-default', periode.id),
            {},
            withIdempotencyKey({ preserveScroll: true })
        );
    }

    function bukaModalBatch() {
        if (selectedIds.length === 0) return;
        setBatchAkun(akun || 'bank');
        setBatchTanggal(tanggal || hariIni);
        setBatchBukti(null);
        setBatchCatatan('');
        setBatchError('');
        setModalBatchOpen(true);
    }

    function submitCairkanBatch(e) {
        e.preventDefault();
        if (selectedIds.length === 0 || submittingBatch) return;

        setSubmittingBatch(true);
        setBatchError('');

        router.post(
            route('shu.cairkan-batch', periode.id),
            {
                detail_ids: selectedIds,
                akun: batchAkun,
                tanggal: batchTanggal || hariIni,
                bukti: batchBukti,
                catatan: batchCatatan,
            },
            withIdempotencyKey({
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    setModalBatchOpen(false);
                    setSelectedIds([]);
                    setBatchBukti(null);
                },
                onError: (errors) => {
                    setBatchError(
                        errors.batch
                        ?? errors.detail_ids
                        ?? errors.bukti
                        ?? errors.akun
                        ?? errors.tanggal
                        ?? Object.values(errors)[0]
                        ?? 'Gagal mencairkan gelombang SHU.'
                    );
                },
                onFinish: () => setSubmittingBatch(false),
            })
        );
    }

    function buildExportTransferUrl() {
        const params = new URLSearchParams();
        if (selectedIds.length > 0) {
            params.set('detail_ids', selectedIds.join(','));
        } else {
            if (filterStatus !== 'semua') params.set('status_pilihan', filterStatus);
            if (filterBank) params.set('bank', filterBank);
            if (filterCabang) params.set('cabang', filterCabang);
        }
        const qs = params.toString();
        return route('shu.export-transfer', periode.id) + (qs ? `?${qs}` : '');
    }

    function toggleRincian(id) {
        setBukaRincian((prev) => ({ ...prev, [id]: !prev[id] }));
    }

    function toggleBatch(id) {
        setBukaBatch((prev) => ({ ...prev, [id]: !prev[id] }));
    }

    function bayarSatuKomponen(item) {
        if (!confirm(`Bayar ${item.nama_komponen} sebesar ${formatRupiah(item.nominal)} via ${akun === 'bank' ? 'Bank' : 'Kas Kecil'}?`)) return;
        router.post(
            route('shu.komponen.bayar', item.id),
            { akun, tanggal: tanggal || hariIni },
            withIdempotencyKey({ preserveScroll: true })
        );
    }

    function bayarSemuaKomponen(e) {
        e.preventDefault();
        if (!confirm(`Bayar semua komponen SHU belum dibayar via ${akun === 'bank' ? 'Bank' : 'Kas Kecil'}?`)) return;
        router.post(
            route('shu.bayar-semua-komponen', periode.id),
            { akun, tanggal: tanggal || hariIni },
            withIdempotencyKey({ preserveScroll: true })
        );
    }

    const sisaKomponenBelumBayar = komponenBayar.filter((k) => k.status_bayar !== 'sudah' && k.nominal > 0).length;

    return (
        <div className="space-y-4">
            {/* Bar Kontrol Global */}
            <Card className="border-slate-200">
                <div className="flex flex-wrap items-center gap-4">
                    <div className="flex-1 min-w-[200px]">
                        <p className="text-sm font-bold text-slate-800">Pengaturan Pembayaran Kas Koperasi</p>
                        <p className="text-xs text-slate-400 mt-0.5">
                            Sumber dana dan tanggal default yang digunakan untuk pencairan gelombang SHU maupun pembayaran komponen pengelola.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-end gap-3">
                        <FormField label="Sumber dana">
                            <Select value={akun} onChange={(e) => setAkun(e.target.value)} className="w-40">
                                <option value="bank">Bank (transfer)</option>
                                <option value="kas_kecil">Kas Kecil (tunai)</option>
                            </Select>
                        </FormField>
                        <FormField label="Tanggal bayar">
                            <TextField
                                type="date"
                                value={tanggal || hariIni}
                                onChange={(e) => setTanggal(e.target.value)}
                                className="w-40"
                            />
                        </FormField>
                    </div>
                </div>
            </Card>

            {/* SEKSI 1: Penyaluran & Pencairan Gelombang SHU Anggota */}
            <Card className="border-brand-green/30 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-100">
                    <div className="flex items-center gap-2.5">
                        <span className="w-8 h-8 rounded-xl bg-brand-green-light text-brand-green-dark inline-flex items-center justify-center shrink-0">
                            <Users size={16} />
                        </span>
                        <div>
                            <p className="text-base font-bold text-slate-800">1. Penyaluran &amp; Pencairan Gelombang SHU Anggota</p>
                            <p className="text-xs text-slate-500">
                                Anggota memilih di Portal Dashboard: masuk Tabungan (otomatis) atau dicairkan ke rekening bank (diproses per gelombang).
                            </p>
                        </div>
                    </div>
                    <div className="text-right">
                        <p className="text-sm font-bold text-slate-800 tabular-nums">
                            Tersalurkan {formatRupiah(ringkasan.terbayar)} / {formatRupiah(ringkasan.total_bersih)}
                        </p>
                        <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-brand-green-light text-brand-green-dark inline-block mt-0.5">
                            {ringkasan.sudah_bayar} / {ringkasan.anggota} anggota selesai
                        </span>
                    </div>
                </div>

                {/* 4 Status Penyaluran Anggota */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                    <div className="p-3 rounded-xl border border-amber-200/80 bg-amber-50/60">
                        <p className="font-semibold text-amber-800">Belum Memilih</p>
                        <p className="text-lg font-extrabold text-amber-900 tabular-nums mt-0.5">{stats.belum_memilih} orang</p>
                        <p className="text-amber-700 tabular-nums mt-0.5">{formatRupiah(stats.belum_memilih_nominal)}</p>
                    </div>
                    <div className="p-3 rounded-xl border border-sky-200/80 bg-sky-50/60">
                        <p className="font-semibold text-sky-800">Siap Dicairkan</p>
                        <p className="text-lg font-extrabold text-sky-900 tabular-nums mt-0.5">{stats.siap_dicairkan} orang</p>
                        <p className="text-sky-700 tabular-nums mt-0.5">{formatRupiah(stats.siap_dicairkan_nominal)}</p>
                    </div>
                    <div className="p-3 rounded-xl border border-emerald-200/80 bg-emerald-50/60">
                        <p className="font-semibold text-emerald-800">Sudah Dicairkan</p>
                        <p className="text-lg font-extrabold text-emerald-900 tabular-nums mt-0.5">{stats.sudah_dicairkan} orang</p>
                        <p className="text-emerald-700 tabular-nums mt-0.5">{formatRupiah(stats.sudah_dicairkan_nominal)}</p>
                    </div>
                    <div className="p-3 rounded-xl border border-teal-200/80 bg-teal-50/60">
                        <p className="font-semibold text-teal-800">Masuk Tabungan</p>
                        <p className="text-lg font-extrabold text-teal-900 tabular-nums mt-0.5">{stats.sudah_ditabungkan} orang</p>
                        <p className="text-teal-700 tabular-nums mt-0.5">{formatRupiah(stats.sudah_ditabungkan_nominal)}</p>
                    </div>
                </div>

                {/* Pengaturan Tenggat Pilihan & Aksi Default */}
                {bisaKelola && (
                    <div className="rounded-xl border border-slate-200/80 bg-slate-50/60 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                        <form onSubmit={simpanBatasPilihan} className="flex flex-wrap items-center gap-2.5">
                            <CalendarClock size={16} className="text-slate-500 shrink-0" aria-hidden="true" />
                            <span className="text-xs font-semibold text-slate-700">Batas pilihan anggota:</span>
                            <input
                                type="date"
                                value={batasPilihan}
                                onChange={(e) => setBatasPilihan(e.target.value)}
                                aria-label="Batas tanggal pilihan penyaluran SHU"
                                className="rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs text-slate-700 focus:border-brand-navy focus:outline-none"
                            />
                            <Button type="submit" size="sm" variant="secondary" disabled={savingBatas}>
                                {savingBatas ? 'Menyimpan...' : 'Simpan Tenggat'}
                            </Button>
                            <span className="text-[11px] text-slate-500">
                                {periode.lewat_batas_pilihan
                                    ? '(Sudah melewati batas — otomatis dialihkan Cairkan)'
                                    : '(Lewat tenggat otomatis ditetapkan Cairkan)'}
                            </span>
                        </form>

                        {stats.belum_memilih > 0 && (
                            <Button type="button" size="sm" variant="outline" onClick={terapkanDefaultMassal}>
                                Tetapkan Default Cairkan ({stats.belum_memilih})
                            </Button>
                        )}
                    </div>
                )}

                {stats.siap_tanpa_rekening > 0 && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex items-center gap-2">
                        <AlertTriangle size={15} className="text-amber-600 shrink-0" aria-hidden="true" />
                        <span>
                            Terdapat <strong>{stats.siap_tanpa_rekening}</strong> anggota siap dicairkan yang belum memiliki data rekening bank di sistem.
                        </span>
                    </div>
                )}

                {/* Toolbar Antrean Pencairan Batch */}
                <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 pt-1">
                    <div className="flex flex-wrap items-center gap-2 flex-1">
                        <div className="relative min-w-[200px] flex-1 max-w-xs">
                            <Search size={14} className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" aria-hidden="true" />
                            <input
                                type="search"
                                value={cari}
                                onChange={(e) => setCari(e.target.value)}
                                placeholder="Cari nama, NIK, no. rekening..."
                                className="w-full rounded-xl border border-slate-200 bg-white pl-8 pr-3 py-1.5 text-xs focus:border-brand-navy focus:outline-none"
                            />
                        </div>
                        <Select value={filterStatus} onChange={(e) => setFilterStatus(e.target.value)} className="text-xs">
                            <option value="semua">Semua Belum Disalurkan ({antrean.length})</option>
                            <option value="siap_dicairkan">Siap Dicairkan ({stats.siap_dicairkan})</option>
                            <option value="belum">Belum Memilih ({stats.belum_memilih})</option>
                        </Select>
                        {daftarBank.length > 0 && (
                            <Select value={filterBank} onChange={(e) => setFilterBank(e.target.value)} className="text-xs">
                                <option value="">Semua Bank</option>
                                {daftarBank.map((b) => <option key={b} value={b}>{b}</option>)}
                            </Select>
                        )}
                        {daftarCabang.length > 0 && (
                            <Select value={filterCabang} onChange={(e) => setFilterCabang(e.target.value)} className="text-xs">
                                <option value="">Semua Cabang</option>
                                {daftarCabang.map((c) => <option key={c} value={c}>{c}</option>)}
                            </Select>
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                        {antrean.length > 0 && (
                            <a href={buildExportTransferUrl()}>
                                <Button type="button" size="sm" variant="secondary">
                                    <Download size={14} aria-hidden="true" />
                                    {selectedIds.length > 0
                                        ? `Excel Terpilih (${selectedIds.length})`
                                        : 'Unduh Excel Transfer'}
                                </Button>
                            </a>
                        )}
                        {bisaKelola && antrean.length > 0 && (
                            <Button
                                type="button"
                                size="sm"
                                disabled={selectedIds.length === 0}
                                onClick={bukaModalBatch}
                            >
                                <Send size={14} aria-hidden="true" />
                                Cairkan Gelombang ({selectedIds.length} &bull; {formatRupiah(totalSelectedNominal)})
                            </Button>
                        )}
                    </div>
                </div>

                {/* Tabel Antrean Pencairan Anggota */}
                {antrean.length === 0 ? (
                    <div className="rounded-xl border border-emerald-200 bg-emerald-50/70 px-4 py-4 text-center text-xs font-semibold text-emerald-800">
                        <Check size={15} className="inline mr-1" /> Seluruh SHU anggota tahun buku {periode.tahun_buku} telah selesai disalurkan.
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200/80 bg-white">
                        <table className="w-full text-xs sm:text-sm">
                            <thead>
                                <tr className="text-left text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/80 bg-[#F8FAFC]">
                                    {bisaKelola && (
                                        <th className="py-2.5 pl-3.5 pr-2 w-9">
                                            <input
                                                type="checkbox"
                                                checked={semuaTampilTerpilih}
                                                onChange={toggleSelectAll}
                                                aria-label="Pilih semua anggota tampil"
                                                className="rounded border-slate-300 text-brand-navy focus:ring-brand-navy"
                                            />
                                        </th>
                                    )}
                                    <th className="py-2.5 px-3">Anggota</th>
                                    <th className="py-2.5 px-3">Pilihan</th>
                                    <th className="py-2.5 px-3">Rekening Bank Tujuan</th>
                                    <th className="py-2.5 pl-3 pr-3.5 text-right">SHU Bersih</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {antreanTampil.length === 0 ? (
                                    <tr>
                                        <td colSpan={bisaKelola ? 5 : 4} className="py-6 text-center text-xs text-slate-400">
                                            Tidak ada anggota yang cocok dengan filter terpilih.
                                        </td>
                                    </tr>
                                ) : antreanTampil.map((a) => {
                                    const checked = selectedIds.includes(a.id);
                                    return (
                                        <tr
                                            key={a.id}
                                            className={`transition-colors ${checked ? 'bg-brand-green-light/25' : 'hover:bg-[#F2FBF5]'}`}
                                        >
                                            {bisaKelola && (
                                                <td className="py-2.5 pl-3.5 pr-2">
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        onChange={() => toggleSelectRow(a.id)}
                                                        aria-label={`Pilih ${a.nama}`}
                                                        className="rounded border-slate-300 text-brand-navy focus:ring-brand-navy"
                                                    />
                                                </td>
                                            )}
                                            <td className="py-2.5 px-3">
                                                <p className="font-semibold text-slate-800">{a.nama}</p>
                                                <p className="text-xs text-slate-400">{a.no_karyawan} &bull; {a.cabang}</p>
                                            </td>
                                            <td className="py-2.5 px-3 whitespace-nowrap">
                                                {a.pilihan_anggota === 'cairkan' ? (
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 text-sky-700 border border-sky-200/80">
                                                        Siap Dicairkan{a.pilihan_otomatis ? ' (Otomatis)' : ''}
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-800 border border-amber-200/80">
                                                        Belum Memilih
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2.5 px-3">
                                                {a.rekening_nomor ? (
                                                    <div>
                                                        <p className="font-medium text-slate-800">
                                                            {a.rekening_bank} &bull; <span className="tabular-nums">{a.rekening_nomor}</span>
                                                        </p>
                                                        <p className="text-xs text-slate-400">a.n. {a.rekening_atas_nama}</p>
                                                    </div>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-700">
                                                        <AlertTriangle size={12} aria-hidden="true" /> Rekening belum diisi
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-2.5 pl-3 pr-3.5 text-right font-bold tabular-nums text-slate-800 whitespace-nowrap">
                                                {formatRupiah(a.shu_bersih)}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* Riwayat Gelombang Pencairan */}
                {batches.length > 0 && (
                    <div className="pt-2 space-y-2.5">
                        <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Riwayat Gelombang Pencairan ({batches.length})
                        </p>
                        <div className="space-y-2">
                            {batches.map((b) => {
                                const open = Boolean(bukaBatch[b.id]);
                                return (
                                    <div key={b.id} className="rounded-xl border border-slate-200/80 bg-white overflow-hidden">
                                        <div className="px-4 py-3 flex flex-wrap items-center justify-between gap-2.5">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-brand-navy text-white">
                                                        {b.kode_batch}
                                                    </span>
                                                    <span className="text-sm font-bold text-slate-800 tabular-nums">
                                                        {b.jumlah_anggota} anggota &bull; {formatRupiah(b.total_nominal)}
                                                    </span>
                                                </div>
                                                <p className="text-xs text-slate-500 mt-1">
                                                    Cair {b.tanggal_cair_label} via {b.akun === 'kas_kecil' ? 'Kas Kecil (Tunai)' : 'Bank (Transfer)'} &bull; Oleh {b.dicairkan_oleh}
                                                    {b.catatan ? ` • ${b.catatan}` : ''}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {b.bukti_url && (
                                                    <a
                                                        href={b.bukti_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="inline-flex items-center gap-1 text-xs font-semibold text-brand-navy hover:underline px-2.5 py-1.5 rounded-lg border border-slate-200"
                                                    >
                                                        Bukti Transfer <ExternalLink size={12} aria-hidden="true" />
                                                    </a>
                                                )}
                                                <a
                                                    href={route('shu.export-transfer', { shu: periode.id, batch_id: b.id })}
                                                    className="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 hover:underline px-2.5 py-1.5 rounded-lg border border-emerald-200 bg-emerald-50/50"
                                                >
                                                    <Download size={12} aria-hidden="true" /> Excel
                                                </a>
                                                <button
                                                    type="button"
                                                    onClick={() => toggleBatch(b.id)}
                                                    className="inline-flex items-center gap-1 text-xs font-semibold text-slate-600 hover:text-slate-900 px-2 py-1"
                                                >
                                                    Rincian {open ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
                                                </button>
                                            </div>
                                        </div>

                                        {open && (
                                            <div className="border-t border-slate-100 bg-slate-50/60 px-4 py-3 overflow-x-auto">
                                                <table className="w-full text-xs">
                                                    <thead>
                                                        <tr className="text-left text-slate-500 border-b border-slate-200/70">
                                                            <th className="py-1.5 pr-3">Nama / NIK</th>
                                                            <th className="py-1.5 px-3">Rekening Tujuan</th>
                                                            <th className="py-1.5 pl-3 text-right">Nominal</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-slate-200/50">
                                                        {b.anggota.map((m) => (
                                                            <tr key={m.id}>
                                                                <td className="py-1.5 pr-3 font-medium text-slate-800">
                                                                    {m.nama} <span className="text-slate-400">({m.no_karyawan})</span>
                                                                </td>
                                                                <td className="py-1.5 px-3 text-slate-600">
                                                                    {m.rekening_nomor
                                                                        ? `${m.rekening_bank} ${m.rekening_nomor} a.n. ${m.rekening_atas_nama}`
                                                                        : '-'}
                                                                </td>
                                                                <td className="py-1.5 pl-3 text-right font-semibold tabular-nums text-slate-800">
                                                                    {formatRupiah(m.nominal)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                )}
            </Card>

            {/* SEKSI 2: Pembayaran Komponen SHU & Pengelola */}
            <Card className="border-sky-300/60">
                <div className="flex flex-wrap items-center justify-between gap-3 mb-3 pb-3 border-b border-slate-100">
                    <div className="flex items-center gap-2">
                        <span className="w-8 h-8 rounded-xl bg-sky-100 text-sky-700 inline-flex items-center justify-center shrink-0">
                            <Wallet size={16} />
                        </span>
                        <div>
                            <p className="text-base font-bold text-slate-800">2. Pembayaran Komponen SHU &amp; Pengelola</p>
                            <p className="text-xs text-slate-400">
                                Dicatat kas keluar total per komponen dengan rincian penerima tetap tersimpan.
                            </p>
                        </div>
                    </div>
                    <div className="text-right">
                        <p className="text-sm font-bold text-slate-800 tabular-nums">
                            Diserahkan {formatRupiah(ringkasan.terbayar_komponen ?? 0)} / {formatRupiah(ringkasan.total_komponen_bayar ?? 0)}
                        </p>
                        <span className="text-xs font-bold px-2.5 py-0.5 rounded-full bg-sky-100 text-sky-700 inline-block mt-0.5">
                            {ringkasan.sudah_bayar_komponen ?? 0} / {ringkasan.jumlah_komponen_bayar ?? 0} komponen lunas
                        </span>
                    </div>
                </div>

                {komponenBayar.length === 0 ? (
                    <p className="text-sm text-slate-500 py-4 text-center">Belum ada komponen alokasi non-anggota.</p>
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200/75 bg-white">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/80 bg-[#F8FAFC]">
                                    <th className="py-2.5 pl-3.5 pr-3 whitespace-nowrap">Komponen &amp; Rincian</th>
                                    <th className="py-2.5 px-3 text-right whitespace-nowrap">Nominal Total</th>
                                    <th className="py-2.5 px-3 whitespace-nowrap">Status Pembayaran</th>
                                    <th className="py-2.5 pl-3 pr-3.5 text-right whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {komponenBayar.map((k) => {
                                    const sudah = k.status_bayar === 'sudah';
                                    const adaRincian = Array.isArray(k.rincian) && k.rincian.length > 0;
                                    const isOpen = Boolean(bukaRincian[k.id]);

                                    return (
                                        <tr key={k.id} className="align-top hover:bg-[#F2FBF5] transition-colors">
                                            <td className="py-3 pl-3.5 pr-3">
                                                <div className="flex items-baseline gap-2 flex-wrap">
                                                    <p className="font-semibold text-slate-800">{k.nama_komponen}</p>
                                                    {adaRincian && (
                                                        <button
                                                            type="button"
                                                            onClick={() => toggleRincian(k.id)}
                                                            className="text-xs text-brand-green-dark hover:underline inline-flex items-center gap-0.5 font-medium"
                                                        >
                                                            {adaRincian ? `${k.rincian.length} orang` : ''}
                                                            {isOpen ? <ChevronUp size={12} /> : <ChevronDown size={12} />}
                                                        </button>
                                                    )}
                                                </div>

                                                {k.kode_komponen === 'pengurus' && (ringkasan.sisa_dana?.pengurus ?? 0) > 0 && (
                                                    <p className="text-[11px] text-emerald-700 mt-0.5">
                                                        saldo yg di alokasikan: {formatRupiah(ringkasan.sisa_dana?.alokasi_pengurus ?? 0)} • saldo yg di bagikan: {formatRupiah(ringkasan.sisa_dana?.dibagikan_pengurus ?? 0)} • sisa dana: {formatRupiah(ringkasan.sisa_dana.pengurus)} (tetap di kas)
                                                    </p>
                                                )}
                                                {k.kode_komponen === 'pengawas' && (ringkasan.sisa_dana?.pengawas ?? 0) > 0 && (
                                                    <p className="text-[11px] text-emerald-700 mt-0.5">
                                                        saldo yg di alokasikan: {formatRupiah(ringkasan.sisa_dana?.alokasi_pengawas ?? 0)} • saldo yg di bagikan: {formatRupiah(ringkasan.sisa_dana?.dibagikan_pengawas ?? 0)} • sisa dana: {formatRupiah(ringkasan.sisa_dana.pengawas)} (tetap di kas)
                                                    </p>
                                                )}

                                                {adaRincian && isOpen && (
                                                    <div className="mt-2 pl-3 border-l-2 border-brand-green/30 space-y-1 bg-slate-50/70 p-2 rounded-r-lg">
                                                        <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">
                                                            Rincian Penerima ({k.rincian.length} orang):
                                                        </p>
                                                        {k.rincian.map((r, idx) => (
                                                            <div key={idx} className="flex items-center justify-between text-xs text-slate-600">
                                                                <span>
                                                                    <strong>{r.nama}</strong>
                                                                    {r.jabatan ? ` (${r.jabatan})` : ''}
                                                                </span>
                                                                <span className="tabular-nums font-medium text-slate-700">
                                                                    {formatRupiah(r.nominal)}
                                                                </span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="py-3 px-3 text-right tabular-nums font-bold text-slate-800 whitespace-nowrap">
                                                {formatRupiah(k.nominal)}
                                            </td>
                                            <td className="py-3 px-3 whitespace-nowrap">
                                                {sudah ? (
                                                    <div>
                                                        <span className="inline-flex items-center gap-1 text-xs font-bold px-2 py-0.5 rounded-full bg-brand-green-light text-brand-green-dark">
                                                            <Check size={12} /> Lunas
                                                        </span>
                                                        <p className="text-[11px] text-slate-400 mt-0.5">
                                                            {k.tanggal_bayar || k.dibayar_pada} • {k.akun === 'bank' ? 'Bank' : 'Kas Kecil'}
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">
                                                        Belum dibayar
                                                    </span>
                                                )}
                                            </td>
                                            <td className="py-3 pl-3 pr-3.5 text-right whitespace-nowrap">
                                                {!sudah && k.nominal > 0 ? (
                                                    bisaKelola ? (
                                                        <button
                                                            type="button"
                                                            onClick={() => bayarSatuKomponen(k)}
                                                            className="text-sm font-semibold text-brand-green-dark hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green/40 rounded px-2 py-1 bg-brand-green-light/40 hover:bg-brand-green-light"
                                                        >
                                                            Bayar
                                                        </button>
                                                    ) : (
                                                        <span className="text-xs text-slate-400">Belum dibayar</span>
                                                    )
                                                ) : sudah ? (
                                                    <span className="text-xs text-slate-400 italic">Tercatat di kas</span>
                                                ) : (
                                                    <span className="text-xs text-slate-400">Rp 0</span>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                            <tfoot>
                                <tr className="border-t-2 border-slate-200/90 bg-[#F7F9FC] font-bold">
                                    <td className="py-2.5 pl-3.5 pr-3 text-slate-700">Total Komponen yang Disalurkan</td>
                                    <td className="py-2.5 px-3 text-right tabular-nums text-slate-800">
                                        {formatRupiah(ringkasan.total_komponen_bayar ?? 0)}
                                    </td>
                                    <td colSpan={2} className="py-2.5 pl-3 pr-3.5 text-right text-xs text-slate-500 font-normal">
                                        * Sesuai sel O15 Excel, Jumlah sisa dana yg tidak di serahkan ({formatRupiah(ringkasan.sisa_dana?.total ?? 0)}) serta Cadangan ({formatRupiah(ringkasan.komponen?.cadangan ?? 0)}) tidak ditarik kas keluar dan tetap berada di kas koperasi.
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                )}

                {bisaKelola && sisaKomponenBelumBayar > 0 && (
                    <div className="flex justify-end pt-3 mt-3 border-t border-slate-100">
                        <Button type="button" size="sm" variant="secondary" onClick={bayarSemuaKomponen}>
                            Bayar Semua Komponen Belum Dibayar ({sisaKomponenBelumBayar})
                        </Button>
                    </div>
                )}
            </Card>

            {/* Modal Konfirmasi Pencairan Gelombang */}
            {modalBatchOpen && (
                <div className="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-end sm:items-center justify-center sm:p-4">
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="modal-batch-shu-title"
                        className="w-full max-w-lg bg-white rounded-t-3xl sm:rounded-2xl shadow-2xl border border-slate-200 overflow-hidden"
                    >
                        <div className="px-5 py-4 border-b border-slate-100 flex items-center justify-between gap-3">
                            <div>
                                <h3 id="modal-batch-shu-title" className="text-base font-bold text-slate-900">
                                    Konfirmasi Pencairan Gelombang SHU {periode.tahun_buku}
                                </h3>
                                <p className="text-xs text-slate-500 mt-0.5">
                                    {selectedIds.length} anggota &bull; Total <strong>{formatRupiah(totalSelectedNominal)}</strong>
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setModalBatchOpen(false)}
                                className="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100"
                                aria-label="Tutup"
                            >
                                <X size={18} />
                            </button>
                        </div>

                        <form onSubmit={submitCairkanBatch} className="p-5 space-y-4">
                            {batchError && (
                                <div className="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700">
                                    {batchError}
                                </div>
                            )}

                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <FormField label="Sumber Dana">
                                    <Select value={batchAkun} onChange={(e) => setBatchAkun(e.target.value)}>
                                        <option value="bank">Bank (Transfer)</option>
                                        <option value="kas_kecil">Kas Kecil (Tunai)</option>
                                    </Select>
                                </FormField>
                                <FormField label="Tanggal Pencairan">
                                    <TextField
                                        type="date"
                                        value={batchTanggal}
                                        onChange={(e) => setBatchTanggal(e.target.value)}
                                        required
                                    />
                                </FormField>
                            </div>

                            <div>
                                <label htmlFor="batch-bukti-file" className="block text-xs font-semibold text-slate-700 mb-1">
                                    Bukti Transfer Kolektif / Rekap Payroll (Opsional)
                                </label>
                                <input
                                    id="batch-bukti-file"
                                    type="file"
                                    accept=".jpg,.jpeg,.png,.webp,.pdf"
                                    onChange={(e) => setBatchBukti(e.target.files?.[0] ?? null)}
                                    className="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border file:border-slate-300 file:text-xs file:font-semibold file:bg-white file:text-slate-700 hover:file:bg-slate-50"
                                />
                                <p className="text-[11px] text-slate-400 mt-1">
                                    Maksimal 5 MB (JPG, PNG, WEBP, atau PDF). Dicatat sebagai 1 jurnal kas kolektif.
                                </p>
                            </div>

                            <div>
                                <label htmlFor="batch-catatan" className="block text-xs font-semibold text-slate-700 mb-1">
                                    Catatan Gelombang (Opsional)
                                </label>
                                <textarea
                                    id="batch-catatan"
                                    rows={2}
                                    value={batchCatatan}
                                    onChange={(e) => setBatchCatatan(e.target.value)}
                                    placeholder="Misal: Gelombang 1 transfer BCA atau titip payroll..."
                                    className="w-full px-3 py-2 text-sm rounded-xl border border-slate-300 focus:border-brand-navy focus:outline-none"
                                />
                            </div>

                            <div className="flex justify-end gap-2 pt-2">
                                <Button type="button" variant="outline" size="sm" onClick={() => setModalBatchOpen(false)} disabled={submittingBatch}>
                                    Batal
                                </Button>
                                <Button type="submit" size="sm" disabled={submittingBatch}>
                                    {submittingBatch ? 'Memproses...' : `Cairkan ${selectedIds.length} Anggota`}
                                </Button>
                            </div>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
