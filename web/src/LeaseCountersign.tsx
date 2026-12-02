import { useState } from 'react';
import SignaturePad from './SignaturePad';

export type SignOffIssue = { key: string; room: string; kind: string; note: string; response: string | null; response_note: string | null };

export type Completeness = { rooms: number; photos: number; problems: number; answered: number; resolved: number; reviewed: boolean; landlord_pending: boolean };

type Landlord = { issues: SignOffIssue[]; countersigned_at: string | null; countersigned_by: string | null; countersign_hash?: string | null };

type Props = {
    signOffUrl: string;
    phase: string;
    reference: string;
    signerName: string;
    signedAt: string;
    contentHash: string;
    comment: string | null;
    attention: string[];
    completeness?: Completeness;
    issues: SignOffIssue[];
    countersignedAt: string | null;
    countersignedBy: string | null;
    countersignHash?: string | null;
    superseded: boolean;
    onOpenCopy: () => void;
    headers: () => Record<string, string>;
    onChange: (landlord: Landlord) => void;
};

const choices: Array<[string, string]> = [
    ['acknowledged', 'Acknowledged'],
    ['pre_existing', 'Pre-existing'],
    ['disputed', 'Disputed'],
];

const KIND_LOOK: Record<string, string> = {
    damaged: 'bg-rose-100 text-rose-700',
    broken: 'bg-rose-100 text-rose-700',
    missing: 'bg-amber-100 text-amber-800',
};

const short = (hash: string): string => (hash.length > 24 ? `sha256:${hash.slice(0, 12)}...${hash.slice(-8)}` : hash);

function Tile({ title, badge, good, value, detail }: { title: string; badge: string; good: boolean; value: string; detail: string }) {
    return (
        <div className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="mb-1 flex items-center justify-between text-xs text-slate-500">
                <span>{title}</span>
                <span className={`font-semibold ${good ? 'text-emerald-600' : 'text-amber-600'}`}>{badge}</span>
            </div>
            <p className="text-xl font-bold text-slate-900">{value}</p>
            <p className="mt-1 text-[11px] text-slate-500">{detail}</p>
        </div>
    );
}

/** Staff review what the tenant signed, answer each problem, then countersign the same record. */
export default function LeaseCountersign(props: Props) {
    const { signOffUrl, issues, countersignedAt, countersignedBy, superseded, headers, onChange } = props;
    const [notes, setNotes] = useState<Record<string, string>>({});
    const [name, setName] = useState('');
    const [signature, setSignature] = useState<string | null>(null);
    const [message, setMessage] = useState<string | null>(null);

    async function send(target: string, method: string, body: Record<string, string>): Promise<void> {
        setMessage(null);
        const response = await fetch(target, {
            method,
            credentials: 'same-origin',
            headers: { ...headers(), 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        });
        const payload = (await response.json().catch(() => null)) as { data?: Landlord; message?: string } | null;

        if (!response.ok || payload?.data === undefined) {
            setMessage(payload?.message ?? 'That did not save.');
            return;
        }

        onChange(payload.data);
    }

    const signed = countersignedAt !== null;
    const completeness = props.completeness;
    const needsAttention = props.comment !== null || issues.length > 0 || props.attention.length > 0;
    const unanswered = issues.filter((issue) => issue.response === null).length;

    return (
        <div className="space-y-5 text-sm">
            <div className="flex flex-col justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:flex-row lg:items-center">
                <div>
                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                        <span className="rounded-full bg-slate-900 px-2.5 py-0.5 text-xs font-semibold uppercase tracking-wider text-white">
                            {props.phase} inspection
                        </span>
                        <span
                            className={`rounded-full border px-2.5 py-0.5 text-xs font-semibold ${
                                signed
                                    ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                                    : superseded
                                      ? 'border-slate-200 bg-slate-100 text-slate-600'
                                      : 'border-amber-200 bg-amber-100 text-amber-800'
                            }`}
                        >
                            {signed ? 'Countersigned' : superseded ? 'Replaced by a newer version' : 'Awaiting staff review & countersignature'}
                        </span>
                        <span className="font-mono text-xs text-slate-400">Ref: {props.reference}</span>
                    </div>
                    <p className="text-sm text-slate-600">
                        Signed by tenant: <strong className="text-slate-900">{props.signerName}</strong>, {new Date(props.signedAt).toLocaleString()}
                    </p>
                </div>
                <button
                    type="button"
                    className="rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    onClick={props.onOpenCopy}
                >
                    Open signed copy
                </button>
            </div>

            {needsAttention && (
                <div className="rounded-2xl border-l-4 border-amber-500 bg-amber-50 p-5 shadow-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 className="text-sm font-bold text-amber-950">
                            Needs staff attention before countersigning ({issues.length + (props.comment !== null ? 1 : 0)} items)
                        </h3>
                        {!signed && (
                            <span className="rounded-full bg-amber-200/70 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-wider text-amber-800">
                                Action required
                            </span>
                        )}
                    </div>
                    <div className="mt-2.5 grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div className="rounded-xl border border-amber-200/80 bg-white/90 p-3">
                            <span className="text-[11px] font-semibold uppercase text-amber-800">Tenant sign-off comment / disagreement</span>
                            <p className="mt-1 text-xs italic text-slate-800">{props.comment === null ? 'No comment added.' : `"${props.comment}"`}</p>
                        </div>
                        <div className="rounded-xl border border-amber-200/80 bg-white/90 p-3">
                            <span className="text-[11px] font-semibold uppercase text-amber-800">Reported defects</span>
                            <p className="mt-1 text-xs text-slate-800">
                                {issues.length === 0
                                    ? 'None reported.'
                                    : issues.map((issue, index) => `${index + 1}. ${issue.room} ${issue.kind}`).join(' · ')}
                            </p>
                        </div>
                    </div>
                    {props.attention.length > 0 && (
                        <p className="mt-2 text-xs text-amber-900">
                            {props.attention.join(' ')} Signed by the tenant for their own observations; not agreed by the landlord.
                        </p>
                    )}
                </div>
            )}

            {completeness !== undefined && (
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <Tile title="Rooms captured" badge="Signed" good value={`${completeness.rooms} Rooms`} detail="In the tenant's sealed record" />
                    <Tile title="Photos" badge="Sealed" good value={`${completeness.photos} Photos`} detail="Corners, extras and close-ups" />
                    <Tile
                        title="Problems answered"
                        badge={completeness.reviewed ? 'Done' : `${completeness.problems - completeness.answered} open`}
                        good={completeness.reviewed}
                        value={`${completeness.answered} / ${completeness.problems}`}
                        detail="Staff answers to the tenant's reports"
                    />
                    <Tile
                        title="Resolved"
                        badge={completeness.resolved === completeness.problems ? 'All' : 'Tracking'}
                        good={completeness.resolved === completeness.problems}
                        value={`${completeness.resolved} / ${completeness.problems}`}
                        detail="Repaired or verified since"
                    />
                </div>
            )}

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                <div className="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:col-span-7">
                    <div className="flex items-center justify-between border-b border-slate-100 pb-4">
                        <div>
                            <h3 className="text-base font-bold text-slate-900">Problem &amp; flag lifecycle</h3>
                            <p className="text-xs text-slate-500">Staff answers are added to the countersigned record without changing the tenant&apos;s hash.</p>
                        </div>
                        <span className="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs text-slate-700">{issues.length} items</span>
                    </div>
                    {issues.length === 0 && <p className="text-xs text-slate-500">The tenant reported no problems.</p>}
                    {issues.map((issue) => (
                        <div key={issue.key} className="space-y-3 rounded-xl border border-slate-200 bg-slate-50/50 p-4">
                            <div>
                                <div className="flex items-center gap-2">
                                    <span className="text-xs font-bold text-slate-900">{issue.room}</span>
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${KIND_LOOK[issue.kind] ?? 'bg-slate-200 text-slate-700'}`}>
                                        {issue.kind}
                                    </span>
                                </div>
                                <p className="mt-1 text-xs text-slate-600">Tenant note: &quot;{issue.note}&quot;</p>
                            </div>
                            <div className="grid grid-cols-1 gap-3 border-t border-slate-200/70 pt-2 sm:grid-cols-2">
                                <div>
                                    <span className="mb-1 block text-[11px] font-semibold text-slate-600">Staff disposition</span>
                                    <div className="flex flex-wrap gap-1.5">
                                        {choices.map(([value, label]) => (
                                            <button
                                                key={value}
                                                type="button"
                                                disabled={signed || superseded}
                                                className={`rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition disabled:opacity-60 ${
                                                    issue.response === value
                                                        ? 'border-slate-900 bg-slate-900 text-white'
                                                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                                }`}
                                                onClick={() =>
                                                    void send(`${signOffUrl}/issues/${issue.key}`, 'PUT', {
                                                        response: value,
                                                        note: notes[issue.key] ?? issue.response_note ?? '',
                                                    })
                                                }
                                            >
                                                {label}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <label className="block text-[11px] font-semibold text-slate-600">
                                    Staff note (in the final copy)
                                    <input
                                        className="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-normal text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                        aria-label={`Note on ${issue.room} ${issue.kind}`}
                                        placeholder="Needed to dispute"
                                        disabled={signed || superseded}
                                        value={notes[issue.key] ?? issue.response_note ?? ''}
                                        onChange={(event) => setNotes({ ...notes, [issue.key]: event.target.value })}
                                    />
                                </label>
                            </div>
                        </div>
                    ))}
                </div>

                <div className="flex flex-col justify-between space-y-5 rounded-2xl border border-slate-800 bg-slate-900 p-5 text-white shadow-md lg:col-span-5">
                    <div className="space-y-4">
                        <div className="flex items-center justify-between">
                            <h3 className="text-base font-bold">Two-stage hash chain</h3>
                            <span className="rounded-full border border-emerald-500/30 bg-emerald-500/20 px-2.5 py-0.5 font-mono text-[11px] text-emerald-300">
                                SHA-256
                            </span>
                        </div>
                        <p className="text-xs leading-relaxed text-slate-400">
                            Countersigning wraps the tenant&apos;s sealed record hash inside a second hash, so the chain of custody stays unbroken.
                        </p>
                        <div className="space-y-1.5 rounded-xl border border-slate-700 bg-slate-800/90 p-3.5">
                            <div className="flex items-center justify-between">
                                <span className="text-[11px] font-semibold uppercase tracking-wider text-emerald-400">Stage 1 · Tenant signed record</span>
                                <span className="text-[10px] text-slate-400">Immutable</span>
                            </div>
                            <p className="text-[11px] text-slate-300">
                                Covers rooms, photo hashes, meters, keys, inventory, the comment and the declarations.
                            </p>
                            <div className="break-all rounded-lg border border-slate-800 bg-slate-950 px-2.5 py-1.5 font-mono text-[11px] text-emerald-300" title={props.contentHash}>
                                {short(props.contentHash)}
                            </div>
                        </div>
                        <div className="flex justify-center">
                            <div className="flex h-6 w-6 items-center justify-center rounded-full border border-slate-700 bg-slate-800 text-slate-400">↓</div>
                        </div>
                        <div
                            className={`space-y-1.5 rounded-xl p-3.5 ${
                                signed ? 'border border-emerald-500/60 bg-slate-800/90' : 'border border-dashed border-slate-600 bg-slate-800/50'
                            }`}
                        >
                            <div className="flex items-center justify-between">
                                <span className={`text-[11px] font-semibold uppercase tracking-wider ${signed ? 'text-emerald-400' : 'text-amber-400'}`}>
                                    Stage 2 · Landlord countersignature
                                </span>
                                <span className={`text-[10px] ${signed ? 'text-emerald-300' : 'text-amber-300'}`}>{signed ? 'Sealed' : 'Pending'}</span>
                            </div>
                            <p className="text-[11px] text-slate-300">Wraps the Stage 1 hash, staff answers, staff notes and the staff signature.</p>
                            <div
                                className={`break-all rounded-lg border border-slate-800 px-2.5 py-1.5 font-mono text-[11px] ${
                                    signed ? 'bg-slate-950 text-emerald-300' : 'bg-slate-950/70 text-slate-400'
                                }`}
                                title={props.countersignHash ?? undefined}
                            >
                                {signed
                                    ? props.countersignHash
                                        ? short(props.countersignHash)
                                        : 'Sealed'
                                    : 'Awaiting countersignature...'}
                            </div>
                            {signed && countersignedAt !== null && (
                                <p className="text-[11px] text-emerald-300">
                                    Countersigned by {countersignedBy} on {new Date(countersignedAt).toLocaleString()}.
                                </p>
                            )}
                        </div>
                    </div>
                    {!signed && !superseded && (
                        <div className="space-y-2.5 pt-2">
                            <label className="block text-xs font-semibold text-slate-300">
                                Your name
                                <input
                                    className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-emerald-500"
                                    value={name}
                                    onChange={(event) => setName(event.target.value)}
                                />
                            </label>
                            <div className="rounded-lg bg-white p-1 text-slate-900"><SignaturePad onChange={setSignature} /></div>
                            <button
                                type="button"
                                className="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-emerald-950/50 transition hover:bg-emerald-500 disabled:bg-slate-600"
                                disabled={name.trim() === '' || signature === null || unanswered > 0}
                                onClick={() => void send(`${signOffUrl}/countersign`, 'POST', { signer_name: name.trim(), signature: signature ?? '' })}
                            >
                                Countersign &amp; send the final copy
                            </button>
                            <p className="text-center text-[11px] text-slate-400">
                                {unanswered > 0
                                    ? `Answer the ${unanswered} open ${unanswered === 1 ? 'problem' : 'problems'} first.`
                                    : 'The tenant receives the dual-signed copy and it is kept with the lease.'}
                            </p>
                        </div>
                    )}
                </div>
            </div>
            {message !== null && <p role="status" className="text-xs text-red-700">{message}</p>}
        </div>
    );
}
