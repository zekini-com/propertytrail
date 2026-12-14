import { describe, expect, it } from 'vitest';

/**
 * No screen refreshes its data on a timer: live data arrives by push (standards docs/websocket-broadcasting.md
 * section 2.7). Every source file is read, so a new screen is covered without being listed here.
 */
const FORBIDDEN = ['setInterval(', 'refetchInterval', 'wire:poll'];

/**
 * Timers that are not a data refresh, each with its reason. A file listed here may hold exactly one
 * setInterval and nothing else from the list.
 */
const ALLOWED_TIMERS = new Map([
    // Retries the queue of photos taken offline. It sends; it reloads only after something was sent.
    ['./CapturePage.tsx', 1],
]);

const all = import.meta.glob<string>('./**/*.{ts,tsx}', { query: '?raw', import: 'default', eager: true });
const files = Object.entries(all).filter(([path]) => !/\.test\.(ts|tsx)$/.test(path) && !path.includes('/test/'));

function count(source: string, needle: string): number {
    return source.split(needle).length - 1;
}

describe('no timer-driven refresh on a live screen', () => {
    it('finds the screens to scan', () => {
        expect(files.length).toBeGreaterThan(10);
    });

    it.each(FORBIDDEN)('has no %s outside the named allowances', (needle) => {
        const offenders = files
            .filter(([path, source]) => {
                const allowed = needle === 'setInterval(' ? (ALLOWED_TIMERS.get(path) ?? 0) : 0;

                return count(source, needle) > allowed;
            })
            .map(([path]) => path);

        expect(offenders).toEqual([]);
    });

    it('still needs every allowance it names', () => {
        const unused = [...ALLOWED_TIMERS.keys()].filter((path) => count(all[path] ?? '', 'setInterval(') === 0);

        expect(unused).toEqual([]);
    });
});
