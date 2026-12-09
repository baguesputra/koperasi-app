import { Link } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, HelpCircle, Home } from 'lucide-react';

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
 * Header navigasi atas seragam untuk sub-halaman Portal Anggota di desktop (Architectural Breadcrumb Bar).
 */
export default function PortalPageHeader({
    backHref,
    backLabel = 'Kembali ke Beranda',
    breadcrumbs = null,
    title = null,
    onStartTour = null,
    tourLabel = 'Cara Mengisi',
    rightExtra = null,
    className = 'mb-4',
}) {
    const resolvedBackHref = backHref ?? route('portal.dashboard');
    const items = Array.isArray(breadcrumbs) && breadcrumbs.length > 0
        ? breadcrumbs
        : title
            ? [{ label: 'Beranda', href: resolvedBackHref }, { label: title }]
            : null;

    return (
        <div className={`hidden sm:flex items-center justify-between gap-3 ${className}`}>
            <div className="inline-flex items-center gap-2 min-w-0">
                <Link
                    href={resolvedBackHref}
                    aria-label={backLabel}
                    title={backLabel}
                    className="w-8 h-8 rounded-full inline-flex items-center justify-center bg-white border border-slate-200/95 text-slate-600 shadow-[0_1px_2px_rgba(15,30,54,0.06)] hover:text-brand-navy hover:border-slate-300 hover:bg-slate-50 active:scale-95 transition-all shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
                >
                    <ArrowLeft size={15} aria-hidden="true" />
                </Link>

                {items ? (
                    <nav
                        aria-label="Breadcrumb"
                        className="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white border border-slate-200/85 shadow-[0_1px_2px_rgba(15,30,54,0.04)] text-xs min-w-0"
                    >
                        {items.map((item, idx) => {
                            const isLast = idx === items.length - 1;
                            const isFirst = idx === 0;

                            return (
                                <div key={`${item.label}-${idx}`} className="inline-flex items-center gap-1 min-w-0">
                                    {!isFirst && (
                                        <ChevronRight size={13} className="text-slate-300 shrink-0" aria-hidden="true" />
                                    )}
                                    {item.href && !isLast ? (
                                        <Link
                                            href={item.href}
                                            className="inline-flex items-center gap-1.5 px-1.5 py-0.5 rounded-full text-slate-500 hover:text-brand-navy font-semibold transition-colors whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green"
                                        >
                                            {isFirst && <Home size={12.5} className="text-brand-green-dark shrink-0" aria-hidden="true" />}
                                            <span>{item.label}</span>
                                        </Link>
                                    ) : (
                                        <span
                                            aria-current={isLast ? 'page' : undefined}
                                            className={`truncate ${
                                                isLast
                                                    ? 'px-2 py-0.5 rounded-full bg-[#0F1E36]/[0.06] text-[#0F1E36] font-bold'
                                                    : 'px-1.5 py-0.5 text-slate-500 font-medium whitespace-nowrap'
                                            }`}
                                        >
                                            {item.label}
                                        </span>
                                    )}
                                </div>
                            );
                        })}
                    </nav>
                ) : (
                    <Link
                        href={resolvedBackHref}
                        className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-white border border-slate-200/85 shadow-[0_1px_2px_rgba(15,30,54,0.04)] text-xs font-semibold text-slate-600 hover:text-brand-navy hover:border-slate-300 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
                    >
                        <span>{backLabel}</span>
                    </Link>
                )}
            </div>

            {(rightExtra || onStartTour) && (
                <div className="flex items-center gap-2 shrink-0">
                    {rightExtra}
                    {onStartTour && (
                        <button
                            type="button"
                            onClick={onStartTour}
                            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full border border-slate-200/95 bg-white text-xs font-semibold text-slate-600 hover:text-brand-navy hover:border-slate-300 shadow-[0_1px_2px_rgba(15,30,54,0.05)] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-green focus-visible:ring-offset-2"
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
