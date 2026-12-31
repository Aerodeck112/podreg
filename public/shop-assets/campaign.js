/*
 | PODREG — suprafețele campaniei „Casa de 22 m²” (pop-up accesibil / panou compact pe telefon / card simplu).
 | Reguli (mandat §7): apare după prima interacțiune sau la 30% scroll; cel mult o dată la 7 zile după închidere;
 | nu se suprapune peste un formular activ, chat deschis, banner sau alt dialog; închidere vizibilă, Escape,
 | focus păstrat în dialog și readus la elementul de pornire; fără animație la prefers-reduced-motion (din CSS).
 | Pe telefon (panou compact, nemodal — QA M7): Escape îl închide oriunde ar fi focusul; închiderea se reține în
 | sessionStorage (necesar, fără cookie; cele 7 zile din localStorage doar cu acord pentru cookie-urile opționale);
 | butonul de chat urcă deasupra panoului (html.t22-open + --t22-h); panoul se retrage cât timp un formular de cerere
 | e pe ecran sau un câmp e activ și nu apare deloc după ce vizitatorul a început să completeze un formular.
 | Serverul nu randează deloc acest bloc la checkout, coș, pagina comenzii sau pe pagina produsului.
 */
(function () {
    'use strict';
    var root = document.getElementById('t22-campaign');
    if (!root) return;
    var cfg;
    try { cfg = JSON.parse(root.getAttribute('data-cfg') || '{}'); } catch (e) { return; }

    var DAYS7 = 7 * 24 * 60 * 60 * 1000, LS_CLOSED = 'podreg_t22_closed', LS_AB = 'podreg_t22_variant', AB_COOKIE = 'podreg_ab_t22';
    var mqMobile = window.matchMedia('(max-width: 39.99rem)');
    var dialog = root.querySelector('[data-t22-dialog]'), backdrop = root.querySelector('[data-t22-backdrop]');
    var card = root.querySelector('[data-t22-card]'), closeBtn = root.querySelector('[data-t22-close]');
    var suppressed = false, opened = false, lastFocus = null, lastInput = 0, tries = 0;
    var formDirty = false, formsInView = 0, tucked = false, SS_CLOSED = 'podreg_t22_closed';
    var FORMS = '[data-lead-form], form.shop-form, form[data-no-campaign]';
    var html = document.documentElement;

    function ss(val) {
        try { if (val === undefined) return window.sessionStorage.getItem(SS_CLOSED); window.sessionStorage.setItem(SS_CLOSED, val); } catch (e) { return null; }
    }

    function ls(key, val) {
        try { if (val === undefined) return window.localStorage.getItem(key); window.localStorage.setItem(key, val); } catch (e) { return null; }
    }
    function consent(cat) { return !window.PodregConsent || window.PodregConsent.has(cat); }
    function track(name, surface, variant) {
        if (window.podregTrack) window.podregTrack(name, { campaign: 'tiny22', surface: surface, variant: variant });
        try {
            var body = new URLSearchParams({ name: name, surface: surface, variant: variant || '', locale: document.documentElement.lang || 'ro', _token: cfg.csrf });
            if (navigator.sendBeacon) navigator.sendBeacon(cfg.track, body);
            else fetch(cfg.track, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true });
        } catch (e) { /* măsurarea nu blochează niciodată pagina */ }
    }

    // dispozitiv și sursă (setate din admin)
    var isMobile = mqMobile.matches;
    if ((cfg.device === 'mobile' && !isMobile) || (cfg.device === 'desktop' && isMobile)) return;
    if (cfg.sources && cfg.sources.length) {
        var src = new URLSearchParams(location.search).get('utm_source');
        try { if (src) sessionStorage.setItem('podreg_t22_src', src); else src = sessionStorage.getItem('podreg_t22_src'); } catch (e) {}
        if (!src || cfg.sources.indexOf(src) === -1) return;
    }

    // varianta A/B: asignare stabilă pe dispozitiv
    var variant = 'popup';
    if (cfg.ab) {
        variant = ls(LS_AB);
        if (variant !== 'popup' && variant !== 'card') { variant = Math.random() < 0.5 ? 'popup' : 'card'; ls(LS_AB, variant); }
        if (consent('analytics')) {
            document.cookie = AB_COOKIE + '=' + variant + '; Max-Age=' + 90 * 86400 + '; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        }
    }

    root.addEventListener('click', function (e) {
        var a = e.target.closest('[data-t22-cta]');
        if (a) track('campaign_click', a.getAttribute('data-t22-cta'), cfg.ab ? variant : null);
    });

    if (variant === 'card') {
        if (!card) return;
        card.hidden = false;
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (en) {
                if (en[0].isIntersecting) { io.disconnect(); track('campaign_impression', 'card', 'card'); }
            }, { threshold: 0.5 });
            io.observe(card);
        }
        return;
    }

    if (!dialog) return;
    if (isMobile ? !cfg.show_mobile_cta : !cfg.show_popup) return;
    if (ss()) return; // închis în această sesiune
    var closedAt = parseInt(ls(LS_CLOSED) || '0', 10);
    if (closedAt && Date.now() - closedAt < DAYS7) return;

    function userField(el) {
        return !!(el && el.closest && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName) && el.type !== 'hidden' && !dialog.contains(el) && !el.closest('[data-chat], .pchat'));
    }
    document.addEventListener('input', function (e) {
        lastInput = Date.now();
        if (userField(e.target) && e.target.closest('form')) {
            formDirty = true; // formular în curs de completare: campania nu mai apare pe această pagină
            if (opened && mqMobile.matches) close(false);
        }
    }, true);
    // panoul compact nu stă peste câmpul în care se scrie
    document.addEventListener('focusin', function (e) {
        if (opened && mqMobile.matches && userField(e.target)) close(false);
    }, true);
    // …și nici peste un formular de cerere aflat pe ecran: se retrage și revine când formularul iese din cadru
    function tuck() {
        var on = opened && mqMobile.matches && formsInView > 0;
        if (on === tucked) return;
        tucked = on;
        dialog.hidden = on;
        mark();
    }
    if ('IntersectionObserver' in window) {
        var seen = [];
        var fio = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                var i = seen.indexOf(en.target);
                if (en.isIntersecting && i === -1) seen.push(en.target);
                if (!en.isIntersecting && i > -1) seen.splice(i, 1);
            });
            formsInView = seen.length;
            tuck();
        }, { threshold: 0 });
        Array.prototype.forEach.call(document.querySelectorAll(FORMS), function (f) { fio.observe(f); });
    }
    // butonul de chat (și orice alt element plutitor) se așază deasupra panoului compact
    function mark() {
        var on = opened && mqMobile.matches && !dialog.hidden;
        html.classList.toggle('t22-open', on);
        if (on) html.style.setProperty('--t22-h', dialog.offsetHeight + 'px'); else html.style.removeProperty('--t22-h');
    }
    window.addEventListener('resize', function () { if (opened) mark(); }, { passive: true });

    function chatOpen() {
        return !!document.querySelector('[data-chat-open="true"], [data-chat-panel]:not([hidden]), .chat--open, .chat.is-open, [data-chat][aria-expanded="true"]');
    }
    function formActive() {
        var el = document.activeElement;
        if (el && el !== document.body && el.closest && el.closest('form, [contenteditable="true"]') && /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName)) return true;
        return Date.now() - lastInput < 20000; // a scris recent într-un formular
    }
    function otherDialog() {
        if (window.PodregSurfaces && window.PodregSurfaces.isBlocked && window.PodregSurfaces.isBlocked()) return true;
        return !!document.querySelector('dialog[open], [role="dialog"][aria-modal="true"]:not([hidden]):not([data-t22-dialog])');
    }
    // dialogul modal de pe desktop mută focusul: nu îl deschidem peste cineva care navighează din tastatură
    var lastKey = 0;
    document.addEventListener('keydown', function (e) { if (!dialog.contains(e.target)) lastKey = Date.now(); }, true);
    function keyboardBusy() {
        var el = document.activeElement;
        return !mqMobile.matches && Date.now() - lastKey < 20000 && !!el && el !== document.body && el !== html && !dialog.contains(el);
    }
    function blocked() { return suppressed || formDirty || chatOpen() || formActive() || keyboardBusy() || otherDialog() || (mqMobile.matches && formsInView > 0); }

    function focusables() {
        return Array.prototype.filter.call(dialog.querySelectorAll('a[href], button:not([disabled])'), function (el) { return el.offsetParent !== null; });
    }
    function onKey(e) {
        if (e.key === 'Escape') {
            // panoul compact e nemodal: nu fură Escape de la un dialog sau de la chatul deschis între timp
            if (mqMobile.matches && (tucked || chatOpen() || otherDialog())) return;
            e.preventDefault(); close(true); return;
        }
        if (e.key !== 'Tab' || mqMobile.matches) return; // panoul compact nu e modal: Tab circulă liber
        var f = focusables();
        if (!f.length) return;
        var first = f[0], last = f[f.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }

    function open() {
        if (opened) return;
        if (blocked()) { if (++tries < 6) window.setTimeout(arm, 15000); return; }
        opened = true;
        var modal = !mqMobile.matches;
        lastFocus = document.activeElement;
        root.hidden = false;
        dialog.hidden = false;
        if (modal) {
            backdrop.hidden = false;
            dialog.setAttribute('role', 'dialog');
            dialog.setAttribute('aria-modal', 'true');
            document.addEventListener('keydown', onKey, true);
            dialog.focus(); // focus pe dialog (titlul e citit); Tab ajunge la „Închide” și la CTA
        } else {
            dialog.setAttribute('role', 'region'); // panou compact, nemodal: nu fură focusul
            dialog.removeAttribute('aria-modal');
            document.addEventListener('keydown', onKey, true); // Escape închide și când focusul e în pagină (QA M7)
        }
        if (window.PodregSurfaces && window.PodregSurfaces.register) window.PodregSurfaces.register('t22-campaign', dialog, { layer: modal ? 'dialog' : 'floating' });
        mark();
        track('campaign_impression', modal ? 'popup' : 'mobile_cta', cfg.ab ? 'popup' : null);
    }

    function close(byUser) {
        if (!opened) return;
        dialog.hidden = true;
        backdrop.hidden = true;
        document.removeEventListener('keydown', onKey, true);
        dialog.removeEventListener('keydown', onKey);
        if (window.PodregSurfaces && window.PodregSurfaces.unregister) window.PodregSurfaces.unregister('t22-campaign');
        tucked = false;
        if (byUser) {
            ss(String(Date.now())); // necesar: reține închiderea pe durata sesiunii, fără cookie
            if (window.PodregConsent && window.PodregConsent.has('preferences')) ls(LS_CLOSED, String(Date.now())); // 7 zile doar cu acord
            track('campaign_close', mqMobile.matches ? 'mobile_cta' : 'popup', cfg.ab ? 'popup' : null);
        }
        if (lastFocus && lastFocus.focus && document.contains(lastFocus) && dialog.getAttribute('aria-modal') === 'true') lastFocus.focus();
        opened = false;
        suppressed = true; // o singură afișare pe pagină
        mark();
    }

    closeBtn.addEventListener('click', function () { close(true); });
    backdrop.addEventListener('click', function () { close(true); });

    // declanșare: prima interacțiune (după un scurt răgaz) sau 30% scroll
    var armed = false;
    function fire() {
        if (opened || suppressed) return;
        if (window.PodregSurfaces && window.PodregSurfaces.whenFree) window.PodregSurfaces.whenFree(open); else open();
    }
    function onScroll() {
        var h = document.documentElement.scrollHeight - window.innerHeight;
        if (h > 0 && window.scrollY / h >= 0.3) { disarm(); fire(); }
    }
    function onInteract(e) {
        if (e.target && e.target.closest && e.target.closest('form, a, button, input, select, textarea, summary')) return; // nu întrerupe o acțiune
        disarm();
        window.setTimeout(fire, 1200);
    }
    function arm() {
        if (armed || opened || suppressed) return;
        armed = true;
        window.addEventListener('scroll', onScroll, { passive: true });
        document.addEventListener('pointerdown', onInteract, true);
        document.addEventListener('keydown', onInteract, true);
    }
    function disarm() {
        armed = false;
        window.removeEventListener('scroll', onScroll);
        document.removeEventListener('pointerdown', onInteract, true);
        document.removeEventListener('keydown', onInteract, true);
    }
    arm();

    // alte module (ex. chat) pot opri campania pe pagina curentă
    window.PodregCampaign = { suppress: function (on) { suppressed = on !== false; if (suppressed && opened) close(false); }, close: function () { close(true); } };
})();
