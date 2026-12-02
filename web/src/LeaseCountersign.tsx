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
        return <p className="text-sm">Countersigned by {countersignedBy} on {new Date(countersignedAt).toLocaleString()}.</p>;
    }

    if (superseded) {
        return null;
    }

    return (
        <div className="space-y-2 text-sm">
            {issues.map((issue) => (
                <div key={issue.key} className="space-y-1">
                    <p>{issue.room}: {issue.kind}, {issue.note}</p>
                    <input
                        className="w-full rounded border border-slate-300 p-1"
                        aria-label={`Note on ${issue.room} ${issue.kind}`}
                        placeholder="Note (needed to dispute)"
                        value={notes[issue.key] ?? issue.response_note ?? ''}
                        onChange={(event) => setNotes({ ...notes, [issue.key]: event.target.value })}
                    />
                    <div className="flex gap-2">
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
            <label className="block">
                Your name
                <input className="mt-1 w-full rounded border border-slate-300 p-2" value={name} onChange={(event) => setName(event.target.value)} />
            </label>
            <SignaturePad onChange={setSignature} />
            <Button
                disabled={name.trim() === '' || signature === null}
                onClick={() => void send(`${signOffUrl}/countersign`, 'POST', { signer_name: name.trim(), signature: signature ?? '' })}
            >
                Countersign
            </Button>
            {message !== null && <p role="status">{message}</p>}
        </div>
    );
}
