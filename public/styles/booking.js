'use strict';

const requestPrefix = 'carpool-booking:';
const ledger = (() => {
    try { return window.sessionStorage; } catch { return null; }
})();
const completed = document.querySelector('[data-completed-booking-request]');
if (ledger && completed) {
    try {
        for (let i = ledger.length - 1; i >= 0; i--) {
            const item = ledger.key(i);
            if (item.startsWith(requestPrefix) && ledger.getItem(item) === completed.dataset.completedBookingRequest) {
                ledger.removeItem(item);
            }
        }
    } catch {
        // A browser can disable storage; the existing form key is still safe to submit.
    }
}

document.querySelectorAll('form[data-booking-request]').forEach((form) => {
    const value = (name) => form.querySelector(`[name="booking[${name}]"]`).value;
    const key = form.querySelector('[name="booking[operationId]"]');
    const submit = form.querySelector('button[type="submit"]');
    const storageKey = requestPrefix + [new URL(form.action).pathname, value('from'), value('to'), value('quantity')].join(':');
    if (!key.value) {
        try { key.value = ledger?.getItem(storageKey) ?? ''; } catch {}
    }
    if (!key.value) {
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        key.value = [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }
    submit.disabled = false;
    form.addEventListener('submit', () => {
        try { ledger?.setItem(storageKey, key.value); } catch {}
        submit.disabled = true;
    });
    window.addEventListener('pageshow', () => { submit.disabled = false; });
});
