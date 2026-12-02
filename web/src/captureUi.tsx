import type { ReactNode } from 'react';

/** The look of the tenant's phone screens: white cards on slate, slate-900 actions, emerald for done and synced. */
export const PRIMARY =
    'block w-full rounded-2xl bg-slate-900 px-4 py-3.5 text-sm font-semibold text-white shadow-md transition hover:bg-slate-800 disabled:opacity-40';
export const CONFIRM =
    'block w-full rounded-2xl bg-emerald-600 px-4 py-3.5 text-sm font-semibold text-white shadow-md transition hover:bg-emerald-500 disabled:opacity-40';
export const SECONDARY =
    'block w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-40';
export const LINK = 'block w-full py-2 text-xs font-medium text-slate-500 underline';
export const FIELD = 'w-full rounded-xl border border-slate-300 bg-white p-3 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500';
export const CHIP = 'rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100';
export const NOTE = 'rounded-xl border border-slate-200 bg-slate-50 p-2.5 text-[11px] leading-relaxed text-slate-500';

export const Request = ({ children }: { children: ReactNode }) => (
    <h1 className="text-lg font-bold leading-snug text-slate-900">{children}</h1>
);

/** One short request and one action, sized so a phone never has to scroll. */
export function Screen({ progress, onStop, notice, error, queued, children, actions }: {
    progress?: string;
    onStop?: () => void;
    notice?: ReactNode;
    error?: string | null;
    /** Photos and answers still waiting on the phone; shown in the upload pill. */
    queued?: number;
    children: ReactNode;
    actions?: ReactNode;
}) {
    const waiting = queued ?? 0;

    return (
        <main className="mx-auto flex min-h-[100dvh] max-w-lg flex-col bg-slate-50 font-sans text-slate-900">
            <header className="border-b border-slate-100 bg-white">
                <div className="flex items-center justify-between gap-2 px-4 py-2.5">
                    <span className="truncate text-[11px] font-semibold text-slate-400">{progress ?? 'PropertyTrail'}</span>
                    <span className="flex shrink-0 items-center gap-3 text-xs">
                        <span
                            className={`flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-medium ${
                                waiting > 0 ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            }`}
                        >
                            <span className={`h-1.5 w-1.5 rounded-full ${waiting > 0 ? 'bg-amber-500' : 'bg-emerald-500'}`} />
                            {waiting > 0 ? `${waiting} saved on phone` : 'Queue ready · Offline safe'}
                        </span>
                        {/* A new tab, so the page and the progress here are left untouched. */}
                        <a className="font-medium text-slate-500 underline" href="/help/take-photos-room-by-room" target="_blank" rel="noopener noreferrer">Help</a>
                        {onStop !== undefined && (
                            <button type="button" className="font-medium text-slate-500 underline" onClick={onStop}>Stop</button>
                        )}
                    </span>
                </div>
                <div className="h-1 w-full bg-slate-100"><div className="h-full w-1/3 bg-emerald-600" /></div>
            </header>
            <div className="flex flex-1 flex-col gap-3 p-4">
                <div className="flex flex-1 flex-col items-center justify-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-center text-sm text-slate-600 shadow-sm">
                    {children}
                </div>
                {error !== null && error !== undefined && (
                    <p role="alert" className="rounded-xl border border-red-200 bg-red-50 p-2.5 text-xs text-red-700">{error}</p>
                )}
                {notice}
                <div className="space-y-2">{actions}</div>
            </div>
        </main>
    );
}
