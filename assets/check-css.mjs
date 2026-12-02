import { readFile } from 'node:fs/promises';
import assert from 'node:assert/strict';

const css = await readFile(new URL('../public/styles/app.css', import.meta.url), 'utf8');
for (const selector of ['.hero-shell', '.search-grid', '.timeline', '.booking-panel', '.trip-map',
    '.site-links', '.skip-link', '.grid', '.text-muted', '.w-full', '.md\\:grid-cols-2',
    '[aria-invalid=true]', 'prefers-reduced-motion']) {
    assert(css.includes(selector), `Missing CSS selector or feature: ${selector}`);
}
assert(!css.includes('@source') && !css.includes('@tailwind utilities'), 'Uncompiled Tailwind input');
console.log(`CSS production and expected selectors verified: ${Buffer.byteLength(css)} bytes`);
