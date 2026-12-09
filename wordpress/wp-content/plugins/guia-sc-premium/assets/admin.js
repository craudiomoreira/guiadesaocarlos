(() => {
    const editor = document.querySelector('.gsc-premium-edit');
    if (!editor) return;
    const start = editor.querySelector('[name="gsc_premium[start]"]');
    const end = editor.querySelector('[name="gsc_premium[last_day]"]');
    const localDate = new Intl.DateTimeFormat('en-US', {
        timeZone: 'America/Sao_Paulo',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    });
    for (const button of editor.querySelectorAll('[data-gsc-months]')) {
        button.addEventListener('click', () => {
            if (!start.value) {
                const parts = Object.fromEntries(
                    localDate.formatToParts(new Date()).map(({ type, value }) => [type, value])
                );
                start.value = `${parts.year}-${parts.month}-${parts.day}`;
            }
            const [year, month, day] = start.value.split('-').map(Number);
            const target = month - 1 + Number(button.dataset.gscMonths);
            const last = new Date(Date.UTC(year, target + 1, 0)).getUTCDate();
            const endDate = new Date(Date.UTC(year, target, day > last ? last : day - 1));
            end.value = endDate.toISOString().slice(0, 10);
        });
    }

    const logo = editor.querySelector('[name="gsc_premium[logo]"]');
    const preview = editor.querySelector('[data-gsc-logo-preview]');
    const clear = editor.querySelector('[data-gsc-logo-clear]');
    let frame;
    editor.querySelector('[data-gsc-logo-select]').addEventListener('click', () => {
        if (!frame) {
            frame = wp.media({
                title: 'Selecionar logo', button: { text: 'Usar logo' }, library: { type: 'image' }, multiple: false,
            });
            frame.on('select', () => {
                const image = frame.state().get('selection').first().toJSON();
                logo.value = image.id;
                const thumb = document.createElement('img');
                thumb.src = image.sizes?.thumbnail?.url ?? image.url;
                thumb.alt = 'Logo selecionado';
                preview.replaceChildren(thumb);
                clear.hidden = false;
            });
        }
        frame.open();
    });
    clear.addEventListener('click', () => {
        logo.value = '0';
        preview.replaceChildren();
        clear.hidden = true;
    });
})();

(() => {
    const form = document.querySelector('[data-gsc-premium-order]');
    if (!form) return;
    const list = form.querySelector('ol');
    const announcement = form.querySelector('[data-gsc-order-announcement]');
    let drag = null;

    function announce(row) {
        const index = Array.from(list.children).indexOf(row) + 1;
        announcement.textContent = row.querySelector('a').textContent + ' na posição ' + index + '.';
    }

    list.addEventListener('click', event => {
        const button = event.target.closest('[data-gsc-move]');
        if (!button) return;
        const row = button.closest('li');
        const up = button.dataset.gscMove === '-1';
        const target = up ? row.previousElementSibling : row.nextElementSibling;
        if (!target) return;
        target.insertAdjacentElement(up ? 'beforebegin' : 'afterend', row);
        button.focus();
        announce(row);
    });
    list.addEventListener('pointerdown', event => {
        const handle = event.target.closest('[data-gsc-drag]');
        if (!handle || event.button !== 0 || !event.isPrimary) return;
        const row = handle.closest('li');
        drag = { row, id: event.pointerId };
        list.setPointerCapture(drag.id);
        row.classList.add('is-dragging');
        event.preventDefault();
    });
    list.addEventListener('pointermove', event => {
        if (!drag || drag.id !== event.pointerId) return;
        const rows = Array.from(list.children).filter(row => row !== drag.row);
        const next = rows.find(row => {
            const box = row.getBoundingClientRect();
            return event.clientY < box.top + box.height / 2;
        });
        if (drag.row.nextElementSibling !== (next ?? null)) list.insertBefore(drag.row, next ?? null);
    });
    for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
        list.addEventListener(type, event => {
            if (!drag || drag.id !== event.pointerId) return;
            drag.row.classList.remove('is-dragging');
            announce(drag.row);
            drag = null;
        });
    }
})();
