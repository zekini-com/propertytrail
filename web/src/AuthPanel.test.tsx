import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { AuthPanel } from './AuthPanel';
import type { Bootstrap } from './auth';
import { signOutOfSso } from './ssoSignOut';

function bootstrap(overrides: Partial<Bootstrap>): Bootstrap {
    return {
        appName: 'PropertyTrail',
        version: '0.0.0',
        termsUrl: '/terms',
        currentOrganisationId: null,
        googleEnabled: false,
        authenticated: false,
        apiBase: '/api/v1',
        csrfToken: 'token',
        termsVersion: '1.0',
        captcha: { login: { enabled: false, siteKey: null }, register: { enabled: false, siteKey: null } },
        ...overrides,
    } as unknown as Bootstrap;
}

describe('SSO on the sign-in page', () => {
    beforeEach(() => {
        vi.stubGlobal(
            'fetch',
            vi.fn(() => Promise.resolve(new Response(JSON.stringify({ message: 'Authentication failed.' })))),
        );
    });

    afterEach(() => {
        cleanup();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        document.body.replaceChildren();
    });

    it('shows the SSO button beside Google and the password form', async () => {
        render(<AuthPanel bootstrap={bootstrap({ googleEnabled: true, ssoEnabled: true })} />);

        expect(screen.getByRole('link', { name: 'Sign in with SSO' }).getAttribute('href')).toBe('/auth/sso');
        expect(screen.getByRole('link', { name: 'Continue with Google' })).not.toBeNull();
        expect(document.querySelector('input[type="password"]')).not.toBeNull();
        expect(await screen.findByRole('alert')).not.toBeNull();
    });

    it('says why an SSO sign-in was refused while Google is off', async () => {
        render(<AuthPanel bootstrap={bootstrap({ ssoEnabled: true })} />);

        expect((await screen.findByRole('alert')).textContent).toBe('Authentication failed.');
    });

    it('shows no SSO button while SSO is off', () => {
        render(<AuthPanel bootstrap={bootstrap({})} />);

        expect(screen.queryByRole('link', { name: 'Sign in with SSO' })).toBeNull();
    });

    it('signs out of this product with a form the browser follows', () => {
        const submit = vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined);

        signOutOfSso('csrf-1');

        const form = document.querySelector('form');
        expect(submit).toHaveBeenCalledOnce();
        expect(form?.getAttribute('action')).toBe('/auth/sso/logout');
        expect(form?.querySelector<HTMLInputElement>('input[name="_token"]')?.value).toBe('csrf-1');
        expect(form?.querySelector('input[name="everywhere"]')).toBeNull();
    });

    it('asks to end every product when signing out everywhere', () => {
        vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(() => undefined);

        signOutOfSso('csrf-1', true);

        const form = document.querySelector('form');
        expect(form?.getAttribute('action')).toBe('/auth/sso/logout');
        expect(form?.querySelector<HTMLInputElement>('input[name="everywhere"]')?.value).toBe('1');
    });
});
