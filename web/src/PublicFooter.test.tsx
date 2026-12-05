import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vitest';
import PublicFooter from './PublicFooter';

describe('PublicFooter', () => {
    afterEach(() => cleanup());

    it('links the three legal pages and /brand, with this year’s copyright', () => {
        render(<PublicFooter />);

        const footer = screen.getByRole('contentinfo');

        for (const href of ['/terms', '/privacy', '/refund-and-cancellation', '/brand']) {
            expect(footer.querySelector(`a[href="${href}"]`)).not.toBeNull();
        }

        expect(footer.textContent).toContain(`© ${new Date().getFullYear()} Zekini CC`);
    });
});
