import { X } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';

const MAX_WIDTH_CLASSES = {
    sm: 'sm:max-w-[420px]',
    md: 'sm:max-w-lg',
    lg: 'sm:max-w-xl',
};

/**
 * Modal adaptif untuk Portal Anggota tanpa efek geser/getar halaman:
 * - Mobile (< sm): Bottom Sheet halus dari bawah dengan handle pill & safe-area.
 * - Desktop (sm+): Terpusat di tengah layar dengan animasi ringan bebas reflow.
 */
export default function PortalModal({
    show = false,
    onClose = () => {},
    title,
    description = '',
    badge = null,
    maxWidth = 'md',
    closeable = true,
    children,
}) {
    const panelRef = useRef(null);
    const widthClass = MAX_WIDTH_CLASSES[maxWidth] ?? MAX_WIDTH_CLASSES.md;

    useEffect(() => {
        if (!show || typeof document === 'undefined') return undefined;

        const html = document.documentElement;
        const prevOverflow = html.style.overflow;
        const prevPaddingRight = html.style.paddingRight;

        const supportsGutter = typeof CSS !== 'undefined' && CSS.supports?.('scrollbar-gutter', 'stable');
        const scrollbarGap = window.innerWidth - html.clientWidth;

        html.style.overflow = 'hidden';
        if (!supportsGutter && scrollbarGap > 0) {
            html.style.paddingRight = `${scrollbarGap}px`;
        }

        const focusTimer = window.setTimeout(() => {
            const panel = panelRef.current;
            if (!panel) return;
            const target = panel.querySelector('[data-autofocus]:not([disabled]), [autofocus]:not([disabled])');
            if (target && typeof target.focus === 'function') {
                target.focus({ preventScroll: true });
            }
        }, 50);

        const handleKeyDown = (e) => {
            if (e.key === 'Escape' && closeable) {
                e.stopPropagation();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);

        return () => {
            window.clearTimeout(focusTimer);
            window.removeEventListener('keydown', handleKeyDown);
            html.style.overflow = prevOverflow;
            html.style.paddingRight = prevPaddingRight;
        };
    }, [show, closeable, onClose]);

    if (!show || typeof document === 'undefined') {
        return null;
    }

    return createPortal(
        <div
            role="dialog"
            aria-modal="true"
            aria-label={title || 'Dialog'}
            className="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-4"
        >
            <div
                aria-hidden="true"
                onClick={() => closeable && onClose()}
                className="fixed inset-0 bg-[#0B1527]/55 backdrop-blur-[3px] animate-pin-backdrop"
            />

            <div
                ref={panelRef}
                className={`relative z-10 w-full ${widthClass} max-h-[92vh] flex flex-col overflow-hidden bg-white rounded-t-[28px] sm:rounded-3xl border border-slate-200/90 shadow-[0_24px_64px_-16px_rgba(13,27,48,0.35)] animate-portal-sheet sm:animate-portal-modal`}
            >
                {/* Mobile Bottom Sheet Handle Pill */}
                <div className="sm:hidden shrink-0 pt-2.5 pb-1 flex justify-center">
                    <span className="w-10 h-1 rounded-full bg-slate-300/90" aria-hidden="true" />
                </div>

                {(title || badge || closeable) && (
                    <div className="shrink-0 flex items-start justify-between gap-4 px-5 pt-2.5 pb-3.5 sm:px-6 sm:pt-5 sm:pb-4 border-b border-slate-100 bg-white">
                        <div className="min-w-0 flex-1">
                            {title && (
                                <h2 className="text-base sm:text-lg font-bold text-slate-900 tracking-tight">
                                    {title}
                                </h2>
                            )}
                            {description && (
                                <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">
                                    {description}
                                </p>
                            )}
                        </div>
                        <div className="flex items-center gap-2 shrink-0">
                            {badge}
                            {closeable && (
                                <button
                                    type="button"
                                    onClick={onClose}
                                    aria-label="Tutup dialog"
                                    title="Tutup (Esc)"
                                    className="inline-flex items-center justify-center w-8 h-8 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition-colors cursor-pointer"
                                >
                                    <X size={18} />
                                </button>
                            )}
                        </div>
                    </div>
                )}

                {children}
            </div>
        </div>,
        document.body
    );
}
