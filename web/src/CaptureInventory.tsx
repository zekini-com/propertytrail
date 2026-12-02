import { useEffect, useState } from 'react';
import { CONFIRM, FIELD, LINK, Screen } from './captureUi';

type Status = 'present' | 'missing' | 'damaged';
type Item = { id: number; label: string; expected_quantity: number; status: Status; note: string | null };
type Room = { room_id: number | null; room: string; items: Item[] };

type Props = {
    apiBase: string;
    token: string;
    unlock: string | null;
    onSaved: () => void;
    onBack: () => void;
};

const NEXT: Record<Status, Status> = { present: 'missing', missing: 'damaged', damaged: 'present' };
const LABEL: Record<Status, string> = { present: '✓ Present · Good', missing: '⚠ Missing', damaged: '⚠ Damaged' };
const LOOK: Record<Status, string> = {
    present: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    missing: 'border-amber-300 bg-amber-100 text-amber-900',
    damaged: 'border-rose-300 bg-rose-100 text-rose-800',
};

/** Fetches the property's inventory baseline grouped by room, or null when it has none. */
export async function fetchInventory(apiBase: string, token: string, unlock: string | null): Promise<Room[] | null> {
    try {
        const response = await fetch(`${apiBase}/capture/inventory-checklist`, {
            credentials: 'omit',
            headers: { Accept: 'application/json', 'X-Capture-Token': token, ...(unlock === null ? {} : { 'X-Capture-Unlock': unlock }) },
        });
        const payload = (await response.json().catch(() => null)) as { data?: Room[] } | null;

        return response.ok && payload?.data !== undefined ? payload.data : null;
    } catch {
        return null;
    }
}

/** One checklist per room. Everything starts Present and Good; one tap flags an item Missing, then Damaged. */
export default function CaptureInventory({ apiBase, token, unlock, onSaved, onBack }: Props) {
    const [rooms, setRooms] = useState<Room[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        void fetchInventory(apiBase, token, unlock).then((loaded) => {
            setRooms(loaded ?? []);

            if (loaded === null) {
                setError('The inventory did not load. Check your connection and try again.');
            }
        });
    }, [apiBase, token, unlock]);

    function flip(roomIndex: number, itemId: number): void {
        setRooms((current) =>
            (current ?? []).map((room, index) =>
                index !== roomIndex
                    ? room
                    : { ...room, items: room.items.map((item) => (item.id === itemId ? { ...item, status: NEXT[item.status] } : item)) },
            ),
        );
    }

    function describe(roomIndex: number, itemId: number, note: string): void {
        setRooms((current) =>
            (current ?? []).map((room, index) =>
                index !== roomIndex
                    ? room
                    : { ...room, items: room.items.map((item) => (item.id === itemId ? { ...item, note } : item)) },
            ),
        );
    }

    async function save(): Promise<void> {
        if (busy || rooms === null) {
            return;
        }

        setBusy(true);

        try {
            const flags = rooms
                .flatMap((room) => room.items)
                .filter((item) => item.status !== 'present')
                .map((item) => ({ item_id: item.id, status: item.status, note: item.note === null || item.note.trim() === '' ? null : item.note.trim() }));
            const response = await fetch(`${apiBase}/capture/inventory-checklist`, {
                method: 'POST',
                credentials: 'omit',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Capture-Token': token,
                    ...(unlock === null ? {} : { 'X-Capture-Unlock': unlock }),
                },
                body: JSON.stringify({ flags }),
            });
            const payload = (await response.json().catch(() => null)) as { message?: string } | null;

            if (!response.ok) {
                setError(payload?.message ?? 'The inventory did not save. Try again.');
                return;
            }

            onSaved();
        } catch {
            setError('The inventory did not save. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    const flaggedCount = (rooms ?? []).flatMap((room) => room.items).filter((item) => item.status !== 'present').length;

    return (
        <Screen
            progress="Inventory"
            error={error}
            actions={
                <>
                    <button type="button" className={CONFIRM} disabled={busy || rooms === null || rooms.length === 0} onClick={() => void save()}>
                        {busy ? 'Saving…' : flaggedCount === 0 ? 'Everything is present and good' : `Save · ${flaggedCount} flagged`}
                    </button>
                    <button type="button" className={LINK} onClick={onBack}>Back</button>
                </>
            }
        >
            <h1 className="text-lg font-bold text-slate-900">Check the inventory</h1>
            <p className="text-xs text-slate-500">Every item starts as present and good. Tap one to flag it as missing, tap again for damaged.</p>
            {rooms === null && <p>Loading…</p>}
            <div className="w-full space-y-3 text-left">
                {(rooms ?? []).map((room, roomIndex) => (
                    <section key={room.room_id ?? 'general'} aria-label={room.room}>
                        <h2 className="mb-1 text-[11px] font-bold uppercase tracking-wider text-slate-500">{room.room}</h2>
                        <div className="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-3">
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
                                            className={`shrink-0 rounded-lg border px-2.5 py-1 text-[11px] font-semibold ${LOOK[item.status]}`}
                                            onClick={() => flip(roomIndex, item.id)}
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
                                            onChange={(event) => describe(roomIndex, item.id, event.target.value)}
                                        />
                                    )}
                                </div>
                            ))}
                        </div>
                    </section>
                ))}
            </div>
        </Screen>
    );
}
