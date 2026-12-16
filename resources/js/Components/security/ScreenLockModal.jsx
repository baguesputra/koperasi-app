import { useState, useEffect, useCallback, useRef } from 'react';
import { usePage, router } from '@inertiajs/react';
import axios from 'axios';
import { Lock, LogOut, ShieldAlert, RefreshCw } from 'lucide-react';
import { usePrivacy } from '@/Contexts/PrivacyContext';
import FotoAnggota from '@/Components/ui/FotoAnggota';
import PinCodeInput from '@/Components/security/PinCodeInput';
import AdaptivePinKeypad from '@/Components/security/AdaptivePinKeypad';

export default function ScreenLockModal() {
    const { isScreenLocked, unlockScreen } = usePrivacy();
    const { auth } = usePage().props;
    const user = auth?.user;

    const [pin, setPin] = useState('');
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [remaining, setRemaining] = useState(null);
    const [isLockedOut, setIsLockedOut] = useState(false);
    const [shake, setShake] = useState(false);

    const pinRef = useRef('');
    const submittingRef = useRef(false);

    useEffect(() => {
        if (isScreenLocked) {
            pinRef.current = '';
            submittingRef.current = false;
            setPin('');
            setError('');
            setRemaining(null);
            setIsLockedOut(false);
        }
    }, [isScreenLocked]);

    const submitPin = useCallback(async (pinToVerify) => {
        if (submittingRef.current || isLockedOut || pinToVerify.length !== 6) return;

        submittingRef.current = true;
        setLoading(true);
        setError('');

        try {
            const res = await axios.post(route('security.pin.verify-unlock'), {
                pin: pinToVerify,
            });

            if (res.data?.status === 'success') {
                pinRef.current = '';
                setPin('');
                setError('');
                setRemaining(null);
                unlockScreen();
            }
        } catch (err) {
            const res = err.response;
            setShake(true);
            window.setTimeout(() => setShake(false), 420);
            pinRef.current = '';
            setPin('');

            if (res?.status === 423) {
                setRemaining(0);
                setError(res.data?.message || 'PIN sedang dikunci sementara demi keamanan.');

                if (res.data?.redirect) {
                    setIsLockedOut(true);
                    try {
                        sessionStorage.setItem('screen_locked', '0');
                    } catch {
                        // abaikan storage error
                    }
                    window.setTimeout(() => {
                        window.location.href = res.data.redirect;
                    }, 1800);
                }
            } else if (res?.status === 422) {
                const sisa = res.data?.remaining ?? (remaining !== null ? remaining - 1 : 2);
                setRemaining(sisa);
                setError(res.data?.message || `PIN salah. Sisa kesempatan: ${sisa} kali.`);
            } else {
                setError('Gagal memverifikasi PIN. Silakan coba lagi.');
            }
        } finally {
            submittingRef.current = false;
            setLoading(false);
        }
    }, [isLockedOut, remaining, unlockScreen]);

    const handleDigitPress = useCallback((digit) => {
        if (submittingRef.current || isLockedOut || pinRef.current.length >= 6) return;
        setError('');
        const nextVal = pinRef.current + digit;
        pinRef.current = nextVal;
        setPin(nextVal);
        if (nextVal.length === 6) {
            submitPin(nextVal);
        }
    }, [isLockedOut, submitPin]);

    const handleBackspace = useCallback(() => {
        if (submittingRef.current || isLockedOut) return;
        pinRef.current = pinRef.current.slice(0, -1);
        setPin(pinRef.current);
        setError('');
    }, [isLockedOut]);

    const handleClear = useCallback(() => {
        if (submittingRef.current || isLockedOut) return;
        pinRef.current = '';
        setPin('');
        setError('');
    }, [isLockedOut]);

    useEffect(() => {
        if (!isScreenLocked || !user?.has_pin || isLockedOut || loading) return undefined;

        const handleKeyDown = (e) => {
            if (e.ctrlKey || e.metaKey || e.altKey || e.repeat) return;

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
    }, [isScreenLocked, user?.has_pin, isLockedOut, loading, handleDigitPress, handleBackspace, handleClear]);

    if (!isScreenLocked || !user || !user.has_pin) {
        return null;
    }

    const handleLogout = () => {
        router.post(route('logout'));
    };

    return (
        <div
            role="dialog"
            aria-modal="true"
            aria-label="Layar Terkunci"
            className="fixed inset-0 z-[99999] bg-[#0B1527]/75 backdrop-blur-md animate-pin-backdrop flex items-center justify-center p-4 select-none overflow-y-auto"
        >
            <div className={shake ? 'animate-shake w-full max-w-[720px]' : 'w-full max-w-[720px]'}>
                <div className="w-full rounded-[28px] overflow-hidden bg-[#0D1B30] shadow-[0_24px_70px_-20px_rgba(15,30,54,0.35)] grid grid-cols-1 md:grid-cols-[275px_minmax(0,1fr)] animate-pin-vault">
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
                                <p className="text-[10px] text-slate-300/80 uppercase tracking-wider">Internal Karyawan</p>
                            </div>
                        </div>

                        <div className="relative my-5 md:my-6 flex flex-col items-center text-center gap-3 w-full">
                            <div className="relative shrink-0">
                                <FotoAnggota
                                    nama={user.name}
                                    fotoUrl={user.foto_url}
                                    ukuran="lg"
                                    className="w-16 h-16 md:w-[72px] md:h-[72px] ring-2 ring-white/25 shadow-lg"
                                />
                                <div className="absolute -bottom-1 -right-1 bg-emerald-500 text-white p-1 rounded-full shadow ring-2 ring-[#102340]">
                                    <Lock size={11} className="stroke-[2.5]" />
                                </div>
                            </div>

                            <div className="min-w-0 w-full flex flex-col items-center">
                                <h3 className="text-base md:text-lg font-bold text-white tracking-tight leading-snug max-w-full truncate">
                                    {user.name}
                                </h3>
                                <p className="text-xs text-slate-300/85 font-mono mt-0.5 truncate">
                                    {user.no_karyawan ? `NIK: ${user.no_karyawan}` : 'Sesi Terkunci'}
                                </p>
                                <div className="mt-2.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-amber-200 text-[11px] font-medium">
                                    <span className="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse" />
                                    Sesi terkunci otomatis
                                </div>
                            </div>
                        </div>

                        <p className="relative hidden md:flex items-center justify-center gap-1.5 text-[11px] text-slate-300/80 pt-3.5 border-t border-white/[0.08] w-full">
                            <Lock size={12} className="text-emerald-300 shrink-0" />
                            Sesi dilindungi enkripsi PIN 6 digit
                        </p>
                    </div>

                    {/* Panel Kanan: Workspace PIN Pure White */}
                    <div className="bg-white rounded-b-[28px] md:rounded-bl-none md:rounded-r-[28px] p-6 sm:p-8 md:p-9 md:min-h-[380px] flex flex-col justify-between text-center">
                        <div className="my-auto py-1">
                            <h2 className="text-lg sm:text-xl font-bold text-[#0F1E36] tracking-tight">
                                Buka Kunci Sesi
                            </h2>
                            <p className="text-xs text-slate-500 mt-1.5 max-w-[290px] mx-auto leading-relaxed">
                                Masukkan 6 digit PIN keamanan akun Anda untuk melanjutkan pekerjaan.
                            </p>

                            <div className="mt-6 flex justify-center">
                                <PinCodeInput
                                    value={pin}
                                    variant="boxes"
                                    size="lg"
                                    invalid={Boolean(error)}
                                    disabled={loading || isLockedOut}
                                    readOnlyKeyboard
                                    ariaLabel="Masukkan 6 digit PIN untuk membuka kunci"
                                />
                            </div>

                            <div className="mt-3.5 min-h-[30px] flex items-center justify-center px-2">
                                {loading ? (
                                    <div className="inline-flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                                        <RefreshCw size={13} className="animate-spin text-[#0F1E36]" />
                                        Memverifikasi PIN...
                                    </div>
                                ) : error ? (
                                    <div
                                        role="alert"
                                        className={`inline-flex items-center gap-1.5 text-xs font-semibold ${
                                            isLockedOut || remaining === 0 || remaining === 1
                                                ? 'text-rose-600'
                                                : 'text-amber-700'
                                        }`}
                                    >
                                        <ShieldAlert size={14} className="shrink-0" />
                                        <span>{error}</span>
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
                                    disabled={loading || isLockedOut}
                                    hasValue={pin.length > 0}
                                />
                            </div>
                        </div>

                        <div className="mt-5 pt-4 border-t border-slate-100 w-full flex items-center justify-between text-xs">
                            <span className="text-slate-500">Bukan akun Anda?</span>
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={loading}
                                className="inline-flex items-center gap-1.5 text-rose-600 hover:text-rose-700 font-semibold px-2.5 py-1 rounded-lg hover:bg-rose-50 transition-colors cursor-pointer"
                            >
                                <LogOut size={13} />
                                Ganti Akun (Logout)
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}
