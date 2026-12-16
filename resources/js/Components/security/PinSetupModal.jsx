import { useState, useEffect, useCallback, useRef } from 'react';
import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { ShieldCheck, Lock, AlertCircle, RefreshCw, CheckCircle2, Check } from 'lucide-react';
import PinCodeInput from '@/Components/security/PinCodeInput';
import AdaptivePinKeypad from '@/Components/security/AdaptivePinKeypad';

export default function PinSetupModal() {
    const { auth } = usePage().props;
    const user = auth?.user;

    const mustSetupPin = Boolean(user && !user.has_pin);

    const [step, setStep] = useState(1);
    const [pin, setPin] = useState('');
    const [confirmPin, setConfirmPin] = useState('');
    const [loading, setLoading] = useState(false);
    const [isSuccess, setIsSuccess] = useState(false);
    const [error, setError] = useState('');
    const [shake, setShake] = useState(false);

    const stepRef = useRef(1);
    const pinRef = useRef('');
    const confirmPinRef = useRef('');
    const submittingRef = useRef(false);

    useEffect(() => {
        if (mustSetupPin) {
            stepRef.current = 1;
            pinRef.current = '';
            confirmPinRef.current = '';
            submittingRef.current = false;
            setStep(1);
            setPin('');
            setConfirmPin('');
            setError('');
            setIsSuccess(false);
        }
    }, [mustSetupPin]);

    const submitNewPin = useCallback(async (newPin, confirmed) => {
        if (submittingRef.current || isSuccess) return;
        submittingRef.current = true;
        setLoading(true);
        setError('');

        try {
            const res = await axios.post(route('security.pin.setup', undefined, false), {
                pin: newPin,
                pin_confirmation: confirmed,
            });

            if (res.data?.status === 'success') {
                setIsSuccess(true);
                if (typeof window !== 'undefined') {
                    sessionStorage.setItem('screen_locked', '0');
                }

                const tujuanRoute = user?.roles?.includes('anggota') && user?.anggota_status
                    ? 'portal.dashboard'
                    : 'dashboard';

                window.setTimeout(() => {
                    router.visit(route(tujuanRoute, undefined, false), { replace: true });
                }, 250);
            }
        } catch (err) {
            setShake(true);
            window.setTimeout(() => setShake(false), 420);
            const msg =
                err.response?.data?.errors?.pin?.[0] ||
                err.response?.data?.message ||
                'Gagal menyimpan PIN. Silakan coba lagi.';
            setError(msg);
            stepRef.current = 1;
            pinRef.current = '';
            confirmPinRef.current = '';
            setStep(1);
            setPin('');
            setConfirmPin('');
        } finally {
            submittingRef.current = false;
            setLoading(false);
        }
    }, [isSuccess, user]);

    const handleDigitPress = useCallback((digit) => {
        if (submittingRef.current || isSuccess) return;

        setError('');

        if (stepRef.current === 1) {
            if (pinRef.current.length >= 6) return;
            const nextVal = pinRef.current + digit;
            if (nextVal.length === 6) {
                if (/^(\d)\1{5}$/.test(nextVal)) {
                    setShake(true);
                    window.setTimeout(() => setShake(false), 420);
                    setError('PIN terlalu lemah (hindari 6 angka yang sama).');
                    pinRef.current = '';
                    setPin('');
                    return;
                }

                pinRef.current = nextVal;
                stepRef.current = 2;
                setPin(nextVal);
                setStep(2);
                setError('');
            } else {
                pinRef.current = nextVal;
                setPin(nextVal);
            }
        } else {
            if (confirmPinRef.current.length >= 6) return;
            const nextVal = confirmPinRef.current + digit;
            if (nextVal.length === 6) {
                if (nextVal !== pinRef.current) {
                    setShake(true);
                    window.setTimeout(() => setShake(false), 420);
                    setError('PIN konfirmasi tidak cocok. Silakan ulangi.');
                    confirmPinRef.current = '';
                    setConfirmPin('');
                    return;
                }
                confirmPinRef.current = nextVal;
                setConfirmPin(nextVal);
                submitNewPin(pinRef.current, nextVal);
            } else {
                confirmPinRef.current = nextVal;
                setConfirmPin(nextVal);
            }
        }
    }, [isSuccess, submitNewPin]);

    const handleBackspace = useCallback(() => {
        if (submittingRef.current || isSuccess) return;

        if (stepRef.current === 1) {
            pinRef.current = pinRef.current.slice(0, -1);
            setPin(pinRef.current);
        } else if (confirmPinRef.current.length > 0) {
            confirmPinRef.current = confirmPinRef.current.slice(0, -1);
            setConfirmPin(confirmPinRef.current);
        } else {
            stepRef.current = 1;
            setStep(1);
        }
        setError('');
    }, [isSuccess]);

    const handleReset = useCallback(() => {
        if (submittingRef.current || isSuccess) return;
        stepRef.current = 1;
        pinRef.current = '';
        confirmPinRef.current = '';
        setStep(1);
        setPin('');
        setConfirmPin('');
        setError('');
    }, [isSuccess]);

    useEffect(() => {
        if (!mustSetupPin || loading || isSuccess) return undefined;

        const handleKeyDown = (e) => {
            if (e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;

            if (e.key >= '0' && e.key <= '9') {
                e.preventDefault();
                handleDigitPress(e.key);
            } else if (e.key === 'Backspace') {
                e.preventDefault();
                handleBackspace();
            } else if (e.key === 'Escape' && step === 2) {
                e.preventDefault();
                handleReset();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [mustSetupPin, loading, isSuccess, step, handleDigitPress, handleBackspace, handleReset]);

    if (!mustSetupPin) {
        return null;
    }

    const currentVal = step === 1 ? pin : confirmPin;

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label="Atur PIN Keamanan"
            className="fixed inset-0 z-[99998] bg-[#0B1527]/75 backdrop-blur-md animate-pin-backdrop flex items-center justify-center p-4 select-none overflow-y-auto"
        >
            {isSuccess ? (
                <div className="w-full max-w-[380px] bg-white border border-slate-200/85 rounded-[28px] p-8 shadow-[0_24px_70px_-20px_rgba(15,30,54,0.28)] flex flex-col items-center text-center animate-pin-vault">
                    <div className="w-16 h-16 rounded-2xl bg-emerald-50 text-brand-green-dark flex items-center justify-center mb-4 ring-1 ring-emerald-500/20 shadow-sm">
                        <CheckCircle2 size={36} className="stroke-[2.2]" />
                    </div>
                    <h3 className="text-xl font-bold text-[#0F1E36] tracking-tight">
                        PIN Berhasil Disimpan
                    </h3>
                    <p className="text-xs text-slate-500 mt-2 max-w-[250px] leading-relaxed">
                        PIN keamanan Anda telah aktif. Mempersiapkan portal Anda...
                    </p>
                    <div className="mt-5 flex items-center gap-2 text-xs font-medium text-brand-green-dark">
                        <RefreshCw size={14} className="animate-spin" />
                        <span>Mengalihkan ke beranda...</span>
                    </div>
                </div>
            ) : (
                <div className={shake ? 'animate-shake w-full max-w-[720px]' : 'w-full max-w-[720px]'}>
                    <div className="w-full rounded-[28px] overflow-hidden bg-[#0D1B30] shadow-[0_24px_70px_-20px_rgba(15,30,54,0.35)] grid grid-cols-1 md:grid-cols-[275px_minmax(0,1fr)] animate-pin-vault">
                        {/* Panel Kiri: Identitas & Panduan Langkah Navy */}
                        <div className="bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-6 md:p-8 flex flex-col justify-between items-center text-center relative overflow-hidden">
                            <div className="pointer-events-none absolute -top-16 -right-16 w-48 h-48 rounded-full bg-emerald-400/12 blur-3xl" />
                            <div className="pointer-events-none absolute -bottom-16 -left-12 w-40 h-40 rounded-full bg-sky-400/8 blur-3xl" />

                            <div className="relative flex flex-col items-center gap-2">
                                <div className="w-9 h-9 rounded-xl bg-white/10 ring-1 ring-white/15 p-1.5 flex items-center justify-center shrink-0">
                                    <img src="/images/logo-ui.webp" alt="Koperasi Karya Mandiri" width="24" height="24" className="w-6 h-6 object-contain" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-xs font-bold tracking-tight text-white">Koperasi Karya Mandiri</p>
                                    <p className="text-[10px] text-slate-300/80 uppercase tracking-wider">Keamanan Akun</p>
                                </div>
                            </div>

                            <div className="relative my-5 md:my-6 space-y-4 w-full">
                                <div className="flex flex-col items-center gap-2.5">
                                    <div className="w-12 h-12 rounded-2xl bg-white/10 ring-1 ring-white/15 text-emerald-300 flex items-center justify-center shrink-0">
                                        <ShieldCheck size={24} />
                                    </div>
                                    <div className="min-w-0 w-full flex flex-col items-center">
                                        <span className="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-400/15 border border-emerald-300/25 text-emerald-200 text-[10px] font-semibold transition-all duration-200">
                                            Langkah {step} dari 2
                                        </span>
                                        {user?.name && (
                                            <p className="text-sm font-bold text-white truncate max-w-full mt-1.5">
                                                {user.name}
                                            </p>
                                        )}
                                        {user?.no_karyawan && (
                                            <p className="text-[11px] text-slate-300/80 font-mono truncate mt-0.5">
                                                {user.no_karyawan}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <ol className="hidden md:block space-y-2.5 pt-2 text-xs mx-auto w-fit text-left">
                                    <li className="flex items-center gap-2.5 transition-all duration-200">
                                        <span
                                            className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 transition-all duration-200 ${
                                                step === 2
                                                    ? 'bg-emerald-500 text-white'
                                                    : 'bg-white text-[#102340]'
                                            }`}
                                        >
                                            {step === 2 ? <Check size={12} className="stroke-[2.5]" /> : '1'}
                                        </span>
                                        <span className={step === 1 ? 'font-semibold text-white' : 'text-slate-300/80'}>
                                            Buat 6 digit PIN baru
                                        </span>
                                    </li>
                                    <li className="flex items-center gap-2.5 transition-all duration-200">
                                        <span
                                            className={`w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0 transition-all duration-200 ${
                                                step === 2
                                                    ? 'bg-white text-[#102340]'
                                                    : 'bg-white/10 text-slate-300 ring-1 ring-white/15'
                                            }`}
                                        >
                                            2
                                        </span>
                                        <span className={step === 2 ? 'font-semibold text-white' : 'text-slate-300/70'}>
                                            Konfirmasi ulang PIN
                                        </span>
                                    </li>
                                </ol>
                            </div>

                            <p className="relative hidden md:flex items-center justify-center gap-1.5 text-[11px] text-slate-300/80 pt-3.5 border-t border-white/[0.08] w-full">
                                <Lock size={12} className="text-emerald-300 shrink-0" />
                                Terenkripsi aman &amp; tidak dilihat siapa pun
                            </p>
                        </div>

                        {/* Panel Kanan: Workspace Setup PIN */}
                        <div className="bg-white rounded-b-[28px] md:rounded-bl-none md:rounded-r-[28px] p-6 sm:p-8 md:p-9 md:min-h-[380px] flex flex-col justify-between text-center">
                            <div className="my-auto py-1">
                                <div key={step} className="animate-pin-step">
                                    <h2 className="text-lg sm:text-xl font-bold text-[#0F1E36] tracking-tight">
                                        {step === 1 ? 'Atur PIN Keamanan' : 'Konfirmasi PIN Anda'}
                                    </h2>
                                    <p className="text-xs text-slate-500 mt-1.5 max-w-[290px] mx-auto leading-relaxed">
                                        {step === 1
                                            ? 'Buat 6 digit PIN angka untuk mengunci sesi layar dan otorisasi pengajuan pinjaman.'
                                            : 'Ketik ulang 6 digit PIN yang baru saja Anda buat untuk konfirmasi.'}
                                    </p>
                                </div>

                                <div className="mt-6 flex justify-center">
                                    <PinCodeInput
                                        value={currentVal}
                                        variant="boxes"
                                        size="lg"
                                        invalid={Boolean(error)}
                                        disabled={loading}
                                        readOnlyKeyboard
                                        ariaLabel={step === 1 ? 'Buat 6 digit PIN' : 'Konfirmasi 6 digit PIN'}
                                    />
                                </div>

                                <div className="mt-3.5 min-h-[30px] flex items-center justify-center px-2">
                                    {loading ? (
                                        <div className="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                                            <RefreshCw size={13} className="animate-spin text-[#0F1E36]" />
                                            Menyimpan PIN Keamanan...
                                        </div>
                                    ) : error ? (
                                        <div role="alert" className="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-600">
                                            <AlertCircle size={14} className="shrink-0" />
                                            <span>{error}</span>
                                        </div>
                                    ) : (
                                        <p className="text-xs text-slate-500">
                                            {step === 1 ? 'Hindari 6 angka yang sama (mis. 111111)' : 'Ulangi 6 digit angka yang sama'}
                                        </p>
                                    )}
                                </div>

                                <div className="mt-3 w-full">
                                    <AdaptivePinKeypad
                                        onDigit={handleDigitPress}
                                        onBackspace={handleBackspace}
                                        onClear={handleReset}
                                        clearLabel="Ulangi"
                                        disabled={loading}
                                        hasValue={step === 2 || pin.length > 0}
                                    />
                                </div>
                            </div>

                            <div className="mt-5 pt-4 border-t border-slate-100 w-full flex items-center justify-between gap-3 text-xs">
                                <div className="flex items-center gap-1.5">
                                    <span className={`h-1.5 rounded-full transition-all duration-300 ${step === 1 ? 'w-7 bg-[#0F1E36]' : 'w-4 bg-emerald-500'}`} />
                                    <span className={`h-1.5 rounded-full transition-all duration-300 ${step === 2 ? 'w-7 bg-[#0F1E36]' : 'w-4 bg-slate-200'}`} />
                                </div>
                                <span className="text-slate-500">Hindari 6 angka yang sama</span>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
