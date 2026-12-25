/** The shared copyright line every page ends in; its words come from the server (zekini/app-chrome). */
export function SiteFooterLine() {
    return (
        <p data-zekini-footer className="mt-2">
            {window.__PROPERTYTRAIL_BOOTSTRAP__?.siteFooter}
        </p>
    );
}

/** The footer every public page ends in (standards brand-and-styleguide.md "The public footer"). */
export default function PublicFooter() {
    return (
        <footer className="mx-auto mt-8 max-w-4xl border-t border-slate-200 px-8 py-6 text-sm text-slate-600">
            <nav aria-label="Legal" className="flex flex-wrap gap-x-4 gap-y-1">
                <a href="/terms" className="underline">Terms of Service</a>
                <a href="/privacy" className="underline">Privacy Policy</a>
                <a href="/refund-and-cancellation" className="underline">Refund and Cancellation</a>
                <a href="/brand" className="underline">Brand</a>
            </nav>
            <SiteFooterLine />
        </footer>
    );
}
