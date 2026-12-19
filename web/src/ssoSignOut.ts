/**
 * Signs out here and at Fleet SSO. A form, not a fetch: the server answers with a redirect to Fleet SSO, which the
 * browser itself has to follow.
 */
export function signOutOfSso(csrfToken: string): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '/auth/sso/logout';

    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = '_token';
    token.value = csrfToken;

    form.append(token);
    document.body.append(form);
    form.submit();
}
