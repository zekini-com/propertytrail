import { useCallback, useEffect, useState, type ReactNode } from 'react';
import CameraScreen from './CameraScreen';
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
    /** The address staff sent the link to, to prefill the copy. */
    email: string | null;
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

const PRIMARY = 'block w-full rounded-lg bg-slate-900 px-4 py-4 text-lg font-semibold text-white disabled:opacity-40';
const SECONDARY = 'block w-full rounded-lg border border-slate-300 bg-white px-4 py-3';
const LINK = 'block w-full py-2 text-sm underline';

function Screen({ progress, error, children, actions }: { progress: string; error: string | null; children: ReactNode; actions: ReactNode }) {
    return (
        <main className="mx-auto flex min-h-[100dvh] max-w-lg flex-col gap-3 bg-slate-50 p-4 text-slate-900">
            <div className="text-sm text-slate-500">{progress}</div>
            <div className="flex flex-1 flex-col items-center justify-center gap-3 text-center">{children}</div>
            {error !== null && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-700">{error}</p>}
            <div className="space-y-2">{actions}</div>
        </main>
    );
}

/** An inventory item the tenant flagged: fewer than expected, or worse than good. */
const flagged = (item: RecordItem): boolean =>
    item.kind === 'inventory' &&
    ((item.actual ?? 0) < (item.expected ?? 0) || !['excellent', 'good'].includes(item.condition ?? 'good'));

const Request = ({ children }: { children: ReactNode }) => <h1 className="text-2xl font-bold">{children}</h1>;

/** Review, declare, sign and confirm with a selfie: one thing per screen. */
export default function CaptureSignOff({ apiBase, token, unlock, passkeyRegistered, onUnlock, onFix, onBack }: Props) {
    const [review, setReview] = useState<Review | null>(null);
    const [step, setStep] = useState<Step>('room');
    const [roomIndex, setRoomIndex] = useState(0);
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
            setAddress((current) => (current === '' ? (payload.data!.email ?? '') : current));
            setStep(payload.data.status === 'signed' ? 'signed' : 'room');
            setRoomIndex(0);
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

    async function emailCopy(): Promise<void> {
        setBusy(true);
        setError(null);

        try {
            const response = await fetch(`${apiBase}/capture/sign-off/email`, {
                method: 'POST',
                credentials: 'omit',
                headers: { ...headers(unlock), 'Content-Type': 'application/json' },
                body: JSON.stringify({ email: address.trim() }),
            });
            const payload = (await response.json().catch(() => null)) as { message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'We could not send the email. Check the address and try again.');
                return;
            }

            setSentTo(address.trim());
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
            <Screen progress="Sign off" error={error} actions={<button type="button" className={LINK} onClick={onBack}>Back</button>}>
                <Request>Loading your summary…</Request>
            </Screen>
        );
    }

    if (step === 'signed' && review.signed !== null) {
        return (
            <Screen
                progress="Signed"
                error={error}
                actions={
                    <>
                        {asking ? (
                            <button type="button" className={PRIMARY} disabled={busy || address.trim() === ''} onClick={() => void emailCopy()}>
                                {busy ? 'Sending…' : 'Send my copy'}
                            </button>
                        ) : (
                            <button type="button" className={sentTo === null ? PRIMARY : SECONDARY} onClick={() => setAsking(true)}>
                                {sentTo === null ? 'Email me a copy' : 'Email it to another address'}
                            </button>
                        )}
                        {Boolean(review.whatsapp_to) && !whatsAppSent && (
                            <button type="button" className={SECONDARY} disabled={busy} onClick={() => void whatsAppCopy()}>
                                WhatsApp me a copy ({review.whatsapp_to})
                            </button>
                        )}
                        <button type="button" className={LINK} onClick={onBack}>Back</button>
                    </>
                }
            >
                <Request>Signed. Thank you.</Request>
                {whatsAppSent && <p role="status" className="text-sm text-green-700">Sent on WhatsApp to {review.whatsapp_to}.</p>}
                <p>Reference {review.signed.reference}</p>
                <p className="text-sm text-slate-500">Signed {new Date(review.signed.signed_at).toLocaleString()}.</p>
                {sentTo !== null && <p role="status" className="text-sm text-green-700">Sent to {sentTo}.</p>}
                {asking && (
                    <input
                        type="email"
                        autoComplete="email"
                        aria-label="Your email address"
                        className="w-full rounded border border-slate-300 p-2"
                        value={address}
                        onChange={(event) => setAddress(event.target.value)}
                    />
                )}
            </Screen>
        );
    }

    const room = review.rooms[roomIndex];
    const records = review.records ?? [];
    const hasRecords = records.length > 0;
    const flaggedItems = records.filter(flagged);

    if (step === 'room' && room !== undefined) {
        const last = roomIndex + 1 >= review.rooms.length;

        return (
            <Screen
                progress={`Check ${roomIndex + 1} of ${review.rooms.length}`}
                error={error}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => (last ? setStep(hasRecords ? 'records' : 'reported') : setRoomIndex(roomIndex + 1))}>
                            This is right
                        </button>
                        <button type="button" className={SECONDARY} onClick={onFix}>Something is wrong or missing</button>
                        <button type="button" className={LINK} onClick={() => (roomIndex === 0 ? onBack() : setRoomIndex(roomIndex - 1))}>Back</button>
                    </>
                }
            >
                {review.status === 'changed' && <p className="text-sm text-amber-700">Your record changed after you signed. Check it and sign again.</p>}
                <Request>{room.name}</Request>
                <p>{room.condition === null ? 'Not rated' : `Condition: ${room.condition}`} · {room.photo_count} photos</p>
                {room.issues.length === 0 ? (
                    <p className="text-sm text-slate-500">No problems reported.</p>
                ) : (
                    room.issues.slice(0, 3).map((issue, index) => (
                        <p key={index} className="text-sm">{issue.kind}: {issue.note}</p>
                    ))
                )}
                {room.issues.length > 3 && <p className="text-sm text-slate-500">and {room.issues.length - 3} more</p>}
            </Screen>
        );
    }

    // A capture with no rooms to check goes straight on to the meters or the final question.
    const view: Step = step === 'room' && room === undefined ? (hasRecords ? 'records' : 'reported') : step;

    if (view === 'records') {
        const meters = records.filter((item) => item.kind === 'meter');
        const keys = records.filter((item) => item.kind === 'keys');

        return (
            <Screen
                progress="Meters, keys and items"
                error={error}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => setStep('reported')}>This is right</button>
                        <button type="button" className={SECONDARY} onClick={onFix}>Something is wrong or missing</button>
                        <button type="button" className={LINK} onClick={() => { setRoomIndex(Math.max(review.rooms.length - 1, 0)); setStep('room'); }}>Back</button>
                    </>
                }
            >
                <Request>Meters, keys and items</Request>
                {meters.map((item) => (
                    <p key={`${item.kind}:${item.key}`}>{item.label} meter: {item.reading}</p>
                ))}
                {keys.map((item) => (
                    <p key={`${item.kind}:${item.key}`}>{item.label}: {item.actual}</p>
                ))}
                {flaggedItems.length === 0 ? (
                    <p className="text-sm text-slate-500">No inventory items flagged missing or damaged.</p>
                ) : (
                    flaggedItems.map((item) => (
                        <p key={`${item.kind}:${item.key}`} className="text-sm">
                            {item.label}: {(item.actual ?? 0) < (item.expected ?? 0) ? `${item.actual} of ${item.expected}` : item.condition}
                            {item.note ? ` (${item.note})` : ''}
                        </p>
                    ))
                )}
            </Screen>
        );
    }

    if (view === 'reported') {
        const problems = review.rooms.reduce((total, entry) => total + entry.issues.length, 0);
        const nothingReported = problems === 0 && flaggedItems.length === 0;

        return (
            <Screen
                progress="Before you sign"
                error={error}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => setStep('comment')}>
                            {nothingReported ? 'Yes, I am sure' : 'Yes, everything is reported'}
                        </button>
                        <button type="button" className={SECONDARY} onClick={onFix}>No, I still need to report something</button>
                        <button type="button" className={LINK} onClick={() => { setRoomIndex(Math.max(review.rooms.length - 1, 0)); setStep(hasRecords ? 'records' : 'room'); }}>Back</button>
                    </>
                }
            >
                <Request>Have you reported everything?</Request>
                <p>
                    {nothingReported
                        ? "You haven't reported any damage or defects anywhere in the unit. Are you sure?"
                        : problems === 0
                          ? `You have flagged ${flaggedItems.length} ${flaggedItems.length === 1 ? 'item' : 'items'}.`
                          : `You have reported ${problems} ${problems === 1 ? 'problem' : 'problems'}.`}
                </p>
                <p className="text-sm text-slate-500">Check floors, ceilings, windows, doors, taps, lights and cupboards. Problems that are not recorded now are harder to show later.</p>
            </Screen>
        );
    }

    if (step === 'comment') {
        return (
            <Screen
                progress="Anything to add?"
                error={error}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => setStep('sign')}>{comment.trim() === '' ? 'Nothing to add' : 'Next'}</button>
                        <button type="button" className={LINK} onClick={() => setStep('reported')}>Back</button>
                    </>
                }
            >
                <Request>Anything to add or disagree with?</Request>
                <textarea
                    aria-label="Comment"
                    maxLength={2000}
                    rows={4}
                    className="w-full rounded border border-slate-300 p-2"
                    value={comment}
                    onChange={(event) => setComment(event.target.value)}
                />
                <p className="text-sm text-slate-500">It is signed with your record.</p>
            </Screen>
        );
    }

    if (step === 'sign') {
        const everyDeclaration = confirmed.identity && confirmed.accuracy && confirmed.effect;
        const titles = { identity: 'Is this you?', accuracy: 'Is this record accurate?', effect: 'What signing means' };

        return (
            <Screen
                progress="Declarations and signature"
                error={error}
                actions={
                    <>
                        <button
                            type="button"
                            className={PRIMARY}
                            disabled={!everyDeclaration || signature === null || signerName.trim() === ''}
                            onClick={() => setStep('selfie')}
                        >
                            Next
                        </button>
                        <button type="button" className={LINK} onClick={() => setStep('comment')}>Back</button>
                    </>
                }
            >
                <Request>Declarations</Request>
                <div className="w-full space-y-3 text-left">
                    {(['identity', 'accuracy', 'effect'] as const).map((key) => (
                        <label key={key} className="flex items-start gap-3">
                            <input
                                type="checkbox"
                                className="mt-1 h-5 w-5 shrink-0"
                                aria-label={titles[key]}
                                checked={confirmed[key]}
                                onChange={(event) => setConfirmed((current) => ({ ...current, [key]: event.target.checked }))}
                            />
                            <span>{review.declarations.find((entry) => entry.key === key)?.text}</span>
                        </label>
                    ))}
                </div>
                <p className="text-sm text-slate-500">Not you? Stop here and tell the property&apos;s staff.</p>
                <Request>Sign with your finger</Request>
                <input
                    aria-label="Your full name"
                    className="w-full rounded border border-slate-300 p-2"
                    maxLength={120}
                    value={signerName}
                    onChange={(event) => setSignerName(event.target.value)}
                />
                <div className="w-full"><SignaturePad onChange={setSignature} /></div>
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
            progress="Confirm it is you"
            error={error}
            actions={
                <>
                    <button
                        type="button"
                        className={PRIMARY}
                        disabled={busy || selfie === null}
                        onClick={() => (passkeyRegistered ? void confirmWithPhone() : selfie !== null && void submit(unlock, selfie))}
                    >
                        {busy ? 'Signing…' : passkeyRegistered ? 'Unlock with your phone to sign' : 'Sign now'}
                    </button>
                    <button type="button" className={LINK} onClick={() => setStep('selfie')}>Retake selfie</button>
                </>
            }
        >
            <Request>{passkeyRegistered ? 'Confirm with your phone' : 'Ready to sign'}</Request>
            <p>
                {passkeyRegistered
                    ? 'Use the face, fingerprint or PIN unlock you set up for this link.'
                    : 'Your signature, selfie and answers are saved with your record.'}
            </p>
        </Screen>
    );
}
