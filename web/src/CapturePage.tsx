import { useCallback, useEffect, useRef, useState } from 'react';
import CameraScreen from './CameraScreen';
import CaptureInventory from './CaptureInventory';
import CaptureSignOff from './CaptureSignOff';
import { BADGE, CameraIcon, Chevron, CHIP, CONFIRM, FIELD, LINK, NOTE, PANEL, PRIMARY, Request, SECONDARY, Screen, Tick, Toast } from './captureUi';
import { loadFlow, NEW_FLOW, newRoomKey, resumeStep, saveFlow, type Flow, type IssueKind, type RoomRef, type Shot } from './captureFlow';
import { passkeysSupported, registerPasskey, unlockWithPasskey } from './capturePasskey';
import { compressImage } from './compressImage';
import { dropCapture, flushCaptures, queueCapture, queuedCaptures, releaseCaptures, type CaptureNote } from './offline';

type Area = { id: number; room_key?: string | null; name: string; photos: { id: number }[] };
type Capture = {
    capture_key: string;
    property_name: string;
    landlord_name?: string | null;
    tenant_name: string;
    phase: string;
    expires_at: string;
    selfie_taken: boolean;
    passkey_registered: boolean;
    locked: boolean;
    notifications?: Notifications;
    areas: Area[];
};
type Notifications = { required: boolean; status: 'off' | 'pending' | 'subscribed' | 'fallback'; opt_in_url: string | null };

type Props = { apiBase: string; token: string };

const RETRY_MILLISECONDS = 30_000;
const COMMON_ROOMS = [
    { name: 'Kitchen', outdoor: false },
    { name: 'Bedroom', outdoor: false },
    { name: 'Bathroom', outdoor: false },
    { name: 'Lounge', outdoor: false },
    { name: 'Garden', outdoor: true },
    { name: 'Garage', outdoor: false },
];
const SUGGESTIONS = 6;
/** Matches ConditionVocabulary on the server. */
/** The tenant's three choices; the server's vocabulary also has excellent and damaged. */
const CONDITIONS = ['Good', 'Fair', 'Poor'];
const ISSUE_KINDS: { kind: IssueKind; label: string }[] = [
    { kind: 'broken', label: 'Broken' },
    { kind: 'damaged', label: 'Damaged' },
    { kind: 'missing', label: 'Missing' },
];
const ROOM_STEPS = [
    'walked', 'corner', 'nearest', 'camera', 'taken', 'more', 'room-check',
    'rate', 'any-issue', 'issue-kind', 'issue-note', 'issue-photo', 'issue-more',
];

/** Browser storage can be missing or blocked; the page then simply asks again. */
function stored(store: () => Storage, key: string, value?: string): string | null {
    try {
        if (value !== undefined) {
            store().setItem(key, value);
        }

        return store().getItem(key);
    } catch {
        return value ?? null;
    }
}

/** iPhone Safari refuses web push unless the page was added to the Home Screen first. */
export function pushUnavailable(): boolean {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const iOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const standalone =
        (navigator as Navigator & { standalone?: boolean }).standalone === true ||
        (typeof window.matchMedia === 'function' && window.matchMedia('(display-mode: standalone)').matches);

    return iOS && !standalone;
}

/** A short SHA-256 of the selfie, shown back so the tenant sees it was sealed. Null where the browser has no crypto. */
async function fingerprint(file: Blob): Promise<string> {
    try {
        const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', await file.arrayBuffer()));
        const hex = Array.from(digest, (byte) => byte.toString(16).padStart(2, '0')).join('');

        return `sha256:${hex.slice(0, 4)}...${hex.slice(-4)}`;
    } catch {
        return 'sha256: sealed';
    }
}

const PHASE_TITLE: { [phase: string]: string } = {
    incoming: 'Incoming Condition Record',
    interim: 'Interim Condition Record',
    outgoing: 'Outgoing Condition Record',
};

const sameRoom = (name: string, other: string): boolean => name.trim().toLowerCase() === other.trim().toLowerCase();
const roomMark = (room: RoomRef): string => room.key ?? `id:${room.id}`;

/** Public, account-less guided capture reached from a link the tenant was sent. */
export default function CapturePage({ apiBase, token }: Props) {
    const [capture, setCapture] = useState<Capture | null>(null);
    const [refusal, setRefusal] = useState<string | null>(null);
    const [waiting, setWaiting] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const [flow, setFlow] = useState<Flow>(NEW_FLOW);
    const [resumeAt, setResumeAt] = useState<Flow | null>(null);
    const [name, setName] = useState('');
    const [outdoor, setOutdoor] = useState(false);
    const [taken, setTaken] = useState<{ id: string; url: string } | null>(null);
    const [saving, setSaving] = useState(false);
    const [note, setNote] = useState('');
    const [selfieCamera, setSelfieCamera] = useState(false);
    const [signing, setSigning] = useState(false);
    const [selfieHash, setSelfieHash] = useState<string | null>(null);
    const [toast, setToast] = useState<string | null>(null);
    const [roomCondition, setRoomCondition] = useState('Good');
    // This visit's corner photo sizes, in KB, shown on the corner tiles.
    const [cornerSizes, setCornerSizes] = useState<{ [corner: number]: number }>({});
    const [issueKind, setIssueKind] = useState<IssueKind | null>(null);
    const clearToast = useCallback(() => setToast(null), []);
    // This visit's phone unlock, kept only for this tab.
    const unlockKey = `capture-unlock:${token}`;
    const [unlock, setUnlock] = useState<string | null>(() => stored(() => window.sessionStorage, unlockKey));
    const [passkeyDeclined, setPasskeyDeclined] = useState(false);
    const [notifyStep, setNotifyStep] = useState<'ask' | 'whatsapp'>('ask');
    const [phone, setPhone] = useState('');
    const syncing = useRef(false);

    const capturing = (extra: Record<string, string> = {}): Record<string, string> => ({
        Accept: 'application/json',
        'X-Capture-Token': token,
        ...(unlock === null ? {} : { 'X-Capture-Unlock': unlock }),
        ...extra,
    });

    const load = useCallback(async (): Promise<void> => {
        try {
            const response = await fetch(`${apiBase}/capture`, {
                credentials: 'omit',
                headers: { Accept: 'application/json', 'X-Capture-Token': token, ...(unlock === null ? {} : { 'X-Capture-Unlock': unlock }) },
            });
            const payload = (await response.json().catch(() => null)) as { data?: Capture; message?: string } | null;

            if (!response.ok || payload?.data === undefined) {
                setRefusal(payload?.message ?? 'We could not load this link. Try again shortly.');
                return;
            }

            setRefusal(null);
            setCapture(payload.data);
        } catch {
            setRefusal('You are offline. This page loads again when you reconnect.');
        }
    }, [apiBase, token, unlock]);

    // Photos wait on the phone until the link is unlocked.
    const captureKey = capture === null || capture.locked ? null : capture.capture_key;

    const sync = useCallback(async (): Promise<void> => {
        if (captureKey === null || syncing.current) {
            return;
        }

        syncing.current = true;

        try {
            let uploaded = 0;
            let result;
            let errors: string[] = [];

            // Repeats so that a photo added while a pass was running is not left waiting.
            do {
                result = await flushCaptures(apiBase, token, captureKey, unlock);
                uploaded += result.uploaded;
                errors = result.errors;
            } while (result.uploaded > 0);

            setError(errors.length > 0 ? errors[0] : null);
            setWaiting((await queuedCaptures(captureKey)).filter((pending) => pending.held !== true).length);

            if (uploaded > 0) {
                await load();
            }
        } finally {
            syncing.current = false;
        }
    }, [apiBase, token, captureKey, unlock, load]);

    useEffect(() => {
        void load();
    }, [load]);

    useEffect(() => {
        if (captureKey === null) {
            return;
        }

        const saved = loadFlow(captureKey);
        setResumeAt(saved === null || saved.step === 'intro' ? null : saved);
        // A photo left held by a closed tab was taken, so it goes up.
        void releaseCaptures(captureKey).then(sync);
    }, [captureKey, sync]);

    useEffect(() => {
        const retry = (): void => void sync();
        const timer = window.setInterval(retry, RETRY_MILLISECONDS);
        window.addEventListener('online', retry);

        return () => {
            window.clearInterval(timer);
            window.removeEventListener('online', retry);
        };
    }, [sync]);

    useEffect(() => {
        if (capture !== null) {
            return;
        }

        const reload = (): void => void load();
        window.addEventListener('online', reload);

        return () => window.removeEventListener('online', reload);
    }, [capture, load]);

    useEffect(() => () => {
        if (taken !== null) {
            URL.revokeObjectURL(taken.url);
        }
    }, [taken]);

    function go(patch: Partial<Flow>): void {
        const next = { ...flow, ...patch };
        setFlow(next);

        if (captureKey !== null && next.step !== 'intro') {
            saveFlow(captureKey, next);
        }
    }

    /** Any choice other than a retake keeps the photo just taken. */
    async function keep(patch: Partial<Flow>): Promise<void> {
        go(patch);
        setTaken(null);

        if (captureKey !== null) {
            await releaseCaptures(captureKey);
            await sync();
        }
    }

    const roomFields = (target: RoomRef) => ({
        areaId: target.id,
        roomKey: target.key,
        roomName: target.name,
        roomOutdoor: target.outdoor,
        adjoinsId: target.adjoinsId,
        adjoinsKey: target.adjoinsKey,
    });

    /** Saved on the phone first, like a photo, so it survives being offline. */
    async function answer(entry: CaptureNote, patch: Partial<Flow>): Promise<void> {
        if (captureKey === null || flow.room === null || saving) {
            return;
        }

        setSaving(true);

        try {
            await queueCapture({ captureKey, ...roomFields(flow.room), note: entry });
            setError(null);
            go(patch);
            void sync();
        } catch {
            setError('This phone could not save your answer. Free some space and try again.');
        } finally {
            setSaving(false);
        }
    }

    async function retake(): Promise<void> {
        if (taken !== null) {
            await dropCapture(taken.id);
            setTaken(null);
        }

        go({ step: 'camera' });
    }

    async function save(raw: File): Promise<void> {
        const room = flow.room;

        if (captureKey === null || room === null || saving) {
            return;
        }

        setSaving(true);

        try {
            const file = await compressImage(raw);
            // Saved on the phone first, so a dropped connection or a closed tab loses nothing.
            const id = await queueCapture({
                captureKey,
                ...roomFields(room),
                corner: flow.shot === 'extra' || flow.shot === 'closeup' ? null : flow.corner,
                issueKey: flow.shot === 'closeup' ? flow.issue?.key : null,
                shot: flow.shot,
                held: true,
                file,
                fileName: file.name,
            });
            setTaken({ id, url: URL.createObjectURL(file) });
            setError(null);

            if (flow.shot === 'corner' || flow.shot === 'nearest') {
                setCornerSizes((current) => ({ ...current, [flow.corner]: Math.max(1, Math.round(file.size / 1024)) }));
            }

            setToast(
                `${flow.shot === 'closeup' ? 'Close-up' : flow.shot === 'extra' ? 'Photo' : `Corner ${flow.corner}`} compressed (${Math.max(1, Math.round(file.size / 1024))} KB) & saved on this phone.`,
            );
            go({ step: flow.shot === 'closeup' ? 'issue-more' : 'taken' });
        } catch {
            setError('This phone could not save the photo. Free some space and try again.');
            go({ step: flow.shot === 'closeup' ? 'issue-photo' : 'corner' });
        } finally {
            setSaving(false);
        }
    }

    /** Sent straight up rather than queued: the page only loads online, and the rooms wait for it. */
    async function sendSelfie(raw: File): Promise<void> {
        if (saving) {
            return;
        }

        setSaving(true);
        setSelfieCamera(false);

        try {
            const file = await compressImage(raw);
            const body = new FormData();
            body.append('file', file, file.name);
            body.append('taken_at', new Date().toISOString());
            const response = await fetch(`${apiBase}/capture/selfie`, {
                method: 'POST',
                credentials: 'omit',
                headers: capturing(),
                body,
            });
            const payload = (await response.json().catch(() => null)) as { message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'Your selfie did not upload. Try again.');
                return;
            }

            setError(null);
            setSelfieHash(await fingerprint(file));
            setToast(`Selfie compressed (${Math.max(1, Math.round(file.size / 1024))} KB) & synced to audit queue.`);
            setCapture((current) => (current === null ? current : { ...current, selfie_taken: true }));
        } catch {
            setError('Your selfie did not upload. Check your connection and try again.');
        } finally {
            setSaving(false);
        }
    }

    /** The phone cannot take notifications, so reminders go to WhatsApp. */
    async function remindOnWhatsApp(): Promise<void> {
        if (saving) {
            return;
        }

        setSaving(true);

        try {
            const response = await fetch(`${apiBase}/capture/notifications/fallback`, {
                method: 'POST',
                credentials: 'omit',
                headers: capturing({ 'Content-Type': 'application/json' }),
                body: JSON.stringify({ phone: phone.trim() }),
            });
            const payload = (await response.json().catch(() => null)) as { data?: Notifications; message?: string } | null;

            if (!response.ok || payload?.data === undefined) {
                setError(payload?.message ?? 'That number was not saved. Try again.');
                return;
            }

            setError(null);
            setCapture((current) => (current === null ? current : { ...current, notifications: payload.data }));
        } catch {
            setError('That number was not saved. Check your connection and try again.');
        } finally {
            setSaving(false);
        }
    }

    function remember(next: string): void {
        stored(() => window.sessionStorage, unlockKey, next);
        setUnlock(next);
    }

    /** Asked for by the phone itself; the face or fingerprint never reaches this page. */
    async function passkey(action: 'register' | 'unlock'): Promise<void> {
        if (saving) {
            return;
        }

        setSaving(true);

        try {
            remember(action === 'register' ? await registerPasskey(apiBase, token, unlock) : await unlockWithPasskey(apiBase, token));
            setError(null);

            if (action === 'register') {
                setCapture((current) => (current === null ? current : { ...current, passkey_registered: true }));
            }
        } catch (failure) {
            const cancelled = failure instanceof DOMException;
            setError(cancelled ? 'The phone did not confirm it was you. Try again.' : (failure as Error).message);
        } finally {
            setSaving(false);
        }
    }

    const declineKey = `capture-passkey-declined:${capture?.capture_key ?? ''}`;

    function declinePasskey(): void {
        stored(() => window.localStorage, declineKey, '1');
        setPasskeyDeclined(true);
    }

    const shoot = (shot: Shot): void => go({ step: 'camera', shot });

    /** Straight to the next room the property lists; the tenant names a room only when none is left. */
    function nextRoom(base: Partial<Flow> = {}): void {
        const finished = base.finished ?? flow.finished;
        const listed = capture?.areas.find((area) => area.photos.length === 0 && !finished.includes(`id:${area.id}`));

        if (listed === undefined) {
            go({ ...base, step: 'name', room: null });
            return;
        }

        chooseRoom(listed.name, false, base);
    }

    function chooseRoom(chosenName: string, isOutdoor: boolean, base: Partial<Flow> = {}): void {
        const finished = base.finished ?? flow.finished;
        // The name of a room still waiting for photos means that room. A second "Bedroom" is a new one.
        const known = capture?.areas.find(
            (area) => area.photos.length === 0 && sameRoom(area.name, chosenName) && !finished.includes(`id:${area.id}`),
        );
        const room: RoomRef = {
            id: known?.id ?? null,
            key: known === undefined ? newRoomKey() : null,
            name: known?.name ?? chosenName.trim(),
            outdoor: isOutdoor,
            adjoinsId: null,
            adjoinsKey: null,
        };

        setName('');
        setOutdoor(false);
        setRoomCondition('Good');
        setCornerSizes({});
        const previous = base.previous !== undefined ? base.previous : flow.previous;
        go({ ...base, room, corner: 1, shot: 'corner', step: previous !== null ? 'walked' : 'corner' });
    }

    function walkedStraight(yes: boolean): void {
        const { room, previous } = flow;

        if (room !== null) {
            go({
                step: 'corner',
                room: yes && previous !== null ? { ...room, adjoinsId: previous.id, adjoinsKey: previous.key } : room,
            });
        }
    }

    function finishRoom(): void {
        const room = flow.room;
        void keep({
            step: 'next-room',
            previous: room,
            room: null,
            issue: null,
            finished: room === null ? flow.finished : [...flow.finished, roomMark(room)],
            rooms: room === null ? flow.rooms : [...flow.rooms, room],
        });
    }

    /** After the last problem in a room: on to the next room, or back to "anything else?". */
    function noMoreIssues(): void {
        if (flow.later) {
            void keep({ step: 'anything-else', room: null, issue: null, later: false });
        } else {
            finishRoom();
        }
    }

    const status = (
        <>
            {error !== null && (
                <p role="alert" className="rounded-xl border border-red-200 bg-red-50 p-2.5 text-center text-xs text-red-700">
                    {error} <button type="button" className="font-semibold underline" onClick={() => void sync()}>Try again</button>
                </p>
            )}
            <Toast message={toast} onDone={clearToast} />
        </>
    );

    if (capture === null || refusal !== null) {
        return (
            <Screen notice={status}>
                {refusal === null ? <p>Loading…</p> : <p role="alert" className="text-red-600">{refusal}</p>}
            </Screen>
        );
    }

    if (capture.locked) {
        return (
            <Screen
                notice={status}
                actions={
                    <button type="button" className={PRIMARY} disabled={saving} onClick={() => void passkey('unlock')}>
                        {saving ? 'Checking…' : 'Unlock with this phone'}
                    </button>
                }
            >
                <span className={BADGE}>{PHASE_TITLE[capture.phase] ?? 'Condition Record'}</span>
                <Request>Unlock to continue</Request>
                <p>{capture.property_name}</p>
                <p className={NOTE}>
                    This link is locked to the phone that started it. Use its face, fingerprint or PIN unlock. Lost that phone? Ask the
                    property&apos;s staff to reset the phone unlock.
                </p>
            </Screen>
        );
    }

    const photographed = capture.areas.filter((area) => area.photos.length > 0);
    const synced = capture.areas.reduce((total, area) => total + area.photos.length, 0) + (capture.selfie_taken ? 1 : 0);
    const roomNumber = Math.max(flow.finished.length, resumeAt?.finished.length ?? 0) + 1;
    const roomCount = Math.max(capture.areas.length, roomNumber);
    const room = flow.room;
    const stop = (): void => {
        setResumeAt(flow);
        setFlow(NEW_FLOW);
        setTaken(null);
        setNote('');

        if (captureKey !== null) {
            void releaseCaptures(captureKey).then(sync);
        }
    };
    const chrome = (step: number, onBack?: () => void) => ({ step, onBack, onStop: stop, notice: status, queued: waiting, synced });

    // Step 1: welcome and privacy.
    if (flow.step === 'intro') {
        const returning = resumeAt !== null || photographed.length > 0;
        const start = (): void => {
            if (resumeAt !== null) {
                setFlow({ ...resumeAt, step: resumeStep(resumeAt.step, resumeAt.shot) });
            } else {
                // A new phone has no saved step, so the rooms already photographed count as done.
                nextRoom({ finished: photographed.map((area) => `id:${area.id}`) });
            }
        };

        return (
            <Screen
                step={1}
                notice={status}
                queued={waiting}
                synced={synced}
                after={
                    <section className="space-y-1.5 rounded-2xl border border-slate-200 bg-slate-100/90 p-3.5" data-testid="capture-notice">
                        <div className="flex items-center justify-between">
                            <span className="text-[11px] font-bold text-slate-800">Privacy &amp; POPIA Notice</span>
                            <a className="text-[11px] font-semibold text-emerald-700 underline" href="/privacy" target="_blank" rel="noopener noreferrer">
                                Read the privacy notice
                            </a>
                        </div>
                        <p className="text-[11px] leading-relaxed text-slate-600">
                            By continuing you agree that your photos, a verification selfie, this phone&apos;s location and motion sensors,
                            reminders and an automated review of the photos are used to record the property&apos;s condition. Only the
                            property&apos;s staff and the people they share the report with can see them.
                        </p>
                    </section>
                }
                actions={
                    <button type="button" className={PRIMARY} onClick={start}>
                        {returning ? 'Continue Inspection' : 'I Understand · Start Inspection'}
                        <Chevron />
                    </button>
                }
            >
                <span className={BADGE}>{PHASE_TITLE[capture.phase] ?? 'Condition Record'}</span>
                <h1 className="text-lg font-bold leading-snug text-slate-900">{capture.property_name}</h1>
                <p>
                    {returning ? 'Welcome back. ' : ''}Prepared for <strong className="text-slate-900">{capture.tenant_name}</strong>
                    {capture.landlord_name ? (
                        <>
                            {' '}by <strong className="text-slate-900">{capture.landlord_name}</strong>
                        </>
                    ) : null}
                    .
                </p>
                <div className={PANEL}>
                    <Tick>Walk room by room and take 4 corner photos plus close-ups of any defects.</Tick>
                    <Tick>Works even with weak signal—photos save on your phone first and upload automatically.</Tick>
                    <Tick>
                        No account or password needed. Link valid until {new Date(capture.expires_at).toLocaleDateString()}.
                    </Tick>
                    <div data-testid="capture-guidance">
                        <Tick>
                            Keep people, documents and personal items out of every photo. Took one by mistake? Tell the property&apos;s
                            staff; they can remove it and the removal is recorded.
                        </Tick>
                    </div>
                </div>
            </Screen>
        );
    }

    // Step 4 (after the first room): reminders.
    if (capture.notifications?.status === 'pending' && flow.finished.length > 0) {
        const whatsAppOnly = pushUnavailable();

        if (notifyStep === 'whatsapp' || whatsAppOnly) {
            return (
                <Screen
                    {...chrome(4, whatsAppOnly ? undefined : () => setNotifyStep('ask'))}
                    actions={
                        <>
                            <button
                                type="button"
                                className={CONFIRM}
                                disabled={saving || phone.trim() === ''}
                                onClick={() => void remindOnWhatsApp()}
                            >
                                {saving ? 'Saving…' : 'Remind me on WhatsApp'}
                            </button>
                            {!whatsAppOnly && <button type="button" className={LINK} onClick={() => setNotifyStep('ask')}>Back</button>}
                        </>
                    }
                >
                    <div className="flex items-center justify-between">
                        <Request>Your WhatsApp number</Request>
                        <span className="rounded-full bg-emerald-200/80 px-2 py-0.5 text-[10px] font-semibold text-emerald-900">Room 1 Done</span>
                    </div>
                    <p>Your progress is saved. We will remind you on WhatsApp until your photos are done.</p>
                    <input
                        className={FIELD}
                        aria-label="WhatsApp number"
                        inputMode="tel"
                        maxLength={16}
                        placeholder="+27821234567"
                        value={phone}
                        onChange={(event) => setPhone(event.target.value)}
                    />
                </Screen>
            );
        }

        return (
            <Screen
                {...chrome(4)}
                actions={
                    <>
                        {capture.notifications.opt_in_url !== null && (
                            <a className={CONFIRM} href={capture.notifications.opt_in_url} target="_blank" rel="noopener noreferrer">
                                Turn on notifications
                            </a>
                        )}
                        <button type="button" className={SECONDARY} onClick={() => void load()}>I have turned them on</button>
                        <button type="button" className={LINK} onClick={() => setNotifyStep('whatsapp')}>I can&apos;t turn them on</button>
                    </>
                }
            >
                <div className="flex items-center justify-between">
                    <Request>Turn on notifications</Request>
                    <span className="rounded-full bg-emerald-200/80 px-2 py-0.5 text-[10px] font-semibold text-emerald-900">Room 1 Done</span>
                </div>
                <p>Need a break? Your first room is saved. We remind you until every room is photographed. Keep this page open and come back here after.</p>
                <p className={NOTE}>
                    On an iPhone, the next page shows you how to add it to your Home Screen first. Said no by mistake? Turn
                    notifications back on in your browser&apos;s settings.
                </p>
            </Screen>
        );
    }

    // Step 2: the selfie, then a moment showing it was sealed.
    if (!capture.selfie_taken || selfieHash !== null) {
        if (selfieCamera) {
            return (
                <CameraScreen
                    facing="user"
                    instruction="Hold the phone at arm's length and look at the screen."
                    onPhoto={(file) => void sendSelfie(file)}
                    onCancel={() => setSelfieCamera(false)}
                />
            );
        }

        const captured = selfieHash !== null;

        return (
            <Screen
                {...chrome(2, () => setFlow(NEW_FLOW))}
                center
                actions={
                    captured ? (
                        <>
                            <button type="button" className={CONFIRM} onClick={() => setSelfieHash(null)}>Continue to First Room →</button>
                            <button type="button" className={LINK} onClick={() => setSelfieCamera(true)}>Retake selfie</button>
                        </>
                    ) : (
                        <button type="button" className={PRIMARY} disabled={saving} onClick={() => setSelfieCamera(true)}>
                            <CameraIcon />
                            {saving ? 'Uploading…' : 'Take selfie'}
                        </button>
                    )
                }
            >
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700">
                    <svg className="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                </div>
                <Request>Take a selfie</Request>
                <p>
                    This shows who held the phone during the walkthrough—
                    <strong>preventing anyone else from completing or signing off your inspection</strong> without your knowledge.
                </p>
                <div
                    className={`mx-auto flex h-44 w-44 flex-col items-center justify-center overflow-hidden rounded-3xl border-2 bg-slate-900 text-white ${
                        captured ? 'border-emerald-500' : 'border-slate-300'
                    }`}
                >
                    {captured ? (
                        <div className="space-y-1 p-3 text-center">
                            <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-full border border-emerald-400 bg-emerald-500/20 text-xl text-emerald-300">✓</div>
                            <p className="text-xs font-semibold text-emerald-300">Selfie Captured</p>
                            <p className="font-mono text-[10px] text-slate-400">{selfieHash}</p>
                        </div>
                    ) : (
                        <div className="flex h-28 w-24 items-center justify-center rounded-full border-2 border-dashed border-slate-500">
                            <span className="text-[10px] text-slate-400">Align face here</span>
                        </div>
                    )}
                </div>
                <p className={NOTE}>
                    Not an ID check. Only the property&apos;s staff can see it, and it is <strong>left out of your copy of the record</strong>.
                </p>
            </Screen>
        );
    }

    const offerPasskey =
        !capture.passkey_registered && !passkeyDeclined && passkeysSupported() && stored(() => window.localStorage, declineKey) === null;

    if (offerPasskey) {
        return (
            <Screen
                {...chrome(2)}
                center
                actions={
                    <>
                        <button type="button" className={PRIMARY} disabled={saving} onClick={() => void passkey('register')}>
                            {saving ? 'Setting up…' : 'Lock it to this phone'}
                        </button>
                        <button type="button" className={SECONDARY} disabled={saving} onClick={declinePasskey}>Not now</button>
                    </>
                }
            >
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-700">
                    <svg className="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                    </svg>
                </div>
                <Request>Lock this link to your phone?</Request>
                <p>
                    Next time, the link asks for this phone&apos;s face, fingerprint or PIN unlock before photos can be sent. The face or
                    fingerprint stays on the phone.
                </p>
            </Screen>
        );
    }

    const roomTag = `Room ${roomNumber} of ${roomCount}`;

    // Step 3: name the room.
    if (flow.step === 'name' || room === null && ROOM_STEPS.includes(flow.step)) {
        const unfinished = capture.areas.filter(
            (area) => area.photos.length === 0 && !flow.finished.includes(`id:${area.id}`),
        );
        const suggestions = [
            ...unfinished.map((area) => ({ name: area.name, outdoor: false })),
            ...COMMON_ROOMS.filter((common) => !unfinished.some((area) => sameRoom(area.name, common.name))),
        ].slice(0, SUGGESTIONS);

        return (
            <Screen
                {...chrome(3)}
                progress={roomTag}
                actions={
                    <button type="button" className={PRIMARY} disabled={name.trim() === ''} onClick={() => chooseRoom(name, outdoor)}>
                        Start this room
                        <Chevron />
                    </button>
                }
            >
                <Request>Go to room {roomNumber}. What is it called?</Request>
                <input
                    className={FIELD}
                    aria-label="Room name"
                    maxLength={80}
                    placeholder="Room name"
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                />
                <div className="flex flex-wrap gap-1.5">
                    {suggestions.map((suggestion) => (
                        <button
                            key={suggestion.name}
                            type="button"
                            className={sameRoom(name, suggestion.name) ? 'rounded-full border border-slate-900 bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white' : CHIP}
                            onClick={() => {
                                setName(suggestion.name);
                                setOutdoor(suggestion.outdoor);
                            }}
                        >
                            {suggestion.name}
                        </button>
                    ))}
                </div>
                <label className="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" className="rounded text-emerald-600" checked={outdoor} onChange={(event) => setOutdoor(event.target.checked)} />
                    This is outside
                </label>
            </Screen>
        );
    }

    if (flow.step === 'next-room') {
        return (
            <Screen
                {...chrome(4)}
                center
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => nextRoom()}>I am in the next room <Chevron /></button>
                        <button type="button" className={SECONDARY} onClick={() => go({ step: 'last-check' })}>No more rooms</button>
                    </>
                }
            >
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">✓</div>
                <Request>Please go to the very next room.</Request>
                <p>{flow.previous?.name ?? 'That room'} is saved. Walking straight to the next room keeps the record in order.</p>
            </Screen>
        );
    }

    if (flow.step === 'last-check') {
        return (
            <Screen
                {...chrome(4, () => go({ step: 'next-room' }))}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => go({ step: 'anything-else' })}>No, that is everything</button>
                        <button type="button" className={SECONDARY} onClick={() => nextRoom()}>Yes, there is another</button>
                    </>
                }
            >
                <Request>Is there any room or outside area not done yet?</Request>
                <p>Think of the garage, garden, balcony, passages and outbuildings.</p>
            </Screen>
        );
    }

    if (flow.step === 'anything-else') {
        return (
            <Screen
                {...chrome(4, () => go({ step: 'last-check' }))}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => go({ step: 'done' })}>
                            No, continue to Meters &amp; Inventory <Chevron />
                        </button>
                        <button type="button" className={SECONDARY} onClick={() => go({ step: 'issue-room' })}>Yes, report it</button>
                    </>
                }
            >
                <Request>Anything else broken, damaged or missing?</Request>
                <p>Check floors, ceilings, windows, plugs and locks.</p>
            </Screen>
        );
    }

    if (flow.step === 'issue-room') {
        // This phone's rooms, then any photographed on another phone.
        const elsewhere = photographed.filter(
            (area) => !flow.rooms.some((known) => known.id === area.id || (known.key !== null && known.key === area.room_key)),
        );
        const choices: RoomRef[] = [
            ...flow.rooms,
            ...elsewhere.map((area) => ({ id: area.id, key: null, name: area.name, outdoor: false, adjoinsId: null, adjoinsKey: null })),
        ];

        return (
            <Screen {...chrome(4, () => go({ step: 'anything-else' }))} actions={<button type="button" className={LINK} onClick={() => go({ step: 'anything-else' })}>Back</button>}>
                <Request>Which room?</Request>
                <div className="flex flex-wrap gap-1.5">
                    {choices.map((choice) => (
                        <button
                            key={roomMark(choice)}
                            type="button"
                            className={CHIP}
                            onClick={() => {
                                setIssueKind(null);
                                setNote('');
                                go({ step: 'issue-kind', room: choice, later: true });
                            }}
                        >
                            {choice.name}
                        </button>
                    ))}
                </div>
            </Screen>
        );
    }

    // Step 5 onwards: meters, keys and inventory, then review and sign.
    if (flow.step === 'done' || room === null) {
        if (signing) {
            return (
                <CaptureSignOff
                    apiBase={apiBase}
                    token={token}
                    unlock={unlock}
                    passkeyRegistered={capture.passkey_registered}
                    onUnlock={remember}
                    onFix={() => {
                        setSigning(false);
                        go({ step: 'anything-else' });
                    }}
                    onBack={() => setSigning(false)}
                />
            );
        }

        return (
            <CaptureInventory
                apiBase={apiBase}
                token={token}
                unlock={unlock}
                queued={waiting}
                onSaved={() => setSigning(true)}
                onBack={() => go({ step: 'anything-else' })}
            />
        );
    }

    if (flow.step === 'walked') {
        return (
            <Screen
                {...chrome(3)}
                progress={`${roomTag} · ${room.name}`}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => walkedStraight(true)}>Yes</button>
                        <button type="button" className={SECONDARY} onClick={() => walkedStraight(false)}>No</button>
                    </>
                }
            >
                <Request>Did you walk straight here from {flow.previous?.name}?</Request>
                <p>It helps show how the rooms connect.</p>
            </Screen>
        );
    }

    if (flow.step === 'camera') {
        return (
            <CameraScreen
                instruction={
                    flow.shot === 'closeup'
                        ? flow.issue?.kind === 'missing' ? 'Photograph where it should be.' : 'Take a close-up of the problem.'
                        : flow.shot === 'extra' ? 'Photograph the ceiling, the floor or a close-up.' : `Corner ${flow.corner}: aim at the opposite walls.`
                }
                onPhoto={(file) => void save(file)}
                onCancel={() => go(flow.shot === 'closeup' ? { step: 'issue-photo' } : { step: 'corner', shot: 'corner' })}
            />
        );
    }

    if (flow.step === 'nearest') {
        return (
            <Screen
                {...chrome(3, () => go({ step: 'corner' }))}
                progress={`${roomTag} · ${room.name}`}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => shoot('nearest')}><CameraIcon /> Take photo</button>
                        <button type="button" className={SECONDARY} onClick={() => go({ step: 'corner', corner: flow.corner + 1 })}>
                            Skip this corner
                        </button>
                        <button type="button" className={LINK} onClick={() => go({ step: 'taken' })}>No more corners</button>
                    </>
                }
            >
                <Request>Take it from the doorway or the nearest spot.</Request>
                <p>Furniture in the way? Stand as close to corner {flow.corner} as you can and aim across the room.</p>
            </Screen>
        );
    }

    if (flow.step === 'more') {
        return (
            <Screen
                {...chrome(3, () => go({ step: 'taken' }))}
                progress={`${roomTag} · ${room.name}`}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => void keep({ step: 'camera', shot: 'extra' })}>Add another photo</button>
                        {taken !== null && <button type="button" className={SECONDARY} onClick={() => void retake()}>Retake</button>}
                        <button type="button" className={LINK} onClick={() => go({ step: 'taken' })}>Back</button>
                    </>
                }
            >
                <Request>What else do you need?</Request>
            </Screen>
        );
    }

    const issue = flow.issue;

    // Step 4: problems in this room, on one screen.
    if (flow.step === 'any-issue' || flow.step === 'issue-kind' || flow.step === 'issue-note') {
        const reportIssue = (): void => {
            if (issueKind === null) {
                return;
            }

            const key = newRoomKey();
            void answer({ issueKey: key, issueKind, issueNote: note.trim() }, { step: 'issue-photo', issue: { key, kind: issueKind } });
        };

        return (
            <Screen
                {...chrome(4, () => go(flow.later ? { step: 'issue-room', room: null, later: false } : { step: 'taken' }))}
                progress={flow.later ? room.name : `${roomTag} · ${room.name}`}
                actions={
                    issueKind === null ? (
                        <button type="button" className={PRIMARY} onClick={noMoreIssues}>
                            {flow.later ? 'Nothing else here' : 'No problems · Next room'} <Chevron />
                        </button>
                    ) : (
                        <>
                            <button type="button" className={PRIMARY} disabled={note.trim() === '' || saving} onClick={reportIssue}>
                                <CameraIcon /> Save &amp; take close-up
                            </button>
                            <button type="button" className={LINK} onClick={() => setIssueKind(null)}>Nothing is wrong</button>
                        </>
                    )
                }
            >
                <Request>Is anything broken, damaged or missing?</Request>
                <p>Check floors, ceilings, windows, plugs and locks in {room.name}—photograph any stains, cracks or faults.</p>
                <div className="flex flex-wrap gap-1.5" role="group" aria-label="What is wrong">
                    {ISSUE_KINDS.map(({ kind, label }) => (
                        <button
                            key={kind}
                            type="button"
                            aria-pressed={issueKind === kind}
                            className={`rounded-full border px-3 py-1.5 text-xs font-semibold transition ${
                                issueKind === kind ? 'border-rose-600 bg-rose-600 text-white' : 'border-slate-200 bg-slate-50 text-slate-700'
                            }`}
                            onClick={() => setIssueKind(issueKind === kind ? null : kind)}
                        >
                            {label}
                        </button>
                    ))}
                </div>
                {issueKind !== null && (
                    <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <span className="text-[11px] font-semibold text-slate-700">What is {issueKind}?</span>
                        <textarea
                            className={FIELD}
                            aria-label="Describe the problem"
                            maxLength={500}
                            rows={2}
                            placeholder="A few words"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                        />
                    </div>
                )}
            </Screen>
        );
    }

    if (flow.step === 'issue-photo') {
        const missing = issue?.kind === 'missing';

        return (
            <Screen
                {...chrome(4)}
                progress={room.name}
                center
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={() => shoot('closeup')}><CameraIcon /> Take photo</button>
                        {missing && <button type="button" className={SECONDARY} onClick={() => go({ step: 'issue-more' })}>Skip</button>}
                    </>
                }
            >
                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl border border-rose-200 bg-rose-50 text-rose-700">
                    <CameraIcon className="h-6 w-6" />
                </div>
                <Request>{missing ? 'Take a photo of where it should be.' : 'Take a close-up.'}</Request>
                <p className={NOTE}>&quot;{note.trim() === '' ? issue?.kind : note.trim()}&quot;</p>
            </Screen>
        );
    }

    if (flow.step === 'issue-more') {
        return (
            <Screen
                {...chrome(4)}
                progress={room.name}
                actions={
                    <>
                        <button type="button" className={PRIMARY} onClick={noMoreIssues}>No, that is all <Chevron /></button>
                        <button
                            type="button"
                            className={SECONDARY}
                            onClick={() => {
                                setIssueKind(null);
                                setNote('');
                                void keep({ step: 'issue-kind', issue: null });
                            }}
                        >
                            Yes, another
                        </button>
                        {taken !== null && <button type="button" className={LINK} onClick={() => void retake()}>Retake the photo</button>}
                    </>
                }
            >
                <Request>Another one in {room.name}?</Request>
                {taken !== null && (
                    <div className="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div className="flex items-center justify-between">
                            <span className="text-[11px] font-semibold text-slate-700">Close-up photo attached</span>
                            <span className="rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-mono text-[10px] text-emerald-700">Saved</span>
                        </div>
                        <img src={taken.url} alt="The photo you took" className="max-h-[25dvh] w-full rounded-lg object-cover" />
                    </div>
                )}
            </Screen>
        );
    }

    // Step 3: the four corners and the room's condition, on one screen.
    const afterPhoto = flow.step !== 'corner';
    const doneCorners = afterPhoto ? flow.corner : flow.corner - 1;
    const slots = Math.max(4, doneCorners);
    const nextCorner = doneCorners + 1;
    const leave = async (patch: Partial<Flow>): Promise<void> => (taken !== null ? keep(patch) : go(patch));
    const captureCorner = (): void => void leave({ step: 'camera', corner: nextCorner, shot: 'corner' });
    const wholeRoom = async (): Promise<void> => {
        if (captureKey !== null && taken !== null) {
            setTaken(null);
            await releaseCaptures(captureKey);
        }

        setIssueKind(null);
        setNote('');
        await answer({ condition: roomCondition.toLowerCase() }, { step: 'any-issue' });
    };
    const roomDone = doneCorners >= 4;

    return (
        <Screen
            {...chrome(3)}
            actions={
                <>
                    {roomDone ? (
                        <button type="button" className={CONFIRM} disabled={saving} onClick={() => void wholeRoom()}>That is the whole room →</button>
                    ) : (
                        <button type="button" className={PRIMARY} onClick={captureCorner}>
                            <CameraIcon /> Capture Corner {nextCorner} Photo
                        </button>
                    )}
                    {roomDone && (
                        <button type="button" className={SECONDARY} onClick={captureCorner}>This room has another corner</button>
                    )}
                    {!roomDone && doneCorners > 0 && (
                        <button type="button" className={SECONDARY} disabled={saving} onClick={() => void wholeRoom()}>
                            No more corners · finish room
                        </button>
                    )}
                    <div className="flex flex-wrap justify-center gap-x-4">
                        {!roomDone && (
                            <button type="button" className="py-2 text-xs font-medium text-slate-500" onClick={() => void leave({ step: 'nearest', corner: nextCorner })}>
                                I can&apos;t stand there
                            </button>
                        )}
                        {doneCorners > 0 && (
                            <button type="button" className="py-2 text-xs font-medium text-slate-500" onClick={() => void leave({ step: 'camera', shot: 'extra' })}>
                                Add another photo
                            </button>
                        )}
                        {taken !== null && (
                            <button type="button" className="py-2 text-xs font-medium text-slate-500" onClick={() => void retake()}>
                                Retake last photo
                            </button>
                        )}
                        {doneCorners === 0 && (
                            <button type="button" className="py-2 text-xs font-medium text-slate-500" onClick={() => go({ step: 'name', room: null })}>
                                I&apos;m in a different room
                            </button>
                        )}
                    </div>
                </>
            }
        >
            <div className="flex items-center justify-between gap-2">
                <div>
                    <span className="text-[10px] font-bold uppercase tracking-wider text-emerald-700">{roomTag}</span>
                    <Request>{room.name} — Four Corners</Request>
                </div>
                <span className="shrink-0 rounded-lg bg-slate-100 px-2.5 py-1 font-mono text-xs font-semibold text-slate-800">
                    {Math.min(doneCorners, slots)}/{slots} Photos
                </span>
            </div>
            <div className="flex items-center gap-3 rounded-xl bg-slate-900 p-3 text-white">
                <svg className="h-16 w-16 shrink-0" viewBox="0 0 80 80" fill="none" aria-hidden="true">
                    <rect x="8" y="8" width="64" height="64" rx="6" stroke="#475569" strokeWidth="2" />
                    <circle cx="18" cy="62" r="5" fill="#10B981" />
                    <path d="M21 59 L68 14 L68 48 Z" fill="#10B981" fillOpacity="0.22" />
                    <path d="M21 59 L68 14" stroke="#34D399" strokeWidth="1.5" strokeDasharray="3 2" />
                    <path d="M21 59 L32 12" stroke="#34D399" strokeWidth="1.5" strokeDasharray="3 2" />
                    <text x="44" y="25" fill="#A7F3D0" fontSize="7" fontFamily="sans-serif">Opposite</text>
                    <text x="48" y="33" fill="#A7F3D0" fontSize="7" fontFamily="sans-serif">walls</text>
                </svg>
                <div className="space-y-1">
                    <p className="text-xs font-semibold text-emerald-300">Stand in each corner</p>
                    <p className="text-[11px] leading-snug text-slate-300">
                        Point your camera diagonally across the room so opposite walls, floor and ceiling edges show clearly.
                    </p>
                </div>
            </div>
            <div className="grid grid-cols-2 gap-2.5">
                {Array.from({ length: slots }, (_, index) => index + 1).map((corner) => {
                    const captured = corner <= doneCorners;
                    const latest = captured && corner === doneCorners && taken !== null;

                    return captured ? (
                        <div
                            key={corner}
                            className="relative flex h-24 flex-col items-center justify-center gap-1 overflow-hidden rounded-xl border-2 border-emerald-500 bg-emerald-50/60 p-2.5 text-emerald-900"
                        >
                            {latest && <img src={taken.url} alt="" className="absolute inset-0 h-full w-full object-cover opacity-30" />}
                            <span className="relative flex h-6 w-6 items-center justify-center rounded-full bg-emerald-600 text-xs font-bold text-white">✓</span>
                            <span className="relative text-xs font-semibold">Corner {corner}</span>
                            <span className="relative font-mono text-[10px] text-emerald-700">
                                {waiting > 0 ? 'Saved' : 'Synced'}
                                {cornerSizes[corner] !== undefined ? ` · ${cornerSizes[corner]}KB` : ''}
                            </span>
                        </div>
                    ) : (
                        <button
                            key={corner}
                            type="button"
                            disabled={corner !== nextCorner}
                            onClick={captureCorner}
                            className="flex h-24 flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-2.5 text-slate-600 transition hover:bg-slate-100 disabled:opacity-60"
                        >
                            <CameraIcon className="h-5 w-5 text-slate-400" />
                            <span className="text-xs font-semibold">Tap Corner {corner}</span>
                        </button>
                    );
                })}
            </div>
            <div className="pt-1">
                <span className="mb-1.5 block text-[11px] font-semibold text-slate-600">Overall {room.name} Condition</span>
                <div className="grid grid-cols-3 gap-2" role="group" aria-label={`What condition is ${room.name} in?`}>
                    {CONDITIONS.map((condition) => (
                        <button
                            key={condition}
                            type="button"
                            aria-pressed={roomCondition === condition}
                            className={`rounded-xl border py-2 text-xs font-semibold ${
                                roomCondition === condition ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                            }`}
                            onClick={() => setRoomCondition(condition)}
                        >
                            {condition}
                        </button>
                    ))}
                </div>
            </div>
        </Screen>
    );
}
