import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import type { Bootstrap } from './auth';
import PublicFooter from './PublicFooter';

describe('PublicFooter', () => {
    afterEach(() => {
        cleanup();
        delete window.__PROPERTYTRAIL_BOOTSTRAP__;
    });

    it('links the three legal pages and /brand, with the shared copyright line', () => {
        window.__PROPERTYTRAIL_BOOTSTRAP__ = { siteFooter: '© 2026 Site Owner · v1.2.3' } as Bootstrap;
        render(<PublicFooter />);

        const footer = screen.getByRole('contentinfo');

        for (const href of ['/terms', '/privacy', '/refund-and-cancellation', '/brand']) {
            expect(footer.querySelector(`a[href="${href}"]`)).not.toBeNull();
        }

        expect(footer.textContent).toContain('© 2026 Site Owner · v1.2.3');
    });
});
