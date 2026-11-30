import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import useDebouncedValue from '@/Utils/useDebouncedValue';
import {
    Activity,
    AlertTriangle,
    Calendar,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Database,
    Globe,
    Loader2,
    RotateCcw,
    Search,
    ShieldAlert,
    UserCheck,
    Users,
    X,
} from 'lucide-react';
import Button from '@/Components/ui/Button';
import { ExcelIcon } from '@/Components/ui/ExportIcons';
import { UnifiedLedgerStrip } from '@/Components/ui/SummaryLayout';
import { infoAksi, inisialNama, waktuRelatif } from '@/Utils/auditActions';
import AuditDetailDrawer from './AuditDetailDrawer';

const fokusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green/40';

function toYmd(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

export default function TabAuditLog({
    auditLogs,
    filterAudit,
    statAudit,
    daftarUserAudit = [],
    daftarKategoriAudit = {},
}) {
    const [search, setSearch] = useState(filterAudit?.search ?? '');
    const [userId, setUserId] = useState(filterAudit?.user_id ?? '');
    const [kategori, setKategori] = useState(filterAudit?.kategori ?? '');
    const [tingkat, setTingkat] = useState(filterAudit?.tingkat ?? '');
    const [dateFrom, setDateFrom] = useState(filterAudit?.date_from ?? '');
    const [dateTo, setDateTo] = useState(filterAudit?.date_to ?? '');
    const [sertakanMigrasi, setSertakanMigrasi] = useState(Boolean(filterAudit?.sertakan_migrasi));
    const [perPage, setPerPage] = useState(Number(filterAudit?.per_page ?? 20));

    const [selectedLog, setSelectedLog] = useState(null);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [exportError, setExportError] = useState('');

    // Popover Aktor (searchable) & Popover Periode
    const [aktorOpen, setAktorOpen] = useState(false);
    const [aktorCari, setAktorCari] = useState('');
    const [periodeOpen, setPeriodeOpen] = useState(false);
    const [draftFrom, setDraftFrom] = useState(dateFrom);
    const [draftTo, setDraftTo] = useState(dateTo);

    const aktorRef = useRef(null);
    const periodeRef = useRef(null);

    const cariDebounced = useDebouncedValue(search, 300);
    const pertama = useRef(true);

    useEffect(() => {
        if (pertama.current) {
            pertama.current = false;
            return;
        }

        if ((cariDebounced ?? '') !== (filterAudit?.search ?? '')) {
            terapkanFilter({ search: cariDebounced ?? '' });
        }
    }, [cariDebounced]);

    useEffect(() => {
        setSearch(filterAudit?.search ?? '');
        setUserId(filterAudit?.user_id ?? '');
        setKategori(filterAudit?.kategori ?? '');
        setTingkat(filterAudit?.tingkat ?? '');
        setDateFrom(filterAudit?.date_from ?? '');
        setDateTo(filterAudit?.date_to ?? '');
        setDraftFrom(filterAudit?.date_from ?? '');
        setDraftTo(filterAudit?.date_to ?? '');
        setSertakanMigrasi(Boolean(filterAudit?.sertakan_migrasi));
        setPerPage(Number(filterAudit?.per_page ?? 20));
    }, [filterAudit]);

    useEffect(() => {
        function handleClickOutside(e) {
            if (aktorRef.current && !aktorRef.current.contains(e.target)) {
                setAktorOpen(false);
            }
            if (periodeRef.current && !periodeRef.current.contains(e.target)) {
                setPeriodeOpen(false);
            }
        }
        function handleKeyDown(e) {
            if (e.key === 'Escape') {
                setAktorOpen(false);
                setPeriodeOpen(false);
            }
        }
        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);
        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, []);

    function buildParams(overrides = {}) {
        const mig = overrides.sertakan_migrasi !== undefined ? overrides.sertakan_migrasi : sertakanMigrasi;
        const pp = overrides.per_page !== undefined ? Number(overrides.per_page) : perPage;

        const params = {
            tab: 'audit',
            search: overrides.search !== undefined ? overrides.search : (cariDebounced ?? ''),
            user_id: overrides.user_id !== undefined ? overrides.user_id : userId,
            kategori: overrides.kategori !== undefined ? overrides.kategori : kategori,
            tingkat: overrides.tingkat !== undefined ? overrides.tingkat : tingkat,
            date_from: overrides.date_from !== undefined ? overrides.date_from : dateFrom,
            date_to: overrides.date_to !== undefined ? overrides.date_to : dateTo,
            sertakan_migrasi: mig ? '1' : undefined,
            per_page: pp !== 20 ? String(pp) : undefined,
        };

        Object.keys(params).forEach((k) => {
            if (params[k] === '' || params[k] === null || params[k] === undefined) {
                delete params[k];
            }
        });

        return params;
    }

    function terapkanFilter(overrides = {}) {
        const params = buildParams(overrides);
        router.get(route('pengaturan.index'), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['auditLogs', 'statAudit', 'filterAudit'],
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    function reset() {
        setSearch('');
        setUserId('');
        setKategori('');
        setTingkat('');
        setDateFrom('');
        setDateTo('');
        setDraftFrom('');
        setDraftTo('');
        setSertakanMigrasi(false);
        setPerPage(20);
        router.get(
            route('pengaturan.index'),
            { tab: 'audit' },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['auditLogs', 'statAudit', 'filterAudit'],
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            }
        );
    }

    function pilihPresetPeriode(jenis) {
        const now = new Date();
        let from = '';
        let to = toYmd(now);

        if (jenis === 'hari-ini') {
            from = to;
        } else if (jenis === '7-hari') {
            const d = new Date(now);
            d.setDate(d.getDate() - 6);
            from = toYmd(d);
        } else if (jenis === '30-hari') {
            const d = new Date(now);
            d.setDate(d.getDate() - 29);
            from = toYmd(d);
        } else if (jenis === 'bulan-ini') {
            from = toYmd(new Date(now.getFullYear(), now.getMonth(), 1));
        }

        setDateFrom(from);
        setDateTo(to);
        setDraftFrom(from);
        setDraftTo(to);
        setPeriodeOpen(false);
        terapkanFilter({ date_from: from, date_to: to });
    }

    function terapkanPeriodeKustom() {
        let from = draftFrom;
        let to = draftTo;
        if (from && to && from > to) {
            [from, to] = [to, from];
        }
        setDateFrom(from);
        setDateTo(to);
        setDraftFrom(from);
        setDraftTo(to);
        setPeriodeOpen(false);
        terapkanFilter({ date_from: from, date_to: to });
    }

    function resetPeriode() {
        setDateFrom('');
        setDateTo('');
        setDraftFrom('');
        setDraftTo('');
        setPeriodeOpen(false);
        terapkanFilter({ date_from: '', date_to: '' });
    }

    async function exportExcel() {
        if (exporting) return;

        const params = new URLSearchParams();
        if (search) params.append('search', search);
        if (userId) params.append('user_id', userId);
        if (kategori) params.append('kategori', kategori);
        if (tingkat) params.append('tingkat', tingkat);
        if (dateFrom) params.append('date_from', dateFrom);
        if (dateTo) params.append('date_to', dateTo);
        if (sertakanMigrasi) params.append('sertakan_migrasi', '1');

        const url = route('pengaturan.audit.export') + (params.toString() ? `?${params.toString()}` : '');

        setExporting(true);
        setExportError('');

        try {
            const res = await fetch(url, { credentials: 'same-origin' });

            if (res.redirected) {
                window.location.href = res.url;
                return;
            }

            if (!res.ok) {
                let errMsg = `Server mengembalikan status ${res.status}`;
                const ct = res.headers.get('content-type') || '';
                if (ct.includes('application/json')) {
                    const body = await res.json().catch(() => null);
                    if (body?.message) errMsg = body.message;
                }
                throw new Error(errMsg);
            }

            const contentType = res.headers.get('content-type') || '';
            if (contentType.includes('text/html')) {
                throw new Error('Respons server tidak berupa file Excel');
            }

            const blob = await res.blob();
            const disposition = res.headers.get('content-disposition') || '';
            const match = disposition.match(/filename\*?=(?:UTF-8''|["']?)([^;"'\n]+)["']?/i);
            const filename = match?.[1] ? decodeURIComponent(match[1].trim()) : 'Audit_Log_Koperasi.xlsx';

            const blobUrl = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = blobUrl;
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            a.remove();
            window.URL.revokeObjectURL(blobUrl);
        } catch (err) {
            setExportError(err?.message || 'Gagal mengunduh Excel audit log. Silakan coba lagi atau persempit filter.');
        } finally {
            setExporting(false);
        }
    }

    function gantiHalaman(url) {
        if (!url) return;
        router.get(url, {}, {
            preserveState: true,
            preserveScroll: true,
            only: ['auditLogs', 'statAudit', 'filterAudit'],
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    const adaFilter = Boolean(search || userId || kategori || tingkat || dateFrom || dateTo || sertakanMigrasi);

    const aktorAktifLabel = useMemo(() => {
        if (!userId) return 'Semua Aktor';
        if (userId === 'system') return 'Sistem Otomatis';
        const found = daftarUserAudit.find((u) => String(u.id) === String(userId));
        return found ? found.name : 'Aktor Dipilih';
    }, [userId, daftarUserAudit]);

    const daftarAktorTersaring = useMemo(() => {
        const q = aktorCari.trim().toLowerCase();
        if (!q) return daftarUserAudit;
        return daftarUserAudit.filter((u) =>
            String(u.name ?? '').toLowerCase().includes(q)
            || String(u.no_karyawan ?? '').toLowerCase().includes(q)
        );
    }, [daftarUserAudit, aktorCari]);

    const periodeLabel = useMemo(() => {
        if (!dateFrom && !dateTo) return 'Semua Periode';
        if (dateFrom && dateTo) return `${dateFrom} s/d ${dateTo}`;
        if (dateFrom) return `Mulai ${dateFrom}`;
        return `Hingga ${dateTo}`;
    }, [dateFrom, dateTo]);

    const ledgerItems = useMemo(() => {
        if (!statAudit) return [];
        const totalMigrasi = Number(statAudit.total_migrasi ?? 0);

        return [
            {
                key: 'basis',
                variant: 'anchor',
                tone: 'navy',
                icon: Activity,
                label: sertakanMigrasi ? 'Total Log Audit' : 'Log Operasional',
                value: Number(statAudit.total_semua ?? 0).toLocaleString('id-ID'),
                meta: sertakanMigrasi
                    ? 'Termasuk log migrasi'
                    : totalMigrasi > 0
                        ? `${totalMigrasi.toLocaleString('id-ID')} log migrasi disembunyikan`
                        : 'Seluruh aktivitas operasional',
                active: tingkat === '',
                onClick: () => {
                    if (tingkat !== '') {
                        setTingkat('');
                        terapkanFilter({ tingkat: '' });
                    }
                },
            },
            {
                key: 'kritis',
                tone: 'rose',
                icon: ShieldAlert,
                label: 'Kritis & Keamanan',
                value: Number(statAudit.aksi_kritis ?? 0).toLocaleString('id-ID'),
                meta: 'Keamanan, storno, rollback, hapus',
                active: tingkat === 'kritis',
                onClick: () => {
                    const next = tingkat === 'kritis' ? '' : 'kritis';
                    setTingkat(next);
                    terapkanFilter({ tingkat: next });
                },
            },
            {
                key: 'peringatan',
                tone: 'amber',
                icon: AlertTriangle,
                label: 'Peringatan & Tolak',
                value: Number(statAudit.aksi_peringatan ?? 0).toLocaleString('id-ID'),
                meta: 'Tolak, batal, resign, kebijakan',
                active: tingkat === 'peringatan',
                onClick: () => {
                    const next = tingkat === 'peringatan' ? '' : 'peringatan';
                    setTingkat(next);
                    terapkanFilter({ tingkat: next });
                },
            },
            {
                key: 'aktor',
                tone: 'green',
                icon: Users,
                label: 'Aktor Aktif',
                value: `${Number(statAudit.total_aktor ?? 0).toLocaleString('id-ID')} user`,
                meta: adaFilter ? 'Dalam cakupan filter aktif' : 'User tercatat di log',
            },
        ];
    }, [statAudit, sertakanMigrasi, tingkat, adaFilter]);

    const auditLinks = (auditLogs?.links ?? [])
        .filter((link) => !link.label.includes('&laquo;') && !link.label.includes('&raquo;'));

    return (
        <div className="space-y-4">
            {/* 1. Unified Ledger Strip */}
            {statAudit && <UnifiedLedgerStrip items={ledgerItems} columns={4} className="mb-0" />}

            {/* 2. Pure White Compact Filter Toolbar */}
            <div className="rounded-2xl border border-slate-200/95 bg-white shadow-[0_1px_3px_rgba(15,30,54,0.05)] p-3.5 sm:p-4 space-y-3">
                {/* Baris 1: Pencarian, Modul, Aktor, Periode */}
                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-12 gap-2.5">
                    {/* Search */}
                    <div className="xl:col-span-4">
                        <div className="relative group">
                            <Search
                                size={15}
                                aria-hidden="true"
                                className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-brand-green transition-colors pointer-events-none select-none"
                            />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari aksi, keterangan, IP, nama, NIK..."
                                aria-label="Cari log audit"
                                className={`w-full min-h-[38px] pl-9 pr-8 py-1.5 text-sm rounded-xl border border-slate-200/95 hover:border-slate-300 bg-white placeholder:text-slate-400 focus:border-brand-green outline-none transition-all ${fokusRing}`}
                            />
                            {search && (
                                <button
                                    type="button"
                                    onClick={() => setSearch('')}
                                    aria-label="Bersihkan pencarian"
                                    className="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 p-0.5 rounded"
                                >
                                    <X size={14} />
                                </button>
                            )}
                        </div>
                    </div>

                    {/* Modul */}
                    <div className="xl:col-span-3">
                        <select
                            id="audit-kategori-select"
                            aria-label="Filter modul"
                            value={kategori}
                            onChange={(e) => {
                                const val = e.target.value;
                                setKategori(val);
                                terapkanFilter({ kategori: val });
                            }}
                            className={`w-full min-h-[38px] px-3 py-1.5 text-sm rounded-xl border border-slate-200/95 hover:border-slate-300 bg-white text-slate-700 focus:border-brand-green outline-none ${fokusRing}`}
                        >
                            <option value="">Semua Modul</option>
                            {Object.entries(daftarKategoriAudit).map(([k, label]) => (
                                <option key={k} value={k}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </div>

                    {/* Searchable Aktor Popover */}
                    <div className="xl:col-span-3 relative" ref={aktorRef}>
                        <button
                            type="button"
                            onClick={() => {
                                setAktorOpen((v) => !v);
                                setPeriodeOpen(false);
                            }}
                            aria-expanded={aktorOpen}
                            className={`w-full min-h-[38px] px-3 py-1.5 text-sm rounded-xl border bg-white flex items-center justify-between gap-2 text-left transition-colors ${
                                userId
                                    ? 'border-brand-navy/35 text-brand-navy font-semibold bg-slate-50/70'
                                    : 'border-slate-200/95 hover:border-slate-300 text-slate-700'
                            } ${fokusRing}`}
                        >
                            <span className="flex items-center gap-2 min-w-0">
                                <UserCheck size={14} className={userId ? 'text-brand-navy shrink-0' : 'text-slate-400 shrink-0'} />
                                <span className="truncate">{aktorAktifLabel}</span>
                            </span>
                            <ChevronDown size={14} className="text-slate-400 shrink-0" />
                        </button>

                        {aktorOpen && (
                            <div className="absolute left-0 right-0 mt-1.5 z-30 rounded-xl border border-slate-200 bg-white shadow-xl p-2 space-y-1.5">
                                <div className="relative">
                                    <Search size={13} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none" />
                                    <input
                                        type="text"
                                        value={aktorCari}
                                        onChange={(e) => setAktorCari(e.target.value)}
                                        placeholder="Cari nama / NIK..."
                                        autoFocus
                                        className="w-full pl-8 pr-2.5 py-1.5 text-xs rounded-lg border border-slate-200 focus:border-brand-green outline-none"
                                    />
                                </div>
                                <div className="max-h-56 overflow-y-auto divide-y divide-slate-50 text-xs">
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setUserId('');
                                            setAktorOpen(false);
                                            setAktorCari('');
                                            terapkanFilter({ user_id: '' });
                                        }}
                                        className={`w-full px-2.5 py-2 rounded-lg flex items-center justify-between text-left hover:bg-slate-50 ${
                                            userId === '' ? 'bg-slate-100/80 font-bold text-brand-navy' : 'text-slate-700'
                                        }`}
                                    >
                                        <span>Semua Aktor</span>
                                        {userId === '' && <Check size={13} className="text-brand-green-dark" />}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setUserId('system');
                                            setAktorOpen(false);
                                            setAktorCari('');
                                            terapkanFilter({ user_id: 'system' });
                                        }}
                                        className={`w-full px-2.5 py-2 rounded-lg flex items-center justify-between text-left hover:bg-slate-50 ${
                                            userId === 'system' ? 'bg-slate-100/80 font-bold text-brand-navy' : 'text-slate-700'
                                        }`}
                                    >
                                        <span>Sistem Otomatis (Tanpa User)</span>
                                        {userId === 'system' && <Check size={13} className="text-brand-green-dark" />}
                                    </button>
                                    {daftarAktorTersaring.map((u) => {
                                        const active = String(userId) === String(u.id);
                                        return (
                                            <button
                                                key={u.id}
                                                type="button"
                                                onClick={() => {
                                                    const val = String(u.id);
                                                    setUserId(val);
                                                    setAktorOpen(false);
                                                    setAktorCari('');
                                                    terapkanFilter({ user_id: val });
                                                }}
                                                className={`w-full px-2.5 py-1.5 rounded-lg flex items-center justify-between gap-2 text-left hover:bg-slate-50 ${
                                                    active ? 'bg-slate-100/80 font-bold text-brand-navy' : 'text-slate-700'
                                                }`}
                                            >
                                                <span className="min-w-0 truncate">
                                                    {u.name}
                                                    {u.no_karyawan && (
                                                        <span className="ml-1.5 text-[10px] font-mono text-slate-400">
                                                            {u.no_karyawan}
                                                        </span>
                                                    )}
                                                </span>
                                                {active && <Check size={13} className="text-brand-green-dark shrink-0" />}
                                            </button>
                                        );
                                    })}
                                    {daftarAktorTersaring.length === 0 && (
                                        <p className="px-2.5 py-3 text-center text-slate-400">Aktor tidak ditemukan</p>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* Popover Periode */}
                    <div className="xl:col-span-2 relative" ref={periodeRef}>
                        <button
                            type="button"
                            onClick={() => {
                                setPeriodeOpen((v) => !v);
                                setAktorOpen(false);
                            }}
                            aria-expanded={periodeOpen}
                            className={`w-full min-h-[38px] px-3 py-1.5 text-sm rounded-xl border bg-white flex items-center justify-between gap-1.5 text-left transition-colors ${
                                dateFrom || dateTo
                                    ? 'border-brand-navy/35 text-brand-navy font-semibold bg-slate-50/70'
                                    : 'border-slate-200/95 hover:border-slate-300 text-slate-700'
                            } ${fokusRing}`}
                        >
                            <span className="flex items-center gap-1.5 min-w-0">
                                <Calendar size={14} className={dateFrom || dateTo ? 'text-brand-navy shrink-0' : 'text-slate-400 shrink-0'} />
                                <span className="truncate text-xs sm:text-sm">{periodeLabel}</span>
                            </span>
                            <ChevronDown size={14} className="text-slate-400 shrink-0" />
                        </button>

                        {periodeOpen && (
                            <div className="absolute right-0 mt-1.5 z-30 w-72 sm:w-80 rounded-xl border border-slate-200 bg-white shadow-xl p-3 space-y-3">
                                <div>
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                                        Pintasan Periode
                                    </p>
                                    <div className="grid grid-cols-2 gap-1.5">
                                        {[
                                            ['hari-ini', 'Hari Ini'],
                                            ['7-hari', '7 Hari Terakhir'],
                                            ['30-hari', '30 Hari Terakhir'],
                                            ['bulan-ini', 'Bulan Ini'],
                                        ].map(([kode, label]) => (
                                            <button
                                                key={kode}
                                                type="button"
                                                onClick={() => pilihPresetPeriode(kode)}
                                                className="px-2.5 py-1.5 rounded-lg border border-slate-200 text-xs font-semibold text-slate-700 hover:border-brand-navy/30 hover:bg-slate-50 text-left"
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                </div>

                                <div className="pt-2 border-t border-slate-100 space-y-2">
                                    <p className="text-[11px] font-bold uppercase tracking-wider text-slate-500">
                                        Rentang Kustom
                                    </p>
                                    <div className="grid grid-cols-2 gap-2">
                                        <div>
                                            <label htmlFor="audit-date-from" className="block text-[11px] text-slate-500 mb-0.5">
                                                Dari
                                            </label>
                                            <input
                                                id="audit-date-from"
                                                type="date"
                                                value={draftFrom}
                                                onChange={(e) => setDraftFrom(e.target.value)}
                                                className="w-full px-2 py-1.5 text-xs rounded-lg border border-slate-200 focus:border-brand-green outline-none"
                                            />
                                        </div>
                                        <div>
                                            <label htmlFor="audit-date-to" className="block text-[11px] text-slate-500 mb-0.5">
                                                Sampai
                                            </label>
                                            <input
                                                id="audit-date-to"
                                                type="date"
                                                value={draftTo}
                                                onChange={(e) => setDraftTo(e.target.value)}
                                                className="w-full px-2 py-1.5 text-xs rounded-lg border border-slate-200 focus:border-brand-green outline-none"
                                            />
                                        </div>
                                    </div>
                                    <div className="flex items-center justify-between pt-1">
                                        <button
                                            type="button"
                                            onClick={resetPeriode}
                                            className="text-xs font-semibold text-slate-500 hover:text-rose-600"
                                        >
                                            Reset Periode
                                        </button>
                                        <Button type="button" size="sm" onClick={terapkanPeriodeKustom}>
                                            Terapkan
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        )}
                    </div>
                </div>

                {/* Baris 2: Segmented Tingkat + Toggle Migrasi + Baris/Hal + Export Excel */}
                <div className="flex flex-wrap items-center justify-between gap-2.5 pt-2.5 border-t border-slate-100">
                    <div className="flex flex-wrap items-center gap-2">
                        {/* Segmented Tingkat */}
                        <div className="inline-flex rounded-xl bg-slate-100/80 p-0.5 border border-slate-200/70">
                            {[
                                ['', 'Semua'],
                                ['kritis', 'Kritis'],
                                ['peringatan', 'Peringatan'],
                            ].map(([val, label]) => {
                                const aktif = tingkat === val;
                                return (
                                    <button
                                        key={label}
                                        type="button"
                                        onClick={() => {
                                            setTingkat(val);
                                            terapkanFilter({ tingkat: val });
                                        }}
                                        className={`px-2.5 py-1 text-xs font-semibold rounded-lg transition-all ${
                                            aktif
                                                ? 'bg-white text-brand-navy shadow-2xs'
                                                : 'text-slate-600 hover:text-slate-900'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                );
                            })}
                        </div>

                        {/* Toggle Log Migrasi */}
                        <button
                            type="button"
                            aria-pressed={sertakanMigrasi}
                            onClick={() => {
                                const next = !sertakanMigrasi;
                                setSertakanMigrasi(next);
                                terapkanFilter({ sertakan_migrasi: next });
                            }}
                            className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl border text-xs font-semibold transition-all ${fokusRing} ${
                                sertakanMigrasi
                                    ? 'bg-[#0F1E36] border-[#0F1E36] text-white shadow-2xs'
                                    : 'bg-white border-slate-200/90 text-slate-600 hover:border-slate-300 hover:text-brand-navy'
                            }`}
                            title="Secara default data migrasi awal disembunyikan agar fokus pada aktivitas operasional"
                        >
                            <Database size={13} />
                            <span>Log Migrasi</span>
                            {statAudit?.total_migrasi > 0 && (
                                <span
                                    className={`px-1.5 py-0.5 rounded-md text-[10px] font-bold tabular-nums leading-none ${
                                        sertakanMigrasi ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-600'
                                    }`}
                                >
                                    {Number(statAudit.total_migrasi).toLocaleString('id-ID')}
                                </span>
                            )}
                        </button>

                        {adaFilter && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={reset}
                                className="text-slate-500 hover:text-rose-600"
                            >
                                <RotateCcw size={13} className="mr-1" />
                                Reset
                            </Button>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <select
                            aria-label="Baris per halaman"
                            value={perPage}
                            onChange={(e) => {
                                const next = Number(e.target.value);
                                setPerPage(next);
                                terapkanFilter({ per_page: next });
                            }}
                            className={`min-h-[34px] px-2.5 py-1 text-xs font-semibold rounded-xl border border-slate-200/95 bg-white text-slate-600 hover:border-slate-300 outline-none ${fokusRing}`}
                        >
                            <option value={20}>20 / hal</option>
                            <option value={50}>50 / hal</option>
                            <option value={100}>100 / hal</option>
                        </select>

                        <button
                            type="button"
                            disabled={exporting}
                            onClick={exportExcel}
                            className={`inline-flex items-center gap-2 min-h-[34px] px-3 py-1.5 rounded-xl border border-emerald-200/90 bg-white hover:bg-emerald-50/70 text-xs font-semibold text-emerald-800 shadow-2xs transition-all disabled:opacity-60 ${fokusRing}`}
                        >
                            {exporting ? (
                                <Loader2 size={15} className="animate-spin text-emerald-700" />
                            ) : (
                                <ExcelIcon size={16} />
                            )}
                            <span>{exporting ? 'Menyiapkan Excel...' : 'Export Excel'}</span>
                        </button>
                    </div>
                </div>

                {exportError && (
                    <p role="alert" className="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                        {exportError}
                    </p>
                )}
            </div>

            {/* 3. Pure White Editorial Table & Compact Mobile List */}
            {!auditLogs ? (
                <div className="rounded-2xl border border-slate-200/95 bg-white p-10 text-center text-sm text-slate-500">
                    Memuat log audit...
                </div>
            ) : auditLogs.data.length === 0 ? (
                <div className="rounded-2xl border border-dashed border-slate-200 bg-white py-14 px-4 text-center">
                    <Activity size={32} aria-hidden="true" className="mx-auto text-slate-300 mb-3" />
                    <p className="text-base font-semibold text-slate-700">Tidak ada log audit ditemukan</p>
                    <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                        {adaFilter
                            ? 'Coba ubah kata kunci, modul, periode, atau aktifkan toggle Log Migrasi di atas.'
                            : 'Belum ada aktivitas operasional tercatat di dalam sistem.'}
                    </p>
                </div>
            ) : (
                <div
                    className={`rounded-2xl border border-slate-200/95 ring-1 ring-slate-900/[0.04] bg-white shadow-[0_1px_3px_rgba(15,30,54,0.07),0_10px_26px_-10px_rgba(15,30,54,0.10)] overflow-hidden transition-opacity ${
                        loading ? 'opacity-60' : 'opacity-100'
                    }`}
                >
                    {/* Desktop Editorial Table */}
                    <div className="hidden md:block overflow-x-auto">
                        <table className="w-full text-left border-collapse">
                            <thead>
                                <tr className="bg-white border-b-[1.5px] border-[#0F1E36] text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                    <th className="py-3 px-4 w-[135px]">Waktu</th>
                                    <th className="py-3 px-4 w-[180px]">Aktor</th>
                                    <th className="py-3 px-4 w-[240px]">Aktivitas & Modul</th>
                                    <th className="py-3 px-4">Keterangan</th>
                                    <th className="py-3 px-4 w-[125px] text-right">IP / Asal</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 text-xs">
                                {auditLogs.data.map((log) => {
                                    const info = infoAksi(log.aksi, log);
                                    const punyaDiff = Boolean(log.has_diff ?? (log.data_lama || log.data_baru));

                                    return (
                                        <tr
                                            key={log.id}
                                            tabIndex={0}
                                            role="button"
                                            onClick={() => setSelectedLog(log)}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === ' ') {
                                                    e.preventDefault();
                                                    setSelectedLog(log);
                                                }
                                            }}
                                            className="group cursor-pointer hover:bg-[#F2FBF5] transition-colors focus-visible:outline-none focus-visible:bg-[#F2FBF5]"
                                        >
                                            {/* Waktu */}
                                            <td className="py-2.5 px-4 align-top whitespace-nowrap">
                                                <span className="block font-semibold text-slate-800">
                                                    {waktuRelatif(log.created_at_iso ?? log.created_at)}
                                                </span>
                                                <span className="block text-[11px] text-slate-500 tabular-nums mt-0.5">
                                                    {log.created_at_tanggal ?? log.created_at}{' '}
                                                    {log.created_at_jam ?? ''}
                                                </span>
                                            </td>

                                            {/* Aktor */}
                                            <td className="py-2.5 px-4 align-top">
                                                {log.user ? (
                                                    <div className="flex items-center gap-2 min-w-0">
                                                        <span className="w-6 h-6 rounded-full bg-brand-navy text-white text-[10px] font-bold flex items-center justify-center shrink-0">
                                                            {inisialNama(log.user.name)}
                                                        </span>
                                                        <div className="min-w-0">
                                                            <span className="block font-semibold text-slate-800 truncate max-w-[130px]">
                                                                {log.user.name}
                                                            </span>
                                                            {log.user.no_karyawan && (
                                                                <span className="block text-[10px] font-mono text-slate-500 truncate">
                                                                    {log.user.no_karyawan}
                                                                </span>
                                                            )}
                                                        </div>
                                                    </div>
                                                ) : (
                                                    <div className="flex items-center gap-2">
                                                        <span className="w-6 h-6 rounded-full bg-slate-200 text-slate-600 text-[9px] font-bold flex items-center justify-center shrink-0">
                                                            SYS
                                                        </span>
                                                        <span className="font-medium text-slate-600">Sistem</span>
                                                    </div>
                                                )}
                                            </td>

                                            {/* Aktivitas & Modul */}
                                            <td className="py-2.5 px-4 align-top">
                                                <div className="flex items-center gap-1.5">
                                                    <span
                                                        className={`w-2 h-2 rounded-full shrink-0 ${info.tingkatDot}`}
                                                        title={`Tingkat: ${info.tingkatLabel}`}
                                                    />
                                                    <span className="font-semibold text-slate-800 group-hover:text-brand-navy leading-snug">
                                                        {info.label}
                                                    </span>
                                                </div>
                                                <div className="mt-1 flex items-center gap-1.5 flex-wrap pl-3.5">
                                                    {info.kategoriLabel && (
                                                        <span className={`inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold leading-none ${info.kategoriStyle}`}>
                                                            {info.kategoriLabel}
                                                        </span>
                                                    )}
                                                    {info.tingkat !== 'normal' && (
                                                        <span className={`inline-flex items-center px-1.5 py-0.5 rounded border text-[10px] font-semibold leading-none ${info.tingkatBadge}`}>
                                                            {info.tingkatLabel}
                                                        </span>
                                                    )}
                                                </div>
                                            </td>

                                            {/* Keterangan */}
                                            <td className="py-2.5 px-4 align-top">
                                                <p className="text-slate-600 leading-snug line-clamp-2 max-w-md">
                                                    {log.keterangan || '—'}
                                                </p>
                                                {punyaDiff && (
                                                    <span className="inline-block mt-1 text-[10px] font-semibold text-brand-green-dark">
                                                        Lihat detail & diff ›
                                                    </span>
                                                )}
                                            </td>

                                            {/* IP */}
                                            <td className="py-2.5 px-4 align-top text-right whitespace-nowrap">
                                                {log.ip_address ? (
                                                    <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-mono bg-slate-100 text-slate-600">
                                                        <Globe size={11} className="text-slate-400" />
                                                        {log.ip_address}
                                                    </span>
                                                ) : (
                                                    <span className="text-[11px] text-slate-400 font-mono">Internal</span>
                                                )}
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>

                    {/* Mobile Compact List */}
                    <ul className="md:hidden divide-y divide-slate-100">
                        {auditLogs.data.map((log) => {
                            const info = infoAksi(log.aksi, log);

                            return (
                                <li key={log.id}>
                                    <button
                                        type="button"
                                        onClick={() => setSelectedLog(log)}
                                        className="w-full text-left px-4 py-3 hover:bg-[#F2FBF5] transition-colors space-y-1.5"
                                    >
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="flex items-center gap-2 min-w-0">
                                                <span className={`w-2 h-2 rounded-full shrink-0 ${info.tingkatDot}`} />
                                                <span className="text-sm font-bold text-slate-800 truncate">{info.label}</span>
                                            </div>
                                            <span className="text-[11px] text-slate-500 whitespace-nowrap shrink-0">
                                                {waktuRelatif(log.created_at_iso ?? log.created_at)}
                                            </span>
                                        </div>

                                        <p className="text-xs text-slate-600 line-clamp-2 leading-relaxed">
                                            {log.keterangan || '—'}
                                        </p>

                                        <div className="flex items-center justify-between gap-2 pt-0.5 text-[11px] text-slate-500">
                                            <div className="flex items-center gap-1.5 min-w-0">
                                                {info.kategoriLabel && (
                                                    <span className={`px-1.5 py-0.5 rounded text-[10px] font-semibold ${info.kategoriStyle}`}>
                                                        {info.kategoriLabel}
                                                    </span>
                                                )}
                                                <span className="truncate font-medium text-slate-700">
                                                    {log.user?.name ?? 'Sistem'}
                                                </span>
                                            </div>
                                            <span className="font-mono text-[10px] text-slate-500 shrink-0">
                                                {log.ip_address ?? 'Internal'}
                                            </span>
                                        </div>
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}

            {/* 4. Pagination Footer */}
            {auditLogs && (
                <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                    <p className="text-xs text-slate-500">
                        {auditLogs.total > 0
                            ? `Menampilkan ${auditLogs.from}–${auditLogs.to} dari ${Number(auditLogs.total).toLocaleString('id-ID')} log`
                            : '0 log'}
                    </p>
                    {auditLogs.last_page > 1 && (
                        <div className="flex items-center gap-1 flex-wrap">
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={!auditLogs.prev_page_url}
                                onClick={() => gantiHalaman(auditLogs.prev_page_url)}
                                aria-label="Halaman sebelumnya"
                            >
                                <ChevronLeft size={16} />
                                Sebelumnya
                            </Button>
                            {auditLinks.map((link, i) => (
                                link.label === '…' || link.label === '...' ? (
                                    <span key={`dots-${i}`} className="px-1 text-sm text-slate-400">…</span>
                                ) : (
                                    <button
                                        key={`page-${i}`}
                                        type="button"
                                        onClick={() => link.url && gantiHalaman(link.url)}
                                        disabled={!link.url}
                                        aria-current={link.active ? 'page' : undefined}
                                        className={`min-w-8 h-8 px-2 text-xs font-semibold rounded-lg transition-all ${fokusRing} ${
                                            link.active
                                                ? 'bg-brand-navy text-white shadow-2xs'
                                                : 'text-slate-600 hover:bg-brand-green-light/60 hover:text-brand-navy'
                                        }`}
                                    >
                                        {link.label}
                                    </button>
                                )
                            ))}
                            <Button
                                variant="ghost"
                                size="sm"
                                disabled={!auditLogs.next_page_url}
                                onClick={() => gantiHalaman(auditLogs.next_page_url)}
                                aria-label="Halaman berikutnya"
                            >
                                Berikutnya
                                <ChevronRight size={16} />
                            </Button>
                        </div>
                    )}
                </div>
            )}

            {/* 5. Forensic Slide-Over Detail Drawer */}
            <AuditDetailDrawer log={selectedLog} onClose={() => setSelectedLog(null)} />
        </div>
    );
}
