import { Button } from '@zekini/ui';
import { useState } from 'react';
import SignaturePad from './SignaturePad';

export type SignOffIssue = { key: string; room: string; kind: string; note: string; response: string | null; response_note: string | null };

type Landlord = { issues: SignOffIssue[]; countersigned_at: string | null; countersigned_by: string | null };

type Props = {
    signOffUrl: string;
    issues: SignOffIssue[];
    countersignedAt: string | null;
    countersignedBy: string | null;
    superseded: boolean;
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

/** Staff answer each problem the tenant reported, then countersign the same record. */
export default function LeaseCountersign({ signOffUrl, issues, countersignedAt, countersignedBy, superseded, headers, onChange }: Props) {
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

    if (countersignedAt !== null) {
        return (
            <p className="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm font-medium text-emerald-800">
                Countersigned by {countersignedBy} on {new Date(countersignedAt).toLocaleString()}.
            </p>
        );
    }

    if (superseded) {
        return null;
    }

    return (
        <div className="space-y-3 text-sm">
            <div className="flex items-center justify-between border-b border-slate-100 pb-2">
                <h3 className="text-base font-bold text-slate-900">Problem and flag lifecycle</h3>
                <span className="rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs text-slate-700">{issues.length} items</span>
            </div>
            <p className="text-xs text-slate-500">
                Your answers are added to the countersigned record without changing what the tenant signed.
            </p>
            {issues.map((issue) => (
                <div key={issue.key} className="space-y-2 rounded-xl border border-slate-200 bg-slate-50/60 p-3">
                    <div className="flex items-center gap-2">
                        <span className="text-xs font-bold text-slate-900">{issue.room}</span>
                        <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${KIND_LOOK[issue.kind] ?? 'bg-slate-200 text-slate-700'}`}>
                            {issue.kind}
                        </span>
                    </div>
                    <p className="text-xs text-slate-600">{issue.note}</p>
                    <input
                        className="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500"
                        aria-label={`Note on ${issue.room} ${issue.kind}`}
                        placeholder="Note (needed to dispute)"
                        value={notes[issue.key] ?? issue.response_note ?? ''}
                        onChange={(event) => setNotes({ ...notes, [issue.key]: event.target.value })}
                    />
                    <div className="flex flex-wrap gap-2">
                        {choices.map(([value, label]) => (
                            <Button
                                key={value}
                                variant={issue.response === value ? 'primary' : 'secondary'}
                                onClick={() => void send(`${signOffUrl}/issues/${issue.key}`, 'PUT', { response: value, note: notes[issue.key] ?? issue.response_note ?? '' })}
                            >
                                {label}
                            </Button>
                        ))}
                    </div>
                </div>
            ))}
            <div className="space-y-3 rounded-2xl border border-slate-800 bg-slate-900 p-4 text-white">
                <h3 className="text-sm font-bold">Countersign</h3>
                <p className="text-xs text-slate-400">
                    Your signature is added on top of the tenant&apos;s sealed record, so the chain of custody stays unbroken.
                </p>
                <label className="block text-xs font-semibold text-slate-300">
                    Your name
                    <input
                        className="mt-1 w-full rounded-lg border border-slate-600 bg-slate-800 px-3 py-2 text-sm text-white focus:outline-none focus:ring-2 focus:ring-emerald-500"
                        value={name}
                        onChange={(event) => setName(event.target.value)}
                    />
                </label>
                <div className="rounded-lg bg-white p-1 text-slate-900"><SignaturePad onChange={setSignature} /></div>
                <Button
                    disabled={name.trim() === '' || signature === null}
                    onClick={() => void send(`${signOffUrl}/countersign`, 'POST', { signer_name: name.trim(), signature: signature ?? '' })}
                >
                    Countersign
                </Button>
            </div>
            {message !== null && <p role="status" className="text-xs text-red-700">{message}</p>}
        </div>
    );
}
