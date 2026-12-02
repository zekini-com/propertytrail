import { Button } from '@zekini/ui';
import { useEffect, useRef, useState } from 'react';
import LeaseCountersign, { type Completeness, type SignOffIssue } from './LeaseCountersign';

type Status = { phase: string; expires_at: string; last_used_at: string | null; photo_count?: number; url?: string; queued?: string[] };
type Selfie = { id: number; phase: string; taken_at: string };
type SignOff = { id: number; phase: string; version: number; reference: string; signer_name: string; signed_at: string; content_hash: string; comment: string | null; attention: string[]; superseded: boolean; completeness?: Completeness; issues: SignOffIssue[]; countersigned_at: string | null; countersigned_by: string | null; countersign_hash?: string | null };
type Passkey = { phase: string; registered_at: string | null; last_used_at: string | null };

type Props = {
    url: string;
    leaseReference: string;
    headers: () => Record<string, string>;
};

const fieldClass = 'mt-1 w-full rounded border border-slate-300 p-2';

/** The private link a tenant uses to photograph their unit without an account. */
export default function LeaseCaptureLink({ url, leaseReference, headers }: Props) {
    const [open, setOpen] = useState(false);
    const [link, setLink] = useState<Status | null>(null);
    const [phase, setPhase] = useState('incoming');
    const [email, setEmail] = useState('');
    const [phone, setPhone] = useState('');
    const [message, setMessage] = useState<string | null>(null);
    const [selfies, setSelfies] = useState<Selfie[]>([]);
    const [shown, setShown] = useState<Record<number, string>>({});
    const [passkeys, setPasskeys] = useState<Passkey[]>([]);
    const [signOffs, setSignOffs] = useState<SignOff[]>([]);
    const signOffsUrl = url.replace(/capture-link$/, 'capture-sign-offs');
    const selfiesUrl = url.replace(/capture-link$/, 'capture-selfies');
    const passkeysUrl = url.replace(/capture-link$/, 'capture-passkeys');

    const objectUrls = useRef<string[]>([]);

    useEffect(() => () => objectUrls.current.forEach((objectUrl) => URL.revokeObjectURL(objectUrl)), []);

    /** Fetched only when asked for, because every view is audited. */
    async function viewSelfie(id: number): Promise<void> {
        const response = await fetch(`${selfiesUrl}/${id}`, { credentials: 'same-origin', headers: headers() });

        if (!response.ok) {
            setMessage('The selfie could not be loaded.');
            return;
        }

        const objectUrl = URL.createObjectURL(await response.blob());
        objectUrls.current.push(objectUrl);
        setShown((current) => ({ ...current, [id]: objectUrl }));
    }

    async function openSignOff(signOff: SignOff): Promise<void> {
        const response = await fetch(`${signOffsUrl}/${signOff.id}/copy`, { credentials: 'same-origin', headers: headers() });

        if (!response.ok) {
            setMessage('The signed copy could not be loaded.');
            return;
        }

        const objectUrl = URL.createObjectURL(await response.blob());
        objectUrls.current.push(objectUrl);
        window.open(objectUrl, '_blank');
    }

    async function request(target: string, init: RequestInit): Promise<unknown> {
        const response = await fetch(target, { credentials: 'same-origin', ...init });
        const payload = (await response.json().catch(() => null)) as { data?: unknown; message?: string } | null;

        if (!response.ok) {
            setMessage(payload?.message ?? 'The capture link request failed.');
            return undefined;
        }

        return payload?.data;
    }

    async function show(): Promise<void> {
        setMessage(null);
        const data = (await request(url, { headers: headers() })) as Status | null | undefined;

        if (data !== undefined) {
            setLink(data);
            setOpen(true);
            setSelfies(((await request(selfiesUrl, { headers: headers() })) as Selfie[] | undefined) ?? []);
            setPasskeys(((await request(passkeysUrl, { headers: headers() })) as Passkey[] | undefined) ?? []);
            setSignOffs(((await request(signOffsUrl, { headers: headers() })) as SignOff[] | undefined) ?? []);
        }
    }

    async function post(target: string, body: Record<string, string>, success: (data: Status) => string): Promise<void> {
        setMessage(null);
        const data = (await request(target, {
            method: 'POST',
            headers: { ...headers(), 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        })) as Status | undefined;

        if (data !== undefined) {
            setLink(data);
            setMessage(success(data));
        }
    }

    async function withdraw(): Promise<void> {
        if ((await request(url, { method: 'DELETE', headers: headers() })) !== undefined) {
            setLink(null);
            setMessage('Link withdrawn.');
        }
    }

    /** For a tenant who lost the phone: the link alone works again until they set up a new one. */
    async function resetPasskey(passkeyPhase: string): Promise<void> {
        setMessage(null);
        const data = await request(passkeysUrl, {
            method: 'DELETE',
            headers: { ...headers(), 'Content-Type': 'application/json' },
            body: JSON.stringify({ phase: passkeyPhase }),
        });

        if (data !== undefined) {
            setPasskeys((current) => current.filter((passkey) => passkey.phase !== passkeyPhase));
            setMessage('Phone unlock reset. The link works on its own again.');
        }
    }

    function send(): void {
        const body: Record<string, string> = { phase };

        if (email.trim() !== '') {
            body.email = email.trim();
        }

        if (phone.trim() !== '') {
            body.phone = phone.trim();
        }

        void post(`${url}/send`, body, (data) =>
            (data.queued ?? []).length === 0 ? 'Could not send. Copy the link instead.' : `Sending by ${(data.queued ?? []).join(' and ')}.`,
        );
    }

    if (!open) {
        return (
            <span className="block">
                <button type="button" className="underline" aria-label={`Tenant capture link for ${leaseReference}`} onClick={() => void show()}>
                    Tenant capture link
                </button>
                {message !== null && <span role="status" className="ml-2">{message}</span>}
            </span>
        );
    }

    return (
        <fieldset className="mt-2 space-y-2 rounded border border-slate-200 p-2">
            <legend>Tenant capture link</legend>
            {link === null ? (
                <p className="text-slate-500">No live link.</p>
            ) : (
                <p className="text-slate-500">
                    Live {link.phase} link until {new Date(link.expires_at).toLocaleDateString()}
                    {link.photo_count !== undefined && `, ${link.photo_count} photos captured`}. A new link replaces it.
                </p>
            )}
            {link?.url !== undefined && (
                <div className="space-y-1">
                    <label className="block">
                        Link (shown once)
                        <input readOnly className={fieldClass} value={link.url} onFocus={(event) => event.target.select()} />
                    </label>
                    <button type="button" className="mr-3 underline" onClick={() => void navigator.clipboard?.writeText(link.url ?? '')}>
                        Copy
                    </button>
                    <a className="underline" href={`sms:${phone.trim()}?&body=${encodeURIComponent(`Please photograph your property: ${link.url}`)}`}>
                        Open in SMS app
                    </a>
                </div>
            )}
            <label className="block">
                Photos for
                <select className={fieldClass} value={phase} onChange={(event) => setPhase(event.target.value)}>
                    <option value="incoming">Moving in</option>
                    <option value="interim">During the lease</option>
                    <option value="outgoing">Moving out</option>
                </select>
            </label>
            <label className="block">
                Tenant email
                <input type="email" className={fieldClass} value={email} onChange={(event) => setEmail(event.target.value)} />
            </label>
            <label className="block">
                Tenant phone (international format)
                <input type="tel" className={fieldClass} value={phone} onChange={(event) => setPhone(event.target.value)} />
            </label>
            <div className="flex flex-wrap gap-2">
                <Button onClick={() => void post(url, { phase }, () => 'Link created. Copy it now.')}>Create link</Button>
                <Button variant="secondary" onClick={send}>Create and send</Button>
                {link !== null && <Button variant="secondary" onClick={() => void withdraw()}>Withdraw</Button>}
            </div>
            {selfies.length > 0 && (
                <div className="space-y-1">
                    <p>Tenant selfies (who appeared to be holding the phone; not an identity check)</p>
                    {selfies.map((selfie) => (
                        <div key={selfie.id}>
                            {shown[selfie.id] === undefined ? (
                                <button type="button" className="underline" onClick={() => void viewSelfie(selfie.id)}>
                                    View {selfie.phase} selfie, {new Date(selfie.taken_at).toLocaleString()}
                                </button>
                            ) : (
                                <img src={shown[selfie.id]} alt={`Tenant ${selfie.phase} selfie`} className="max-h-48 rounded" />
                            )}
                        </div>
                    ))}
                </div>
            )}
            {signOffs.length > 0 && (
                <div className="space-y-1">
                    <p>Signed records</p>
                    {signOffs.map((signOff) => (
                        <div key={signOff.id} className="rounded-2xl bg-slate-100 p-3 font-sans">
                            <LeaseCountersign
                                signOffUrl={`${signOffsUrl}/${signOff.id}`}
                                phase={`${signOff.phase} v${signOff.version}`}
                                reference={signOff.reference}
                                signerName={signOff.signer_name}
                                signedAt={signOff.signed_at}
                                contentHash={signOff.content_hash}
                                comment={signOff.comment}
                                attention={signOff.attention}
                                completeness={signOff.completeness}
                                issues={signOff.issues}
                                countersignedAt={signOff.countersigned_at}
                                countersignedBy={signOff.countersigned_by}
                                countersignHash={signOff.countersign_hash}
                                superseded={signOff.superseded}
                                onOpenCopy={() => void openSignOff(signOff)}
                                headers={headers}
                                onChange={(landlord) => setSignOffs((current) => current.map((held) => (held.id === signOff.id ? { ...held, ...landlord } : held)))}
                            />
                        </div>
                    ))}
                </div>
            )}
            {passkeys.map((passkey) => (
                <p key={passkey.phase}>
                    The tenant locked the {passkey.phase} link to their phone&apos;s unlock.{' '}
                    <button type="button" className="underline" onClick={() => void resetPasskey(passkey.phase)}>
                        Reset {passkey.phase} phone unlock
                    </button>
                </p>
            ))}
            {message !== null && <p role="status">{message}</p>}
        </fieldset>
    );
}
