/*
 | Configurator inline pe pagina de model. Trimite DOAR id-uri la /api/quote; serverul recalculează.
 | Răspunsul este QuoteResult::toPublicArray(): pentru modele „doar e-mail” nu conține nicio sumă.
 */
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

export function renderBreakdown(q, L) {
    const money = q.visibility === 'public';
    const tags = { package: L.package, included: L.included, optional: L.optional, quote_required: '' };
    const rows = q.lines
        .map((l) => {
            let value = '';
            if (l.kind === 'quote_required') value = `<span class="needs-offer">${esc(L.needsOffer)}</span>`;
            else if (l.kind === 'included') value = esc(L.includedValue);
            else if (money && l.amount) value = (l.note === 'from' ? esc(L.from) + ' ' : '') + esc(l.amount);
            else value = esc(L.byEmail);
            return `<tr><th scope="row">${esc(l.label)}${tags[l.kind] ? `<span class="tag">${esc(tags[l.kind])}</span>` : ''}</th><td>${value}</td></tr>`;
        })
        .join('');
    let foot = '';
    if (money && q.known) {
        foot = `<tfoot><tr><th scope="row">${esc(q.requires_offer ? L.totalKnown : L.total)}</th><td>${q.is_from ? esc(L.from) + ' ' : ''}${esc(q.known)}</td></tr></tfoot>`;
    }
    const notes = [];
    if (money && q.known) notes.push(esc(L.vat[q.vat_mode] || L.vat.unknown) + (q.delivery_terms ? ' · ' + esc(q.delivery_terms) : ''));
    if (!money && q.visibility === 'email_only') notes.push(esc(L.emailOnly));
    if (q.blocked_reason) notes.push(esc(L.blocked));
    if (q.requires_offer && !q.blocked_reason) notes.push(esc(L.partial));
    (q.conditions || []).forEach((c) => notes.push(esc(c)));
    if (q.valid_until) notes.push(esc(L.validUntil.replace(':date', q.valid_until)));
    notes.push(esc(L.disclaimer));
    return `<table class="breakdown"><caption>${esc(q.input.option_ids.length ? L.captionCustom : L.captionStandard)}</caption><tbody>${rows}</tbody>${foot}</table>
        <ul class="small muted stack" style="list-style:none;padding:0;margin-top:.75rem">${notes.map((n) => `<li>${n}</li>`).join('')}</ul>`;
}

export default function configurator(form) {
    const L = JSON.parse(form.querySelector('[data-i18n]').textContent);
    const body = form.querySelector('[data-quote-body]');
    const details = form.querySelector('[data-quote]');
    const status = form.querySelector('[data-quote-status]');
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const checks = () => [...form.querySelectorAll('input[name="opt[]"]')];
    let seq = 0;

    function apply(q) {
        body.innerHTML = renderBreakdown(q, L);
        document.querySelectorAll('[data-price-amount]').forEach((el) => {
            if (q.visibility === 'public' && q.known) {
                el.textContent = q.known;
                el.classList.remove('is-updated');
                void el.offsetWidth;
                el.classList.add('is-updated');
            }
        });
        document.querySelectorAll('[data-price-note]').forEach((el) => (el.hidden = !q.requires_offer || !!q.blocked_reason));
        // formularul de cerere primește aceeași configurație + amprenta prețului (serverul o reverifică)
        document.querySelectorAll('[data-lead-form]').forEach((f) => {
            f.querySelectorAll('input[name="option_ids[]"]').forEach((i) => i.remove());
            q.input.option_ids.forEach((id) => f.append(Object.assign(document.createElement('input'), { type: 'hidden', name: 'option_ids[]', value: id })));
            const h = f.querySelector('input[name="price_hash"]');
            if (h) h.value = q.price_hash;
        });
        // URL-ul și selectorul de limbă păstrează configurația
        const qs = q.input.option_ids.map((id) => 'opt[]=' + id).join('&');
        history.replaceState(null, '', location.pathname + (qs ? '?' + qs : '') + location.hash);
        document.querySelectorAll('[data-lang-link]').forEach((a) => {
            const u = new URL(a.href, location.origin);
            u.search = qs ? '?' + qs : '';
            a.href = u.pathname + u.search;
        });
    }

    async function refresh() {
        const mine = ++seq;
        const option_ids = checks().filter((c) => c.checked).map((c) => +c.value);
        form.setAttribute('aria-busy', 'true');
        try {
            const res = await fetch('/api/quote', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ item_id: +form.dataset.item, option_ids, locale: document.documentElement.lang }),
            });
            const q = await res.json();
            if (mine !== seq) return;
            if (!res.ok) throw new Error(q.message || res.status);
            apply(q);
            if (status) status.textContent = q.requires_offer ? L.statusPartial : L.statusUpdated;
            window.podregTrack?.('quote_update', { item_id: +form.dataset.item, options: option_ids.length, requires_offer: q.requires_offer });
        } catch (err) {
            if (status) status.textContent = (err && err.message && isNaN(err.message) ? err.message + ' ' : '') + L.statusError;
        } finally {
            form.removeAttribute('aria-busy');
        }
    }

    form.addEventListener('change', (e) => {
        if (e.target.name !== 'opt[]') return;
        details.open = true;
        refresh();
    });
    form.addEventListener('submit', (e) => (e.preventDefault(), (details.open = true), refresh()));
    form.querySelectorAll('[data-nojs]').forEach((el) => (el.hidden = true));
    details.addEventListener('toggle', () => details.open && window.podregTrack?.('quote_open', { item_id: +form.dataset.item }));
    document.addEventListener('podreg:quote', (e) => apply(e.detail)); // ex. după 409 „prețul s-a schimbat”

    // „Trimite-mi devizul” / „Vreau să modific proiectul” → același formular, o singură dată
    document.querySelectorAll('[data-intent]').forEach((a) =>
        a.addEventListener('click', () => {
            const radio = document.querySelector(`[data-lead-form] input[name="intent"][value="${a.dataset.intent}"]`);
            if (radio) ((radio.checked = true), radio.dispatchEvent(new Event('change', { bubbles: true })));
            window.podregTrack?.('lead_intent', { intent: a.dataset.intent, item_id: +form.dataset.item });
            setTimeout(() => document.querySelector('[data-lead-form] [name="' + (a.dataset.intent === 'modify' ? 'message' : 'name') + '"]')?.focus({ preventScroll: true }), 450);
        }),
    );
}
