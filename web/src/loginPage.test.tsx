import { describe, expect, it } from 'vitest';
import type { Bootstrap } from './auth';
import { leavesForLoginPage } from './loginPage';

const signedOut = { ssoLoginPage: true, authenticated: false } as Bootstrap;
const app = { pathname: '/app', search: '' };

describe('leaving for the shared SSO page', () => {
    it('sends somebody signed out there', () => {
        expect(leavesForLoginPage(signedOut, app)).toBe(true);
    });

    it.each([
        ['signed in', { ...signedOut, authenticated: true }, app],
        ['the shared page is off', { ...signedOut, ssoLoginPage: false }, app],
        ['a two-factor code is owed', { ...signedOut, twoFactorPending: true }, app],
        ['Google handed over to the code step', signedOut, { pathname: '/app', search: '?auth_error=google_two_factor' }],
        ['already there', signedOut, { pathname: '/login', search: '' }],
    ])('stays when %s', (_, bootstrap, location) => {
        expect(leavesForLoginPage(bootstrap as Bootstrap, location)).toBe(false);
    });
});
