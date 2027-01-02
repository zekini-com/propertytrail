import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import App from './App';
import type { Bootstrap } from './auth';

describe('App signed out', () => {
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
        delete window.__PROPERTYTRAIL_BOOTSTRAP__;
    });

    it('ends the sign-in screen in the public footer', () => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve(new Response(JSON.stringify({ status: 'ok', services: {} })))),
        );
        window.__PROPERTYTRAIL_BOOTSTRAP__ = {
            appName: 'PropertyTrail',
            version: '0.0.0',
            termsUrl: '/terms',
            currentOrganisationId: null,
            googleEnabled: false,
            authenticated: false,
            apiBase: '/api/v2',
            csrfToken: 'token',
            termsVersion: null,
            captcha: { login: { enabled: false, siteKey: null }, register: { enabled: false, siteKey: null } },
        } as unknown as Bootstrap;

        render(<App />);

        const footer = screen.getByRole('contentinfo');
        expect(footer.querySelector('a[href="/brand"]')).not.toBeNull();
        expect(footer.querySelector('a[href="/refund-and-cancellation"]')).not.toBeNull();
    });
});

describe('App signed in', () => {
    afterEach(() => {
        cleanup();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        document.body.replaceChildren();
        delete window.__PROPERTYTRAIL_BOOTSTRAP__;
    });

    function open(ssoSession: boolean): void {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => new Promise<Response>(() => undefined)),
        );
        window.__PROPERTYTRAIL_BOOTSTRAP__ = {
            appName: 'PropertyTrail',
            version: '0.0.0',
            currentOrganisationId: null,
            authenticated: true,
            ssoSession,
            apiBase: '/api/v1',
            csrfToken: 'token',
        } as unknown as Bootstrap;

        render(<App />);
    }

    it('signs an SSO person out everywhere', () => {
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined);
        open(true);

        fireEvent.click(screen.getByRole('button', { name: 'Sign out everywhere' }));

        expect(submit).toHaveBeenCalledOnce();
        expect(document.querySelector<HTMLInputElement>('input[name="everywhere"]')?.value).toBe('1');
    });

    it('offers it to nobody who signed in another way', () => {
        open(false);

        expect(screen.queryByRole('button', { name: 'Sign out everywhere' })).toBeNull();
    });
});
