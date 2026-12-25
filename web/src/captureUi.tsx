import { useEffect, useState, type ReactNode } from 'react';

/** The v0.8.17 phone look: white cards on slate-50, slate-900 actions, emerald for done and synced. */
export const PRIMARY =
    'flex w-full items-center justify-center gap-2 rounded-2xl bg-slate-900 px-4 py-3.5 text-sm font-semibold text-white shadow-md transition hover:bg-slate-800 disabled:bg-slate-400';
export const CONFIRM =
    'flex w-full items-center justify-center gap-2 rounded-2xl bg-emerald-600 px-4 py-3.5 text-sm font-semibold text-white shadow-md transition hover:bg-emerald-500 disabled:bg-slate-400';
export const SECONDARY =
    'block w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:opacity-40';
export const LINK = 'block w-full py-2 text-xs font-medium text-slate-500';
export const FIELD =
    'w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500';
export const CHIP = 'rounded-full border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100';
export const CHIP_ON = 'rounded-full border border-slate-900 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white';
export const NOTE = 'rounded-xl border border-slate-200/70 bg-slate-50 p-2.5 text-[11px] leading-relaxed text-slate-500';
export const PANEL = 'space-y-2 rounded-xl border border-slate-200/80 bg-slate-50 p-3 text-xs text-slate-700';
export const BADGE = 'inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-semibold text-emerald-700';
export const STEPS = 8;

export const Request = ({ children }: { children: ReactNode }) => (
    <h1 className="text-base font-bold leading-snug text-slate-900">{children}</h1>
);

export const Chevron = () => (
    <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 5l7 7-7 7" />
    </svg>
);

export const CameraIcon = ({ className = 'h-4 w-4' }: { className?: string }) => (
    <svg className={className} fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"
        />
    </svg>
);

/** A ✓ line in the welcome card. */
export const Tick = ({ children }: { children: ReactNode }) => (
    <div className="flex items-start gap-2">
        <span className="font-bold text-emerald-600">✓</span>
        <span>{children}</span>
    </div>
);

/** The dark toast in the bottom corner; disappears after a few seconds. */
export function Toast({ message, onDone }: { message: string | null; onDone: () => void }) {
    const [shown, setShown] = useState(message);

    useEffect(() => {
        setShown(message);

        if (message === null) {
            return;
        }

        const timer = window.setTimeout(() => {
            setShown(null);
            onDone();
        }, 3600);

        return () => window.clearTimeout(timer);
    }, [message, onDone]);

    if (shown === null) {
        return null;
    }

    return (
        <div role="status" className="fixed bottom-5 right-5 left-5 z-50 mx-auto flex max-w-sm items-center gap-3 rounded-xl border border-slate-700 bg-slate-900 px-4 py-3 text-white shadow-xl">
            <span className="h-2.5 w-2.5 shrink-0 rounded-full bg-emerald-400" />
            <p className="text-xs leading-relaxed">{shown}</p>
        </div>
    );
}

/** One phone screen: Back, Step N of 8 and the upload pill on top, one white card, then the actions. */
export function Screen({ step, onBack, progress, onStop, notice, error, queued, synced, center, children, actions, after }: {
    /** Which of the eight stages this screen belongs to. */
    step?: number;
    onBack?: () => void;
    /** A short eyebrow over the card, such as "Room 2 · Kitchen". */
    progress?: string;
    onStop?: () => void;
    notice?: ReactNode;
    error?: string | null;
    /** Photos and answers still waiting on the phone. */
    queued?: number;
    /** Photos already uploaded. */
    synced?: number;
    center?: boolean;
    children: ReactNode;
    actions?: ReactNode;
    /** A second card under the first, such as the privacy notice. */
    after?: ReactNode;
}) {
    const waiting = queued ?? 0;
    const uploaded = synced ?? 0;
    const pill = waiting > 0 ? `${waiting} saved on phone` : uploaded > 0 ? `${uploaded} compressed & synced` : 'Queue ready · Offline safe';

    return (
        <main className="mx-auto flex min-h-[100dvh] max-w-md flex-col bg-slate-50 font-sans text-slate-900 antialiased">
            <header className="sticky top-[var(--env-bar,0px)] z-10 bg-white">
                <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-2.5">
                    <div className="flex min-w-0 items-center gap-2">
                        <button
                            type="button"
                            className={`flex items-center gap-1 rounded-lg px-1.5 py-1 text-xs font-medium text-slate-500 hover:bg-slate-100 hover:text-slate-900 ${onBack === undefined ? 'invisible' : ''}`}
                            onClick={onBack}
                            tabIndex={onBack === undefined ? -1 : 0}
                            aria-hidden={onBack === undefined}
                        >
                            <svg className="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 19l-7-7 7-7" />
                            </svg>
                            Back
                        </button>
                        <span className="truncate text-[11px] font-semibold text-slate-400">
                            {step === undefined ? 'PropertyTrail' : `Step ${step} of ${STEPS}`}
                        </span>
                    </div>
                    <span
                        className={`flex shrink-0 items-center gap-1.5 rounded-full border px-2.5 py-1 text-[10px] font-medium ${
                            waiting > 0 ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                        }`}
                    >
                        <span className={`h-1.5 w-1.5 animate-pulse rounded-full ${waiting > 0 ? 'bg-amber-500' : 'bg-emerald-500'}`} />
                        {pill}
                    </span>
                </div>
                <div className="h-1 w-full bg-slate-100">
                    <div className="h-full bg-emerald-600 transition-all duration-300" style={{ width: `${((step ?? 0) / STEPS) * 100}%` }} />
                </div>
            </header>
            <div className="flex flex-1 flex-col space-y-4 p-4">
                <section
                    className={`space-y-3 rounded-2xl border border-slate-200 bg-white p-4 text-xs leading-relaxed text-slate-600 shadow-sm ${center === true ? 'text-center' : ''}`}
                >
                    {progress !== undefined && (
                        <span className="block text-[10px] font-bold uppercase tracking-wider text-emerald-700">{progress}</span>
                    )}
                    {children}
                </section>
                {after}
                {error !== null && error !== undefined && (
                    <p role="alert" className="rounded-xl border border-red-200 bg-red-50 p-2.5 text-xs text-red-700">{error}</p>
                )}
                {notice}
                <div className="space-y-2">{actions}</div>
                <nav className="flex justify-center gap-4 pt-2 text-[11px] text-slate-400">
                    {/* A new tab, so the page and the progress here are left untouched. */}
                    <a className="underline" href="/help/take-photos-room-by-room" target="_blank" rel="noopener noreferrer">Help</a>
                    {onStop !== undefined && <button type="button" className="underline" onClick={onStop}>Stop</button>}
                </nav>
            </div>
        </main>
    );
}
