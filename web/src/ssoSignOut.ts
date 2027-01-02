/**
 * Signs an SSO person out of PropertyTrail only, or with `everywhere` also at Fleet SSO, which ends every product and
 * device. A form, not a fetch: the server answers with a redirect to another page, which the browser itself has to follow.
 */
export function signOutOfSso(csrfToken: string, everywhere = false): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/auth/sso/logout';

    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = csrfToken;

    form.append(token);

    if (everywhere) {
        const scope = document.createElement('input');
        scope.type = 'hidden';
        scope.name = 'everywhere';
        scope.value = '1';
        form.append(scope);
    }

    document.body.append(form);
    form.submit();
}
