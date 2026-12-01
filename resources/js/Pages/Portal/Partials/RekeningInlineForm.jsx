import { useForm } from '@inertiajs/react';
import { Landmark, Star, X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import Button from '@/Components/ui/Button';
import FormField from '@/Components/ui/FormField';
import TextField from '@/Components/ui/TextField';

const BANK_POPULER = ['BCA', 'BRI', 'BNI', 'Mandiri', 'BSI', 'CIMB Niaga', 'BTN', 'Permata'];

export default function RekeningInlineForm({
    rekening = null,
    defaultAtasNama = '',
    totalRekening = 0,
    onCancel = () => {},
    onSuccess = () => {},
}) {
    const isEdit = Boolean(rekening);
    const bankInputRef = useRef(null);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        nama_bank: rekening?.nama_bank ?? '',
        no_rekening: rekening?.no_rekening ?? '',
        atas_nama: rekening?.atas_nama ?? defaultAtasNama ?? '',
        is_default: rekening ? Boolean(rekening.is_default) : totalRekening === 0,
    });

    useEffect(() => {
        clearErrors();
        if (rekening) {
            setData({
                nama_bank: rekening.nama_bank ?? '',
                no_rekening: rekening.no_rekening ?? '',
                atas_nama: rekening.atas_nama ?? '',
                is_default: Boolean(rekening.is_default),
            });
        } else {
            setData({
                nama_bank: '',
                no_rekening: '',
                atas_nama: defaultAtasNama ?? '',
                is_default: totalRekening === 0,
            });
        }

        const timer = window.setTimeout(() => {
            bankInputRef.current?.focus({ preventScroll: true });
        }, 120);

        return () => window.clearTimeout(timer);
    }, [rekening?.id, defaultAtasNama, totalRekening]);

    function handleSubmit(e) {
        e.preventDefault();

        if (isEdit) {
            put(route('portal.profil.rekening.update', rekening.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess(),
            });
            return;
        }

        post(route('portal.profil.rekening.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onSuccess();
            },
        });
    }

    const namaBankAktif = (data.nama_bank ?? '').trim().toLowerCase();
    const harusUtama = (!isEdit && totalRekening === 0) || (isEdit && Boolean(rekening?.is_default));

    return (
        <form
            onSubmit={handleSubmit}
            className="rounded-2xl border border-brand-navy/25 bg-slate-50/80 ring-2 ring-brand-navy/[0.06] p-4 space-y-3.5"
        >
            <div className="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-200/80">
                <div className="flex items-center gap-2 min-w-0">
                    <span className="w-7 h-7 rounded-lg bg-brand-navy text-white flex items-center justify-center shrink-0">
                        <Landmark size={14} aria-hidden="true" />
                    </span>
                    <p className="text-xs font-bold text-slate-900 truncate">
                        {isEdit ? `Edit Rekening ${rekening.nama_bank}` : 'Tambah Rekening Pencairan'}
                    </p>
                </div>
                <button
                    type="button"
                    onClick={onCancel}
                    disabled={processing}
                    aria-label="Tutup form rekening"
                    className="w-7 h-7 rounded-lg inline-flex items-center justify-center text-slate-500 hover:text-slate-800 hover:bg-white transition-colors cursor-pointer shrink-0"
                >
                    <X size={15} />
                </button>
            </div>

            <div>
                <p className="text-[11px] font-semibold text-slate-500 mb-1.5">Pilih Cepat Bank</p>
                <div className="flex flex-wrap gap-1.5">
                    {BANK_POPULER.map((bank) => {
                        const selected = namaBankAktif === bank.toLowerCase();
                        return (
                            <button
                                key={bank}
                                type="button"
                                disabled={processing}
                                onClick={() => {
                                    setData('nama_bank', bank);
                                    clearErrors('nama_bank');
                                }}
                                className={`px-2 py-1 rounded-lg text-[11px] font-semibold border transition-colors cursor-pointer ${
                                    selected
                                        ? 'bg-brand-navy text-white border-brand-navy shadow-2xs'
                                        : 'bg-white text-slate-700 border-slate-200 hover:border-slate-300'
                                }`}
                            >
                                {bank}
                            </button>
                        );
                    })}
                </div>
            </div>

            <div>
                <FormField label="Nama Bank" required error={errors.nama_bank}>
                    <TextField
                        ref={bankInputRef}
                        size="sm"
                        value={data.nama_bank}
                        invalid={Boolean(errors.nama_bank)}
                        disabled={processing}
                        placeholder="Contoh: BCA, BRI, Mandiri, Bank Kaltimtara"
                        onChange={(e) => setData('nama_bank', e.target.value)}
                    />
                </FormField>

                <FormField label="Nomor Rekening" required error={errors.no_rekening}>
                    <TextField
                        size="sm"
                        inputMode="numeric"
                        value={data.no_rekening}
                        invalid={Boolean(errors.no_rekening)}
                        disabled={processing}
                        placeholder="Contoh: 1234567890"
                        className="font-mono tracking-wide"
                        onChange={(e) => setData('no_rekening', e.target.value)}
                    />
                </FormField>

                <FormField label="Nama Pemilik Rekening (a.n.)" required error={errors.atas_nama}>
                    <TextField
                        size="sm"
                        value={data.atas_nama}
                        invalid={Boolean(errors.atas_nama)}
                        disabled={processing}
                        placeholder="Sesuai buku tabungan / m-banking"
                        onChange={(e) => setData('atas_nama', e.target.value)}
                    />
                </FormField>
            </div>

            <div className="rounded-xl bg-white border border-slate-200/80 px-3 py-2.5">
                {harusUtama ? (
                    <div className="flex items-center gap-2 text-xs text-brand-green-dark font-semibold">
                        <Star size={13} className="fill-current shrink-0" aria-hidden="true" />
                        <span>
                            {isEdit
                                ? 'Rekening ini saat ini berstatus Rekening Utama.'
                                : 'Rekening pertama otomatis dijadikan Rekening Utama.'}
                        </span>
                    </div>
                ) : (
                    <label className="flex items-start gap-2.5 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            checked={Boolean(data.is_default)}
                            disabled={processing}
                            onChange={(e) => setData('is_default', e.target.checked)}
                            className="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-green focus:ring-brand-green"
                        />
                        <span className="text-xs leading-snug">
                            <span className="block font-semibold text-slate-800">Jadikan sebagai Rekening Utama</span>
                            <span className="block text-[11px] text-slate-500 mt-0.5">
                                Diprioritaskan untuk pencairan pinjaman, tabungan, &amp; SHU.
                            </span>
                        </span>
                    </label>
                )}
            </div>

            <div className="grid grid-cols-2 gap-2 pt-0.5">
                <Button type="button" variant="neutral" size="sm" onClick={onCancel} disabled={processing}>
                    Batal
                </Button>
                <Button type="submit" variant="primary" size="sm" disabled={processing}>
                    {processing ? 'Menyimpan...' : isEdit ? 'Simpan Perubahan' : 'Simpan Rekening'}
                </Button>
            </div>
        </form>
    );
}
