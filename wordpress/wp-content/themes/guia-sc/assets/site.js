(() => {
    const button = document.querySelector('.gsc-menu-toggle');
    const nav = document.getElementById('gsc-primary-nav');
    const mobile = matchMedia('(max-width: 900px)');
    if (!button || !nav || typeof HTMLDialogElement === 'undefined') return;
    const home = document.createComment('menu principal');
    nav.before(home);
    const drawer = document.createElement('dialog');
    drawer.className = 'gsc-menu-drawer';
    drawer.setAttribute('aria-label', 'Menu principal');
    const heading = document.createElement('div');
    heading.className = 'gsc-menu-drawer__heading';
    const title = document.createElement('strong');
    title.textContent = 'Menu do Guia';
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'gsc-menu-close';
    close.textContent = 'Fechar menu ×';
    heading.append(title, close);
    drawer.append(heading);
    document.body.append(drawer);
    let savedOverflow = '';
    function setOpen(open) {
        if (open && mobile.matches && !drawer.open) {
            savedOverflow = document.documentElement.style.overflow;
            drawer.showModal();
            document.documentElement.style.overflow = 'hidden';
        } else if (!open && drawer.open) drawer.close();
        button.setAttribute('aria-expanded', String(drawer.open));
    }
    drawer.addEventListener('close', () => {
        document.documentElement.style.overflow = savedOverflow;
        button.setAttribute('aria-expanded', 'false');
        if (mobile.matches) button.focus();
    });
    button.addEventListener('click', () => setOpen(!drawer.open));
    close.addEventListener('click', () => setOpen(false));
    drawer.addEventListener('click', event => {
        const rect = drawer.getBoundingClientRect();
        if (event.target.closest('a') || event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) setOpen(false);
    });
    // Swipe to close the panel. Opening remains a visible button, avoiding browser edge gestures.
    let start = null;
    drawer.addEventListener('touchstart', event => {
        start = event.touches.length === 1 ? {x: event.touches[0].clientX, y: event.touches[0].clientY} : null;
    }, {passive: true});
    drawer.addEventListener('touchend', event => {
        if (!start || !event.changedTouches.length) return;
        const touch = event.changedTouches[0];
        if (touch.clientX - start.x > 75 && Math.abs(touch.clientY - start.y) < 45) setOpen(false);
        start = null;
    }, {passive: true});
    drawer.addEventListener('touchcancel', () => { start = null; });
    function sync() {
        setOpen(false);
        button.hidden = !mobile.matches;
        nav.hidden = false;
        if (mobile.matches) drawer.append(nav);
        else home.after(nav);
    }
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
