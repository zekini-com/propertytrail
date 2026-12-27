/** Full-page navigation on purpose: the sign-in happens at sso.zekini.co.za (mirrors zekini/sign-in's SsoSignInButton). */
export default function SsoSignInButton({ className }: { className?: string }) {
    return (
        <a href="/auth/sso" className={className}>
            Sign in with SSO
        </a>
    );
}
