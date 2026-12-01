'use strict';

const stops = document.querySelector('[data-stops]');
if (stops) {
    const add = document.querySelector('[data-add-stop]');
    let index = Math.max(-1, ...Array.from(stops.querySelectorAll('input, select'), (input) => {
        const match = input.name.match(/\[stops\]\[(\d+)\]/);
        return match ? Number(match[1]) : -1;
    })) + 1;
    const refresh = () => {
        const entries = stops.querySelectorAll('[data-stop]');
        entries.forEach((entry, position) => {
            entry.querySelector('legend').textContent = `Étape ${position + 1}`;
            entry.querySelector('[data-remove-stop]').disabled = entries.length <= 2;
        });
        add.disabled = entries.length >= 12;
    };
    add.addEventListener('click', () => {
        if (stops.children.length >= 12) return;
        const entry = document.createElement('fieldset');
        entry.dataset.stop = '';
        entry.innerHTML = '<legend></legend>' + stops.dataset.prototype.replaceAll('__name__', String(index++))
            + '<button type="button" data-remove-stop>Retirer cette étape</button>';
        stops.append(entry);
        refresh();
        entry.querySelector('select').focus();
    });
    stops.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove-stop]') && stops.children.length > 2) {
            event.target.closest('[data-stop]').remove();
            refresh();
            add.focus();
        }
    });
    refresh();
}
