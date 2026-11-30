import { router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowDown, ArrowUp, Calculator, Search } from 'lucide-react';
import { useEffect, useRef } from 'react';
import Card from '@/Components/ui/Card';
import Select from '@/Components/ui/Select';
import Pagination from '@/Components/ui/Pagination';
import useDebouncedValue from '@/Utils/useDebouncedValue';
import { formatRupiah } from '@/Utils/formatCurrency';
import { barisLive } from '@/Utils/shuLive';

const KOLOM_SORT = [
    { kunci: 'no', label: 'No', grup: null },
    { kunci: 'nama', label: 'Nama Anggota', grup: null },
    { kunci: 'simp_wajib', label: 'Simp Wajib', grup: 'Partisipasi Anggota' },
    { kunci: 'simp_pokok', label: 'Simp Pokok', grup: 'Partisipasi Anggota' },
    { kunci: 'modal', label: 'Modal (SP + SW)', grup: 'Partisipasi Anggota' },
    { kunci: 'transaksi', label: 'Transaksi', grup: 'Partisipasi Anggota' },
    { kunci: 'shu_modal', label: 'Atas Modal', grup: 'SHU Anggota', live: true },
    { kunci: 'shu_transaksi', label: 'Atas Transaksi', grup: 'SHU Anggota', live: true },
    { kunci: 'shu_bruto', label: 'Jumlah SHU', grup: null, live: true },
    { kunci: 'shu_bersih', label: 'SHU Diserahkan', grup: null, live: true },
];

/**
 * Tabel distribusi mirror sheet Excel (Simp Wajib/Pokok/Modal/Transaksi/G/H/I/J).
 * Baris yang tampil ikut preview live saat persen diubah (belum tersimpan).
 */
export default function DistribusiTable({ periode, detail, sums = {}, filters = {}, live, isPreview, bisaBayar = false, onBayar, onKeKomponen, ringkasan, preview }) {
    const [cari, setCari] = useState(filters.cari ?? '');
    const cariDebounced = useDebouncedValue(cari);
    const pertama = useRef(true);

    useEffect(() => {
        if (pertama.current) {
            pertama.current = false;
            return;
        }
        if ((cariDebounced ?? '') !== (filters.cari ?? '')) {
            muat({ cari: cariDebounced ?? '' });
        }
    }, [cariDebounced]);

    function muat(overrides = {}) {
        router.get(
            route('shu.show', periode.id),
            { cari, bayar: filters.bayar, sort: filters.sort, arah: filters.arah, tab: 'distribusi', ...overrides },
            { preserveState: true, replace: true }
        );
    }

    function klikSort(kunci) {
        const arahBaru = filters.sort === kunci && (filters.arah ?? 'desc') === 'desc' ? 'asc' : 'desc';
        muat({ sort: kunci, arah: arahBaru });
    }

    function IkonSort({ kunci }) {
        const aktif = (filters.sort ?? 'no') === kunci;
        if (!aktif) return null;
        return (filters.arah ?? (kunci === 'no' || kunci === 'nama' ? 'asc' : 'desc')) === 'desc'
            ? <ArrowDown size={12} className="inline ml-1" aria-hidden="true" />
            : <ArrowUp size={12} className="inline ml-1" aria-hidden="true" />;
    }

    function thClass(kunci) {
        if (kunci === 'nama') return 'px-4 py-2.5 whitespace-nowrap';
        if (kunci === 'no') return 'px-4 py-2.5 w-12 whitespace-nowrap';
        return 'px-4 py-2.5 text-right whitespace-nowrap';
    }

    return (
        <Card padding="none" className="overflow-hidden">
            {/* Rekapitulasi Distribusi SHU Anggota (Format Excel Baris 247-248) */}
            {(detail.data.length > 0 || (ringkasan?.anggota ?? 0) > 0) && (
                <div className="p-4 border-b border-slate-200/75 bg-gradient-to-r from-brand-navy/[0.04] via-white to-brand-green-light/25">
                    <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <p className="text-xs font-bold uppercase tracking-wider text-slate-500">
                            Rekapitulasi Distribusi SHU Anggota (Format Excel)
                        </p>
                        <p className="text-xs text-slate-400">
                            Rujukan sheet Distribusi SHU baris 247–248
                        </p>
                    </div>
                    <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 text-xs">
                        <div className="p-3 rounded-xl bg-white border border-slate-200 shadow-xs">
                            <p className="text-slate-400 font-medium">Jumlah Transaksi tahun {periode.tahun_buku}</p>
                            <p className="text-base font-bold text-slate-800 tabular-nums mt-1">
                                {formatRupiah(sums.transaksi ?? ringkasan?.total_transaksi ?? 0)}
                            </p>
                            <span className="text-[10px] text-slate-400 block mt-0.5">sel F248</span>
                        </div>
                        <div className="p-3 rounded-xl bg-white border border-slate-200 shadow-xs">
                            <p className="text-slate-400 font-medium">Jumlah Dana Modal Dibagi</p>
                            <p className="text-base font-bold text-slate-800 tabular-nums mt-1">
                                {formatRupiah(preview?.komponen?.jasa_simpanan ?? ringkasan?.komponen?.jasa_simpanan ?? 0)}
                            </p>
                            <span className="text-[10px] text-slate-400 block mt-0.5">sel G248</span>
                        </div>
                        <div className="p-3 rounded-xl bg-white border border-slate-200 shadow-xs">
                            <p className="text-slate-400 font-medium">Jumlah Dana Transaksi Dibagi</p>
                            <p className="text-base font-bold text-slate-800 tabular-nums mt-1">
                                {formatRupiah(preview?.komponen?.jasa_transaksi ?? ringkasan?.komponen?.jasa_transaksi ?? 0)}
                            </p>
                            <span className="text-[10px] text-slate-400 block mt-0.5">sel H248</span>
                        </div>
                        <div className="p-3 rounded-xl bg-white border border-slate-200 shadow-xs">
                            <p className="text-slate-400 font-medium">Jumlah Dana yang di bagi</p>
                            <p className="text-base font-bold text-brand-green-dark tabular-nums mt-1">
                                {formatRupiah((sums.bruto ?? ringkasan?.total_bruto) || (preview?.pool_anggota ?? ringkasan?.pool_anggota) || 0)}
                            </p>
                            <span className="text-[10px] text-slate-400 block mt-0.5">sel I248</span>
                        </div>
                        <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-200 shadow-xs col-span-2 sm:col-span-1">
                            <p className="text-emerald-800 font-semibold">Sisa dana yg tidak di bagi</p>
                            <p className="text-base font-bold text-emerald-700 tabular-nums mt-1">
                                {formatRupiah(ringkasan?.sisa_dana?.anggota ?? ((sums.bruto ?? 0) - (sums.bersih ?? 0)))}
                            </p>
                            <span className="text-[10px] text-emerald-600 block mt-0.5">sel J248 (FLOOR 1.000)</span>
                        </div>
                    </div>
                </div>
            )}

            <div className="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-slate-100">
                <div className="relative flex-1 min-w-[180px] group">
                    <Search size={16} className="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 group-focus-within:text-brand-green transition-colors pointer-events-none select-none" aria-hidden="true" />
                    <input
                        value={cari}
                        onChange={(e) => setCari(e.target.value)}
                        placeholder="Cari nama / no karyawan..."
                        aria-label="Cari anggota"
                        className="w-full rounded-xl border border-slate-200/95 hover:border-slate-300 bg-white pl-10 pr-3 py-2 text-sm shadow-[0_1px_2px_rgba(15,23,42,0.03)] focus:border-brand-green focus:outline-none focus:ring-[3px] focus:ring-brand-green/15 transition-all"
                    />
                </div>
                <Select
                    value={filters.bayar ?? ''}
                    onChange={(e) => muat({ bayar: e.target.value })}
                    aria-label="Filter status bayar"
                >
                    <option value="">Semua status</option>
                    <option value="belum">Belum dibayar</option>
                    <option value="sudah">Sudah dibayar</option>
                </Select>
                {isPreview && (
                    <span className="text-xs font-bold px-2 py-1 rounded-full bg-amber-100 text-amber-700">
                        Kolom SHU = preview live
                    </span>
                )}
            </div>

            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead>
                        <tr className="text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/70 bg-[#F8FAFC]">
                            <th colSpan={2} className="py-2" />
                            <th colSpan={4} className="py-2 border-x border-slate-200/70">Partisipasi Anggota</th>
                            <th colSpan={2} className="py-2 border-x border-slate-200/70">SHU Anggota</th>
                            <th colSpan={bisaBayar ? 4 : 3} className="py-2" />
                        </tr>
                        <tr className="text-left text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b border-slate-200/80 bg-[#F8FAFC]">
                            {KOLOM_SORT.map((k) => (
                                <th key={k.kunci} className={thClass(k.kunci)}>
                                    <button
                                        type="button"
                                        onClick={() => klikSort(k.kunci)}
                                        className="uppercase tracking-wider hover:text-slate-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green/40 rounded"
                                        aria-label={`Urut ${k.label}`}
                                    >
                                        {k.label}
                                        <IkonSort kunci={k.kunci} />
                                    </button>
                                </th>
                            ))}
                            <th className="px-4 py-2.5 whitespace-nowrap">Status</th>
                            {bisaBayar && <th className="px-4 py-2.5 whitespace-nowrap"><span className="sr-only">Aksi</span></th>}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 bg-white">
                        {detail.data.map((d) => {
                            const liveRow = live
                                ? barisLive(d.modal, d.transaksi, live.totalModal, live.totalTransaksi, live.poolSimpanan, live.poolTransaksi)
                                : null;
                            const atasModal = liveRow ? liveRow.shuModal : d.shu_modal;
                            const atasTransaksi = liveRow ? liveRow.shuTransaksi : d.shu_transaksi;
                            const bruto = liveRow ? liveRow.bruto : d.shu_bruto;
                            const bersih = liveRow ? liveRow.bersih : d.shu_bersih;
                            const beda = liveRow && Math.abs(bersih - d.shu_bersih) >= 1;
                            const angkaLive = `px-4 py-2.5 text-right tabular-nums privacy-blur${beda ? ' text-amber-700' : ''}`;
                            return (
                                <tr key={d.id} className="hover:bg-[#F2FBF5] transition-colors">
                                    <td className="px-4 py-2.5 tabular-nums text-slate-500">{d.no}</td>
                                    <td className="px-4 py-2.5">
                                        <p className="font-semibold text-slate-800">{d.nama}</p>
                                        <p className="text-xs text-slate-400">{d.no_karyawan} • {d.cabang}</p>
                                    </td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-500 privacy-blur">{formatRupiah(d.simp_wajib)}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums text-slate-500 privacy-blur">{formatRupiah(d.simp_pokok)}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(d.modal)}</td>
                                    <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(d.transaksi)}</td>
                                    <td className={angkaLive}>{formatRupiah(atasModal)}</td>
                                    <td className={angkaLive}>{formatRupiah(atasTransaksi)}</td>
                                    <td className={angkaLive}>{formatRupiah(bruto)}</td>
                                    <td className={`${angkaLive} font-bold`}>{formatRupiah(bersih)}</td>
                                    <td className="px-4 py-2.5">
                                        {d.status_bayar === 'sudah' ? (
                                            <span className={`inline-flex items-center text-xs font-bold px-2.5 py-0.5 rounded-full border shadow-2xs ${
                                                d.metode_penyaluran === 'tabungan'
                                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80'
                                                    : 'bg-brand-green-light text-brand-green-dark border-emerald-200/80'
                                            }`}>
                                                {d.metode_penyaluran === 'tabungan'
                                                    ? `Ditabungkan ${d.tanggal_penyaluran ?? ''}`
                                                    : `Dicairkan${d.kode_batch ? ` (${d.kode_batch})` : ` ${d.dibayar_pada ?? ''}`}`}
                                            </span>
                                        ) : d.pilihan_anggota === 'cairkan' ? (
                                            <span className="inline-flex items-center text-xs font-bold px-2.5 py-0.5 rounded-full border bg-sky-50 text-sky-700 border-sky-200/80">
                                                Siap Dicairkan{d.pilihan_otomatis ? ' (Otomatis)' : ''}
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center text-xs font-bold px-2.5 py-0.5 rounded-full border bg-slate-50 text-slate-600 border-slate-200/80">
                                                Belum Memilih
                                            </span>
                                        )}
                                    </td>
                                    {bisaBayar && (
                                        <td className="px-4 py-2.5 text-right">
                                            {d.status_bayar !== 'sudah' && (
                                                <button
                                                    type="button"
                                                    onClick={() => onBayar?.(d.id)}
                                                    className="text-sm font-semibold text-brand-green-dark hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green/40 rounded px-1"
                                                >
                                                    Bayar
                                                </button>
                                            )}
                                        </td>
                                    )}
                                </tr>
                            );
                        })}
                    </tbody>
                    <tfoot>
                        <tr className="border-t-2 border-slate-200/90 bg-[#F7F9FC] font-bold text-slate-800">
                            <td colSpan={2} className="px-4 py-2.5">Total{detail.total > detail.data.length ? ` (${detail.total} anggota)` : ''}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.wajib ?? 0)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.pokok ?? 0)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.modal ?? 0)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.transaksi ?? 0)}</td>
                            <td colSpan={2} />
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.bruto ?? 0)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums privacy-blur">{formatRupiah(sums.bersih ?? 0)}</td>
                            <td colSpan={bisaBayar ? 2 : 1} />
                        </tr>
                    </tfoot>
                </table>
                {detail.data.length === 0 && (
                    <div className="px-4 py-10 text-center">
                        <p className="text-sm font-semibold text-slate-700">Belum ada rincian anggota</p>
                        <p className="text-sm text-slate-400 mt-1 mb-3">
                            Rincian dihitung dari simpanan & pinjaman cair. Klik tombol di bawah untuk menghitung sekarang.
                        </p>
                        <button
                            type="button"
                            onClick={onKeKomponen}
                            className="inline-flex items-center gap-1.5 rounded-full bg-brand-navy px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green/40"
                        >
                            <Calculator size={16} aria-hidden="true" />
                            Hitung di Tab Komponen
                        </button>
                    </div>
                )}
            </div>

            <div className="px-4 py-3">
                <Pagination links={detail.links} />
            </div>
        </Card>
    );
}
