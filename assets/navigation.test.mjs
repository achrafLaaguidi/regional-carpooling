import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { test } from 'node:test';
const source = readFileSync(new URL('../public/styles/navigation.js', import.meta.url), 'utf8');
function setup(matches = false) {
    const handlers = {};
    const document = {};
    const link = { focus() { document.activeElement = this; } };
    const menu = { hidden: false, contains: el => el === link, querySelector: () => link };
    const desktop = { matches, addEventListener: (_, fn) => handlers.resize = fn };
    const toggle = {
        hidden: true, expanded: '',
        setAttribute: (_, value) => toggle.expanded = value,
        addEventListener: (_, fn) => handlers.click = fn,
        closest: () => ({ addEventListener: (_, fn) => handlers.key = fn }),
        focus() { document.activeElement = this; },
    };
    document.querySelector = () => toggle;
    document.getElementById = () => menu;
    runInNewContext(source, { document, window: { matchMedia: () => desktop } });
    return { handlers, document, link, menu, desktop, toggle };
}
test('mobile menu toggles and Escape restores focus', () => {
    const { handlers, document, link, menu, toggle } = setup();
    assert.equal(toggle.hidden, false);
    assert.equal(menu.hidden, true);
    assert.equal(toggle.expanded, 'false');
    handlers.click();
    assert.equal(menu.hidden, false);
    assert.equal(toggle.expanded, 'true');
    link.focus();
    handlers.key({ key: 'Escape' });
    assert.equal(menu.hidden, true);
    assert.equal(toggle.expanded, 'false');
    assert.equal(document.activeElement, toggle);
});
test('breakpoint changes preserve usable keyboard focus', () => {
    const { handlers, document, link, menu, desktop, toggle } = setup(true);
    assert.equal(toggle.hidden, true);
    assert.equal(menu.hidden, false);
    link.focus();
    desktop.matches = false;
    handlers.resize();
    assert.equal(document.activeElement, toggle);
    assert.equal(menu.hidden, true);
    desktop.matches = true;
    handlers.resize();
    assert.equal(document.activeElement, link);
    assert.equal(menu.hidden, false);
});
