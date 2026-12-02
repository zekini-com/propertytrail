import { useEffect, useState } from 'react';
import { PRIMARY, FIELD, Screen } from './captureUi';

type Status = 'present' | 'missing' | 'damaged';
type Item = { id: number; label: string; expected_quantity: number; status: Status; note: string | null };
type Room = { room_id: number | null; room: string; items: Item[] };
type RecordItem = { kind: string; item_key: string; label: string; reading: string | null; actual_quantity: number | null };

type Props = {
    apiBase: string;
    token: string;
    unlock: string | null;
    /** Photos and answers still waiting on the phone; the record cannot be reviewed until they are up. */
    queued?: number;
    onSaved: () => void;
    onBack: () => void;
};

const NEXT: { [status in Status]: Status } = { present: 'missing', missing: 'damaged', damaged: 'present' };
const LABEL: { [status in Status]: string } = { present: '✓ Present · Good', missing: '⚠ Missing', damaged: '⚠ Damaged' };
const LOOK: { [status in Status]: string } = {
    present: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    missing: 'border-amber-300 bg-amber-100 text-amber-900',
    damaged: 'border-rose-300 bg-rose-100 text-rose-800',
};
const METERS = [
    { label: 'electricity', title: 'Prepaid Elec', unit: 'kWh' },
    { label: 'water', title: 'Water Meter', unit: 'kL' },
] as const;
const KEYS = [
    { label: 'key', title: 'Keys' },
    { label: 'remote', title: 'Remotes' },
] as const;

const headers = (token: string, unlock: string | null, extra: { [name: string]: string } = {}) => ({
    Accept: 'application/json',
    'X-Capture-Token': token,
    ...(unlock === null ? {} : { 'X-Capture-Unlock': unlock }),
    ...extra,
});

/** Fetches the property's inventory baseline grouped by room, or null when it did not load. */
export async function fetchInventory(apiBase: string, token: string, unlock: string | null): Promise<Room[] | null> {
    try {
        const response = await fetch(`${apiBase}/capture/inventory-checklist`, { credentials: 'omit', headers: headers(token, unlock) });
        const payload = (await response.json().catch(() => null)) as { data?: Room[] } | null;

        return response.ok && payload?.data !== undefined ? payload.data : null;
    } catch {
        return null;
    }
}

async function fetchRecords(apiBase: string, token: string, unlock: string | null): Promise<RecordItem[]> {
    try {
        const response = await fetch(`${apiBase}/capture/records`, { credentials: 'omit', headers: headers(token, unlock) });
        const payload = (await response.json().catch(() => null)) as { data?: RecordItem[] } | null;

        return response.ok && payload?.data !== undefined ? payload.data : [];
    } catch {
        return [];
    }
}

/** Step 5: meter readings, keys and remotes, then the inventory, where every item starts Present and Good. */
export default function CaptureInventory({ apiBase, token, unlock, queued = 0, onSaved, onBack }: Props) {
    const [rooms, setRooms] = useState<Room[] | null>(null);
    const [readings, setReadings] = useState<{ [label: string]: string }>({});
    const [counts, setCounts] = useState<{ [label: string]: number }>({ key: 0, remote: 0 });
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        void fetchInventory(apiBase, token, unlock).then((loaded) => {
            setRooms(loaded ?? []);

            if (loaded === null) {
                setError('The inventory did not load. Check your connection and try again.');
            }
        });
        void fetchRecords(apiBase, token, unlock).then((records) => {
            for (const record of records) {
                if (record.kind === 'meter' && record.reading !== null) {
                    setReadings((current) => ({ ...current, [record.label]: record.reading ?? '' }));
                }

                if (record.kind === 'keys' && record.actual_quantity !== null) {
                    setCounts((current) => ({ ...current, [record.label]: record.actual_quantity ?? 0 }));
                }
            }
        });
    }, [apiBase, token, unlock]);

    function change(roomIndex: number, itemId: number, patch: Partial<Item>): void {
        setRooms((current) =>
            (current ?? []).map((room, index) =>
                index !== roomIndex ? room : { ...room, items: room.items.map((item) => (item.id === itemId ? { ...item, ...patch } : item)) },
            ),
        );
    }

    async function post(path: string, body: object): Promise<string | null> {
        const response = await fetch(`${apiBase}/${path}`, {
            method: 'POST',
            credentials: 'omit',
            headers: headers(token, unlock, { 'Content-Type': 'application/json' }),
            body: JSON.stringify(body),
        });

        if (response.ok) {
            return null;
        }

        const payload = (await response.json().catch(() => null)) as { message?: string } | null;

        return payload?.message ?? 'That did not save. Try again.';
    }

    async function save(): Promise<void> {
        if (busy || rooms === null) {
            return;
        }

        setBusy(true);

        try {
            const writes: Array<[string, object]> = [
                ...METERS.filter((meter) => (readings[meter.label] ?? '').trim() !== '').map(
                    (meter): [string, object] => ['capture/records', { kind: 'meter', item_key: `meter-${meter.label}`, label: meter.label, reading: readings[meter.label].trim() }],
                ),
                ...KEYS.map(
                    (key): [string, object] => ['capture/records', { kind: 'keys', item_key: `keys-${key.label}`, label: key.label, actual_quantity: counts[key.label] ?? 0 }],
                ),
            ];

            if (rooms.length > 0) {
                const flags = rooms
                    .flatMap((room) => room.items)
                    .filter((item) => item.status !== 'present')
                    .map((item) => ({ item_id: item.id, status: item.status, note: item.note === null || item.note.trim() === '' ? null : item.note.trim() }));
                writes.push(['capture/inventory-checklist', { flags }]);
            }

            for (const [path, body] of writes) {
                const refusal = await post(path, body);

                if (refusal !== null) {
                    setError(refusal);
                    return;
                }
            }

            onSaved();
        } catch {
            setError('That did not save. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    const items = (rooms ?? []).flatMap((room) => room.items);
    const flaggedCount = items.filter((item) => item.status !== 'present').length;

    return (
        <Screen
            step={5}
            onBack={onBack}
            queued={queued}
            error={error}
            after={
                rooms !== null && rooms.length > 0 && (
                    <section className="space-y-2.5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                        <div className="flex items-center justify-between">
                            <h2 className="text-xs font-bold uppercase tracking-wider text-slate-500">Unit inventory (tap to flag)</h2>
                            <span className="text-[10px] text-slate-400">Defaults to Good</span>
                        </div>
                        {rooms.map((room, roomIndex) => (
                            <div key={room.room_id ?? 'general'} aria-label={room.room} role="group">
                                <h3 className="pt-1 text-[10px] font-bold uppercase tracking-wider text-emerald-700">{room.room}</h3>
                                <div className="divide-y divide-slate-100">
                                    {room.items.map((item) => (
                                        <div key={item.id} className="space-y-1.5 py-2">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-xs font-medium text-slate-800">
                                                    {item.label}
                                                    {item.expected_quantity > 1 ? ` (${item.expected_quantity})` : ''}
                                                </span>
                                                <button
                                                    type="button"
                                                    aria-label={`${item.label}: ${LABEL[item.status]}`}
                                                    className={`shrink-0 rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${LOOK[item.status]}`}
                                                    onClick={() => change(roomIndex, item.id, { status: NEXT[item.status] })}
                                                >
                                                    {LABEL[item.status]}
                                                </button>
                                            </div>
                                            {item.status !== 'present' && (
                                                <input
                                                    className={FIELD}
                                                    aria-label={`Note on ${item.label}`}
                                                    maxLength={500}
                                                    placeholder="A few words (optional)"
                                                    value={item.note ?? ''}
                                                    onChange={(event) => change(roomIndex, item.id, { note: event.target.value })}
                                                />
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </section>
                )
            }
            actions={
                <button type="button" className={PRIMARY} disabled={busy || rooms === null || queued > 0} onClick={() => void save()}>
                    {busy ? 'Saving…' : queued > 0 ? 'Waiting for photos to upload…' : flaggedCount > 0 ? `Review Complete Record · ${flaggedCount} flagged →` : 'Review Complete Record →'}
                </button>
            }
        >
            <h1 className="text-base font-bold text-slate-900">Meters, Keys &amp; Remotes</h1>
            <div className="grid grid-cols-2 gap-2.5">
                {METERS.map((meter) => (
                    <label key={meter.label} className="block rounded-xl border border-slate-200 bg-slate-50 p-2.5">
                        <span className="mb-1 block text-[10px] font-bold uppercase text-slate-500">{meter.title}</span>
                        <span className="flex items-center gap-1">
                            <input
                                className="w-full rounded border border-slate-300 bg-white px-2 py-1 font-mono text-xs font-semibold text-slate-900"
                                inputMode="decimal"
                                maxLength={40}
                                aria-label={`${meter.title} reading`}
                                value={readings[meter.label] ?? ''}
                                onChange={(event) => setReadings({ ...readings, [meter.label]: event.target.value })}
                            />
                            <span className="text-[10px] text-slate-500">{meter.unit}</span>
                        </span>
                    </label>
                ))}
            </div>
            <div className="grid grid-cols-2 gap-2.5">
                {KEYS.map((key) => (
                    <div key={key.label} className="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <span className="text-xs font-medium text-slate-700">{key.title}</span>
                        <span className="flex items-center gap-2">
                            <button
                                type="button"
                                aria-label={`One fewer ${key.label}`}
                                className="h-6 w-6 rounded-lg border border-slate-300 bg-white text-xs font-bold"
                                onClick={() => setCounts({ ...counts, [key.label]: Math.max(0, (counts[key.label] ?? 0) - 1) })}
                            >
                                -
                            </button>
                            <span className="font-mono text-xs font-bold" aria-label={`${key.title} count`}>{counts[key.label] ?? 0}</span>
                            <button
                                type="button"
                                aria-label={`One more ${key.label}`}
                                className="h-6 w-6 rounded-lg border border-slate-300 bg-white text-xs font-bold"
                                onClick={() => setCounts({ ...counts, [key.label]: Math.min(999, (counts[key.label] ?? 0) + 1) })}
                            >
                                +
                            </button>
                        </span>
                    </div>
                ))}
            </div>
            {rooms === null && <p>Loading…</p>}
        </Screen>
    );
}
