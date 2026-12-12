import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import BrandRoute from './BrandRoute';

describe('/brand', () => {
    afterEach(() => {
        cleanup();
        vi.unstubAllGlobals();
    });

    it('shows the PropertyTrail identity page without a sign-in form or a network call', () => {
        const fetch = vi.fn();
        vi.stubGlobal('fetch', fetch);

        const { container } = render(<BrandRoute />);

        expect(screen.getByRole('heading', { level: 1 }).textContent).toContain('PropertyTrail');
        expect(screen.getAllByRole('img', { name: 'PropertyTrail mark' }).length).toBeGreaterThan(0);
        expect(container.querySelector('input[type="password"]')).toBeNull();
        container.querySelectorAll('table').forEach((table) => expect(table.closest('.prose')).not.toBeNull());
        expect(screen.getByRole('contentinfo').querySelector('a[href="/brand"]')).not.toBeNull();
        expect(fetch).not.toHaveBeenCalled();
    });
});
