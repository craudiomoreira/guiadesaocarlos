document.querySelectorAll('[data-gsc-services]').forEach(function (field) {
    const form = field.closest('form');
    const category = form.querySelector('[name="categoria"], [name="category"]');
    const catalog = JSON.parse(field.dataset.gscServices);
    const service = field.querySelector('select');
    const choices = field.querySelector('[data-service-choices]');
    const custom = form.querySelector('textarea[name="services"]');
    const saved = new Set(custom ? custom.value.split(/\r?\n/) : []);

    function categorySlug() {
        return category?.selectedOptions[0]?.dataset.slug || category?.value || field.dataset.category || '';
    }

    function render() {
        const options = Object.entries(catalog[categorySlug()] || {});
        field.hidden = options.length === 0;
        if (service) {
            const previous = service.value;
            service.replaceChildren(new Option('Todos os serviços', ''));
            options.forEach(([value, label]) => service.add(new Option(label, value)));
            service.value = options.some(([value]) => value === previous) ? previous : '';
            return;
        }
        choices.replaceChildren();
        options.forEach(([value, label]) => {
            const row = document.createElement('label');
            row.className = 'gsc-check';
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'service_choices[]';
            checkbox.value = value;
            checkbox.dataset.serviceLabel = label;
            checkbox.checked = saved.has(label);
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) saved.add(label);
                else saved.delete(label);
            });
            row.append(checkbox, ' ' + label);
            choices.append(row);
        });
    }

    if (custom) {
        const initial = new Set(Object.values(catalog[categorySlug()] || {}));
        custom.value = custom.value.split(/\r?\n/).filter(label => !initial.has(label)).join('\n');
    }
    category?.addEventListener('change', () => {
        if (service) service.value = '';
        render();
    });
    render();
    if (custom) custom.dispatchEvent(new Event('input', {bubbles: true}));
});
