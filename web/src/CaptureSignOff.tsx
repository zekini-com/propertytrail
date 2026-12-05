import { useCallback, useEffect, useState } from 'react';
import CameraScreen from './CameraScreen';
import { CONFIRM, FIELD, LINK, PRIMARY, Request, SECONDARY, Screen } from './captureUi';
import { unlockWithPasskey } from './capturePasskey';
import { compressImage } from './compressImage';
import SignaturePad from './SignaturePad';

type Room = { name: string; condition: string | null; photo_count: number; issues: { kind: string; note: string }[] };
type RecordItem = {
    kind: 'meter' | 'keys' | 'inventory';
    key: string;
    label: string;
    reading: string | null;
    expected: number | null;
    actual: number | null;
    condition: string | null;
    note: string | null;
};
type Review = {
    status: 'unsigned' | 'signed' | 'changed';
    content_hash: string;
    declaration_version: string;
    declarations: { key: string; text: string }[];
    tenant_name: string;
    /** The tenant's address on file, masked; the copy goes there without typing. */
    email_to: string | null;
    /** The number the link went to, masked, when WhatsApp can carry the copy. */
    whatsapp_to: string | null;
    rooms: Room[];
    /** Meter readings, key counts and inventory items recorded for this capture. */
    records?: RecordItem[];
    signed: { version: number; reference: string; signed_at: string } | null;
};
type Step = 'room' | 'records' | 'reported' | 'comment' | 'sign' | 'selfie' | 'unlock' | 'signed';

type Props = {
    apiBase: string;
    token: string;
    unlock: string | null;
    passkeyRegistered: boolean;
    onUnlock: (unlock: string) => void;
    /** Back to the capture to add a room or report a problem the summary missed. */
    onFix: () => void;
    onBack: () => void;
};

/** An inventory item the tenant flagged: fewer than expected, or worse than good. */
const flagged = (item: RecordItem): boolean =>
    item.kind === 'inventory' &&
    ((item.actual ?? 0) < (item.expected ?? 0) || !['excellent', 'good'].includes(item.condition ?? 'good'));

/** Review, declare, sign and confirm with a selfie: one thing per screen. */
export default function CaptureSignOff({ apiBase, token, unlock, passkeyRegistered, onUnlock, onFix, onBack }: Props) {
    const [review, setReview] = useState<Review | null>(null);
    const [step, setStep] = useState<Step>('room');
    const [allReported, setAllReported] = useState(false);
    const [comment, setComment] = useState('');
    const [signerName, setSignerName] = useState('');
    const [signature, setSignature] = useState<string | null>(null);
    const [confirmed, setConfirmed] = useState({ identity: false, accuracy: false, effect: false });
    const [selfie, setSelfie] = useState<File | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const [address, setAddress] = useState('');
    const [sentTo, setSentTo] = useState<string | null>(null);
    const [whatsAppSent, setWhatsAppSent] = useState(false);

    const headers = useCallback(
        (current: string | null): Record<string, string> => ({
            Accept: 'application/json',
            'X-Capture-Token': token,
            ...(current === null ? {} : { 'X-Capture-Unlock': current }),
        }),
        [token],
    );

    const load = useCallback(async (): Promise<void> => {
        try {
            const response = await fetch(`${apiBase}/capture/sign-off`, { credentials: 'omit', headers: headers(unlock) });
            const payload = (await response.json().catch(() => null)) as { data?: Review; message?: string } | null;

            if (!response.ok || payload?.data === undefined) {
                setError(payload?.message ?? 'We could not load your summary. Try again.');
                return;
            }

            setError(null);
            setReview(payload.data);
            setSignerName((current) => (current === '' ? payload.data!.tenant_name : current));
            setStep(payload.data.status === 'signed' ? 'signed' : 'room');
        } catch {
            setError('You are offline. Reconnect and try again.');
        }
    }, [apiBase, headers, unlock]);

    useEffect(() => {
        void load();
    }, [load]);

    async function submit(withUnlock: string | null, photo: File): Promise<void> {
        if (review === null || signature === null) {
            return;
        }

        setBusy(true);

        try {
            const file = await compressImage(photo);
            const body = new FormData();
            body.append('signer_name', signerName.trim());
            body.append('signature', signature);
            body.append('content_hash', review.content_hash);
            body.append('declaration_version', review.declaration_version);
            body.append('confirm_identity', '1');
            body.append('confirm_accuracy', '1');
            body.append('confirm_effect', '1');
            body.append('comment', comment.trim());
            body.append('selfie', file, file.name);
            body.append('selfie_taken_at', new Date().toISOString());
            const response = await fetch(`${apiBase}/capture/sign-off`, {
                method: 'POST',
                credentials: 'omit',
                headers: headers(withUnlock),
                body,
            });
            const payload = (await response.json().catch(() => null)) as { message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'Your signature was not saved. Try again.');
                return;
            }

            await load();
        } catch {
            setError('Your signature was not saved. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    async function confirmWithPhone(): Promise<void> {
        if (selfie === null) {
            return;
        }

        setBusy(true);

        try {
            const fresh = await unlockWithPasskey(apiBase, token);
            onUnlock(fresh);
            await submit(fresh, selfie);
        } catch (failure) {
            setError(failure instanceof DOMException ? 'The phone did not confirm it was you. Try again.' : (failure as Error).message);
            setBusy(false);
        }
    }

    /** With no address typed, the server sends to the address on file. */
    async function emailCopy(typed: string | null): Promise<void> {
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(`${apiBase}/capture/sign-off/email`, {
                method: 'POST',
                credentials: 'omit',
                headers: { ...headers(unlock), 'Content-Type': 'application/json' },
                body: JSON.stringify(typed === null ? {} : { email: typed }),
            });
            const payload = (await response.json().catch(() => null)) as { data?: { to?: string | null }; message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'We could not send the email. Check the address and try again.');
                return;
            }

            setSentTo(payload?.data?.to ?? typed ?? 'your email');
            setAsking(false);
        } catch {
            setError('We could not send the email. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    async function whatsAppCopy(): Promise<void> {
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(`${apiBase}/capture/sign-off/whatsapp`, {
                method: 'POST',
                credentials: 'omit',
                headers: headers(unlock),
            });
            const payload = (await response.json().catch(() => null)) as { message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'We could not send the WhatsApp message. Try email instead.');
                return;
            }

            setWhatsAppSent(true);
        } catch {
            setError('We could not send the WhatsApp message. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    if (review === null) {
        return (
            <Screen step={6} onBack={onBack} error={error} actions={<button type="button" className={LINK} onClick={onBack}>Back</button>}>
                <Request>Loading your summary…</Request>
            </Screen>
        );
    }

    // Step 8: the receipt.
    if (step === 'signed' && review.signed !== null) {
        return (
            <Screen
                step={8}
                center
                error={error}
                after={
                    <p className="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-[11px] font-medium leading-snug text-amber-950">
                        The property&apos;s staff have your signed record and your notes. They countersign it and you receive the final copy.
                    </p>
                }
                actions={<button type="button" className={LINK} onClick={onBack}>Back</button>}
            >
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                    <svg className="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2.5} d="M5 13l4 4L19 7" />
                    </svg>
                </div>
                <div>
                    <Request>Signed. Thank you.</Request>
                    <p className="mt-0.5 text-[11px] text-slate-500">Reference {review.signed.reference}</p>
                    <p className="text-[11px] text-slate-500">Signed {new Date(review.signed.signed_at).toLocaleString()}.</p>
                </div>
                <div className="space-y-1.5 rounded-xl bg-slate-900 p-3 text-left text-white">
                    <div className="flex items-center justify-between">
                        <span className="text-[10px] font-semibold uppercase tracking-wider text-emerald-400">Record SHA-256 Fingerprint</span>
                        <span className="text-[10px] text-slate-400">Printed on your copy</span>
                    </div>
                    <p className="break-all rounded-lg border border-slate-800 bg-slate-950 p-2 font-mono text-[10px] text-emerald-200">{review.content_hash}</p>
                    <p className="text-[10px] leading-snug text-slate-400">Your selfie is sealed in the audit log and left out of your copy for privacy.</p>
                </div>
                <div className="space-y-2 pt-1 text-left">
                    {whatsAppSent && <p role="status" className="text-xs font-medium text-emerald-700">Sent on WhatsApp to {review.whatsapp_to}.</p>}
                    {Boolean(review.whatsapp_to) && !whatsAppSent && (
                        <button
                            type="button"
                            className="flex w-full items-center justify-center rounded-xl bg-emerald-600 px-3 py-2.5 text-xs font-semibold text-white shadow-sm hover:bg-emerald-500 disabled:opacity-40"
                            disabled={busy}
                            onClick={() => void whatsAppCopy()}
                        >
                            WhatsApp me a copy ({review.whatsapp_to})
                        </button>
                    )}
                    {asking ? (
                        <div className="flex gap-1.5">
                            <input
                                type="email"
                                autoComplete="email"
                                aria-label="Your email address"
                                className="min-w-0 flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-800"
                                value={address}
                                onChange={(event) => setAddress(event.target.value)}
                            />
                            <button
                                type="button"
                                className="shrink-0 rounded-xl bg-slate-900 px-3 py-2 text-xs font-semibold text-white disabled:opacity-40"
                                disabled={busy || address.trim() === ''}
                                onClick={() => void emailCopy(address.trim())}
                            >
                                {busy ? 'Sending…' : 'Send my copy'}
                            </button>
                        </div>
                    ) : review.email_to && sentTo === null ? (
                        <>
                            <button
                                type="button"
                                className="w-full rounded-xl bg-slate-900 px-3 py-2.5 text-xs font-semibold text-white hover:bg-slate-800 disabled:opacity-40"
                                disabled={busy}
                                onClick={() => void emailCopy(null)}
                            >
                                {busy ? 'Sending…' : `Email my copy (${review.email_to})`}
                            </button>
                            <button type="button" className="w-full py-1 text-[11px] text-slate-500 underline" onClick={() => setAsking(true)}>
                                Use another address
                            </button>
                        </>
                    ) : (
                        <button
                            type="button"
                            className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100"
                            onClick={() => setAsking(true)}
                        >
                            {sentTo === null ? 'Email me a copy' : 'Email it to another address'}
                        </button>
                    )}
                    {sentTo !== null && <p role="status" className="text-xs font-medium text-emerald-700">Sent to {sentTo}.</p>}
                </div>
            </Screen>
        );
    }

    const records = review.records ?? [];
    const flaggedItems = records.filter(flagged);
    const meters = records.filter((item) => item.kind === 'meter');
    const keys = records.filter((item) => item.kind === 'keys');
    const problems = review.rooms.reduce((total, entry) => total + entry.issues.length, 0);
    const photos = review.rooms.reduce((total, entry) => total + entry.photo_count, 0);
    const nothingReported = problems === 0 && flaggedItems.length === 0;

    // Step 6: everything on one screen, then the completeness check.
    if (step === 'room' || step === 'records' || step === 'reported') {
        const row = 'rounded-xl border border-slate-200 bg-slate-50 p-2.5';

        return (
            <Screen
                step={6}
                onBack={onBack}
                error={error}
                actions={
                    <>
                        <button type="button" className={PRIMARY} disabled={!allReported} onClick={() => setStep('sign')}>
                            Proceed to Declarations &amp; Sign →
                        </button>
                        <button type="button" className={SECONDARY} onClick={onFix}>Something is wrong or missing</button>
                    </>
                }
            >
                {review.status === 'changed' && (
                    <p className="rounded-xl border border-amber-200 bg-amber-50 p-2.5 text-amber-800">Your record changed after you signed. Check it and sign again.</p>
                )}
                <Request>Review Before Signing</Request>
                <p>Confirm your captured rooms, meter readings, keys and flagged items.</p>
                <div className="space-y-1.5">
                    <div className={`${row} flex items-center justify-between`}>
                        <div>
                            <p className="text-xs font-bold text-slate-900">{review.rooms.length} {review.rooms.length === 1 ? 'Room' : 'Rooms'} Captured</p>
                            <p className="text-[11px] text-slate-500">{photos} photos</p>
                        </div>
                        <span
                            className={`rounded border px-2 py-0.5 text-[11px] font-semibold ${
                                problems > 0 ? 'border-amber-200 bg-amber-100 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                            }`}
                        >
                            {problems} {problems === 1 ? 'Problem' : 'Problems'}
                        </span>
                    </div>
                    {review.rooms.map((entry, index) => (
                        <div key={index} className="rounded-xl border border-slate-100 px-2.5 py-2">
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-semibold text-slate-900">{entry.name}</p>
                                <p className="text-[11px] text-slate-500">
                                    {entry.condition === null ? 'Not rated' : entry.condition} · {entry.photo_count} photos
                                </p>
                            </div>
                            {entry.issues.map((issue, issueIndex) => (
                                <p key={issueIndex} className="text-[11px] text-rose-700">{issue.kind}: {issue.note}</p>
                            ))}
                        </div>
                    ))}
                    {records.length > 0 && (
                        <div className={row}>
                            <div className="flex items-center justify-between">
                                <p className="text-xs font-bold text-slate-900">Meters, Keys &amp; Inventory</p>
                                <span
                                    className={`rounded border px-2 py-0.5 text-[11px] font-semibold ${
                                        flaggedItems.length > 0 ? 'border-amber-200 bg-amber-100 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                    }`}
                                >
                                    {flaggedItems.length} Flagged
                                </span>
                            </div>
                            {meters.length + keys.length > 0 && (
                                <p className="text-[11px] text-slate-500">
                                    {[
                                        ...meters.map((item) => `${item.label.toLowerCase() === 'electricity' ? 'Elec' : item.label.charAt(0).toUpperCase() + item.label.slice(1)} ${item.reading}`),
                                        ...keys.map((item) => {
                                            const name = item.label.toLowerCase();

                                            return `${item.actual} ${name}${item.actual === 1 || name.endsWith('s') ? '' : 's'}`;
                                        }),
                                    ].join(' · ')}
                                </p>
                            )}
                            {flaggedItems.map((item) => (
                                <p key={`${item.kind}:${item.key}`} className="text-[11px] text-amber-800">
                                    {item.label}: {(item.actual ?? 0) < (item.expected ?? 0) ? `${item.actual} of ${item.expected}` : item.condition}
                                    {item.note ? ` (${item.note})` : ''}
                                </p>
                            ))}
                        </div>
                    )}
                </div>
                <div className="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-3">
                    <p className="text-xs font-bold text-amber-950">Is everything reported?</p>
                    <p className="text-[11px] font-semibold text-amber-950">
                        {nothingReported
                            ? "You haven't reported any damage or defects anywhere in the unit. Are you sure?"
                            : problems === 0
                              ? `You have flagged ${flaggedItems.length} ${flaggedItems.length === 1 ? 'item' : 'items'}.`
                              : `You have reported ${problems} ${problems === 1 ? 'problem' : 'problems'}.`}
                    </p>
                    <p className="text-[11px] leading-relaxed text-amber-900">
                        Check floors, ceilings, windows, doors, taps, lights and cupboards. Problems that are not recorded now are harder to show later.
                    </p>
                    <label className="flex cursor-pointer items-center gap-2 pt-1">
                        <input
                            type="checkbox"
                            className="rounded text-emerald-600 focus:ring-emerald-500"
                            checked={allReported}
                            onChange={(event) => setAllReported(event.target.checked)}
                        />
                        <span className="text-[11px] font-semibold text-slate-800">Yes, I have reported every room, meter and defect.</span>
                    </label>
                </div>
            </Screen>
        );
    }

    // Step 7: the three declarations, a comment and the signature, on one screen.
    if (step === 'sign' || step === 'comment') {
        const everyDeclaration = confirmed.identity && confirmed.accuracy && confirmed.effect;
        const titles = { identity: 'Is this you?', accuracy: 'Is this record accurate?', effect: 'What signing means' };
        const labels = { identity: '1. Identity:', accuracy: '2. Accuracy:', effect: '3. Not accepting liability:' };

        return (
            <Screen
                step={7}
                onBack={() => setStep('reported')}
                error={error}
                actions={
                    <button
                        type="button"
                        className={CONFIRM}
                        disabled={!everyDeclaration || signature === null || signerName.trim() === ''}
                        onClick={() => setStep('selfie')}
                    >
                        <svg className="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                        </svg>
                        Sign &amp; Seal Record
                    </button>
                }
            >
                <div className="flex items-center justify-between">
                    <Request>Declarations &amp; Sign-Off</Request>
                    <span className="rounded bg-slate-100 px-2 py-0.5 font-mono text-[10px] text-slate-600">Wording {review.declaration_version}</span>
                </div>
                <div className="space-y-2 text-[11px]">
                    {(['identity', 'accuracy', 'effect'] as const).map((key) => (
                        <label
                            key={key}
                            className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-2.5 ${
                                key === 'effect' ? 'border-emerald-200 bg-emerald-50/70' : 'border-slate-200 bg-slate-50'
                            }`}
                        >
                            <input
                                type="checkbox"
                                className="mt-0.5 rounded text-emerald-600"
                                aria-label={titles[key]}
                                checked={confirmed[key]}
                                onChange={(event) => setConfirmed((current) => ({ ...current, [key]: event.target.checked }))}
                            />
                            <span className={`leading-snug ${key === 'effect' ? 'text-emerald-950' : 'text-slate-700'}`}>
                                <strong>{labels[key]}</strong> <span>{review.declarations.find((entry) => entry.key === key)?.text}</span>
                            </span>
                        </label>
                    ))}
                </div>
                <p className="text-[11px] text-slate-500">Not you? Stop here and tell the property&apos;s staff.</p>
                <div className="space-y-1">
                    <div className="flex items-center justify-between">
                        <label htmlFor="sign-off-comment" className="text-[11px] font-semibold text-slate-700">Anything to add or disagree with?</label>
                        <span className="text-[10px] font-medium text-amber-700">Flags staff on submit</span>
                    </div>
                    <textarea
                        id="sign-off-comment"
                        aria-label="Comment"
                        maxLength={2000}
                        rows={2}
                        className={FIELD}
                        value={comment}
                        onChange={(event) => setComment(event.target.value)}
                    />
                </div>
                <label className="block text-[11px] font-semibold text-slate-700">
                    Your full name
                    <input
                        aria-label="Your full name"
                        className={`${FIELD} mt-1`}
                        maxLength={120}
                        value={signerName}
                        onChange={(event) => setSignerName(event.target.value)}
                    />
                </label>
                <div className="space-y-1">
                    <span className="text-[11px] font-semibold text-slate-700">Draw your signature below</span>
                    <div className="overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-slate-50">
                        <SignaturePad onChange={setSignature} />
                    </div>
                </div>
            </Screen>
        );
    }

    if (step === 'selfie') {
        return (
            <CameraScreen
                facing="user"
                instruction="One last selfie to show it is you signing."
                onPhoto={(file) => {
                    setSelfie(file);
                    setStep('unlock');
                }}
                onCancel={() => setStep('sign')}
            />
        );
    }

    return (
        <Screen
            step={7}
            onBack={() => setStep('sign')}
            center
            error={error}
            actions={
                <>
                    <button
                        type="button"
                        className={CONFIRM}
                        disabled={busy || selfie === null}
                        onClick={() => (passkeyRegistered ? void confirmWithPhone() : selfie !== null && void submit(unlock, selfie))}
                    >
                        {busy ? 'Signing…' : passkeyRegistered ? 'Unlock with your phone to sign' : 'Sign now'}
                    </button>
                    <button type="button" className={LINK} onClick={() => setStep('selfie')}>Retake selfie</button>
                </>
            }
        >
            <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700"><svg className="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" /></svg></div>
            <Request>{passkeyRegistered ? 'Confirm with your phone' : 'Ready to sign'}</Request>
            <p>
                {passkeyRegistered
                    ? 'Use the face, fingerprint or PIN unlock you set up for this link.'
                    : 'Your signature, selfie and answers are sealed with your record.'}
            </p>
        </Screen>
    );
}
