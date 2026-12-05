import { cleanup, render, screen } from '@testing-library/react';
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
