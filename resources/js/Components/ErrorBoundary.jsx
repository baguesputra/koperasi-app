import { Component } from 'react';
import { AlertTriangle, RotateCcw } from 'lucide-react';

export default class ErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { hasError: false };
    }

    static getDerivedStateFromError() {
        return { hasError: true };
    }

    componentDidCatch(error, info) {
        if (import.meta.env.DEV) {
            console.error('React ErrorBoundary caught error:', error, info);
        }
    }

    render() {
        if (!this.state.hasError) {
            return this.props.children;
        }

        return (
            <div className="min-h-screen bg-slate-50 flex items-center justify-center px-6 py-12 relative overflow-hidden">
                <div className="absolute -top-28 -right-28 w-96 h-96 rounded-full bg-brand-green/5" />
                <div className="absolute -bottom-32 -left-28 w-[28rem] h-[28rem] rounded-full bg-brand-navy/5" />

                <div className="relative w-full max-w-lg text-center">
                    <div className="w-20 h-20 mx-auto mb-6 rounded-2xl bg-white border border-slate-100 shadow-sm flex items-center justify-center text-amber-500">
                        <AlertTriangle size={36} />
                    </div>

                    <p className="text-sm font-bold tracking-widest uppercase text-slate-400 mb-2">
                        Kendala Tampilan
                    </p>
                    <h1 className="text-2xl sm:text-3xl font-bold text-slate-800 mb-3">
                        Terjadi kesalahan pada tampilan halaman.
                    </h1>
                    <p className="text-base text-slate-500 leading-relaxed mb-7">
                        Silakan muat ulang halaman. Jika kendala terus muncul, kembali ke Dashboard utama.
                    </p>

                    <div className="flex items-center justify-center gap-3 flex-wrap">
                        <button
                            type="button"
                            onClick={() => window.location.reload()}
                            className="inline-flex items-center justify-center gap-2 rounded-xl bg-brand-green px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-green-dark transition"
                        >
                            <RotateCcw size={16} />
                            Muat Ulang Halaman
                        </button>
                        <a
                            href="/dashboard"
                            className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm hover:bg-slate-50 transition"
                        >
                            Kembali ke Dashboard
                        </a>
                    </div>
                </div>
            </div>
        );
    }
}
