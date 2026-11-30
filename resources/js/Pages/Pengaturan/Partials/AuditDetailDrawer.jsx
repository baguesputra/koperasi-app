import { useEffect, useMemo, useState } from 'react';
import {
    Activity,
    Check,
    ChevronDown,
    ChevronUp,
    Copy,
    GitCompareArrows,
    Monitor,
    Shield,
} from 'lucide-react';
import Drawer from '@/Components/ui/Drawer';
import Button from '@/Components/ui/Button';
import {
    DrawerBody,
    DrawerField,
    DrawerFieldGrid,
    DrawerFooter,
    DrawerSection,
} from '@/Components/ui/DrawerSection';
import {
    formatFieldLabel,
    formatNilaiAudit,
    infoAksi,
    parseUserAgent,
    waktuRelatif,
} from '@/Utils/auditActions';

export default function AuditDetailDrawer({ log, onClose }) {
    const [modeDiff, setModeDiff] = useState('rapi');
    const [tampilSemuaField, setTampilSemuaField] = useState(false);
    const [tampilRawUa, setTampilRawUa] = useState(false);
    const [tersalin, setTersalin] = useState('');

    useEffect(() => {
        setModeDiff('rapi');
        setTampilSemuaField(false);
        setTampilRawUa(false);
        setTersalin('');
    }, [log?.id]);

    const info = useMemo(() => (log ? infoAksi(log.aksi, log) : null), [log]);
    const parsedUa = useMemo(() => parseUserAgent(log?.user_agent), [log?.user_agent]);

    const diffStats = useMemo(() => {
        if (!log) return { keys: [], berubah: [], sama: [], punyaLama: false, punyaBaru: false };

        const dataLama = log.data_lama ?? {};
        const dataBaru = log.data_baru ?? {};
        const punyaLama = Object.keys(dataLama).length > 0;
        const punyaBaru = Object.keys(dataBaru).length > 0;
        const keys = [...new Set([...Object.keys(dataLama), ...Object.keys(dataBaru)])];

        const berubah = [];
        const sama = [];

        keys.forEach((k) => {
            const vLama = dataLama[k];
            const vBaru = dataBaru[k];
            const isDiff = JSON.stringify(vLama) !== JSON.stringify(vBaru);
            if (isDiff || !(punyaLama && punyaBaru)) {
                berubah.push({ key: k, lama: vLama, baru: vBaru, isDiff });
            } else {
                sama.push({ key: k, lama: vLama, baru: vBaru, isDiff: false });
            }
        });

        return { keys, berubah, sama, punyaLama, punyaBaru };
    }, [log]);

    async function salinTeks(jenis, teks) {
        try {
            await navigator.clipboard.writeText(teks);
            setTersalin(jenis);
            window.setTimeout(() => setTersalin(''), 2000);
        } catch {
            // Clipboard fallback tidak wajib jika browser membatasi
        }
    }

    function handleSalinRingkasan() {
        if (!log || !info) return;
        const aktor = log.user ? `${log.user.name} (${log.user.no_karyawan || 'ID#' + log.user.id})` : 'Sistem Otomatis';
        const teks = [
            `Audit Log #${log.id}`,
            `Waktu: ${log.created_at} WITA`,
            `Tingkat: ${info.tingkatLabel}`,
            `Modul: ${info.kategoriLabel ?? '-'}`,
            `Aksi: ${info.label} (${log.aksi})`,
            `Aktor: ${aktor}`,
            `IP Address: ${log.ip_address || 'Internal / CLI'}`,
            `Perangkat: ${parsedUa.ringkas}`,
            `Keterangan: ${log.keterangan}`,
        ].join('\n');

        salinTeks('ringkasan', teks);
    }

    function handleSalinJson() {
        if (!log) return;
        const payload = JSON.stringify(
            {
                data_lama: log.data_lama ?? null,
                data_baru: log.data_baru ?? null,
            },
            null,
            2
        );
        salinTeks('json', payload);
    }

    const rowsTampil = tampilSemuaField ? [...diffStats.berubah, ...diffStats.sama] : diffStats.berubah;

    return (
        <Drawer
            show={Boolean(log)}
            onClose={onClose}
            layout="split"
            maxWidth="2xl"
            title={info?.label ?? 'Detail Audit Log'}
            description={log ? `Log #${log.id} • ${log.created_at} WITA` : ''}
            badge={
                info && (
                    <span className={`inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border ${info.tingkatBadge}`}>
                        <span className={`w-1.5 h-1.5 rounded-full ${info.tingkatDot}`} />
                        {info.tingkatLabel}
                    </span>
                )
            }
        >
            {log && info && (
                <>
                    <DrawerBody>
                        {/* 1. Ringkasan Aktivitas */}
                        <DrawerSection title="Aktivitas & Keterangan" icon={Activity}>
                            <DrawerFieldGrid cols={2}>
                                <DrawerField label="Modul" value={info.kategoriLabel ?? 'Umum'} />
                                <DrawerField label="Kode Aksi" value={log.aksi} mono />
                                <DrawerField
                                    label="Waktu Kejadian"
                                    value={`${log.created_at} WITA`}
                                    sub={waktuRelatif(log.created_at_iso ?? log.created_at)}
                                />
                                <DrawerField
                                    label="Perubahan Data"
                                    value={log.has_diff ? `${diffStats.berubah.length} field terekam` : 'Tidak ada diff'}
                                />
                            </DrawerFieldGrid>

                            <div className="mt-3.5 pt-3 border-t border-slate-100">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-500 mb-1.5">
                                    Keterangan Lengkap
                                </p>
                                <div className="rounded-xl border border-slate-200/80 bg-slate-50/60 px-3.5 py-2.5 text-sm text-slate-700 leading-relaxed whitespace-pre-wrap break-words">
                                    {log.keterangan || '—'}
                                </div>
                            </div>
                        </DrawerSection>

                        {/* 2. Aktor & Forensik Perangkat */}
                        <DrawerSection title="Aktor & Forensik Perangkat" icon={Shield}>
                            <DrawerFieldGrid cols={2}>
                                <DrawerField
                                    label="Aktor"
                                    value={log.user?.name ?? 'Sistem Otomatis'}
                                    sub={log.user?.no_karyawan ? `No. Karyawan: ${log.user.no_karyawan}` : 'Proses sistem / scheduler'}
                                />
                                <DrawerField
                                    label="IP Address"
                                    value={log.ip_address ?? 'Internal / CLI'}
                                    mono
                                />
                                <DrawerField
                                    label="Perangkat & Browser"
                                    value={parsedUa.ringkas}
                                />
                                <DrawerField
                                    label="Sumber Eksekusi"
                                    value={log.ip_address ? 'HTTP Request' : 'Console / Scheduler'}
                                />
                            </DrawerFieldGrid>

                            {log.user_agent && (
                                <div className="mt-3 pt-2.5 border-t border-slate-100">
                                    <button
                                        type="button"
                                        onClick={() => setTampilRawUa((v) => !v)}
                                        className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-brand-navy transition-colors"
                                    >
                                        <Monitor size={13} />
                                        {tampilRawUa ? 'Sembunyikan User-Agent Mentah' : 'Lihat User-Agent Mentah'}
                                        {tampilRawUa ? <ChevronUp size={13} /> : <ChevronDown size={13} />}
                                    </button>
                                    {tampilRawUa && (
                                        <p className="mt-2 rounded-lg bg-slate-50 border border-slate-200/80 px-3 py-2 text-[11px] font-mono text-slate-600 break-all leading-relaxed">
                                            {log.user_agent}
                                        </p>
                                    )}
                                </div>
                            )}
                        </DrawerSection>

                        {/* 3. Perubahan Data (State Diff) */}
                        <DrawerSection
                            title="Perubahan Data"
                            icon={GitCompareArrows}
                            action={
                                log.has_diff && (
                                    <div className="inline-flex rounded-lg bg-slate-100 p-0.5 border border-slate-200/70">
                                        <button
                                            type="button"
                                            onClick={() => setModeDiff('rapi')}
                                            className={`px-2.5 py-1 text-[11px] font-semibold rounded-md transition-colors ${
                                                modeDiff === 'rapi' ? 'bg-white text-brand-navy shadow-2xs' : 'text-slate-500 hover:text-slate-800'
                                            }`}
                                        >
                                            Rapi
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setModeDiff('json')}
                                            className={`px-2.5 py-1 text-[11px] font-semibold rounded-md transition-colors ${
                                                modeDiff === 'json' ? 'bg-white text-brand-navy shadow-2xs' : 'text-slate-500 hover:text-slate-800'
                                            }`}
                                        >
                                            JSON
                                        </button>
                                    </div>
                                )
                            }
                        >
                            {!log.has_diff ? (
                                <p className="text-xs text-slate-500 py-1">
                                    Aktivitas ini tidak merekam perubahan field sebelum/sesudah.
                                </p>
                            ) : modeDiff === 'json' ? (
                                <div className="space-y-2.5">
                                    <div className="flex justify-end">
                                        <button
                                            type="button"
                                            onClick={handleSalinJson}
                                            className="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 hover:text-brand-navy px-2.5 py-1 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 transition-colors"
                                        >
                                            {tersalin === 'json' ? <Check size={13} className="text-brand-green-dark" /> : <Copy size={13} />}
                                            {tersalin === 'json' ? 'JSON Tersalin' : 'Salin JSON'}
                                        </button>
                                    </div>
                                    <div className="grid grid-cols-1 gap-2.5">
                                        <div>
                                            <p className="text-[11px] font-bold uppercase tracking-wider text-rose-700 mb-1">
                                                Data Sebelum
                                            </p>
                                            <pre className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-[11px] font-mono text-slate-700 overflow-x-auto max-h-60">
                                                {log.data_lama ? JSON.stringify(log.data_lama, null, 2) : '—'}
                                            </pre>
                                        </div>
                                        <div>
                                            <p className="text-[11px] font-bold uppercase tracking-wider text-brand-green-dark mb-1">
                                                Data Sesudah
                                            </p>
                                            <pre className="rounded-xl border border-slate-200 bg-slate-50 p-3 text-[11px] font-mono text-slate-700 overflow-x-auto max-h-60">
                                                {log.data_baru ? JSON.stringify(log.data_baru, null, 2) : '—'}
                                            </pre>
                                        </div>
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-2.5">
                                    <div className="overflow-x-auto rounded-xl border border-slate-200/80">
                                        <table className="w-full text-xs">
                                            <thead>
                                                <tr className="bg-white text-left text-[11px] font-bold uppercase tracking-wider text-slate-500 border-b-[1.5px] border-[#0F1E36]">
                                                    <th className="py-2 px-3 w-[32%]">Field</th>
                                                    <th className="py-2 px-3 w-[34%] text-rose-700">Sebelum</th>
                                                    <th className="py-2 px-3 w-[34%] text-brand-green-dark">Sesudah</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-slate-100 bg-white">
                                                {rowsTampil.length === 0 ? (
                                                    <tr>
                                                        <td colSpan={3} className="py-4 px-3 text-center text-slate-500">
                                                            Tidak ada perbedaan nilai antar field.
                                                        </td>
                                                    </tr>
                                                ) : (
                                                    rowsTampil.map((row) => (
                                                        <tr
                                                            key={row.key}
                                                            className={row.isDiff ? 'bg-amber-50/35 hover:bg-amber-50/60' : 'hover:bg-slate-50/70'}
                                                        >
                                                            <td className="py-2 px-3 align-top">
                                                                <span className="block font-semibold text-slate-700">
                                                                    {formatFieldLabel(row.key)}
                                                                </span>
                                                                <span className="block text-[10px] font-mono text-slate-400 break-all">
                                                                    {row.key}
                                                                </span>
                                                            </td>
                                                            <td className="py-2 px-3 align-top text-slate-600 break-words whitespace-pre-wrap bg-rose-50/20">
                                                                {formatNilaiAudit(row.key, row.lama)}
                                                            </td>
                                                            <td className="py-2 px-3 align-top text-slate-800 font-medium break-words whitespace-pre-wrap bg-emerald-50/20">
                                                                {formatNilaiAudit(row.key, row.baru)}
                                                            </td>
                                                        </tr>
                                                    ))
                                                )}
                                            </tbody>
                                        </table>
                                    </div>

                                    {diffStats.sama.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setTampilSemuaField((v) => !v)}
                                            className="inline-flex items-center gap-1 text-xs font-semibold text-slate-500 hover:text-brand-navy"
                                        >
                                            {tampilSemuaField
                                                ? `Sembunyikan ${diffStats.sama.length} field yang tidak berubah`
                                                : `Tampilkan ${diffStats.sama.length} field yang tidak berubah`}
                                        </button>
                                    )}
                                </div>
                            )}
                        </DrawerSection>
                    </DrawerBody>

                    <DrawerFooter>
                        <div className="flex items-center justify-between gap-3">
                            <Button
                                type="button"
                                variant="neutral"
                                size="sm"
                                onClick={handleSalinRingkasan}
                            >
                                {tersalin === 'ringkasan' ? (
                                    <>
                                        <Check size={14} className="mr-1.5 text-brand-green-dark" />
                                        Ringkasan Tersalin
                                    </>
                                ) : (
                                    <>
                                        <Copy size={14} className="mr-1.5" />
                                        Salin Ringkasan
                                    </>
                                )}
                            </Button>
                            <Button type="button" variant="secondary" size="sm" onClick={onClose}>
                                Tutup
                            </Button>
                        </div>
                    </DrawerFooter>
                </>
            )}
        </Drawer>
    );
}
