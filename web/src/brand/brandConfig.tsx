import type { BrandConfig } from '@zekini/brand-react';

/** The mark: a house with its door, on navy, drawn with the fixed mark tokens so it matches the files in public/. */
export function PropertyTrailMark({ size }: { size: number }) {
    return (
        <svg aria-label="PropertyTrail mark" height={size} role="img" viewBox="0 0 64 64" width={size}>
            <rect fill="var(--mark)" height="64" rx="14" width="64" />
            <path d="M32 14 L51 30 V50 H13 V30 Z" fill="var(--mark-lines)" />
            <rect fill="var(--mark-door)" height="14" rx="1.5" width="10" x="27" y="36" />
        </svg>
    );
}

export const brandConfig: BrandConfig = {
    name: 'PropertyTrail',
    title: 'The PropertyTrail mark, and how to use it',
    lead: 'Everything here is read from the stylesheet the product renders with, so this page cannot drift from it.',
    owner: (
        <>
            PropertyTrail is built by <strong>Zekini CC</strong>, which owns the mark and these files.
        </>
    ),
    renderMark: (size) => <PropertyTrailMark size={size} />,
    markNote: 'A house and its door: the property the record stays with. Three shapes and no gradient, so it survives a browser tab.',
    chrome: { bg: '--canvas', ink: '--ink', line: '--line', lineSoft: '--line-soft', radius: '--radius', onInk: '--on-ink', paper: '--paper' },
    tokenFile: 'web/src/styles.css',
    palette: [
        {
            group: 'Brand',
            note: 'The navy the mark is made of, and the emerald of its door.',
            tokens: [
                { name: '--mark', use: 'The mark’s ground. Fixed.' },
                { name: '--mark-lines', use: 'The house drawn on the mark. Fixed.' },
                { name: '--mark-door', use: 'The door. Fixed.' },
                { name: '--accent', use: 'The one call-to-action colour.' },
                { name: '--accent-text', use: 'Text drawn on the accent.' },
                { name: '--on-ink', use: 'The fixed dark ground behind an on-ink lockup.' },
                { name: '--paper', use: 'The fixed light ground behind a paper lockup.' },
            ],
        },
        {
            group: 'Text and surfaces',
            note: 'Every screen resolves from these; never state a hex beside them.',
            tokens: [
                { name: '--ink', use: 'Headings and running text.' },
                { name: '--muted', use: 'Captions and secondary labels.' },
                { name: '--canvas', use: 'The page itself.' },
                { name: '--surface', use: 'Cards and panels.' },
                { name: '--line', use: 'Borders that should be seen.' },
                { name: '--line-soft', use: 'Dividers inside a card.' },
            ],
        },
        {
            group: 'Semantic',
            note: 'State, not decoration.',
            tokens: [
                { name: '--warn', use: 'Needs attention: a missing photo, an unsigned report.' },
                { name: '--danger', use: 'Something failed, or is destructive.' },
            ],
        },
    ],
    shape: [{ name: '--radius', use: 'Cards, buttons and panels.' }],
    lockups: [
        { file: '/lockup-horizontal.svg', label: 'Horizontal', who: 'The default, wherever the name has not already been said.', width: 300, onInk: false },
        { file: '/lockup-horizontal-on-ink.svg', label: 'Horizontal, on ink', who: 'The same, for a dark ground. Do not put the paper one on a dark panel.', width: 300, onInk: true },
    ],
    lockupNote: 'The mark and the name as one file. Never rebuild it by setting the mark beside type yourself.',
    downloads: [
        { file: '/lockup-horizontal.svg', label: 'Lockup, horizontal (SVG)', who: 'Mark and name together. Reach for this first.' },
        { file: '/lockup-horizontal-on-ink.svg', label: 'Lockup, horizontal on ink (SVG)', who: 'The same, for a dark background.' },
        { file: '/favicon.svg', label: 'Mark (SVG)', who: 'The mark alone, where the name is already beside it.' },
        { file: '/mark-mono.svg', label: 'Mark, single colour (SVG)', who: 'One colour, inherits its surroundings.' },
    ],
    voice: (
        <p>
            Plain and careful: short sentences, second person, the property and the record before the machinery. Say{' '}
            <em>property</em>, <em>room</em>, <em>inspection</em>, <em>evidence</em>, <em>report</em>. Never call a photograph
            verified or a report legally conclusive: the product&apos;s pages disclaim both, and copy is checked against them
            before it ships.
        </p>
    ),
    typeNote: (
        <>
            One statement: Inter where the device has it, otherwise <code>system-ui</code>. No webfont is downloaded, so a
            page never waits on a font.
        </>
    ),
    codebaseNote: (
        <>
            <p>
                The tokens live in <code>web/src/styles.css</code>. A raw hex or function-notation colour anywhere else in{' '}
                <code>web/src</code> fails the suite (<code>brand/brand-tokens.test.tsx</code>), and a colour in any other CSS
                file under <code>web/src</code> fails the backend suite.
            </p>
            <p>
                The page itself comes from <code>@zekini/brand-react</code>; this repo supplies only the config in{' '}
                <code>web/src/brand/brandConfig.tsx</code>, the token file and the files in <code>public/</code>.
            </p>
        </>
    ),
};
