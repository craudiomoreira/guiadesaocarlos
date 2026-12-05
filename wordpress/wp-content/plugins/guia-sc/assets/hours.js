document.querySelectorAll('[data-gsc-hours]').forEach(function (editor) {
    const template = editor.querySelector('[data-hours-template]');
    const entries = new Map();
    const copier = editor.querySelector('[data-hours-copy]');
    const source = copier.querySelector('[data-hours-source]');
    const destinations = [...copier.querySelectorAll('[data-hours-destination]')];
    const message = copier.querySelector('[data-hours-message]');

    function rows(day) {
        return [...day.turns.querySelectorAll('[data-hours-turn]')];
    }

    function sync(day) {
        const open = day.status.value === 'open';
        const shifts = rows(day);
        const values = shifts.map(row => row.querySelector('input').value.trim()).filter(Boolean);
        const hours = values.join(' · ');
        day.open.hidden = !open;
        shifts.forEach((row, index) => {
            const input = row.querySelector('input');
            const label = 'Turno ' + (index + 1) + ' de ' + day.label;
            input.disabled = !open;
            input.required = open && values.length === 0 && index === 0;
            input.setCustomValidity(open && index === 0 && hours.length > day.original.maxLength
                ? 'Reduza o texto dos turnos deste dia.' : '');
            row.querySelector('label span').textContent = 'Turno ' + (index + 1);
            input.setAttribute('aria-label', label);
            row.querySelector('[data-hours-remove]').setAttribute('aria-label', 'Remover ' + label.toLowerCase());
        });
        day.original.value = open ? hours : (day.status.value === 'closed' ? 'Fechado' : '');
        day.original.dispatchEvent(new Event('input', {bubbles: true}));
    }

    function addTurn(day, value) {
        const row = template.content.firstElementChild.cloneNode(true);
        const input = row.querySelector('input');
        input.maxLength = day.original.maxLength;
        input.value = value;
        input.addEventListener('input', () => sync(day));
        row.querySelector('[data-hours-remove]').addEventListener('click', () => {
            row.remove();
            if (!rows(day).length) addTurn(day, '');
            sync(day);
            day.add.focus();
        });
        day.turns.append(row);
        return input;
    }

    function load(day, value) {
        const closed = /^fechado$/i.test(value);
        day.status.value = closed ? 'closed' : (value ? 'open' : '');
        day.turns.replaceChildren();
        const saved = !closed && value ? value.split(/\s+·\s+/) : [''];
        saved.forEach(turn => addTurn(day, turn));
        sync(day);
    }

    editor.querySelectorAll('[data-hours-day]').forEach(panel => {
        const day = {
            label: panel.querySelector('legend').textContent,
            original: panel.querySelector('[data-hours-fallback] input'),
            status: panel.querySelector('[data-hours-status]'),
            open: panel.querySelector('[data-hours-open]'),
            turns: panel.querySelector('[data-hours-turns]'),
            add: panel.querySelector('[data-hours-add]')
        };
        entries.set(panel.dataset.hoursDay, day);
        day.status.addEventListener('change', () => sync(day));
        day.add.addEventListener('click', () => {
            const input = addTurn(day, '');
            sync(day);
            input.focus();
        });
        day.original.type = 'hidden';
        panel.querySelector('[data-hours-editor]').hidden = false;
        load(day, day.original.value);
    });

    function updateDestinations() {
        destinations.forEach(destination => {
            destination.disabled = destination.value === source.value;
            if (destination.disabled) destination.checked = false;
        });
    }

    source.addEventListener('change', updateDestinations);
    copier.querySelector('[data-hours-apply]').addEventListener('click', () => {
        const targets = destinations.filter(destination => destination.checked && !destination.disabled);
        const hours = entries.get(source.value).original.value;
        if (!hours) {
            message.textContent = 'Escolha um dia com horários preenchidos ou marcado como fechado.';
            return;
        }
        if (!targets.length) {
            message.textContent = 'Selecione pelo menos um dia para receber a cópia.';
            return;
        }
        targets.forEach(target => {
            load(entries.get(target.value), hours);
            target.checked = false;
        });
        message.textContent = 'Horários copiados para ' + targets.length + (targets.length === 1 ? ' dia.' : ' dias.');
    });
    updateDestinations();
    editor.querySelectorAll('[data-hours-fallback]').forEach(element => { element.hidden = true; });
    editor.querySelector('[data-hours-help]').hidden = false;
    copier.hidden = false;
});
