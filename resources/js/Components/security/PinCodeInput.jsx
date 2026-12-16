import { useEffect, useRef, useState } from 'react';

const BOX_SIZE_MAP = {
    sm: 'w-10 h-11 rounded-xl',
    md: 'w-11 h-12 rounded-2xl',
    lg: 'w-11 h-[52px] sm:w-12 sm:h-[56px] rounded-2xl',
};

const UNDERLINE_SIZE_MAP = {
    sm: 'w-9 h-10',
    md: 'w-10 h-11',
    lg: 'w-11 h-12',
};

const DOT_SIZE_MAP = {
    sm: 'w-2.5 h-2.5',
    md: 'w-3 h-3',
    lg: 'w-3.5 h-3.5',
};

const NAV_KEYS_BLOCKED = new Set(['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End']);

function syncCaretToEnd(el) {
    if (!el) return;
    try {
        const len = el.value.length;
        el.setSelectionRange(len, len);
    } catch {
        // Abaikan jika tipe input atau browser menolak setSelectionRange
    }
}

export default function PinCodeInput({
    id,
    value = '',
    onChange = () => {},
    onComplete,
    disabled = false,
    invalid = false,
    autoFocus = false,
    readOnlyKeyboard = false,
    variant = 'boxes',
    size = 'md',
    accent = 'navy',
    dataTour,
    dataAutofocus,
    ariaLabel = 'PIN Keamanan 6 Digit',
    inputRef: externalRef,
    className = '',
}) {
    const internalRef = useRef(null);
    const resolvedRef = externalRef ?? internalRef;
    const [focused, setFocused] = useState(false);

    useEffect(() => {
        if (!autoFocus || readOnlyKeyboard || disabled) return undefined;
        const timer = window.setTimeout(() => {
            resolvedRef.current?.focus({ preventScroll: true });
            syncCaretToEnd(resolvedRef.current);
        }, 60);
        return () => window.clearTimeout(timer);
    }, [autoFocus, readOnlyKeyboard, disabled, resolvedRef]);

    const normalized = String(value ?? '').replace(/\D/g, '').slice(0, 6);
    const isComplete = normalized.length === 6 && !invalid;
    const boxSizeCls = BOX_SIZE_MAP[size] ?? BOX_SIZE_MAP.md;
    const underlineSizeCls = UNDERLINE_SIZE_MAP[size] ?? UNDERLINE_SIZE_MAP.md;
    const dotSizeCls = DOT_SIZE_MAP[size] ?? DOT_SIZE_MAP.md;
    const gapCls = variant === 'dots'
        ? 'gap-4 sm:gap-5'
        : size === 'sm'
            ? 'gap-2'
            : 'gap-2 sm:gap-2.5';

    function handleInputChange(e) {
        if (disabled) return;
        const clean = e.target.value.replace(/\D/g, '').slice(0, 6);
        onChange(clean);
        if (clean.length === 6 && clean !== normalized && typeof onComplete === 'function') {
            onComplete(clean);
        }
    }

    return (
        <div
            className={`relative inline-flex items-center justify-center ${gapCls} select-none ${
                disabled ? 'opacity-65' : ''
            } ${className}`}
            onClick={() => {
                if (!readOnlyKeyboard && !disabled) {
                    resolvedRef.current?.focus();
                    syncCaretToEnd(resolvedRef.current);
                }
            }}
        >
            {!readOnlyKeyboard && (
                <input
                    ref={resolvedRef}
                    id={id}
                    type="text"
                    inputMode="numeric"
                    pattern="[0-9]*"
                    autoComplete="off"
                    autoCorrect="off"
                    autoCapitalize="off"
                    spellCheck={false}
                    data-lpignore="true"
                    data-1p-ignore="true"
                    data-bwignore="true"
                    maxLength={6}
                    value={normalized}
                    disabled={disabled}
                    aria-label={ariaLabel}
                    aria-invalid={invalid ? 'true' : undefined}
                    data-tour={dataTour}
                    data-autofocus={dataAutofocus}
                    style={{ WebkitTextSecurity: 'disc' }}
                    onFocus={(e) => {
                        setFocused(true);
                        syncCaretToEnd(e.currentTarget);
                    }}
                    onBlur={() => setFocused(false)}
                    onClick={(e) => syncCaretToEnd(e.currentTarget)}
                    onSelect={(e) => syncCaretToEnd(e.currentTarget)}
                    onKeyUp={(e) => syncCaretToEnd(e.currentTarget)}
                    onKeyDown={(e) => {
                        if (NAV_KEYS_BLOCKED.has(e.key)) {
                            e.preventDefault();
                            syncCaretToEnd(e.currentTarget);
                        }
                    }}
                    onChange={handleInputChange}
                    className="absolute inset-0 w-full h-full opacity-0 cursor-text disabled:cursor-not-allowed z-10"
                />
            )}

            {[0, 1, 2, 3, 4, 5].map((idx) => {
                const isFilled = normalized.length > idx;
                const isActive = !disabled && (
                    readOnlyKeyboard
                        ? normalized.length === idx
                        : focused && (normalized.length === idx || (normalized.length === 6 && idx === 5))
                );

                let dotTone = 'bg-[#0F1E36]';
                if (invalid) {
                    dotTone = 'bg-rose-600';
                } else if (accent === 'green' || isComplete) {
                    dotTone = 'bg-brand-green-dark';
                }

                const caretTone = accent === 'green' ? 'bg-brand-green' : 'bg-[#0F1E36]';

                if (variant === 'dots') {
                    let dotCircleCls = 'w-3.5 h-3.5 rounded-full border-[1.5px] border-slate-300 bg-transparent';
                    if (isFilled) {
                        dotCircleCls = `w-3.5 h-3.5 rounded-full animate-scale-up ${dotTone}`;
                    } else if (invalid) {
                        dotCircleCls = 'w-3.5 h-3.5 rounded-full border-2 border-rose-400 bg-rose-50/50';
                    } else if (isActive) {
                        dotCircleCls = accent === 'green'
                            ? 'w-3.5 h-3.5 rounded-full border-2 border-brand-green bg-white ring-4 ring-brand-green/15'
                            : 'w-3.5 h-3.5 rounded-full border-2 border-[#0F1E36] bg-white ring-4 ring-[#0F1E36]/10';
                    }

                    return (
                        <div key={idx} aria-hidden="true" className="flex items-center justify-center py-2">
                            <span className={`block transition-all duration-200 ease-out ${dotCircleCls}`} />
                        </div>
                    );
                }

                if (variant === 'underline') {
                    let lineCls = 'border-slate-200';
                    if (invalid) {
                        lineCls = 'border-rose-500';
                    } else if (isActive) {
                        lineCls = accent === 'green' ? 'border-brand-green' : 'border-[#0F1E36]';
                    } else if (isComplete) {
                        lineCls = 'border-emerald-600';
                    } else if (isFilled) {
                        lineCls = 'border-slate-400';
                    }

                    return (
                        <div
                            key={idx}
                            aria-hidden="true"
                            className={`${underlineSizeCls} border-b-2 flex items-center justify-center transition-colors duration-200 ease-out ${lineCls}`}
                        >
                            {isFilled ? (
                                <span className={`${dotSizeCls} rounded-full animate-scale-up ${dotTone}`} />
                            ) : isActive ? (
                                <span className={`w-[2px] h-5 rounded-full animate-pin-caret ${caretTone}`} />
                            ) : null}
                        </div>
                    );
                }

                // Default: segmented boxes halus (Konsep 2 Executive Split-Card & form)
                let boxCls = 'border-slate-200/85 bg-slate-50/55 hover:border-slate-300/90';
                if (invalid) {
                    boxCls = 'border-rose-400/90 bg-rose-50/45 ring-2 ring-rose-200/60';
                } else if (isActive) {
                    boxCls = accent === 'green'
                        ? 'border-brand-green/80 bg-white ring-[3px] ring-brand-green/15 shadow-[0_2px_10px_-3px_rgba(22,163,74,0.16)]'
                        : 'border-[#0F1E36]/75 bg-white ring-[3px] ring-[#0F1E36]/10 shadow-[0_2px_10px_-3px_rgba(15,30,54,0.12)]';
                } else if (isComplete) {
                    boxCls = 'border-emerald-500/65 bg-emerald-50/30';
                } else if (isFilled) {
                    boxCls = 'border-slate-300/90 bg-white shadow-[0_1px_3px_rgba(15,30,54,0.06)]';
                }

                return (
                    <div
                        key={idx}
                        aria-hidden="true"
                        className={`${boxSizeCls} border flex items-center justify-center transition-all duration-200 ease-out ${boxCls}`}
                    >
                        {isFilled ? (
                            <span className={`${dotSizeCls} rounded-full animate-scale-up ${dotTone}`} />
                        ) : isActive ? (
                            <span className={`w-[2px] h-5 rounded-full animate-pin-caret ${caretTone}`} />
                        ) : (
                            <span className="w-1.5 h-1.5 rounded-full bg-slate-300/75 transition-opacity duration-200" />
                        )}
                    </div>
                );
            })}
        </div>
    );
}
