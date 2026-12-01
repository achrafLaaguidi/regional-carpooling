'use strict';

document.querySelectorAll('[data-route-map]').forEach((element) => {
    const button = element.querySelector('[data-show-map]');
    if (!window.L || !button) return;
    button.hidden = false;
    button.addEventListener('click', () => {
        const canvas = element.querySelector('[data-map-canvas]');
        const status = element.querySelector('[data-map-status]');
        try {
            const data = JSON.parse(element.dataset.routeMap);
            canvas.hidden = false;
            const map = L.map(canvas, {scrollWheelZoom: false});
            if (data.tiles) {
                L.tileLayer(data.tiles, {
                    maxZoom: 19,
                    keepBuffer: 0,
                    referrerPolicy: 'strict-origin-when-cross-origin',
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
                }).on('tileerror', () => {
                    status.textContent = 'Le fond de carte est indisponible. Les étapes et le tracé restent visibles.';
                    status.hidden = false;
                }).addTo(map);
            }
            const bounds = L.latLngBounds([]);
            data.markers.forEach(({lat, lon, kind, name}) => {
                const position = [Number(lat), Number(lon)];
                const popup = document.createElement('span');
                popup.textContent = `${kind} : ${name}`;
                L.marker(position, {title: `${kind} : ${name}`}).bindPopup(popup).addTo(map);
                bounds.extend(position);
            });
            if (data.route) {
                const line = L.polyline(data.route.line, {color: '#075e48', weight: 5}).addTo(map);
                bounds.extend(line.getBounds());
            }
            map.fitBounds(bounds, {padding: [24, 24], maxZoom: 12});
            button.hidden = true;
        } catch {
            canvas.hidden = true;
            status.textContent = 'La carte interactive n’a pas pu être affichée.';
            status.hidden = false;
        }
    }, {once: true});
});
