/*
 | Asistent PODREG — panoul de conversație (vanilla JS, fără dependențe). Încărcat doar la primul click pe buton.
 | - token anonim + ultimele replici în sessionStorage (fără cookie-uri; dispar la închiderea filei);
 | - textul răspunsurilor se pune cu textContent (niciodată HTML de la server);
 | - role="dialog", focus la deschidere, Escape închide și întoarce focusul, aria-live pentru răspunsuri;
 | - PodregSurfaces: panoul e „dialog” cât e deschis (pop-up-urile așteaptă); PodregCampaign.suppress() la deschidere.
 */
(function () {
    'use strict';
    var root = document.querySelector('[data-chat]');
    if (!root || window.PodregChat) return;
    var ui = {};
    try {
        ui = JSON.parse(root.dataset.ui || '{}');
    } catch (e) {}
    var form = ui.form || {};
    var fab = root.querySelector('[data-chat-open]');
    var KEY = 'podreg.chat.' + root.dataset.locale;
    var store = load();
    var busy = false;
    var panel, log, input, quick, contextEl, lastFocus;

    function load() {
        try {
            return JSON.parse(sessionStorage.getItem(KEY)) || { token: null, items: [] };
        } catch (e) {
            return { token: null, items: [] };
        }
    }
    function save() {
        try {
            store.items = store.items.slice(-30);
            sessionStorage.setItem(KEY, JSON.stringify(store));
        } catch (e) {}
    }
    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text != null) n.textContent = text;
        return n;
    }
    function track(event, params) {
        if (window.podregTrack) window.podregTrack(event, params || {}); // fără text și fără date personale
    }
    function small() {
        return window.matchMedia('(max-width: 39.99rem)').matches;
    }

    function build() {
        panel = el('section', 'pchat__panel');
        panel.id = 'pchat-panel';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-labelledby', 'pchat-title');
        panel.hidden = true;

        var head = el('header', 'pchat__head');
        var title = el('h2', 'pchat__title', ui.title);
        title.id = 'pchat-title';
        contextEl = el('span', 'pchat__context');
        contextEl.hidden = true;
        title.appendChild(contextEl);
        var close = el('button', 'pchat__close');
        close.type = 'button';
        close.setAttribute('aria-label', ui.close);
        close.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round"/></svg>';
        close.addEventListener('click', hide);
        head.appendChild(title);
        head.appendChild(close);

        log = el('div', 'pchat__log');
        log.setAttribute('role', 'log');
        log.setAttribute('aria-live', 'polite');
        log.setAttribute('aria-relevant', 'additions');
        log.tabIndex = 0;
        log.setAttribute('aria-label', ui.title);
        var notice = el('p', 'pchat__notice', ui.notice + ' ');
        if (root.dataset.privacy) {
            var pl = el('a', null, ui.privacy);
            pl.href = root.dataset.privacy;
            notice.appendChild(pl);
        }
        log.appendChild(notice);

        quick = el('div', 'pchat__quick');

        var f = el('form', 'pchat__input');
        f.noValidate = true;
        var lab = el('label', 'pchat__sr', ui.label);
        lab.htmlFor = 'pchat-text';
        input = el('textarea');
        input.id = 'pchat-text';
        input.rows = 1;
        input.maxLength = 1000;
        input.placeholder = ui.placeholder;
        input.setAttribute('enterkeyhint', 'send');
        var send = el('button', 'pchat__btn', ui.send);
        send.type = 'submit';
        f.appendChild(lab);
        f.appendChild(input);
        f.appendChild(send);
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            submitText(input.value);
        });
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                submitText(input.value);
            }
        });
        input.addEventListener('input', function () {
            input.style.height = 'auto';
            input.style.height = Math.min(input.scrollHeight + 2, 112) + 'px';
        });

        // contactul rămâne mereu la vedere, orice s-ar întâmpla cu asistentul
        var contact = el('footer', 'pchat__contact');
        var tel = el('a', null, ui.call);
        tel.href = 'tel:' + root.dataset.phone;
        tel.addEventListener('click', function () {
            track('phone_click', { place: 'chat' });
        });
        var cf = el('a', null, ui.contact);
        cf.href = root.dataset.contact;
        contact.appendChild(tel);
        contact.appendChild(cf);

        panel.appendChild(head);
        panel.appendChild(log);
        panel.appendChild(quick);
        panel.appendChild(f);
        panel.appendChild(contact);
        root.appendChild(panel);

        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.stopPropagation();
                hide();
            } else if (e.key === 'Tab' && small()) {
                trap(e); // pe telefon panoul acoperă pagina: focusul rămâne în el
            }
        });
        window.PodregSurfaces && window.PodregSurfaces.register('chat-panel', panel, { layer: 'dialog', shown: false });

        store.items.forEach(function (m) {
            bubble(m.role, m.text, m.sources, true);
        });
        chips();
    }

    function trap(e) {
        var nodes = panel.querySelectorAll('a[href], button:not([disabled]), textarea, input, [tabindex="0"]');
        var list = Array.prototype.filter.call(nodes, function (n) {
            return n.offsetParent !== null;
        });
        if (!list.length) return;
        var first = list[0];
        var last = list[list.length - 1];
        if (e.shiftKey && document.activeElement === first) {
            e.preventDefault();
            last.focus();
        } else if (!e.shiftKey && document.activeElement === last) {
            e.preventDefault();
            first.focus();
        }
    }

    function chips() {
        quick.textContent = '';
        if (store.items.length) return;
        var onModel = !!document.querySelector('[data-lead-form], [data-item-id], .item-hero, form[action*="model"]');
        var list = (onModel ? ui.suggest_item : ui.suggest) || [];
        list.concat([ui.human]).forEach(function (text) {
            var b = el('button', 'pchat__chip', text);
            b.type = 'button';
            b.addEventListener('click', function () {
                submitText(text);
            });
            quick.appendChild(b);
        });
    }

    function bubble(role, text, sources, silent) {
        var p = el('p', 'pchat__msg pchat__msg--' + (role === 'user' ? 'user' : 'bot'), text);
        if (sources && sources.length) {
            var s = el('span', 'pchat__sources', ui.source + ': ');
            sources.forEach(function (src, i) {
                if (i) s.appendChild(document.createTextNode(' · '));
                if (src.url && src.url.charAt(0) === '/' && src.url.charAt(1) !== '/') {
                    var a = el('a', null, src.title);
                    a.href = src.url;
                    s.appendChild(a);
                } else {
                    s.appendChild(document.createTextNode(src.title));
                }
            });
            p.appendChild(s);
        }
        log.appendChild(p);
        if (!silent) reveal(role === 'user' ? null : p);
        return p;
    }

    // răspunsul nou se citește de la început: îl aducem sus, nu sărim la capătul lui
    function reveal(node) {
        log.scrollTop = node ? Math.max(0, node.offsetTop - log.offsetTop - 8) : log.scrollHeight;
    }

    // quiet = oferta făcută mai devreme rămâne sub un răspuns normal: nu mută derularea și păstrează ce s-a tastat deja
    function handoffForm(h, quiet) {
        var old = log.querySelector('.pchat__form');
        var kept = {};
        if (old) {
            Array.prototype.forEach.call(old.querySelectorAll('input'), function (i) {
                kept[i.name] = i.value;
            });
            old.remove();
        }
        if (!h || h.stage === 'done') return;
        var f = el('form', 'pchat__form');
        f.noValidate = true;
        f.appendChild(el('h3', null, form.title));
        var fields = h.fields || [];
        var inputs = {};
        function field(name, label, type, auto) {
            var l = el('label', null, label);
            var i = el('input');
            i.type = type;
            i.name = name;
            i.autocomplete = auto;
            i.maxLength = name === 'email' ? 190 : 120;
            if (quiet && kept[name]) i.value = kept[name];
            l.appendChild(i);
            f.appendChild(l);
            inputs[name] = i;
        }
        if (fields.indexOf('name') > -1) field('name', form.name, 'text', 'name');
        if (fields.indexOf('contact') > -1) {
            field('phone', form.phone, 'tel', 'tel');
            field('email', form.email, 'email', 'email');
            f.appendChild(el('small', null, form.contact_hint));
        }
        var err = el('p');
        err.setAttribute('role', 'alert');
        err.hidden = true;
        f.appendChild(err);
        f.appendChild(el('small', null, form.note));
        var row = el('div', 'pchat__row');
        var ok = el('button', 'pchat__btn', form.consent);
        ok.type = 'submit';
        var no = el('button', 'pchat__btn pchat__btn--ghost', form.cancel);
        no.type = 'button';
        row.appendChild(ok);
        row.appendChild(no);
        f.appendChild(row);
        f.addEventListener('submit', function (e) {
            e.preventDefault();
            var v = {};
            Object.keys(inputs).forEach(function (k) {
                v[k] = inputs[k].value.trim();
            });
            var missingName = inputs.name && !v.name;
            var missingContact = inputs.phone && !(v.phone.replace(/\D/g, '').length >= 9 || /^\S+@\S+\.\S+$/.test(v.email));
            if (missingName || missingContact) {
                // cere doar ce lipsește (numele poate fi deja cunoscut din conversație)
                err.textContent = (missingName && missingContact ? form.invalid : missingName ? form.invalid_name : form.invalid_contact) || form.invalid;
                err.hidden = false;
                (missingName ? inputs.name : inputs.phone).focus();
                return;
            }
            v.consent = true; // acordul explicit = apăsarea acestui buton
            f.remove();
            request({ action: 'handoff_submit', fields: v });
        });
        no.addEventListener('click', function () {
            f.remove();
            request({ action: 'handoff_cancel' });
        });
        log.appendChild(f);
        if (quiet) return;
        reveal(f.previousElementSibling || f);
        track('chat_handoff_offer', {});
    }

    function submitText(text) {
        text = (text || '').trim();
        if (!text || busy) return;
        input.value = '';
        input.style.height = 'auto';
        quick.textContent = '';
        bubble('user', text);
        store.items.push({ role: 'user', text: text });
        save();
        track('chat_message', {});
        request({ text: text });
    }

    function request(payload) {
        busy = true;
        var wait = el('p', 'pchat__msg pchat__msg--bot pchat__msg--wait', ui.typing);
        log.appendChild(wait);
        log.scrollTop = log.scrollHeight;
        var meta = document.querySelector('meta[name="csrf-token"]');
        payload.token = store.token;
        payload.locale = root.dataset.locale;
        payload.page = location.pathname;
        fetch(root.dataset.endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': meta ? meta.content : '' },
            body: JSON.stringify(payload),
        })
            .then(function (r) {
                return r.json().then(function (d) {
                    return d && typeof d.text === 'string' ? d : Promise.reject(new Error('bad'));
                });
            })
            .then(function (d) {
                wait.remove();
                if (d.token) store.token = d.token;
                bubble('bot', d.text, d.sources);
                store.items.push({ role: 'bot', text: d.text, sources: d.sources || [] });
                save();
                if (d.context) {
                    contextEl.textContent = (ui.context || ':title').replace(':title', d.context);
                    contextEl.hidden = false;
                }
                handoffForm(d.handoff || d.handoff_open, !d.handoff);
                if (d.lead_reference && d.handoff && d.handoff.stage === 'done') track('chat_lead_created', {});
            })
            .catch(function () {
                wait.remove();
                bubble('bot', ui.failed); // contactul din subsolul panoului rămâne funcțional
            })
            .then(function () {
                busy = false;
            });
    }

    function show() {
        if (!panel) build();
        lastFocus = document.activeElement;
        panel.hidden = false;
        panel.setAttribute('aria-modal', small() ? 'true' : 'false');
        fab.setAttribute('aria-expanded', 'true');
        if (window.PodregCampaign && typeof window.PodregCampaign.suppress === 'function') window.PodregCampaign.suppress();
        window.PodregSurfaces && window.PodregSurfaces.show('chat-panel');
        log.scrollTop = log.scrollHeight;
        input.focus({ preventScroll: true });
        track('chat_open', {});
    }

    function hide() {
        if (!panel || panel.hidden) return;
        panel.hidden = true;
        fab.setAttribute('aria-expanded', 'false');
        window.PodregSurfaces && window.PodregSurfaces.hide('chat-panel');
        (lastFocus && lastFocus.isConnected ? lastFocus : fab).focus();
    }

    window.PodregChat = { open: show, close: hide };
})();
