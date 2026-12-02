(() => {
    for (const form of document.querySelectorAll('[data-gsc-address]')) {
        const mode = form.querySelector('[name="address_mode"]');
        const cep = form.querySelector('[name="address_cep"]');
        const street = form.querySelector('[name="address_street"]');
        const district = form.querySelector('[name="district_name"]');
        const number = form.querySelector('[name="address_number"]');
        const status = form.querySelector('[data-gsc-cep-status]');
        const retry = form.querySelector('[data-gsc-cep-retry]');
        const autoFill = new Map();
        let timer;
        let pending;
        let lastCep = cep.value.replace(/\D/g, '');
        const digits = () => cep.value.replace(/\D/g, '');
        const format = value => value.length > 5 ? value.slice(0, 5) + '-' + value.slice(5) : value;

        function setVisible(node, visible) {
            node.hidden = !visible;
            for (const input of node.querySelectorAll('input, button')) {
                input.disabled = !visible;
            }
        }

        function showMode() {
            const fixed = mode.value === 'address';
            for (const node of form.querySelectorAll('[data-gsc-fixed]')) setVisible(node, fixed);
            setVisible(form.querySelector('[data-gsc-area]'), !fixed);
            if (!fixed) {
                clearTimeout(timer);
                pending?.abort();
                cep.setCustomValidity('');
            }
        }

        async function lookup() {
            const current = digits();
            if (mode.value !== 'address' || current.length !== 8) return;
            pending?.abort();
            const controller = new AbortController();
            pending = controller;
            const initialStreet = street.value;
            const initialDistrict = district.value;
            status.textContent = 'Consultando CEP…';
            cep.setCustomValidity('');
            try {
                const url = new URL(form.dataset.cepUrl, location.href);
                url.searchParams.set('cep', current);
                const response = await fetch(url, {
                    credentials: 'same-origin',
                    headers: { 'X-WP-Nonce': form.dataset.cepNonce },
                    signal: controller.signal,
                });
                const data = await response.json();
                if (pending !== controller || digits() !== current || mode.value !== 'address') return;
                if (!response.ok) {
                    if (data.code === 'gsc_cep_outside') cep.setCustomValidity(data.message);
                    status.textContent = typeof data.message === 'string'
                        ? data.message
                        : 'A consulta ficou indisponível. Preencha o endereço manualmente.';
                    return;
                }
                if (data.street && street.value === initialStreet) {
                    street.value = data.street;
                    autoFill.set(street, data.street);
                }
                if (data.district && district.value === initialDistrict) {
                    district.value = data.district;
                    autoFill.set(district, data.district);
                }
                if (data.street && data.district) {
                    status.textContent = 'Endereço encontrado. Informe o número e, se quiser, o complemento.';
                    if (document.activeElement === cep || document.activeElement === retry) number.focus();
                } else {
                    status.textContent = 'CEP encontrado. Complete a rua e o bairro que estiverem em branco.';
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    status.textContent = 'A consulta ficou indisponível. Preencha o endereço manualmente.';
                }
            } finally {
                if (pending === controller) pending = null;
            }
        }

        cep.addEventListener('input', () => {
            const value = digits().slice(0, 8);
            cep.value = format(value);
            clearTimeout(timer);
            pending?.abort();
            if (value !== lastCep) {
                cep.setCustomValidity('');
                for (const [field, filled] of autoFill) {
                    if (field.value === filled) field.value = '';
                }
                autoFill.clear();
                lastCep = value;
            }
            status.textContent = '';
            if (value.length === 8) timer = setTimeout(lookup, 300);
        });
        retry.addEventListener('click', () => {
            clearTimeout(timer);
            if (digits().length === 8) {
                lookup();
            } else {
                status.textContent = 'Informe os oito dígitos do CEP.';
                cep.focus();
            }
        });
        mode.addEventListener('change', () => {
            showMode();
            if (mode.value === 'address' && digits().length === 8 && !street.value) {
                lookup();
            }
        });
        cep.value = format(lastCep);
        retry.hidden = false;
        showMode();
    }
})();
