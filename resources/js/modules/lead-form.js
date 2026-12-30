/*
 | Formular de cerere (model / contact / configurator generic). Fără JS: POST clasic + redirect.
 | Cu JS: JSON către /api/leads; erorile apar lângă câmpuri, starea nu se pierde; dublu click = o singură cerere
 | (cheia de idempotență rămâne aceeași până la succes).
 */
const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'k' + Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2));

export default function leadForm(form) {
    const L = form.dataset;
    const submit = form.querySelector('[type="submit"]');
    const summary = form.querySelector('[data-form-status]');
    let sending = false;

    // UTM permise + pagina curentă
    const params = new URLSearchParams(location.search);
    ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'].forEach((k) => {
        if (params.get(k)) form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: `utm[${k}]`, value: params.get(k).slice(0, 190) }));
    });
    const page = form.querySelector('input[name="page_url"]');
    if (page) page.value = location.origin + location.pathname;

    // „încă nu știu” dezactivează intervalul de buget
    const unknown = form.querySelector('input[name="budget_unknown"]');
    const syncBudget = () => form.querySelectorAll('[name="budget"]').forEach((el) => (el.disabled = !!unknown?.checked));
    unknown?.addEventListener('change', syncBudget);
    syncBudget();

    // mesajul devine obligatoriu doar pentru „vreau să modific”
    const msg = form.querySelector('[name="message"]');
    const syncIntent = () => {
        const intent = form.querySelector('input[name="intent"]:checked')?.value;
        if (msg && form.querySelector('input[name="intent"]')) {
            msg.required = intent === 'modify';
            form.querySelector('[data-message-optional]')?.toggleAttribute('hidden', intent === 'modify');
        }
        const email = form.querySelector('[name="email"]');
        if (email && intent) email.required = intent === 'send_quote';
    };
    form.addEventListener('change', (e) => e.target.name === 'intent' && syncIntent());
    syncIntent();

    function clearErrors() {
        form.querySelectorAll('[data-error]').forEach((el) => el.remove());
        form.querySelectorAll('[aria-invalid="true"]').forEach((el) => (el.removeAttribute('aria-invalid'), el.removeAttribute('aria-describedby')));
    }
    function showErrors(errors) {
        let first;
        Object.entries(errors).forEach(([name, messages]) => {
            const field = form.querySelector(`[name="${name}"], [name="${name}[]"]`);
            if (!field || field.type === 'hidden') return;
            const id = `err-${form.id || 'f'}-${name}`;
            const p = Object.assign(document.createElement('p'), { className: 'error', id, textContent: messages[0] });
            p.dataset.error = '';
            field.setAttribute('aria-invalid', 'true');
            field.setAttribute('aria-describedby', id);
            (field.closest('.field, .check, fieldset') || field).append(p);
            first = first || field;
        });
        const hiddenOnly = Object.entries(errors).filter(([n]) => !form.querySelector(`[name="${n}"]:not([type=hidden]), [name="${n}[]"]`)).map(([, m]) => m[0]);
        say('error', [L.txtFix || 'Verifică câmpurile marcate.', ...hiddenOnly].join(' '));
        const inDetails = first?.closest('details');
        if (inDetails) inDetails.open = true;
        first?.focus();
    }
    function say(kind, text) {
        if (!summary) return;
        summary.className = 'notice notice--' + kind;
        summary.textContent = text;
        summary.hidden = false;
    }

    form.addEventListener('submit', async (e) => {
        if (!window.fetch || !window.FormData) return;
        e.preventDefault();
        if (sending) return; // dublu click
        if (!form.reportValidity()) return;
        sending = true;
        clearErrors();
        submit.setAttribute('aria-disabled', 'true');
        const label = submit.textContent;
        submit.textContent = L.txtSending || 'Se trimite…';
        try {
            const res = await fetch('/api/leads', {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content, 'X-Requested-With': 'XMLHttpRequest' },
                body: new FormData(form),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.ok) {
                const box = document.createElement('div');
                box.className = 'notice notice--ok stack';
                box.tabIndex = -1;
                box.setAttribute('role', 'status');
                box.innerHTML = '<h3 class="h3"></h3><p></p><p class="small"></p>';
                box.children[0].textContent = (L.txtDone || 'Cererea a fost înregistrată.') + ' ' + (L.txtRef || 'Referință') + ': ' + data.reference;
                box.children[1].textContent = data.message;
                box.children[2].textContent = data.note || '';
                form.replaceWith(box);
                box.focus();
                window.podregTrack?.('lead_submitted', { form: form.querySelector('[name="form"]').value, item_id: form.querySelector('[name="item_id"]')?.value, intent: form.querySelector('input[name="intent"]:checked')?.value });
                return;
            }
            if (res.status === 422 && data.errors) return showErrors(data.errors);
            if (res.status === 409 && data.quote) {
                document.dispatchEvent(new CustomEvent('podreg:quote', { detail: data.quote }));
                const d = document.querySelector('[data-quote]');
                if (d) d.open = true;
                return say('warn', data.message);
            }
            if (res.status === 419) return say('error', L.txtExpired || 'Sesiunea a expirat. Reîncarcă pagina și trimite din nou: datele rămân în formular.');
            if (res.status === 429) return say('error', L.txtThrottle || 'Prea multe încercări. Așteaptă un minut și trimite din nou.');
            say('error', L.txtFail || 'Cererea nu a putut fi trimisă. Încearcă din nou sau sună-ne.');
        } catch {
            say('error', L.txtOffline || 'Nu există conexiune. Datele au rămas în formular: încearcă din nou.');
        } finally {
            sending = false;
            if (submit.isConnected) (submit.removeAttribute('aria-disabled'), (submit.textContent = label));
        }
    });

    // dacă utilizatorul revine cu „înapoi” după un succes, cererea următoare primește o cheie nouă
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) {
            const k = form.querySelector('input[name="idempotency_key"]');
            if (k) k.value = uuid();
        }
    });
}
