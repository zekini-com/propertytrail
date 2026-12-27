import {
    AuthPanel as PackageAuthPanel,
    buttonClass,
    Field,
    firstError,
    inputClass,
    twoFactorChallenge,
} from '@zekini/auth';
import { type FormEvent, useEffect, useState } from 'react';
import type { Bootstrap } from './auth';
import SsoSignInButton from './SsoSignInButton';

/** Why the last Google or SSO sign-in was refused. The server hands it over once, so a reload does not repeat it. */
function useSignInNotice(enabled: boolean): string | null {
    const [notice, setNotice] = useState<string | null>(null);

    useEffect(() => {
        if (!enabled) {
            return;
        }

        let current = true;

        fetch('/auth/notice', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : null))
            .then((body: { message?: unknown } | null) => {
                if (current && typeof body?.message === 'string' && body.message !== '') {
                    setNotice(body.message);
                }
            })
            .catch(() => undefined);

        return () => {
            current = false;
        };
    }, [enabled]);

    return notice;
}

/** The second step after Google sign-in, for an account with two-factor turned on. */
function GoogleTwoFactor({ bootstrap }: { bootstrap: Bootstrap }) {
    const [code, setCode] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);

    async function submit(event: FormEvent): Promise<void> {
        event.preventDefault();
        setError(null);
        setSubmitting(true);

        try {
            const result = await twoFactorChallenge(bootstrap, code);

            if (result.ok) {
                window.location.assign('/app');

                return;
            }

            setError(firstError(result, 'That code did not work.'));
        } catch {
            setError('Something went wrong. Try again.');
        }

        setSubmitting(false);
    }

    return (
        <main className="mx-auto max-w-sm space-y-4 p-6">
            <h1 className="text-lg font-semibold text-slate-900">Two-factor sign-in</h1>
            <form onSubmit={submit} className="space-y-4">
                <Field label="Authentication or recovery code">
                    <input
                        value={code}
                        onChange={(event) => setCode(event.target.value)}
                        autoComplete="one-time-code"
                        required
                        className={inputClass}
                    />
                </Field>
                {error && (
                    <p role="alert" className="rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
                        {error}
                    </p>
                )}
                <button type="submit" disabled={submitting} className={`${buttonClass('primary')} w-full`}>
                    Verify
                </button>
                <a href="/app" className="block text-center text-xs text-slate-500 underline">
                    Back to sign in
                </a>
            </form>
        </main>
    );
}

/** Shown only where /login is not the shared SSO page: a machine without a Fleet SSO client. */
export function AuthPanel({ bootstrap }: { bootstrap: Bootstrap }) {
    const [authError] = useState(() => new URLSearchParams(window.location.search).get('auth_error') ?? '');
    const signInError = useSignInNotice((bootstrap.googleEnabled || bootstrap.ssoEnabled === true) && authError === '');

    // Read once, then drop it from the address bar so it does not come back after a reload or sign-out.
    useEffect(() => {
        if (authError !== '') {
            window.history.replaceState(null, '', window.location.pathname);
        }
    }, [authError]);

    if (authError === 'google_two_factor') {
        return <GoogleTwoFactor bootstrap={bootstrap} />;
    }

    return (
        // The package always draws a Register tab; there is no sign-up here.
        <div className="[&_[role=tablist]]:hidden">
            <PackageAuthPanel
                bootstrap={bootstrap}
                appName={bootstrap.appName}
                title={undefined}
                description="Sign in to manage properties and evidence."
                socialLogin={
                    <>
                        {signInError && (
                            <p role="alert" className="rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
                                {signInError}
                            </p>
                        )}
                        {bootstrap.googleEnabled && (
                            <a href="/auth/google" className={`${buttonClass('secondary')} w-full`}>
                                Continue with Google
                            </a>
                        )}
                        {bootstrap.ssoEnabled && <SsoSignInButton className={`${buttonClass('secondary')} w-full`} />}
                        {bootstrap.googleEnabled && (
                            <p className="text-xs font-normal text-slate-500">
                                By continuing with Google you accept the{' '}
                                <a
                                    href={bootstrap.termsUrl}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="font-medium text-slate-900 underline"
                                >
                                    Terms &amp; Conditions (v{bootstrap.termsVersion})
                                </a>
                                .
                            </p>
                        )}
                    </>
                }
            />
        </div>
    );
}
