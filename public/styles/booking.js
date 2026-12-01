'use strict';

document.querySelectorAll('form[data-booking-request]').forEach((form) => {
    const key = form.querySelector('[name="booking[operationId]"]');
    const submit = form.querySelector('button[type="submit"]');
    if (!key.value) {
        const bytes = window.crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
        key.value = [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
    }
    submit.disabled = false;
    form.addEventListener('submit', () => { submit.disabled = true; });
    window.addEventListener('pageshow', () => { submit.disabled = false; });
});
