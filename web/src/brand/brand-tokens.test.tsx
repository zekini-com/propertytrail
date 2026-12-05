import { brandTokensSuite } from '@zekini/brand-react/testing';

// Paths are relative to web/src/brand, so '../**' scans every shipped file under web/src.
brandTokensSuite({
    sources: import.meta.glob<string>('../**/*.{ts,tsx}', { query: '?raw', import: 'default', eager: true }),
    allowed: {
        '../CapturePage.tsx': 'the photo-angle guide is a fixed illustration drawn in its own colours',
        '../SignaturePad.tsx': 'the canvas strokeStyle is a canvas API colour string, which cannot read a CSS variable',
    },
    minFiles: 20,
});
