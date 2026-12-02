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
    const notice = document.querySelector('dialog[data-gsc-home-shortcut]');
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

    const primary = notice.querySelector('[data-gsc-shortcut-primary]');
    const steps = document.getElementById('gsc-home-shortcut-steps');
    const key = 'gsc.home-shortcut.seen';
    const previousKey = 'gsc.home-shortcut.dismissed-until';
    let installPrompt;
    let returnFocus;

    function remember() {
        try {
            localStorage.setItem(key, '1');
        } catch {
            // Manual help in the footer works even if storage is unavailable.
        }
    }

    function showSteps(open) {
        steps.hidden = !open;
        primary.setAttribute('aria-expanded', String(open));
        if (open) steps.focus();
    }

    function open(showInstructions = false) {
        if (!notice.hasAttribute('open')) {
            returnFocus = document.activeElement;
            remember();
            if (typeof notice.showModal === 'function') notice.showModal();
            else notice.setAttribute('open', '');
        }
        if (showInstructions) showSteps(true);
        else primary.focus({ preventScroll: true });
    }

    function reset() {
        showSteps(false);
        returnFocus?.focus({ preventScroll: true });
    }

    function close() {
        if (!notice.hasAttribute('open')) return;
        if (typeof notice.close === 'function') {
            notice.close();
        } else {
            notice.removeAttribute('open');
            reset();
        }
    }

    for (const button of notice.querySelectorAll('[data-gsc-shortcut-close]')) {
        button.addEventListener('click', close);
    }
    notice.addEventListener('close', reset);

    if (android) {
        window.addEventListener('beforeinstallprompt', event => {
            event.preventDefault();
            installPrompt = event;
            primary.textContent = 'Adicionar à tela inicial';
        });
        window.addEventListener('appinstalled', () => {
            remember();
            installPrompt = null;
            footerLink.hidden = true;
            close();
        });
    }

    primary.addEventListener('click', async () => {
        if (!installPrompt) {
            showSteps(steps.hidden);
            return;
        }
        const prompt = installPrompt;
        installPrompt = null;
        primary.textContent = 'Como adicionar';
        try {
            await prompt.prompt();
            const choice = await prompt.userChoice;
            if (choice.outcome === 'accepted') close();
        } catch {
            showSteps(true);
        }
    });

    if (document.body.classList.contains('home')) {
        footerLink.addEventListener('click', event => {
            event.preventDefault();
            open(true);
        });
        if (location.hash === '#atalho-guia') {
            history.replaceState(history.state, '', location.pathname + location.search);
            open(true);
            return;
        }
    }

    function inviteFirstVisit() {
        if (document.hidden) return;
        try {
            if (!localStorage.getItem(key) && !localStorage.getItem(previousKey)) open();
        } catch {
            // Rely on the footer when a visit preference cannot be saved.
        }
    }
    setTimeout(inviteFirstVisit, 850);
    document.addEventListener('visibilitychange', inviteFirstVisit);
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
