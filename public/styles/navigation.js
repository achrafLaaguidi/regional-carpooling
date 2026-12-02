'use strict';

const toggle = document.querySelector('[data-nav-toggle]');
const menu = document.getElementById('public-nav-links');
if (toggle && menu) {
    const desktop = window.matchMedia('(min-width: 64rem)');
    const update = (open) => {
        menu.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    };
    const reset = () => {
        const focusInMenu = menu.contains(document.activeElement);
        const focusOnToggle = document.activeElement === toggle;
        toggle.hidden = desktop.matches;
        update(desktop.matches);
        if (!desktop.matches && focusInMenu) toggle.focus();
        if (desktop.matches && focusOnToggle) menu.querySelector('a, button')?.focus();
    };
    toggle.addEventListener('click', () => update(menu.hidden));
    toggle.closest('nav').addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !desktop.matches && !menu.hidden) {
            update(false);
            toggle.focus();
        }
    });
    desktop.addEventListener('change', reset);
    reset();
}
