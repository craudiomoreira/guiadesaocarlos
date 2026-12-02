(() => {
    const settings = window.gscMetrics;
    const controls = document.querySelector('[data-gsc-consent]');
    if (!settings || !controls) return;
    const storageKey = 'gsc_consent_v1';
    let consent = '';
    try { consent = localStorage.getItem(storageKey) || ''; } catch {}
    let active = false;

    function loadScript(src) {
        const script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.append(script);
    }

    async function record(event, values = {}, keepalive = false) {
        const headers = { 'Content-Type': 'application/json' };
        if (settings.nonce) headers['X-WP-Nonce'] = settings.nonce;
        try {
            const response = await fetch(settings.endpoint, {
                method: 'POST', credentials: 'same-origin', headers,
                keepalive, body: JSON.stringify({ event, ...values }),
            });
            return response.ok && (await response.json()).recorded === true;
        } catch {
            return false;
        }
    }

    function providerEvent(name, metaName = '') {
        if (!active || consent !== 'yes') return;
        if (settings.ga && window.gtag) window.gtag('event', name);
        if (settings.meta && window.fbq && metaName) window.fbq('track', metaName);
    }

    function activate() {
        if (active) return;
        active = true;
        if (settings.ga) {
            window.dataLayer = window.dataLayer || [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('js', new Date());
            window.gtag('config', settings.ga, { send_page_view: false, allow_google_signals: false });
            loadScript('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(settings.ga));
        }
        if (settings.meta) {
            const pixel = function () {
                if (pixel.callMethod) pixel.callMethod.apply(pixel, arguments);
                else pixel.queue.push(arguments);
            };
            pixel.push = pixel;
            pixel.loaded = true;
            pixel.version = '2.0';
            pixel.queue = [];
            window.fbq = pixel;
            window._fbq = pixel;
            pixel('init', settings.meta);
            loadScript('https://connect.facebook.net/pt_BR/fbevents.js');
        }
        if (settings.agenda) {
            record('agenda_visitada');
            providerEvent('agenda_visitada');
        }
        if (settings.registered && (settings.ga || settings.meta)) {
            record('cadastro_concluido').then((recorded) => {
                if (recorded) providerEvent('sign_up', 'CompleteRegistration');
            });
        }
    }

    function render() {
        const choices = controls.querySelector('[data-gsc-choices]');
        choices.hidden = consent !== '';
        controls.querySelector('[data-gsc-edit-consent]').hidden = consent === '';
    }

    controls.addEventListener('click', (event) => {
        const button = event.target.closest('[data-gsc-decision], [data-gsc-edit-consent]');
        if (!button) return;
        if (button.hasAttribute('data-gsc-edit-consent')) {
            controls.querySelector('[data-gsc-choices]').hidden = false;
            button.hidden = true;
            controls.querySelector('[data-gsc-decision]').focus();
            return;
        }
        consent = button.dataset.gscDecision;
        try { localStorage.setItem(storageKey, consent); } catch {}
        render();
        controls.querySelector('[data-gsc-edit-consent]').focus();
        if (consent === 'yes') activate();
        else if (active) {
            if (window.gtag) window.gtag('consent', 'update', { analytics_storage: 'denied', ad_storage: 'denied' });
            if (window.fbq) window.fbq('consent', 'revoke');
            location.reload();
        }
    });

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-gsc-contact]');
        if (link && settings.listing && consent === 'yes') {
            record('contato_clicado', { listing: settings.listing, channel: link.dataset.gscContact }, true);
            providerEvent('contato_clicado', 'Contact');
        }
    });
    render();
    if (consent === 'yes') activate();
})();
