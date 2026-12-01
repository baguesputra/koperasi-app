import { router } from '@inertiajs/react';
import axios from 'axios';
import { CheckCircle2, KeyRound, Lock, ShieldCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import Button from '@/Components/ui/Button';
import Drawer from '@/Components/ui/Drawer';
import { DrawerBody, DrawerFooter, DrawerFooterActions } from '@/Components/ui/DrawerSection';
import FormField from '@/Components/ui/FormField';
import PortalModal from '@/Components/ui/PortalModal';
import PinCodeInput from '@/Components/security/PinCodeInput';

export default function UbahPinDrawer({ show = false, onClose = () => {}, hasPin = true, presentation = 'drawer' }) {
    const [oldPin, setOldPin] = useState('');
    const [pin, setPin] = useState('');
    const [pinConfirmation, setPinConfirmation] = useState('');
    const [loading, setLoading] = useState(false);
    const [berhasil, setBerhasil] = useState(false);
    const [errorUmum, setErrorUmum] = useState('');
    const [fieldErrors, setFieldErrors] = useState({});

    const oldPinRef = useRef(null);
    const newPinRef = useRef(null);
    const confirmPinRef = useRef(null);

    useEffect(() => {
        if (!show) return;
        setOldPin('');
        setPin('');
        setPinConfirmation('');
        setLoading(false);
        setBerhasil(false);
        setErrorUmum('');
        setFieldErrors({});
    }, [show]);

    async function handleSubmit(e) {
        e.preventDefault();
        if (loading || berhasil) return;

        setErrorUmum('');
        const errs = {};

        if (hasPin && oldPin.length !== 6) {
            errs.old_pin = 'PIN saat ini harus tepat 6 digit angka.';
        }
        if (pin.length !== 6) {
            errs.pin = 'PIN baru harus tepat 6 digit angka.';
        } else if (/^(\d)\1{5}$/.test(pin)) {
            errs.pin = 'PIN terlalu lemah (hindari 6 angka yang sama).';
        }
        if (pinConfirmation !== pin) {
            errs.pin_confirmation = 'Konfirmasi PIN baru tidak cocok.';
        }

        if (Object.keys(errs).length > 0) {
            setFieldErrors(errs);
            return;
        }

        setFieldErrors({});
        setLoading(true);

        try {
            const payload = {
                pin,
                pin_confirmation: pinConfirmation,
                ...(hasPin ? { old_pin: oldPin } : {}),
            };
            const res = await axios.post(route('security.pin.setup', undefined, false), payload);

            if (res.data?.status === 'success') {
                setBerhasil(true);
                router.reload({ only: ['auth', 'pengguna'] });
            }
        } catch (err) {
            const serverErrors = err.response?.data?.errors ?? {};
            setFieldErrors({
                old_pin: serverErrors.old_pin?.[0],
                pin: serverErrors.pin?.[0],
                pin_confirmation: serverErrors.pin_confirmation?.[0],
            });
            setErrorUmum(
                err.response?.data?.message || 'Gagal memperbarui PIN. Periksa kembali isian Anda.',
            );
        } finally {
            setLoading(false);
        }
    }

    const konfirmasiCocok = pin.length === 6 && pinConfirmation.length === 6 && pin === pinConfirmation;
    const konfirmasiSalah = pinConfirmation.length === 6 && pin.length === 6 && pin !== pinConfirmation;
    const isModal = presentation === 'modal';
    const judulDialog = hasPin ? 'Ubah PIN Keamanan' : 'Atur PIN Keamanan';
    const deskripsiDialog = 'PIN 6 digit digunakan untuk membuka Screen Lock dan otorisasi pengajuan mandiri.';

    const isiSukses = (
        <div className="flex flex-col items-center justify-center text-center">
            <div className="w-16 h-16 rounded-2xl bg-emerald-50 border border-emerald-200 text-brand-green-dark flex items-center justify-center mb-4">
                <CheckCircle2 size={34} aria-hidden="true" />
            </div>
            <h3 className="text-lg font-bold text-slate-900">PIN Keamanan Diperbarui</h3>
            <p className="text-sm text-slate-500 mt-1.5 max-w-xs leading-relaxed">
                PIN baru Anda sudah aktif dan langsung berlaku pada seluruh sesi login maupun pengajuan di Portal Anggota.
            </p>
        </div>
    );

    const isiFormBody = (
        <>
            <div className={`rounded-2xl border p-4 flex items-start gap-3 ${isModal ? 'bg-slate-50/75 border-slate-200/80' : 'bg-white border-slate-200/85'}`}>
                <span className="w-9 h-9 rounded-xl bg-slate-100 text-brand-navy flex items-center justify-center shrink-0">
                    <ShieldCheck size={18} aria-hidden="true" />
                </span>
                <div className="text-xs text-slate-600 leading-relaxed">
                    <p className="font-semibold text-slate-800">Standar Keamanan PIN</p>
                    <p className="mt-0.5">
                        Gunakan tepat 6 digit angka yang mudah Anda ingat namun tidak berpola tunggal (seperti 111111).
                    </p>
                </div>
            </div>

            {errorUmum && !fieldErrors.old_pin && !fieldErrors.pin && (
                <div className="rounded-xl border border-rose-200 bg-rose-50/70 px-4 py-3 text-xs font-medium text-rose-800">
                    {errorUmum}
                </div>
            )}

            <div className="rounded-2xl bg-white border border-slate-200/85 p-4 sm:p-5 space-y-4">
                <div className="flex items-center gap-2 pb-3 border-b border-slate-100 text-xs font-bold uppercase tracking-wider text-slate-500">
                    <KeyRound size={14} aria-hidden="true" />
                    <span>Kredensial PIN 6 Digit</span>
                </div>

                {hasPin && (
                    <FormField label="PIN Saat Ini" required error={fieldErrors.old_pin}>
                        <div className="flex justify-center pt-1">
                            <PinCodeInput
                                inputRef={oldPinRef}
                                value={oldPin}
                                onChange={(val) => {
                                    setOldPin(val);
                                    setFieldErrors((prev) => ({ ...prev, old_pin: undefined }));
                                }}
                                onComplete={() => newPinRef.current?.focus()}
                                invalid={Boolean(fieldErrors.old_pin)}
                                disabled={loading}
                                size="sm"
                                dataAutofocus="true"
                                ariaLabel="PIN Saat Ini"
                            />
                        </div>
                    </FormField>
                )}

                <FormField label="PIN Baru" required error={fieldErrors.pin}>
                    <div className="flex justify-center pt-1">
                        <PinCodeInput
                            inputRef={newPinRef}
                            value={pin}
                            onChange={(val) => {
                                setPin(val);
                                setFieldErrors((prev) => ({ ...prev, pin: undefined }));
                            }}
                            onComplete={(val) => {
                                if (/^(\d)\1{5}$/.test(val)) {
                                    setFieldErrors((prev) => ({
                                        ...prev,
                                        pin: 'PIN terlalu lemah (hindari 6 angka yang sama).',
                                    }));
                                    return;
                                }
                                setFieldErrors((prev) => ({ ...prev, pin: undefined }));
                                confirmPinRef.current?.focus();
                            }}
                            invalid={Boolean(fieldErrors.pin)}
                            disabled={loading}
                            size="sm"
                            dataAutofocus={!hasPin ? 'true' : undefined}
                            ariaLabel="PIN Baru"
                        />
                    </div>
                </FormField>

                <FormField label="Konfirmasi PIN Baru" required error={fieldErrors.pin_confirmation}>
                    <div className="flex flex-col items-center pt-1 gap-1.5">
                        <PinCodeInput
                            inputRef={confirmPinRef}
                            value={pinConfirmation}
                            onChange={(val) => {
                                setPinConfirmation(val);
                                setFieldErrors((prev) => ({ ...prev, pin_confirmation: undefined }));
                            }}
                            invalid={Boolean(fieldErrors.pin_confirmation) || konfirmasiSalah}
                            disabled={loading}
                            size="sm"
                            ariaLabel="Konfirmasi PIN Baru"
                        />
                        {konfirmasiCocok && !fieldErrors.pin_confirmation && (
                            <span className="text-[11px] font-semibold text-brand-green-dark">
                                PIN baru cocok
                            </span>
                        )}
                        {konfirmasiSalah && !fieldErrors.pin_confirmation && (
                            <span className="text-[11px] font-semibold text-rose-600">
                                Konfirmasi PIN belum cocok
                            </span>
                        )}
                    </div>
                </FormField>
            </div>

            <p className="flex items-start gap-2 text-xs text-slate-500 px-1">
                <Lock size={14} className="shrink-0 mt-0.5 text-slate-400" aria-hidden="true" />
                <span>
                    Lupa PIN saat ini? Hubungi Super Admin / Sekretaris untuk melakukan reset PIN melalui Pengaturan Pengguna.
                </span>
            </p>
        </>
    );

    const footerActions = (
        <DrawerFooterActions cols={2}>
            <Button type="button" variant="neutral" size="drawer" onClick={onClose} disabled={loading}>
                Batal
            </Button>
            <Button type="submit" variant="secondary" size="drawer" disabled={loading}>
                {loading ? 'Menyimpan...' : 'Simpan PIN'}
            </Button>
        </DrawerFooterActions>
    );

    if (isModal) {
        return (
            <PortalModal
                show={show}
                onClose={onClose}
                maxWidth="sm"
                title={judulDialog}
            >
                {berhasil ? (
                    <>
                        <div className="px-5 py-7 sm:px-6">
                            {isiSukses}
                        </div>
                        <div className="shrink-0 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] sm:px-6 sm:py-4">
                            <DrawerFooterActions cols={1}>
                                <Button type="button" variant="secondary" size="drawer" onClick={onClose}>
                                    Selesai
                                </Button>
                            </DrawerFooterActions>
                        </div>
                    </>
                ) : (
                    <form onSubmit={handleSubmit}>
                        <div className="px-5 py-4 sm:px-6 sm:py-5 space-y-3.5 max-h-[68vh] sm:max-h-none overflow-y-auto sm:overflow-visible">
                            {errorUmum && !fieldErrors.old_pin && !fieldErrors.pin && (
                                <div className="rounded-xl border border-rose-200 bg-rose-50/80 px-3.5 py-2.5 text-xs font-medium text-rose-800 text-center">
                                    {errorUmum}
                                </div>
                            )}

                            {hasPin && (
                                <div>
                                    <div className="flex items-center justify-between gap-2 mb-1.5">
                                        <label className="text-xs font-semibold text-slate-700">
                                            PIN Saat Ini <span className="text-rose-500" aria-hidden="true">*</span>
                                        </label>
                                        {fieldErrors.old_pin && (
                                            <span role="alert" className="text-[11px] font-semibold text-rose-600">
                                                {fieldErrors.old_pin}
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex justify-center">
                                        <PinCodeInput
                                            inputRef={oldPinRef}
                                            value={oldPin}
                                            onChange={(val) => {
                                                setOldPin(val);
                                                setFieldErrors((prev) => ({ ...prev, old_pin: undefined }));
                                            }}
                                            onComplete={() => newPinRef.current?.focus()}
                                            invalid={Boolean(fieldErrors.old_pin)}
                                            disabled={loading}
                                            size="sm"
                                            dataAutofocus="true"
                                            ariaLabel="PIN Saat Ini"
                                        />
                                    </div>
                                </div>
                            )}

                            <div>
                                <div className="flex items-center justify-between gap-2 mb-1.5">
                                    <label className="text-xs font-semibold text-slate-700">
                                        PIN Baru <span className="text-rose-500" aria-hidden="true">*</span>
                                    </label>
                                    {fieldErrors.pin && (
                                        <span role="alert" className="text-[11px] font-semibold text-rose-600">
                                            {fieldErrors.pin}
                                        </span>
                                    )}
                                </div>
                                <div className="flex justify-center">
                                    <PinCodeInput
                                        inputRef={newPinRef}
                                        value={pin}
                                        onChange={(val) => {
                                            setPin(val);
                                            setFieldErrors((prev) => ({ ...prev, pin: undefined }));
                                        }}
                                        onComplete={(val) => {
                                            if (/^(\d)\1{5}$/.test(val)) {
                                                setFieldErrors((prev) => ({
                                                    ...prev,
                                                    pin: 'Hindari 6 angka yang sama',
                                                }));
                                                return;
                                            }
                                            setFieldErrors((prev) => ({ ...prev, pin: undefined }));
                                            confirmPinRef.current?.focus();
                                        }}
                                        invalid={Boolean(fieldErrors.pin)}
                                        disabled={loading}
                                        size="sm"
                                        dataAutofocus={!hasPin ? 'true' : undefined}
                                        ariaLabel="PIN Baru"
                                    />
                                </div>
                            </div>

                            <div>
                                <div className="flex items-center justify-between gap-2 mb-1.5">
                                    <label className="text-xs font-semibold text-slate-700">
                                        Konfirmasi PIN Baru <span className="text-rose-500" aria-hidden="true">*</span>
                                    </label>
                                    {fieldErrors.pin_confirmation ? (
                                        <span role="alert" className="text-[11px] font-semibold text-rose-600">
                                            {fieldErrors.pin_confirmation}
                                        </span>
                                    ) : konfirmasiCocok ? (
                                        <span className="text-[11px] font-semibold text-brand-green-dark">
                                            Cocok
                                        </span>
                                    ) : konfirmasiSalah ? (
                                        <span className="text-[11px] font-semibold text-rose-600">
                                            Belum cocok
                                        </span>
                                    ) : null}
                                </div>
                                <div className="flex justify-center">
                                    <PinCodeInput
                                        inputRef={confirmPinRef}
                                        value={pinConfirmation}
                                        onChange={(val) => {
                                            setPinConfirmation(val);
                                            setFieldErrors((prev) => ({ ...prev, pin_confirmation: undefined }));
                                        }}
                                        invalid={Boolean(fieldErrors.pin_confirmation) || konfirmasiSalah}
                                        disabled={loading}
                                        size="sm"
                                        ariaLabel="Konfirmasi PIN Baru"
                                    />
                                </div>
                            </div>

                            <p className="text-[11px] text-slate-500 text-center pt-0.5">
                                Hindari 6 angka sama &bull; Lupa PIN? Hubungi Sekretaris.
                            </p>
                        </div>

                        <div className="shrink-0 border-t border-slate-100 bg-slate-50/70 px-5 py-3.5 pb-[calc(0.875rem+env(safe-area-inset-bottom))] sm:px-6 sm:py-4">
                            {footerActions}
                        </div>
                    </form>
                )}
            </PortalModal>
        );
    }

    return (
        <Drawer
            show={show}
            onClose={onClose}
            layout="split"
            maxWidth="lg"
            title={judulDialog}
            description={deskripsiDialog}
        >
            {berhasil ? (
                <>
                    <DrawerBody className="px-5 py-8 sm:px-6 flex flex-col items-center justify-center text-center">
                        {isiSukses}
                    </DrawerBody>
                    <DrawerFooter className="px-5 py-3.5 sm:px-6 sm:py-4">
                        <DrawerFooterActions cols={1}>
                            <Button type="button" variant="secondary" size="drawer" onClick={onClose}>
                                Selesai
                            </Button>
                        </DrawerFooterActions>
                    </DrawerFooter>
                </>
            ) : (
                <form onSubmit={handleSubmit} className="flex-1 min-h-0 flex flex-col">
                    <DrawerBody className="px-5 py-5 sm:px-6 sm:py-6 space-y-5">
                        {isiFormBody}
                    </DrawerBody>

                    <DrawerFooter className="px-5 py-3.5 sm:px-6 sm:py-4">
                        {footerActions}
                    </DrawerFooter>
                </form>
            )}
        </Drawer>
    );
}
