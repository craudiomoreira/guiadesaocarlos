(function () {
    'use strict';
    var root = document.querySelector('[data-gsc-preview]');
    if (!root) { return; }
    var form = root.closest('.gsc-editor') && root.closest('.gsc-editor').querySelector('form');
    if (!form) { return; }

    var config = {};
    try { config = JSON.parse(root.getAttribute('data-gsc-preview')) || {}; } catch (e) { config = {}; }
    var days = config.days || {};

    function el(name) { return root.querySelector('[data-preview="' + name + '"]'); }
    function field(name) { return form.elements[name] || null; }
    function value(name) { var f = field(name); return f && typeof f.value === 'string' ? f.value.trim() : ''; }
    function checked(name) { var f = field(name); return !!(f && f.checked); }
    function show(node, visible) { if (node) { node.hidden = !visible; } }
    function text(name, content) { var n = el(name); if (n) { n.textContent = content; } }

    var targets = {'nome': 'title', 'categoria': 'category', 'descrição': 'description', 'foto de capa': 'gsc_cover', 'contato visível': 'whatsapp', 'horários': 'hours', 'endereço ou área de atendimento': 'area', 'serviços': 'services'};
    Object.keys(targets).forEach(function (key) {
        var input = field(targets[key]);
        if (input && !input.id) input.id = 'gsc-field-' + targets[key];
    });
    var summary = document.createElement('div');
    summary.className = 'gsc-profile-pending';
    summary.setAttribute('aria-live', 'polite');
    form.querySelector('input, select, textarea').before(summary);
    var lastMissing = null;
    function updateSummary(missing, percent) {
        var signature = missing.join('|');
        if (signature === lastMissing) return;
        lastMissing = signature;
        summary.textContent = '';
        var title = document.createElement('strong');
        title.textContent = 'Perfil ' + percent + '% completo';
        var heading = document.createElement('p');
        heading.appendChild(title);
        summary.appendChild(heading);
        var message = document.createElement('p');
        message.textContent = missing.length ? 'Para completar seu perfil, preencha:' : 'Tudo preenchido. Agora é só enviar para revisão.';
        summary.appendChild(message);
        var list = document.createElement('ul');
        missing.forEach(function (key) {
            var input = field(targets[key]);
            if (!input) return;
            var item = document.createElement('li');
            var link = document.createElement('a');
            link.href = '#' + input.id;
            link.textContent = key.charAt(0).toUpperCase() + key.slice(1);
            link.addEventListener('click', function (event) { event.preventDefault(); input.scrollIntoView({block: 'center'}); input.focus({preventScroll: true}); });
            item.appendChild(link); list.appendChild(item);
        });
        summary.appendChild(list);
        if (missing.indexOf('contato visível') !== -1) {
            var hint = document.createElement('p');
            hint.textContent = 'Preencha um contato e marque a opção “Exibir” para mostrá-lo no perfil.';
            summary.appendChild(hint);
        }
    }

    var urls = [];
    function releaseUrls() { urls.forEach(function (u) { URL.revokeObjectURL(u); }); urls = []; }
    function fileUrl(file) { var u = URL.createObjectURL(file); urls.push(u); return u; }
    function isImage(file) { return file && /^image\/(jpeg|png|webp)$/.test(file.type); }

    var pending = null;
    function schedule() {
        if (pending) { return; }
        pending = window.setTimeout(function () { pending = null; render(); }, 120);
    }

    function render() {
        releaseUrls();

        var title = value('title') || 'Nome do seu negócio';
        var categoryField = field('category');
        var category = categoryField && categoryField.value && categoryField.selectedOptions[0] ? categoryField.selectedOptions[0].text : '';
        var district = value('district_name');
        var description = value('description');
        var services = Array.from(form.querySelectorAll('[data-service-label]:checked'), function (field) {
            return field.dataset.serviceLabel;
        }).concat(value('services')).filter(Boolean).join('\n');
        var area = value('area');

        // Cartão da busca e cabeçalho do perfil
        text('card-title', title);
        text('card-kicker', category || 'Negócio local');
        text('card-district', district);
        text('title', title);
        text('kicker', category || 'Categoria');
        text('location', district ? district + ' · São Carlos, SP' : 'São Carlos, SP');
        text('description', description);
        text('services', services);
        show(el('services-box'), services !== '');

        // Foto de capa: arquivo novo > capa já salva (se não for removida)
        var coverUrl = '';
        var coverInput = field('gsc_cover');
        if (coverInput && coverInput.files && coverInput.files[0] && isImage(coverInput.files[0])) {
            coverUrl = fileUrl(coverInput.files[0]);
        } else if (config.cover && !checked('remove_cover')) {
            coverUrl = config.cover;
        }
        var cardImage = el('card-image');
        var cover = el('cover');
        if (cardImage) { if (coverUrl) { cardImage.src = coverUrl; } else { cardImage.removeAttribute('src'); } cardImage.hidden = !coverUrl; }
        show(el('card-placeholder'), !coverUrl);
        if (cover) { if (coverUrl) { cover.src = coverUrl; } else { cover.removeAttribute('src'); } cover.hidden = !coverUrl; }

        // Galeria: fotos já salvas (não removidas) + novas (até 4)
        var gallery = el('gallery');
        var photos = [];
        (config.gallery || []).forEach(function (item) {
            var box = form.querySelector('input[name="remove_gallery[]"][value="' + item.id + '"]');
            if (!box || !box.checked) { photos.push(item.url); }
        });
        var galleryInput = form.querySelector('input[name="gsc_gallery[]"]');
        if (galleryInput && galleryInput.files) {
            Array.prototype.slice.call(galleryInput.files).forEach(function (file) { if (isImage(file)) { photos.push(fileUrl(file)); } });
        }
        photos = photos.slice(0, 4);
        if (gallery) {
            gallery.textContent = '';
            photos.forEach(function (url) {
                var img = document.createElement('img');
                img.alt = '';
                img.src = url;
                gallery.appendChild(img);
            });
            gallery.hidden = photos.length === 0;
        }

        // Endereço (só aparece no perfil se a pessoa marcar "Exibir endereço")
        var street = value('address_street');
        var number = value('address_number');
        var complement = value('address_complement');
        var addressParts = [];
        if (street) { addressParts.push(street + (number ? ', ' + number : '') + (complement ? ' - ' + complement : '')); }
        if (street && district) { addressParts.push(district); }
        if (street) { addressParts.push('São Carlos, SP'); }
        var addressPublic = checked('address_public');
        text('address', addressParts.join(', '));
        show(el('address-box'), street !== '' && addressPublic);
        text('area', area);
        show(el('area-box'), area !== '');

        // Horários
        var hoursList = el('hours');
        var weekly = 0;
        if (hoursList) {
            hoursList.textContent = '';
            Object.keys(days).forEach(function (day) {
                var v = value('gsc_weekly_hours[' + day + ']');
                if (v === '') { return; }
                weekly += 1;
                var row = document.createElement('div');
                var dt = document.createElement('dt');
                var dd = document.createElement('dd');
                dt.textContent = days[day];
                v.split(/\s+·\s+/).forEach(function (turn, index) {
                    if (index) dd.appendChild(document.createElement('br'));
                    dd.appendChild(document.createTextNode(turn));
                });
                row.appendChild(dt);
                row.appendChild(dd);
                hoursList.appendChild(row);
            });
        }
        var hoursText = value('hours');
        show(el('hours-box'), weekly > 0);
        text('hours-text', hoursText);
        show(el('hours-text-box'), weekly === 0 && hoursText !== '');

        // Contatos exibidos (só os marcados com "Exibir")
        var contacts = el('contacts');
        var shown = 0;
        if (contacts) {
            contacts.textContent = '';
            [['whatsapp', 'Falar no WhatsApp'], ['phone', 'Telefone'], ['website', 'Site'], ['instagram', 'Instagram']].forEach(function (c) {
                if (value(c[0]) !== '' && checked('show_' + c[0])) {
                    shown += 1;
                    var span = document.createElement('span');
                    span.className = 'gsc-button gsc-button--outline';
                    span.textContent = c[1];
                    contacts.appendChild(span);
                }
            });
        }
        show(contacts, shown > 0);
        show(el('no-contact'), shown === 0);

        // Medidor de perfil completo
        var checks = [
            ['nome', value('title') !== ''],
            ['categoria', !!category],
            ['descrição', description !== ''],
            ['foto de capa', !!coverUrl],
            ['contato visível', shown > 0],
            ['horários', weekly > 0 || hoursText !== ''],
            ['endereço ou área de atendimento', street !== '' || area !== ''],
            ['serviços', services !== '']
        ];
        var done = checks.filter(function (c) { return c[1]; }).length;
        var percent = Math.round(done / checks.length * 100);
        var missing = checks.filter(function (c) { return !c[1]; }).map(function (c) { return c[0]; });
        updateSummary(missing, percent);
        text('percent', String(percent));
        var progress = el('progress');
        if (progress) { progress.value = percent; }
        text('missing', missing.length ? 'Falta: ' + missing.join(', ') + '.' : 'Tudo preenchido. Agora é só enviar para revisão.');
    }

    form.addEventListener('input', schedule);
    form.addEventListener('change', schedule);
    window.addEventListener('pagehide', releaseUrls);
    render();
    var fragment = location.hash.slice(1);
    var destination = document.getElementById(fragment) || (fragment.indexOf('gsc-field-') === 0 ? field(fragment.slice(10)) : null);
    if (destination && form.contains(destination)) { destination.scrollIntoView({block: 'center'}); destination.focus({preventScroll: true}); }
}());
