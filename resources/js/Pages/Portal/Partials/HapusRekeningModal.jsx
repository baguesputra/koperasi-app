import { AlertTriangle, Star } from 'lucide-react';
import Button from '@/Components/ui/Button';
import PortalModal from '@/Components/ui/PortalModal';

export default function HapusRekeningModal({
    rekening = null,
    totalRekening = 0,
    onClose = () => {},
    onConfirm = () => {},
    processing = false,
}) {
    return (
        <PortalModal
            show={Boolean(rekening)}
            onClose={onClose}
            closeable={!processing}
            maxWidth="sm"
        >
            <div className="px-5 pt-3 pb-4 sm:p-6">
                <div className="flex items-start gap-3.5">
                    <div className="w-10 h-10 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-600 flex items-center justify-center shrink-0">
                        <AlertTriangle size={20} aria-hidden="true" />
                    </div>
                    <div className="min-w-0">
                        <h3 className="text-base font-bold text-slate-900">Hapus Rekening Pencairan?</h3>
                        <p className="text-xs text-slate-500 mt-1 leading-relaxed">
                            Rekening berikut akan dihapus dari daftar tujuan pencairan Anda. Anda dapat menambahkannya kembali kapan saja.
                        </p>
                    </div>
                </div>

                {rekening && (
                    <div className="mt-4 rounded-xl bg-slate-50 border border-slate-200/80 p-3.5">
                        <div className="flex items-center gap-2">
                            <span className="text-xs font-bold uppercase tracking-wider text-slate-800">
                                {rekening.nama_bank}
                            </span>
                            {rekening.is_default && (
                                <span className="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-brand-green-dark border border-emerald-200/80">
                                    <Star size={10} className="fill-current" aria-hidden="true" />
                                    Utama
                                </span>
                            )}
                        </div>
                        <p className="font-mono text-sm font-bold text-slate-900 mt-1">
                            {rekening.no_rekening}
                        </p>
                        <p className="text-xs text-slate-500 mt-0.5">a.n. {rekening.atas_nama}</p>
                    </div>
                )}

                {rekening?.is_default && totalRekening > 1 && (
                    <p className="mt-3 rounded-xl bg-amber-50/80 border border-amber-200/80 px-3.5 py-2.5 text-xs text-amber-800 leading-relaxed">
                        Karena rekening ini berstatus <strong>Utama</strong>, rekening tersimpan berikutnya akan otomatis dijadikan Rekening Utama pengganti.
                    </p>
                )}
            </div>

            <div className="border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] sm:px-6 sm:py-4 grid grid-cols-2 gap-2.5">
                <Button
                    type="button"
                    variant="neutral"
                    size="drawer"
                    onClick={onClose}
                    disabled={processing}
                >
                    Batal
                </Button>
                <Button
                    type="button"
                    variant="danger"
                    size="drawer"
                    onClick={onConfirm}
                    disabled={processing}
                >
                    {processing ? 'Menghapus...' : 'Hapus Rekening'}
                </Button>
            </div>
        </PortalModal>
    );
}
