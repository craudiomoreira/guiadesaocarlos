(() => {
    const section = document.querySelector('[data-gsc-premium]');
    if (!section) return;
    const content = section.querySelector('.gsc-premium__slides');
    const controls = section.querySelector('.gsc-premium__controls');
    const count = section.querySelector('.gsc-premium__count');
    const toggle = section.querySelector('[data-gsc-premium-toggle]');
    const announcement = section.querySelector('[data-gsc-premium-announcement]');
    const motion = matchMedia('(prefers-reduced-motion: reduce)');
    let cards = [];
    let active = 0;
    let paused = motion.matches;
    let hovering = false;
    let rotation;
    let refresh;
    let deadline = Infinity;
    let loading = false;
    let opened = false;

    function select(index, announce = false) {
        active = (index + cards.length) % cards.length;
        cards.forEach((card, position) => { card.hidden = position !== active; });
        count.textContent = (active + 1) + ' / ' + cards.length;
        if (announce) announcement.textContent = cards[active].querySelector('h3').textContent;
    }

    function scheduleRotation() {
        clearTimeout(rotation);
        toggle.textContent = paused ? '▶' : '⏸';
        toggle.setAttribute('aria-label', paused ? 'Iniciar rotação' : 'Pausar rotação');
        if (paused || hovering || document.hidden || cards.length < 2) return;
        rotation = setTimeout(() => {
            select(active + 1);
            scheduleRotation();
        }, 8000);
    }

    function navigate(direction) {
        paused = true;
        select(active + direction, true);
        scheduleRotation();
    }

    async function load() {
        if (loading) return;
        loading = true;
        clearTimeout(refresh);
        try {
            const url = new URL(section.dataset.gscPremium, location.href);
            if (!opened) url.searchParams.set('new_visit', '1');
            const response = await fetch(url, { cache: 'no-store', credentials: 'omit' });
            if (!response.ok) throw new Error('Campanhas indisponíveis');
            const data = await response.json();
            const previousCampaign = cards[active]?.dataset.gscCampaign;
            content.innerHTML = data.slides.join('');
            cards = [...content.querySelectorAll('.gsc-premium-slide')];
            section.hidden = cards.length === 0;
            controls.hidden = cards.length < 2;
            if (cards.length) {
                const start = opened
                    ? cards.findIndex(card => card.dataset.gscCampaign === previousCampaign)
                    : data.start_index ?? 0;
                select(Math.max(0, start));
            }
            opened = true;
            if (data.refresh_in === null) {
                deadline = Infinity;
            } else {
                const duration = Math.max(1, data.refresh_in) * 1000;
                deadline = Date.now() + duration;
                refresh = setTimeout(() => {
                    if (Date.now() >= deadline) section.hidden = true;
                    load();
                }, Math.min(duration, 2147483647));
            }
        } catch {
            section.hidden = true;
            cards = [];
            refresh = setTimeout(load, 60000);
        } finally {
            loading = false;
            scheduleRotation();
        }
    }

    section.querySelector('[data-gsc-premium-prev]').addEventListener('click', () => navigate(-1));
    section.querySelector('[data-gsc-premium-next]').addEventListener('click', () => navigate(1));
    toggle.addEventListener('click', () => {
        paused = !paused;
        scheduleRotation();
    });
    section.addEventListener('pointerenter', event => {
        if (event.pointerType !== 'mouse') return;
        hovering = true;
        scheduleRotation();
    });
    section.addEventListener('pointerleave', event => {
        if (event.pointerType !== 'mouse') return;
        hovering = false;
        scheduleRotation();
    });
    section.addEventListener('focusin', event => {
        if (!event.target.closest('.gsc-premium-slide')) return;
        paused = true;
        scheduleRotation();
    });
    motion.addEventListener('change', event => {
        if (event.matches) {
            paused = true;
            scheduleRotation();
        }
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() >= deadline) {
            section.hidden = true;
            load();
        }
        scheduleRotation();
    });
    window.addEventListener('pageshow', event => { if (event.persisted) load(); });
    load();
})();
