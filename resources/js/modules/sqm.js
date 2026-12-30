/* Cursor de suprafață sincronizat cu câmpul numeric (10–300 m²). Estimarea NU se calculează în browser. */
export default function sqm(root) {
    const range = root.querySelector('input[type="range"]');
    const number = root.querySelector('input[type="number"]');
    if (!range || !number) return;
    const min = +range.min;
    const max = +range.max;
    range.hidden = false;
    range.addEventListener('input', () => (number.value = range.value));
    number.addEventListener('input', () => {
        const v = parseFloat(String(number.value).replace(',', '.'));
        if (!isNaN(v)) range.value = Math.min(max, Math.max(min, v));
    });
    number.addEventListener('change', () => window.podregTrack?.('configurator_area', { sqm: +number.value || 0 }));
    range.addEventListener('change', () => window.podregTrack?.('configurator_area', { sqm: +range.value }));
}
