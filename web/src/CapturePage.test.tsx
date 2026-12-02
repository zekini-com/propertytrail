import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import CapturePage from './CapturePage';
import { exifSegment } from './compressImage';
import { flushCaptures, queueCapture, queuedCaptures, releaseCaptures, resetOfflineStore } from './offline';

const queue = (extra: { held?: boolean } = {}): Promise<string> =>
    queueCapture({ captureKey: '7:incoming', areaId: 3, file: new File(['photo'], 'wall.jpg', { type: 'image/jpeg' }), fileName: 'wall.jpg', ...extra });

beforeEach(async () => {
    await resetOfflineStore();
    window.localStorage.clear();
});

afterEach(() => {
    cleanup();
    vi.unstubAllGlobals();
});

describe('tenant capture queue', () => {
    it('keeps a photo while offline and uploads it later with the token in a header', async () => {
        await queue();

        vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('offline')));
        await flushCaptures('/api/v1', 'secret-token', '7:incoming');
        expect(await queuedCaptures('7:incoming')).toHaveLength(1);

        const online = vi.fn().mockResolvedValue(new Response('{}', { status: 201 }));
        vi.stubGlobal('fetch', online);
        await flushCaptures('/api/v1', 'secret-token', '7:incoming');

        const [target, init] = online.mock.calls[0] as [string, RequestInit];
        expect(target).toBe('/api/v1/capture/photos');
        expect((init.headers as Record<string, string>)['X-Capture-Token']).toBe('secret-token');
        expect(await queuedCaptures('7:incoming')).toHaveLength(0);
    });

    it.each([
        [410, 1],
        [413, 1],
        [429, 1],
        [500, 1],
        [422, 0],
    ])('after a %i response keeps %i photo', async (status, remaining) => {
        await queue();
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('{}', { status })));

        await flushCaptures('/api/v1', 'secret-token', '7:incoming');

        expect(await queuedCaptures('7:incoming')).toHaveLength(remaining);
    });

    it('does not upload a photo the tenant may still retake', async () => {
        await queue({ held: true });
        const online = vi.fn().mockResolvedValue(new Response('{}', { status: 201 }));
        vi.stubGlobal('fetch', online);

        await flushCaptures('/api/v1', 'secret-token', '7:incoming');
        expect(online).not.toHaveBeenCalled();

        await releaseCaptures('7:incoming');
        await flushCaptures('/api/v1', 'secret-token', '7:incoming');
        expect(online).toHaveBeenCalledTimes(1);
    });
});

describe('guided capture', () => {
    const capture = {
        capture_key: '7:incoming',
        property_name: 'Our House',
        tenant_name: 'T. Tenant',
        phase: 'incoming',
        expires_at: '2027-01-01T00:00:00Z',
        selfie_taken: true,
        areas: [],
    };

    it('shows the consent notice, photo guidance and privacy link before the first step', async () => {
        vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ data: capture }), { status: 200 })));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        await screen.findByRole('button', { name: 'I Understand · Start Inspection' });

        expect(screen.getByTestId('capture-guidance').textContent).toContain('Keep people, documents and personal items out');
        expect(screen.getByTestId('capture-notice').textContent).toContain('location and motion sensors');
        expect(screen.getByRole('link', { name: 'Read the privacy notice' }).getAttribute('href')).toBe('/privacy');
    });

    it('asks for a front-camera selfie before the first room and sends it with the token in a header', async () => {
        const posts: [string, RequestInit][] = [];
        vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
            if (init?.method === 'POST') {
                posts.push([url, init]);
                return new Response('{}', { status: 201 });
            }

            return new Response(JSON.stringify({ data: { ...capture, selfie_taken: false } }), { status: 200 });
        }));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'I Understand · Start Inspection' }));
        fireEvent.click(screen.getByRole('button', { name: 'Take selfie' }));
        const input = screen.getByLabelText('Open phone camera');
        expect(input.getAttribute('capture')).toBe('user');
        fireEvent.change(input, { target: { files: [new File(['me'], 'me.jpg', { type: 'image/jpeg' })] } });

        expect(await screen.findByText('Selfie Captured')).toBeTruthy();
        fireEvent.click(screen.getByRole('button', { name: 'Continue to First Room →' }));
        await screen.findByRole('heading', { name: 'Go to room 1. What is it called?' });
        const [[target, init]] = posts;
        expect(target).toBe('/api/v1/capture/selfie');
        expect((init.headers as Record<string, string>)['X-Capture-Token']).toBe('secret-token');
        expect((init.body as FormData).get('file')).toBeInstanceOf(File);
    });

    it('asks for notifications only after the first room, and offers WhatsApp reminders instead', async () => {
        const posts: [string, RequestInit][] = [];
        vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
            if (init?.method === 'POST') {
                posts.push([url, init]);
                return new Response(JSON.stringify({ data: { required: true, status: 'fallback', opt_in_url: null } }), { status: 200 });
            }

            return new Response(JSON.stringify({
                data: {
                    ...capture,
                    selfie_taken: false,
                    areas: [{ id: 9, name: 'Hall', photos: [{ id: 1 }] }],
                    notifications: { required: true, status: 'pending', opt_in_url: 'https://push.test/o/CODE' },
                },
            }), { status: 200 });
        }));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Continue Inspection' }));
        expect(screen.getByRole('heading', { name: 'Turn on notifications' })).toBeTruthy();
        expect(screen.getByRole('link', { name: 'Turn on notifications' }).getAttribute('href')).toBe('https://push.test/o/CODE');

        fireEvent.click(screen.getByRole('button', { name: "I can't turn them on" }));
        fireEvent.change(screen.getByLabelText('WhatsApp number'), { target: { value: '+27821234567' } });
        fireEvent.click(screen.getByRole('button', { name: 'Remind me on WhatsApp' }));

        await screen.findByRole('heading', { name: 'Take a selfie' });
        const [[target, init]] = posts;
        expect(target).toBe('/api/v1/capture/notifications/fallback');
        expect(JSON.parse(init.body as string)).toEqual({ phone: '+27821234567' });
    });

    it('offers only WhatsApp reminders on iPhone Safari outside the Home Screen app', async () => {
        vi.stubGlobal('navigator', {
            ...navigator,
            userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Safari/604.1',
            standalone: false,
        });
        vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
            data: {
                ...capture,
                selfie_taken: false,
                areas: [{ id: 9, name: 'Hall', photos: [{ id: 1 }] }],
                notifications: { required: true, status: 'pending', opt_in_url: 'https://push.test/o/CODE' },
            },
        }), { status: 200 })));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Continue Inspection' }));

        expect(screen.getByRole('heading', { name: 'Your WhatsApp number' })).toBeTruthy();
        expect(screen.queryByRole('link', { name: 'Turn on notifications' })).toBeNull();
        expect(screen.queryByRole('button', { name: 'Back' })).toBeNull();
    });

    it('walks from a named room through its corners and uploads them with the new room details', async () => {
        const uploads: FormData[] = [];
        vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
            if (init?.method === 'POST') {
                uploads.push(init.body as FormData);
                return new Response('{}', { status: 201 });
            }

            return new Response(JSON.stringify({ data: capture }), { status: 200 });
        }));
        vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:photo', revokeObjectURL: () => undefined }));
        const click = (name: string): void => void fireEvent.click(screen.getByRole('button', { name }));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'I Understand · Start Inspection' }));
        click('Garden');
        click('Start this room');
        click('Capture Corner 1 Photo');
        fireEvent.change(screen.getByLabelText('Open phone camera'), {
            target: { files: [new File(['photo'], 'a.jpg', { type: 'image/jpeg' })] },
        });
        await screen.findByRole('button', { name: 'Capture Corner 2 Photo' });
        expect(screen.getByRole('heading', { name: 'Garden — Four Corners' })).toBeTruthy();
        expect(screen.getByText('1/4 Photos')).toBeTruthy();
        expect(uploads).toHaveLength(0);

        click('Fair');
        click('No more corners · finish room');
        await screen.findByRole('heading', { name: 'Is anything broken, damaged or missing?' });
        await waitFor(() => expect(uploads).toHaveLength(2));
        expect(Object.fromEntries(['room_name', 'room_outdoor', 'corner', 'shot'].map((key) => [key, uploads[0].get(key)]))).toEqual({
            room_name: 'Garden',
            room_outdoor: '1',
            corner: '1',
            shot: 'corner',
        });

        click('Broken');
        fireEvent.change(screen.getByLabelText('Describe the problem'), { target: { value: 'Gate latch' } });
        click('Save & take close-up');
        await screen.findByRole('heading', { name: 'Take a close-up.' });
        expect(screen.queryByRole('button', { name: 'Skip' })).toBeNull();
        click('Take photo');
        fireEvent.change(screen.getByLabelText('Open phone camera'), {
            target: { files: [new File(['latch'], 'b.jpg', { type: 'image/jpeg' })] },
        });
        await screen.findByRole('heading', { name: 'Another one in Garden?' });
        click('No, that is all');
        await waitFor(() => expect(uploads).toHaveLength(4));
        const [, rating, reported, closeUp] = uploads;
        expect(rating.get('condition')).toBe('fair');
        expect(reported.get('issue_note')).toBe('Gate latch');
        expect([closeUp.get('shot'), closeUp.get('issue_key')]).toEqual(['closeup', reported.get('issue_key')]);

        await screen.findByRole('heading', { name: 'Please go to the very next room.' });
        expect(screen.getByRole('heading', { name: 'Please go to the very next room.' })).toBeTruthy();

        // A reload comes back to the same step.
        cleanup();
        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Continue Inspection' }));
        click('I am in the next room');
        click('Kitchen');
        click('Start this room');
        expect(screen.getByRole('heading', { name: 'Did you walk straight here from Garden?' })).toBeTruthy();
    });

    it('offers to finish the room after the fourth corner instead of asking for another', async () => {
        vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) =>
            init?.method === 'POST'
                ? new Response('{}', { status: 201 })
                : new Response(JSON.stringify({ data: capture }), { status: 200 }),
        ));
        vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: () => 'blob:photo', revokeObjectURL: () => undefined }));
        const click = (name: string): void => void fireEvent.click(screen.getByRole('button', { name }));

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'I Understand · Start Inspection' }));
        click('Garden');
        click('Start this room');

        for (const corner of [1, 2, 3, 4]) {
            click(`Capture Corner ${corner} Photo`);
            fireEvent.change(screen.getByLabelText('Open phone camera'), {
                target: { files: [new File([`photo${corner}`], `${corner}.jpg`, { type: 'image/jpeg' })] },
            });
            await screen.findByRole('button', { name: corner < 4 ? `Capture Corner ${corner + 1} Photo` : 'That is the whole room →' });
        }

        expect(screen.getByText('4/4 Photos')).toBeTruthy();
        expect(screen.getByRole('button', { name: 'This room has another corner' })).toBeTruthy();
    });
});

describe('phone unlock', () => {
    const capture = {
        capture_key: '7:incoming',
        property_name: 'Our House',
        tenant_name: 'T. Tenant',
        phase: 'incoming',
        expires_at: '2027-01-01T00:00:00Z',
        selfie_taken: true,
        passkey_registered: false,
        locked: false,
        areas: [],
    };
    const rawId = new Uint8Array([1, 2, 3]).buffer;
    const bytes = new Uint8Array([9]).buffer;

    beforeEach(() => {
        window.sessionStorage.clear();
        vi.stubGlobal('PublicKeyCredential', function PublicKeyCredential() {});
    });

    afterEach(() => {
        Reflect.deleteProperty(navigator, 'credentials');
    });

    const stubCredentials = (credentials: Partial<CredentialsContainer>): void => {
        Object.defineProperty(navigator, 'credentials', { value: credentials, configurable: true });
    };

    it('offers to lock the link to the phone, then sends the new credential and keeps the unlock', async () => {
        const posts: [string, RequestInit][] = [];
        vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
            if (init?.method === 'POST') {
                posts.push([url, init]);
                const data = url.endsWith('registration-options')
                    ? { options: { challenge: 'AQID', rp: { id: 'localhost' }, user: { id: 'BAU', name: 'x', displayName: 'x' }, pubKeyCredParams: [] } }
                    : { unlock: 'unlock-1' };

                return new Response(JSON.stringify({ data }), { status: 201 });
            }

            return new Response(JSON.stringify({ data: capture }), { status: 200 });
        }));
        const create = vi.fn().mockResolvedValue({
            id: 'AQID',
            rawId,
            type: 'public-key',
            response: { clientDataJSON: bytes, attestationObject: bytes, getTransports: () => ['internal'] },
        });
        stubCredentials({ create });

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'I Understand · Start Inspection' }));
        fireEvent.click(screen.getByRole('button', { name: 'Lock it to this phone' }));

        await screen.findByRole('heading', { name: 'Go to room 1. What is it called?' });
        const publicKey = create.mock.calls[0][0].publicKey as PublicKeyCredentialCreationOptions;
        expect(new Uint8Array(publicKey.challenge as ArrayBuffer)).toEqual(new Uint8Array([1, 2, 3]));
        const [target, init] = posts[1];
        expect(target).toBe('/api/v1/capture/passkey');
        expect(JSON.parse(String(init.body)).credential).toMatchObject({ rawId: 'AQID', response: { attestationObject: 'CQ' } });
        expect(window.sessionStorage.getItem('capture-unlock:secret-token')).toBe('unlock-1');
    });

    it('asks a locked link for the phone unlock and loads the capture with it', async () => {
        const loads: RequestInit[] = [];
        vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
            if (init?.method === 'POST') {
                const data = url.endsWith('options') ? { options: { challenge: 'AQID', allowCredentials: [{ type: 'public-key', id: 'AQID' }] } } : { unlock: 'unlock-2' };

                return new Response(JSON.stringify({ data }), { status: 200 });
            }

            loads.push(init ?? {});
            const unlocked = (init?.headers as Record<string, string>)['X-Capture-Unlock'] === 'unlock-2';

            return new Response(JSON.stringify({ data: { ...capture, passkey_registered: true, locked: !unlocked } }), { status: 200 });
        }));
        stubCredentials({
            get: vi.fn().mockResolvedValue({
                id: 'AQID',
                rawId,
                type: 'public-key',
                response: { clientDataJSON: bytes, authenticatorData: bytes, signature: bytes, userHandle: null },
            }),
        });

        render(<CapturePage apiBase="/api/v1" token="secret-token" />);
        fireEvent.click(await screen.findByRole('button', { name: 'Unlock with this phone' }));

        await screen.findByRole('button', { name: 'I Understand · Start Inspection' });
        expect((loads.at(-1)?.headers as Record<string, string>)['X-Capture-Unlock']).toBe('unlock-2');
    });
});

describe('compression metadata', () => {
    it('carries the EXIF block across with its orientation reset', () => {
        // SOI, then APP1 "Exif" holding a little-endian TIFF with one orientation entry set to 6.
        const jpeg = new Uint8Array([
            0xff, 0xd8, 0xff, 0xe1, 0x00, 0x22, 0x45, 0x78, 0x69, 0x66, 0x00, 0x00,
            0x49, 0x49, 0x2a, 0x00, 0x08, 0x00, 0x00, 0x00, 0x01, 0x00,
            0x12, 0x01, 0x03, 0x00, 0x01, 0x00, 0x00, 0x00, 0x06, 0x00, 0x00, 0x00,
            0x00, 0x00, 0x00, 0x00, 0xff, 0xda,
        ]);

        const segment = exifSegment(jpeg);

        expect(segment).toHaveLength(36);
        expect(segment?.[28]).toBe(1);
        expect(exifSegment(new Uint8Array([0x89, 0x50, 0x4e, 0x47]))).toBeNull();
    });
});
