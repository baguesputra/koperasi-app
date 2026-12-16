import { useEffect, useState } from 'react';
import { ChevronDown, Delete, Keyboard } from 'lucide-react';

function detectTouchOrMobile() {
    if (typeof window === 'undefined') return false;
    return window.matchMedia('(pointer: coarse)').matches || window.innerWidth < 768;
}

export default function AdaptivePinKeypad({
    onDigit,
    onBackspace,
    onClear,
    clearLabel = 'Hapus',
    disabled = false,
    hasValue = false,
}) {
    const [showKeypad, setShowKeypad] = useState(detectTouchOrMobile);

    useEffect(() => {
        const mq = window.matchMedia('(pointer: coarse)');
        const update = () => {
            if (mq.matches || window.innerWidth < 768) {
                setShowKeypad(true);
            }
        };
        update();
        window.addEventListener('resize', update);
        return () => window.removeEventListener('resize', update);
    }, []);

    const tabIdx = showKeypad ? 0 : -1;

    return (
        <div className="w-full space-y-2.5">
            <div className="flex flex-wrap items-center justify-center gap-2 text-xs text-slate-500">
                <span className="inline-flex items-center gap-1.5">
                    <Keyboard size={14} className="text-slate-400" aria-hidden="true" />
                    <span>Ketik lewat keyboard</span>
                </span>
                <span className="text-slate-300" aria-hidden="true">•</span>
                <button
                    type="button"
                    onClick={() => setShowKeypad((v) => !v)}
                    aria-expanded={showKeypad}
                    className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100/75 hover:bg-slate-100 text-xs font-semibold text-slate-600 hover:text-[#0F1E36] transition-all duration-150 cursor-pointer"
                >
                    <span>{showKeypad ? 'Sembunyikan keypad' : 'Tampilkan keypad'}</span>
                    <ChevronDown
                        size={13}
                        className={`transition-transform duration-200 ease-out ${showKeypad ? 'rotate-180' : ''}`}
                    />
                </button>
            </div>

            <div
                aria-hidden={!showKeypad}
                className={`grid transition-[grid-template-rows,opacity] duration-300 ease-out ${
                    showKeypad ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0 pointer-events-none'
                }`}
            >
                <div className="overflow-hidden">
                    <div className="grid grid-cols-3 gap-x-2.5 gap-y-2 max-w-[264px] w-full mx-auto pt-2">
                        {[1, 2, 3, 4, 5, 6, 7, 8, 9].map((digit) => (
                            <button
                                key={digit}
                                type="button"
                                tabIndex={tabIdx}
                                disabled={disabled}
                                onMouseDown={(e) => e.preventDefault()}
                                onClick={() => onDigit(String(digit))}
                                className="h-12 rounded-2xl bg-slate-50/55 hover:bg-slate-100/90 active:bg-slate-200/80 active:scale-[0.94] text-[#0F1E36] text-xl font-medium tabular-nums border border-transparent hover:border-slate-200/75 flex items-center justify-center transition-all duration-150 ease-out disabled:opacity-40 cursor-pointer"
                            >
                                {digit}
                            </button>
                        ))}
                        <button
                            type="button"
                            tabIndex={tabIdx}
                            disabled={disabled || !hasValue}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={onClear}
                            className="h-12 rounded-2xl bg-transparent hover:bg-slate-100/80 active:scale-[0.95] text-xs font-semibold text-slate-500 hover:text-[#0F1E36] flex items-center justify-center transition-all duration-150 ease-out disabled:opacity-35 cursor-pointer"
                        >
                            {clearLabel}
                        </button>
                        <button
                            type="button"
                            tabIndex={tabIdx}
                            disabled={disabled}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={() => onDigit('0')}
                            className="h-12 rounded-2xl bg-slate-50/55 hover:bg-slate-100/90 active:bg-slate-200/80 active:scale-[0.94] text-[#0F1E36] text-xl font-medium tabular-nums border border-transparent hover:border-slate-200/75 flex items-center justify-center transition-all duration-150 ease-out disabled:opacity-40 cursor-pointer"
                        >
                            0
                        </button>
                        <button
                            type="button"
                            tabIndex={tabIdx}
                            disabled={disabled || !hasValue}
                            onMouseDown={(e) => e.preventDefault()}
                            onClick={onBackspace}
                            aria-label="Hapus satu angka"
                            className="h-12 rounded-2xl bg-transparent hover:bg-slate-100/80 active:scale-[0.95] text-slate-600 hover:text-[#0F1E36] flex items-center justify-center transition-all duration-150 ease-out disabled:opacity-35 cursor-pointer"
                        >
                            <Delete size={19} className="stroke-[1.7]" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
