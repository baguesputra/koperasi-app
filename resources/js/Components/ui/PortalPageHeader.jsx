import { Link } from '@inertiajs/react';
import { ArrowLeft, HelpCircle } from 'lucide-react';

/**
 * Tombol panduan halaman untuk slot `mobileAction` pada MobileHeader Portal.
 */
export function PortalTourMobileButton({ onClick, label = 'Panduan cara mengisi' }) {
    if (!onClick) return null;

    return (
        <button
            type="button"
            onClick={onClick}
            aria-label={label}
            title={label}
            className="w-9 h-9 rounded-full inline-flex items-center justify-center text-slate-500 hover:text-brand-navy hover:bg-slate-100 active:scale-95 transition-all cursor-pointer"
        >
            <HelpCircle size={18} aria-hidden="true" />
        </button>
    );
}

/**
 * Header navigasi atas seragam untuk sub-halaman Portal Anggota di desktop.
 */
export default function PortalPageHeader({
    backHref,
    backLabel = 'Kembali ke Beranda',
    onStartTour = null,
    tourLabel = 'Cara Mengisi',
    rightExtra = null,
    className = 'mb-5',
}) {
    return (
        <div className={`hidden sm:flex items-center justify-between gap-3 ${className}`}>
            <Link
                href={backHref ?? route('portal.dashboard')}
                className="inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-brand-navy transition-colors rounded-lg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
            >
                <ArrowLeft size={16} aria-hidden="true" />
                <span>{backLabel}</span>
            </Link>

            {(rightExtra || onStartTour) && (
                <div className="flex items-center gap-2 shrink-0">
                    {rightExtra}
                    {onStartTour && (
                        <button
                            type="button"
                            onClick={onStartTour}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-slate-200/95 bg-white text-xs font-semibold text-slate-600 hover:text-brand-navy hover:border-slate-300 shadow-2xs transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
                        >
                            <HelpCircle size={14} className="text-brand-green-dark" aria-hidden="true" />
                            <span>{tourLabel}</span>
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
