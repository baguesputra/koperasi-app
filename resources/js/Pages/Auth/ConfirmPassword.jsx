import { useState, useEffect, useCallback, useRef } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { route } from 'ziggy-js';
import { ShieldCheck, LogOut, Lock, RefreshCw } from 'lucide-react';
import FotoAnggota from '@/Components/ui/FotoAnggota';
import PinCodeInput from '@/Components/security/PinCodeInput';
import AdaptivePinKeypad from '@/Components/security/AdaptivePinKeypad';
import { usePrivacy } from '@/Contexts/PrivacyContext';

export default function ConfirmPassword() {
    const { props } = usePage();
    const { unlockScreen } = usePrivacy();
    const user = props.auth?.user;
    const isScreenLock = Boolean(props.isScreenLock);
    const serverPinError = props.errors?.pin ?? '';

    const [pin, setPin] = useState('');
    const [processing, setProcessing] = useState(false);
    const [pinError, setPinError] = useState(serverPinError);
    const [shake, setShake] = useState(false);

    const pinRef = useRef('');
    const submittingRef = useRef(false);

    useEffect(() => {
        if (serverPinError) {
            setPinError(serverPinError);
            setShake(true);
            const t = window.setTimeout(() => setShake(false), 420);
            pinRef.current = '';
            setPin('');
            return () => window.clearTimeout(t);
        }
    }, [serverPinError]);

    const submitPin = useCallback((pinToSubmit) => {
        if (submittingRef.current || pinToSubmit.length !== 6) return;
        submittingRef.current = true;
        setProcessing(true);
        setPinError('');

        router.post(
            route('password.confirm'),
            { pin: pinToSubmit },
            {
                preserveScroll: true,
                onSuccess: () => {
                    unlockScreen();
                },
                onError: (errs) => {
                    pinRef.current = '';
                    setPin('');
                    setPinError(errs.pin ?? 'PIN tidak sesuai.');
                    setShake(true);
                    window.setTimeout(() => setShake(false), 420);
                },
                onFinish: () => {
                    submittingRef.current = false;
                    setProcessing(false);
                },
            },
        );
    }, []);

    const handleDigitPress = useCallback((digit) => {
        if (submittingRef.current || pinRef.current.length >= 6) return;
        setPinError('');
        const nextVal = pinRef.current + digit;
        pinRef.current = nextVal;
        setPin(nextVal);
        if (nextVal.length === 6) {
            submitPin(nextVal);
        }
    }, [submitPin]);

    const handleBackspace = useCallback(() => {
        if (submittingRef.current) return;
        setPinError('');
        pinRef.current = pinRef.current.slice(0, -1);
        setPin(pinRef.current);
    }, []);

    const handleClear = useCallback(() => {
        if (submittingRef.current) return;
        setPinError('');
        pinRef.current = '';
        setPin('');
    }, []);

    useEffect(() => {
        if (processing) return undefined;

        const handleKeyDown = (e) => {
            if (e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;
            if (e.target.tagName === 'INPUT' || e.target.tagName === 'TEXTAREA') return;

            if (e.key >= '0' && e.key <= '9') {
                e.preventDefault();
                handleDigitPress(e.key);
            } else if (e.key === 'Backspace') {
                e.preventDefault();
                handleBackspace();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                handleClear();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [processing, handleDigitPress, handleBackspace, handleClear]);

    return (
        <div className="min-h-screen flex flex-col items-center justify-center bg-gradient-to-b from-white via-slate-50/45 to-white px-4 py-8 select-none">
            <Head title="Konfirmasi PIN Area Sensitif" />

            <div className={shake ? 'animate-shake w-full max-w-[720px]' : 'w-full max-w-[720px]'}>
                <div className="w-full rounded-[28px] overflow-hidden bg-[#0D1B30] shadow-[0_24px_64px_-20px_rgba(15,30,54,0.22)] grid grid-cols-1 md:grid-cols-[275px_minmax(0,1fr)] animate-pin-vault">
                    {/* Panel Kiri: Identitas Vault Navy */}
                    <div className="bg-gradient-to-br from-[#0D1B30] via-[#102340] to-[#143052] text-white p-5 sm:p-6 md:p-8 flex flex-col justify-between items-center text-center relative overflow-hidden">
                        <div className="pointer-events-none absolute -top-16 -right-16 w-48 h-48 rounded-full bg-emerald-400/12 blur-3xl" />
                        <div className="pointer-events-none absolute -bottom-16 -left-12 w-40 h-40 rounded-full bg-sky-400/8 blur-3xl" />

                        <div className="relative flex flex-col items-center gap-2">
                            <div className="w-9 h-9 rounded-xl bg-white/10 ring-1 ring-white/15 p-1.5 flex items-center justify-center shrink-0">
                                <img src="/images/logo-ui.webp" alt="Koperasi Karya Mandiri" width="24" height="24" className="w-6 h-6 object-contain" />
                            </div>
                            <div className="min-w-0">
                                <p className="text-xs font-bold tracking-tight text-white">Koperasi Karya Mandiri</p>
                                <p className="text-[10px] text-slate-300/80 uppercase tracking-wider">Area Administratif</p>
                            </div>
                        </div>

                        <div className="relative my-5 md:my-6 flex flex-col items-center text-center gap-3 w-full">
                            {user ? (
                                <div className="relative shrink-0">
                                    <FotoAnggota
                                        nama={user.name}
                                        fotoUrl={user.foto_url}
                                        ukuran="lg"
                                        className="w-16 h-16 md:w-[72px] md:h-[72px] ring-2 ring-white/25 shadow-lg"
                                    />
                                    <div className="absolute -bottom-1 -right-1 bg-emerald-500 text-white p-1 rounded-full shadow ring-2 ring-[#102340]">
                                        <ShieldCheck size={11} className="stroke-[2.5]" />
                                    </div>
                                </div>
                            ) : (
                                <div className="w-14 h-14 rounded-2xl bg-white/10 ring-1 ring-white/15 text-emerald-300 flex items-center justify-center shrink-0">
                                    <ShieldCheck size={26} />
                                </div>
                            )}

                            <div className="min-w-0 w-full flex flex-col items-center">
                                {user?.name && (
                                    <h2 className="text-base md:text-lg font-bold text-white tracking-tight leading-snug max-w-full truncate">
                                        {user.name}
                                    </h2>
                                )}
                                {user?.no_karyawan && (
                                    <p className="text-xs text-slate-300/85 font-mono mt-0.5 truncate">
                                        NIK: {user.no_karyawan}
                                    </p>
                                )}
                                <div className="mt-2.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-400/15 border border-emerald-300/25 text-emerald-200 text-[11px] font-semibold">
                                    Verifikasi Area Sensitif
                                </div>
                                <p className="hidden md:block text-[11px] text-slate-300/80 mt-2 leading-relaxed max-w-[200px]">
                                    Akses Pengaturan &amp; Kelola Pengguna
                                </p>
                            </div>
                        </div>

                        <p className="relative hidden md:flex items-center justify-center gap-1.5 text-[11px] text-slate-300/80 pt-3.5 border-t border-white/[0.08] w-full">
                            <Lock size={12} className="text-emerald-300 shrink-0" />
                            Proteksi berlapis menu administratif
                        </p>
                    </div>

                    {/* Panel Kanan: Workspace PIN Pure White */}
                    <div className="bg-white rounded-b-[28px] md:rounded-bl-none md:rounded-r-[28px] border-x border-b md:border-l-0 md:border-t md:border-r md:border-b border-slate-200/85 p-6 sm:p-8 md:p-9 md:min-h-[380px] flex flex-col justify-between text-center">
                        <div className="my-auto py-1">
                            <h1 className="text-lg sm:text-xl font-bold text-[#0F1E36] tracking-tight leading-tight">
                                Konfirmasi PIN Keamanan
                            </h1>
                            <p className="text-xs text-slate-500 mt-1.5 max-w-[290px] mx-auto leading-relaxed">
                                {isScreenLock
                                    ? 'Sesi Anda sedang terkunci demi keamanan. Masukkan 6 digit PIN akun Anda untuk melanjutkan.'
                                    : 'Masukkan 6 digit PIN akun Anda. Halaman terbuka otomatis setelah 6 digit terisi.'}
                            </p>

                            <div className="mt-6 flex justify-center">
                                <PinCodeInput
                                    value={pin}
                                    variant="boxes"
                                    size="lg"
                                    invalid={Boolean(pinError)}
                                    disabled={processing}
                                    readOnlyKeyboard
                                    ariaLabel="Masukkan 6 digit PIN untuk membuka area sensitif"
                                />
                            </div>

                            <div className="mt-3.5 min-h-[30px] flex items-center justify-center px-2">
                                {processing ? (
                                    <div className="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                                        <RefreshCw size={13} className="animate-spin text-[#0F1E36]" />
                                        Memverifikasi PIN...
                                    </div>
                                ) : pinError ? (
                                    <div role="alert" className="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-600">
                                        <Lock size={13} className="shrink-0" />
                                        <span>{pinError}</span>
                                    </div>
                                ) : (
                                    <p className="text-xs text-slate-500">
                                        Otomatis terbuka setelah 6 digit terisi
                                    </p>
                                )}
                            </div>

                            <div className="mt-3 w-full">
                                <AdaptivePinKeypad
                                    onDigit={handleDigitPress}
                                    onBackspace={handleBackspace}
                                    onClear={handleClear}
                                    clearLabel="Hapus"
                                    disabled={processing}
                                    hasValue={pin.length > 0}
                                />
                            </div>
                        </div>

                        <div className="mt-5 pt-4 border-t border-slate-100 w-full flex items-center justify-between text-xs">
                            <span className="text-slate-500">Bukan akun Anda?</span>
                            <button
                                type="button"
                                onClick={() => router.post(route('logout'))}
                                disabled={processing}
                                className="inline-flex items-center gap-1.5 font-semibold text-rose-600 hover:text-rose-700 transition-colors py-1 px-2.5 rounded-lg hover:bg-rose-50 cursor-pointer disabled:opacity-50"
                            >
                                <LogOut size={13} />
                                Keluar
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            {props.flash?.status && (
                <p className="text-xs text-brand-green-dark text-center mt-3 font-medium">{props.flash.status}</p>
            )}
        </div>
    );
}
