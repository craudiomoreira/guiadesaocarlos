(() => {
    const button = document.querySelector('.gsc-menu-toggle');
    const nav = document.getElementById('gsc-primary-nav');
    const mobile = matchMedia('(max-width: 900px)');
    if (!button || !nav) return;

    function setOpen(open) {
        button.setAttribute('aria-expanded', String(open));
        nav.hidden = mobile.matches && !open;
    }

    function sync() {
        button.hidden = !mobile.matches;
        setOpen(false);
    }

    button.addEventListener('click', () => setOpen(button.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobile.matches && button.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            button.focus();
        }
    });
    mobile.addEventListener('change', sync);
    sync();
})();

(() => {
    const notice = document.querySelector('[data-gsc-home-shortcut]');
    const footerLink = document.querySelector('[data-gsc-home-shortcut-link]');
    if (!notice || !footerLink) return;
    if (navigator.standalone === true || matchMedia('(display-mode: standalone)').matches) return;

    const agent = navigator.userAgent;
    const android = /Android/i.test(agent);
    const ios = /iPhone|iPad|iPod/i.test(agent) || (/Macintosh/i.test(agent) && navigator.maxTouchPoints > 1);
    if (!android && !ios) return;

    const platform = android ? 'android' : /CriOS/i.test(agent) ? 'ios-chrome' : 'ios';
    notice.querySelector(`[data-gsc-shortcut-os="${platform}"]`).hidden = false;
    if (/Instagram|FBAN|FBAV|FB_IAB|; wv\)/i.test(agent)) {
        notice.querySelector('[data-gsc-shortcut-in-app]').hidden = false;
    }
    footerLink.hidden = false;

    const toggle = notice.querySelector('.gsc-home-shortcut__toggle');
    const dismiss = notice.querySelector('.gsc-home-shortcut__dismiss');
    const steps = document.getElementById('gsc-home-shortcut-steps');
    const key = 'gsc.home-shortcut.dismissed-until';

    function hideForNow() {
        try {
            localStorage.setItem(key, String(Date.now() + 30 * 24 * 60 * 60 * 1000));
        } catch {
            // The controls still work when browser storage is unavailable.
        }
    }

    function openSteps(open, focus = false) {
        notice.hidden = false;
        steps.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) hideForNow();
        if (focus) steps.focus();
    }

    toggle.addEventListener('click', () => openSteps(steps.hidden));
    dismiss.addEventListener('click', () => {
        hideForNow();
        steps.hidden = true;
        toggle.setAttribute('aria-expanded', 'false');
        notice.hidden = true;
        document.getElementById('conteudo')?.focus({ preventScroll: true });
    });

    if (document.body.classList.contains('home')) {
        footerLink.addEventListener('click', event => {
            event.preventDefault();
            openSteps(true, true);
        });
        if (location.hash === '#atalho-guia') {
            history.replaceState(history.state, '', location.pathname + location.search);
            openSteps(true, true);
            return;
        }
    }

    try {
        notice.hidden = Number(localStorage.getItem(key)) > Date.now();
    } catch {
        notice.hidden = false;
    }
})();

(() => {
    const share = document.querySelector('[data-gsc-share]');
    if (!share) return;

    const data = { title: share.dataset.shareTitle, url: share.dataset.shareUrl };
    const native = share.querySelector('[data-gsc-share-native]');
    const copy = share.querySelector('[data-gsc-share-copy]');
    const manual = share.querySelector('[data-gsc-share-manual]');
    const status = share.querySelector('[role="status"]');

    copy.hidden = false;
    copy.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(data.url);
            manual.hidden = true;
            status.textContent = 'Link copiado.';
        } catch {
            manual.hidden = false;
            const input = manual.querySelector('input');
            input.focus();
            input.select();
            status.textContent = 'Copie o link selecionado.';
        }
    });

    if (typeof navigator.share === 'function') {
        native.hidden = false;
        native.addEventListener('click', async () => {
            status.textContent = '';
            try {
                await navigator.share(data);
            } catch (error) {
                if (error.name !== 'AbortError') {
                    status.textContent = 'Use o WhatsApp ou copie o link para compartilhar.';
                }
            }
        });
    }
})();
