/* Harta proiectelor: se încarcă doar la cerere (click) și doar pentru locații verificate. Dale: OpenStreetMap. */
export default function map(root) {
    const btn = root.querySelector('[data-map-load]');
    const pins = JSON.parse(root.querySelector('[data-pins]')?.textContent || '[]');
    if (!btn || !pins.length) return;
    btn.addEventListener('click', async () => {
        btn.setAttribute('aria-disabled', 'true');
        const [{ default: Lf }] = await Promise.all([import('leaflet'), import('leaflet/dist/leaflet.css')]);
        const box = Object.assign(document.createElement('div'), { className: 'map' });
        box.setAttribute('role', 'region');
        box.setAttribute('aria-label', btn.dataset.label || 'Hartă');
        btn.replaceWith(box);
        const m = Lf.map(box, { scrollWheelZoom: false });
        Lf.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 12, attribution: '&copy; OpenStreetMap' }).addTo(m);
        const group = pins.map((p) => {
            const a = Object.assign(document.createElement('a'), { href: p.url, textContent: p.title });
            return Lf.circleMarker([p.lat, p.lng], { radius: 9, color: '#173F2D', fillColor: '#AFBB42', fillOpacity: 1, weight: 3 }).bindPopup(a).addTo(m);
        });
        m.fitBounds(Lf.featureGroup(group).getBounds().pad(0.3), { maxZoom: 7 });
        window.podregTrack?.('map_open', { pins: pins.length });
    });
}
