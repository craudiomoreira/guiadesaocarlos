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
