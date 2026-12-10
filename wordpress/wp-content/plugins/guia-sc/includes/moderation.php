<?php

defined('ABSPATH') || exit;

add_filter('use_block_editor_for_post_type', static function (bool $use, string $type): bool {
    return $type === GSC_BUSINESS ? false : $use;
}, 10, 2);

add_action('admin_menu', static function (): void {
    if (!current_user_can('moderate_gsc_directory')) {
        return;
    }
    $parent = 'edit.php?post_type=' . GSC_BUSINESS;
    remove_submenu_page($parent, $parent);
    add_submenu_page($parent, 'Fila de aprovação', 'Fila de aprovação', 'moderate_gsc_directory', $parent . '&post_status=pending', '', 0);
    add_submenu_page($parent, 'Negócios publicados', 'Publicados', 'moderate_gsc_directory', $parent . '&post_status=publish', '', 1);
}, 20);

function gsc_business_moderation_screen(): bool {
    return get_current_screen()?->id === 'edit-' . GSC_BUSINESS && current_user_can('moderate_gsc_directory');
}

add_action('load-edit.php', static function (): void {
    if (!gsc_business_moderation_screen() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        return;
    }
    if (!get_post_status_object(gsc_input($_GET, 'post_status'))) {
        wp_safe_redirect(add_query_arg('post_status', 'pending'), 302);
        exit;
    }
});

add_filter('submenu_file', static function ($submenu, $parent) {
    if ($parent !== 'edit.php?post_type=' . GSC_BUSINESS || !gsc_business_moderation_screen()) {
        return $submenu;
    }
    $status = gsc_input($_GET, 'post_status');
    return in_array($status, ['pending', 'publish'], true) ? $parent . '&post_status=' . $status : $submenu;
}, 10, 2);

add_filter('views_edit-' . GSC_BUSINESS, static function (array $views): array {
    if (!gsc_business_moderation_screen()) {
        return $views;
    }

    $status = gsc_input($_GET, 'post_status');
    $counts = wp_count_posts(GSC_BUSINESS, 'readable');
    $tabs = [];
    foreach (['pending' => 'Pendentes', 'publish' => 'Publicados'] as $key => $label) {
        $url = add_query_arg(['post_type' => GSC_BUSINESS, 'post_status' => $key], admin_url('edit.php'));
        $tabs[$key] = sprintf(
            '<a class="gsc-business-tab%s"%s href="%s">%s <span class="count">(%s)</span></a>',
            $status === $key ? ' current' : '',
            $status === $key ? ' aria-current="page"' : '',
            esc_url($url),
            esc_html($label),
            esc_html(number_format_i18n($counts->$key ?? 0))
        );
    }

    // Keep the other native status views, including drafts, returned items and trash.
    $statuses = get_post_stati(['show_in_admin_status_list' => true]);
    return $tabs + array_intersect_key($views, $statuses);
}, 100);

add_filter('manage_edit-' . GSC_BUSINESS . '_columns', static function (array $columns): array {
    if (gsc_business_moderation_screen() && gsc_input($_GET, 'post_status') === 'pending') {
        unset($columns['rank_math_seo_details'], $columns['rank_math_title'], $columns['rank_math_description']);
    }
    return $columns;
}, 100);

add_filter('post_row_actions', static function (array $actions, WP_Post $post): array {
    if ($post->post_type === GSC_BUSINESS && $post->post_status === 'pending'
        && isset($actions['edit']) && gsc_business_moderation_screen()) {
        $actions['edit'] = sprintf(
            '<a href="%s" aria-label="%s">Revisar ficha</a>',
            esc_url(get_edit_post_link($post->ID, 'raw')),
            esc_attr('Revisar ficha: ' . get_the_title($post))
        );
    }
    return $actions;
}, 10, 2);

add_action('admin_head-edit.php', static function (): void {
    if (!gsc_business_moderation_screen()) {
        return;
    }
    ?>
    <style>
        .subsubsub:has(.gsc-business-tab) {
            display: flex; flex-wrap: wrap; align-items: center; gap: 8px;
            float: none; margin: 16px 0; text-align: left; font-size: 0;
        }
        .subsubsub:has(.gsc-business-tab) a { font-size: 13px; }
        .subsubsub a.gsc-business-tab {
            display: inline-flex; align-items: center; gap: 6px;
            box-sizing: border-box; min-height: 38px; padding: 6px 14px;
            border: 1px solid #a7aaad; border-radius: 5px; background: #fff;
            font-weight: 600; text-decoration: none;
        }
        .subsubsub a.gsc-business-tab.current {
            border-color: #2271b1; background: #f0f6fc; color: #135e96;
        }
        .subsubsub a.gsc-business-tab .count { color: inherit; }
        .wp-list-table .status-pending .row-actions { position: static; }
        .wp-list-table .status-pending .row-actions .edit a { font-weight: 600; }
    </style>
    <?php
});

function gsc_owns(int $id, int $user = 0): bool {
    $item = get_post($id);
    $user = $user ?: get_current_user_id();
    return $user > 0 && $item && $item->post_type === GSC_BUSINESS && (int) $item->post_author === $user;
}

/** Dados digitados antes de um erro de validação (guardados em flash), para o formulário não ficar em branco. */
function gsc_form_old(int $id): array {
    static $cache = [];
    if (!isset($cache[$id])) {
        $old = gsc_flash_old();
        $cache[$id] = $old && (int) ($old['listing'] ?? 0) === $id && !empty($old['_gsc_profile_form']) ? $old : [];
    }
    return $cache[$id];
}

/** Perfil salvo com os campos de contato/detalhes digitados por cima (quando há dados de um envio com erro). */
function gsc_profile_with_old(int $id): array {
    $profile = gsc_profile($id);
    $old = gsc_form_old($id);
    if (!$old) {
        return $profile;
    }
    $typed = gsc_sanitize_profile($old, $profile);
    $typed['services'] = gsc_services_from_form($old);
    foreach (['phone', 'whatsapp', 'website', 'instagram', 'public_contacts', 'services', 'hours', 'cnpj', 'area', 'address_public', 'map_public'] as $key) {
        $profile[$key] = $typed[$key];
    }
    $profile['district_input'] = gsc_district_input($old, $profile);
    $profile['address_parts'] = [
        'cep' => sanitize_text_field(gsc_input($old, 'address_cep')), 'street' => sanitize_text_field(gsc_input($old, 'address_street')),
        'number' => sanitize_text_field(gsc_input($old, 'address_number')), 'complement' => sanitize_text_field(gsc_input($old, 'address_complement')),
    ];
    return $profile;
}

function gsc_profile_form_fields(int $id = 0, bool $admin = false): void {
    $profile = gsc_profile_with_old($id);
    $old = gsc_form_old($id);
    $week = $old ? gsc_clean_weekly_hours(wp_unslash($old['gsc_weekly_hours'] ?? [])) : gsc_weekly_hours($id);
    $categories = $admin ? get_the_terms($id, GSC_CATEGORY) : [];
    $service_category = is_array($categories) ? (reset($categories)->slug ?? '') : '';
    ?>
    <fieldset class="gsc-fields">
        <legend>Contatos</legend>
        <div class="gsc-form-grid">
        <?php foreach (['whatsapp' => 'WhatsApp', 'phone' => 'Telefone', 'website' => 'Site', 'instagram' => 'Instagram'] as $key => $label) : ?>
            <div>
                <label><?php echo esc_html($label); ?> <input type="<?php echo in_array($key, ['phone', 'whatsapp'], true) ? 'tel' : 'url'; ?>" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($profile[$key]); ?>"></label>
                <label class="gsc-check"><input type="checkbox" name="<?php echo esc_attr('show_' . $key); ?>" <?php checked(in_array($key, $profile['public_contacts'], true)); ?>> Exibir <?php echo esc_html($label); ?></label>
            </div>
        <?php endforeach; ?>
        </div>
    </fieldset>
    <fieldset class="gsc-fields">
        <legend>Detalhes do perfil</legend>
        <?php if ($admin) : ?>
            <input type="hidden" name="service_category" value="<?php echo esc_attr($service_category); ?>">
        <?php endif; ?>
        <div data-gsc-services="<?php echo esc_attr(gsc_services_data()); ?>" data-category="<?php echo esc_attr($service_category); ?>" hidden>
            <fieldset class="gsc-fields">
                <legend>Serviços oferecidos</legend>
                <p class="gsc-help">Marque todos os serviços que você oferece.</p>
                <div class="gsc-form-grid" data-service-choices></div>
            </fieldset>
        </div>
        <label>Outros serviços
            <textarea name="services" maxlength="1800" rows="3"><?php echo esc_textarea($profile['services']); ?></textarea>
        </label>
        <?php if ($admin) : ?>
            <p class="description">Para substituir um serviço digitado, remova o texto e marque a opção equivalente. Se mudar a categoria, salve o perfil para carregar a nova lista.</p>
        <?php else : ?>
            <p class="gsc-help">Seu serviço não está na lista? Escreva o nome aqui, um por linha.</p>
        <?php endif; ?>
        <fieldset class="gsc-fields">
            <legend>Horários por dia</legend>
            <?php gsc_hours_form($week); ?>
            <label>Horário em texto livre (opcional) <input name="hours" maxlength="160" value="<?php echo esc_attr($profile['hours']); ?>"></label>
            <p class="gsc-help">O texto livre aparece no perfil quando a lista por dia está em branco.</p>
        </fieldset>
        <label>CNPJ (opcional e privado) <input name="cnpj" autocapitalize="characters" maxlength="18" value="<?php echo esc_attr($profile['cnpj']); ?>"></label>
        <?php if (!$admin) : ?>
            <label>Logo ou foto de capa <input type="file" name="gsc_cover" accept="image/jpeg,image/png,image/webp"></label>
            <?php if ($id && has_post_thumbnail($id)) : ?><label class="gsc-check"><input type="checkbox" name="remove_cover"> Remover foto de capa atual</label><?php endif; ?>
            <?php if ($profile['gallery']) : ?>
                <div class="gsc-gallery-edit">
                    <?php foreach ($profile['gallery'] as $attachment) : ?>
                        <label class="gsc-check"><?php echo wp_get_attachment_image((int) $attachment, 'thumbnail'); ?><input type="checkbox" name="remove_gallery[]" value="<?php echo esc_attr($attachment); ?>"> Remover foto</label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <label>Adicionar fotos públicas à galeria <input type="file" name="gsc_gallery[]" multiple accept="image/jpeg,image/png,image/webp"></label>
            <p class="gsc-help">Envie até 4 fotos de galeria e uma capa, em JPG, PNG ou WebP, com até 4 MB cada. Envie somente imagens autorizadas para publicação.</p>
        <?php endif; ?>
    </fieldset>
    <?php
}

function gsc_media_from_request(): array|WP_Error {
    $cover = $_FILES['gsc_cover'] ?? [];
    $gallery = $_FILES['gsc_gallery'] ?? [];
    $files = [];
    if (isset($cover['error']) && $cover['error'] !== UPLOAD_ERR_NO_FILE) {
        $files['cover'] = $cover;
    }
    foreach ((array) ($gallery['name'] ?? []) as $index => $name) {
        if (($gallery['error'][$index] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files['gallery_' . $index] = [
            'name' => $name, 'tmp_name' => $gallery['tmp_name'][$index], 'size' => $gallery['size'][$index],
            'error' => $gallery['error'][$index], 'type' => $gallery['type'][$index],
        ];
    }
    $mimes = ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
    foreach ($files as $file) {
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 4 * MB_IN_BYTES || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('media', 'Limite ou arquivo inválido.');
        }
        $type = wp_check_filetype_and_ext($file['tmp_name'], $file['name'], $mimes);
        $dimensions = wp_getimagesize($file['tmp_name']);
        if (empty($type['type']) || !$dimensions || $dimensions[0] * $dimensions[1] > 20000000) {
            return new WP_Error('media', 'Formato ou dimensões inválidas.');
        }
    }
    return $files;
}

function gsc_store_media(array $files, int $post_id): array|WP_Error {
    if (!$files) {
        return [];
    }
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $stored = [];
    foreach ($files as $key => $file) {
        $slot = 'gsc_checked_media';
        $_FILES[$slot] = $file;
        $attachment = media_handle_upload($slot, $post_id, [], [
            'test_form' => false, 'mimes' => ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'],
        ]);
        unset($_FILES[$slot]);
        if (is_wp_error($attachment)) {
            foreach ($stored as $uploaded) {
                wp_delete_attachment($uploaded, true);
            }
            return $attachment;
        }
        $stored[$key] = $attachment;
    }
    return $stored;
}

function gsc_submit_profile(int $user, int $id): string {
    $current = $id ? get_post($id) : null;
    if ($id && (!gsc_owns($id, $user) || !in_array($current->post_status, ['draft', 'pending', 'publish', 'gsc_returned'], true))) {
        return 'acesso';
    }
    $name = trim(sanitize_text_field(gsc_input($_POST, 'title')));
    $category = absint(gsc_input($_POST, 'category'));
    $district = absint(gsc_input($_POST, 'district'));
    $comment = trim(sanitize_textarea_field(gsc_input($_POST, 'description')));
    if ($name === '' || mb_strlen($name) > 100) {
        return 'nome';
    }
    if (!$category || !term_exists($category, GSC_CATEGORY)) {
        return 'categoria';
    }
    if (mb_strlen($comment) > 2500) {
        return 'descricao';
    }
    if ($district && !term_exists($district, GSC_DISTRICT)) {
        return 'dados';
    }
    if (!$id && !current_user_can('moderate_gsc_directory')) {
        $total = new WP_Query([
            'post_type' => GSC_BUSINESS, 'post_status' => ['draft', 'pending', 'publish', 'gsc_returned', 'gsc_suspended'],
            'author' => $user, 'fields' => 'ids', 'posts_per_page' => 1,
        ]);
        if ($total->found_posts >= gsc_listing_limit($user)) {
            return 'limite';
        }
    }
    $duplicate = get_posts([
        'post_type' => GSC_BUSINESS, 'post_status' => ['draft', 'pending', 'publish', 'gsc_returned', 'gsc_suspended'],
        'title' => $name, 'author' => $user, 'post__not_in' => [$id], 'fields' => 'ids', 'numberposts' => 1,
    ]);
    if ($duplicate) {
        return 'duplicado';
    }
    $previous = gsc_profile($id);
    $location = gsc_address_details($_POST, $previous);
    if (is_wp_error($location)) {
        return $location->get_error_code();
    }
    $data = array_replace(gsc_sanitize_profile($_POST, $previous), $location);
    $data['services'] = gsc_services_from_form($_POST);
    if ($data['cnpj'] !== '' && !preg_match('/^[0-9A-Z]{12}[0-9]{2}$/D', $data['cnpj'])) {
        return 'cnpj';
    }
    if (mb_strlen($data['area']) > 120 || mb_strlen($data['hours']) > 160 || mb_strlen($data['services']) > 1800) {
        return 'dados';
    }
    $remove = is_array($_POST['remove_gallery'] ?? null) ? array_map('absint', $_POST['remove_gallery']) : [];
    $data['gallery'] = array_values(array_diff($data['gallery'], $remove));
    $files = gsc_media_from_request();
    if (is_wp_error($files) || count($data['gallery']) + count($files) - (int) isset($files['cover']) > 4) {
        return 'midia';
    }

    // The new record stays private until every required field and attachment has been saved.
    $was_new = $id === 0;
    if ($was_new) {
        $id = wp_insert_post(wp_slash(['post_type' => GSC_BUSINESS, 'post_status' => 'draft', 'post_title' => $name, 'post_author' => $user]), true);
        if (is_wp_error($id) || !$id) {
            return 'dados';
        }
    }
    $media = gsc_store_media($files, $id);
    if (is_wp_error($media)) {
        if ($was_new) {
            wp_delete_post($id, true);
        }
        return 'midia';
    }
    // Move published listings to review before changing public fields, to avoid exposing an unreviewed edit.
    $saved = wp_update_post(wp_slash(['ID' => $id, 'post_title' => $name, 'post_content' => $comment, 'post_status' => 'pending']), true);
    if (is_wp_error($saved) || !$saved) {
        foreach ($media as $attachment) {
            wp_delete_attachment($attachment, true);
        }
        if ($was_new) {
            wp_delete_post($id, true);
        }
        return 'dados';
    }
    wp_set_object_terms($id, [$category], GSC_CATEGORY);
    gsc_assign_district($id, $data);
    if (!empty($_POST['remove_cover'])) {
        delete_post_thumbnail($id);
    }
    if (isset($media['cover'])) {
        set_post_thumbnail($id, $media['cover']);
        unset($media['cover']);
    }
    $data['gallery'] = array_values(array_merge($data['gallery'], $media));
    gsc_save_profile($id, $data, $previous);
    gsc_save_weekly_hours_from_form($id, $_POST);
    gsc_audit($id, 'submitted');
    gsc_metric('anuncio_enviado');
    $person = get_user_by('id', $user);
    $email = $person->user_email;
    $panel = gsc_route('painel');
    gsc_after_response(static fn() => gsc_transactional($email, 'Seu negócio foi enviado para revisão', 'Você pode acompanhar a revisão em ' . $panel));
    return 'enviado';
}

function gsc_submit_profile_request(): never {
    $id = absint(gsc_input($_POST, 'listing'));
    check_admin_referer('gsc_submit_profile_' . $id);
    if (!current_user_can('gsc_submit_business')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    // Termina o salvamento mesmo que o navegador feche a conexão ou o envio demore.
    ignore_user_abort(true);
    @set_time_limit(120);
    $user = get_current_user_id();
    $lock = 'gsc_listing_lock_' . $user;
    $result = 'ocupado';
    if (gsc_lock_acquire($lock, 120)) {
        try {
            $saved = $id ? gsc_payment_lock($id, static fn (): string => gsc_submit_profile($user, $id)) : gsc_submit_profile($user, $id);
            $result = is_string($saved) ? $saved : 'ocupado';
        } finally {
            delete_option($lock);
        }
    }
    $query = ['aviso' => $result];
    if ($id && $result !== 'enviado' && gsc_owns($id, $user)) {
        $query['editar'] = $id;
    } elseif (!$id && $result !== 'enviado') {
        $query['novo'] = 1;
    }
    if ($result !== 'enviado' && $result !== 'ocupado') {
        // Mantém o que foi digitado (sem arquivos, e-mails ou chaves de segurança) para o usuário corrigir só o que falhou.
        $typed = array_diff_key(wp_unslash($_POST), array_flip(['_wpnonce', '_wp_http_referer', 'action', 'gsc_hp', 'fax']));
        $typed = array_filter($typed, static fn ($v): bool => is_string($v) || is_array($v));
        $typed['listing'] = (string) $id;
        $typed['_gsc_profile_form'] = '1';
        $query['r'] = gsc_flash_store(wp_slash($typed));
    }
    gsc_redirect(gsc_route('painel', $query));
}

add_action('admin_post_gsc_submit_profile', 'gsc_submit_profile_request');

add_filter('wp_insert_post_data', static function (array $data, array $requested): array {
    if ($data['post_type'] === GSC_BUSINESS && $data['post_status'] === 'publish') {
        $id = (int) ($requested['ID'] ?? 0);
        if (!$id || !has_term('', GSC_CATEGORY, $id)) {
            $data['post_status'] = 'pending';
        }
    }
    return $data;
}, 10, 2);

/** Completude do perfil (mesmos oito itens do medidor da prévia em assets/preview.js). */
function gsc_profile_completeness(int $id): array {
    $profile = gsc_profile($id);
    $week = function_exists('gsc_weekly_hours') ? gsc_weekly_hours($id) : [];
    $visible = array_filter($profile['public_contacts'], static fn (string $key): bool => ($profile[$key] ?? '') !== '');
    $checks = [
        'nome' => get_the_title($id) !== '',
        'categoria' => (bool) has_term('', GSC_CATEGORY, $id),
        'descrição' => trim((string) get_post_field('post_content', $id)) !== '',
        'foto de capa' => has_post_thumbnail($id),
        'contato visível' => (bool) $visible,
        'horários' => $week || $profile['hours'] !== '',
        'endereço ou área de atendimento' => $profile['address'] !== '' || $profile['area'] !== '',
        'serviços' => trim($profile['services']) !== '',
    ];
    $done = count(array_filter($checks));
    return ['percent' => (int) round($done / count($checks) * 100), 'missing' => array_keys(array_filter($checks, static fn ($ok) => !$ok))];
}

/**
 * Prévia ao vivo do perfil. O HTML reaproveita as classes do cartão da busca e da página do perfil;
 * o script assets/preview.js preenche os textos conforme a pessoa digita (só textContent, nunca HTML).
 */
function gsc_preview_panel(int $id): void {
    $existing_gallery = [];
    if ($id) {
        foreach (gsc_profile($id)['gallery'] as $attachment) {
            $url = wp_get_attachment_image_url((int) $attachment, 'medium');
            if ($url) {
                $existing_gallery[] = ['id' => (int) $attachment, 'url' => $url];
            }
        }
    }
    $data = [
        'days' => gsc_weekdays(),
        'cover' => $id && has_post_thumbnail($id) ? (string) get_the_post_thumbnail_url($id, 'large') : '',
        'gallery' => $existing_gallery,
    ];
    ?>
    <aside class="gsc-preview" id="gsc-previa" aria-labelledby="gsc-previa-title" data-gsc-preview="<?php echo esc_attr(wp_json_encode($data)); ?>">
        <h3 id="gsc-previa-title">Prévia do seu perfil</h3>
        <p class="gsc-help">Veja como o negócio aparece enquanto você preenche. O perfil só entra no site depois da revisão.</p>

        <div class="gsc-preview__meter">
            <label for="gsc-previa-progress" class="gsc-preview__meter-label">Perfil <span data-preview="percent">0</span>% completo</label>
            <progress id="gsc-previa-progress" max="100" value="0" data-preview="progress"></progress>
            <p class="gsc-help" data-preview="missing"></p>
        </div>

        <h4>Na busca</h4>
        <article class="gsc-card gsc-listing gsc-preview__card" aria-hidden="true">
            <span class="gsc-card__cover"><img alt="" data-preview="card-image" hidden><span data-preview="card-placeholder">⌖</span></span>
            <div class="gsc-card__body">
                <p class="gsc-kicker" data-preview="card-kicker">Negócio local</p>
                <h3 data-preview="card-title">Nome do seu negócio</h3>
                <p data-preview="card-district"></p>
            </div>
        </article>

        <h4>Na página do perfil</h4>
        <div class="gsc-preview__profile">
            <p class="gsc-kicker" data-preview="kicker">Categoria</p>
            <p class="gsc-preview__title" data-preview="title">Nome do seu negócio</p>
            <p data-preview="location"></p>
            <img class="gsc-entry-cover" alt="" data-preview="cover" hidden>
            <p data-preview="description"></p>
            <div data-preview="services-box" hidden><strong>Serviços</strong><p data-preview="services"></p></div>
            <div class="gsc-gallery" data-preview="gallery" hidden></div>
            <div class="gsc-panel gsc-preview__info">
                <strong>Informações do negócio</strong>
                <p data-preview="address-box" hidden><strong>Endereço</strong><br><span data-preview="address"></span></p>
                <p data-preview="area-box" hidden><strong>Área de atendimento</strong><br><span data-preview="area"></span></p>
                <div class="gsc-profile-hours" data-preview="hours-box" hidden><strong>Horários de funcionamento</strong><dl data-preview="hours"></dl></div>
                <p data-preview="hours-text-box" hidden><strong>Horário</strong><br><span data-preview="hours-text"></span></p>
                <div class="gsc-actions gsc-contact-links" data-preview="contacts"></div>
                <p data-preview="no-contact">Este perfil ainda não disponibilizou um canal de contato.</p>
            </div>
        </div>
    </aside>
    <?php
}

function gsc_listing_form(int $id = 0): void {
    $item = $id ? get_post($id) : null;
    $category = $id ? wp_get_object_terms($id, GSC_CATEGORY, ['fields' => 'ids']) : [];
    $old = gsc_form_old($id);
    $title_value = $old ? trim(sanitize_text_field(gsc_input($old, 'title'))) : ($item->post_title ?? '');
    $description_value = $old ? sanitize_textarea_field(gsc_input($old, 'description')) : ($item->post_content ?? '');
    $category_value = $old ? absint(gsc_input($old, 'category')) : (is_array($category) ? ($category[0] ?? 0) : 0);
    ?>
    <section class="gsc-panel" id="cadastrar-negocio">
        <h2><?php echo $id ? 'Editar perfil' : 'Cadastrar negócio'; ?></h2>
        <p><?php echo $id && $item->post_status === 'publish' ? 'As alterações voltam para revisão. O perfil sai da busca temporariamente após o envio.' : 'Comece com o nome e a categoria. Você pode complementar o perfil antes de enviar.'; ?></p>
        <p class="gsc-preview-jump"><a href="#gsc-previa">Ver a prévia do perfil</a></p>
        <div class="gsc-editor">
        <form class="gsc-form" action="<?php echo esc_url(gsc_form_action_url('submit_profile')); ?>" method="post" enctype="multipart/form-data">
            <input type="hidden" name="listing" value="<?php echo esc_attr($id); ?>">
            <?php wp_nonce_field('gsc_submit_profile_' . $id); ?>
            <p class="gsc-help">Campos marcados com * são obrigatórios. Fotos precisam ser escolhidas de novo se houver erro no envio.</p>
            <label>Nome do negócio ou serviço * <input name="title" required maxlength="100" value="<?php echo esc_attr($title_value); ?>"></label>
            <label>Categoria * <select name="category" required>
                <option value="">Selecione</option>
                <?php foreach (gsc_terms(GSC_CATEGORY) as $term) : ?>
                    <option value="<?php echo esc_attr($term->term_id); ?>" data-slug="<?php echo esc_attr($term->slug); ?>" <?php selected((int) $term->term_id, (int) $category_value); ?>><?php echo esc_html($term->name); ?></option>
                <?php endforeach; ?>
            </select></label>
            <?php gsc_location_form($id); ?>
            <label>Descrição pública <textarea name="description" maxlength="2500" rows="4"><?php echo esc_textarea($description_value); ?></textarea></label>
            <?php gsc_profile_form_fields($id); ?>
            <button class="gsc-button" type="submit">Enviar para revisão</button>
        </form>
        <?php gsc_preview_panel($id); ?>
        </div>
    </section>
    <?php
}

add_shortcode('gsc_dashboard', static function (): string {
    if (!is_user_logged_in() || !current_user_can('gsc_submit_business')) {
        return '<p>Acesso ao painel restrito aos anunciantes do Guia.</p>';
    }
    $user = wp_get_current_user();
    $items = get_posts([
        'post_type' => GSC_BUSINESS, 'author' => $user->ID, 'numberposts' => 100,
        'post_status' => ['draft', 'pending', 'publish', 'gsc_returned', 'gsc_suspended'],
    ]);
    $id = absint(gsc_input($_GET, 'editar'));
    ob_start();
    gsc_request_notice([
        'nome' => 'Informe o nome do negócio (até 100 caracteres).',
        'categoria' => 'Escolha uma categoria para o negócio.',
        'descricao' => 'A descrição passou de 2.500 caracteres. Encurte o texto.',
        'cnpj' => 'O CNPJ informado não parece válido. Confira os 14 caracteres ou deixe o campo em branco.',
        'dados' => 'Confira os campos do perfil. O que você digitou foi mantido abaixo.',
        'endereco' => 'Confira o CEP, a rua e o número do endereço. Se o local não tem número, use s/n.',
        'cep-fora' => 'Use um CEP do município de São Carlos, SP, ou selecione área de atendimento.',
        'duplicado' => 'Já existe um negócio com esse nome na sua conta.',
        'midia' => 'Confira o formato, tamanho e quantidade das imagens.',
        'enviado' => 'Perfil enviado para revisão. Acompanhe o status neste painel.',
        'limite' => 'Você atingiu o limite de perfis do seu plano.',
        'acesso' => 'Este perfil não está disponível para edição.',
        'ocupado' => 'Um envio já está em andamento. Aguarde e tente novamente.',
        'conta' => 'Conta atualizada.',
        'google_vinculado' => 'Pronto, sua conta agora entra com o Google. Por segurança, a senha antiga foi desativada. Se quiser voltar a entrar com senha, use “Esqueci minha senha” na tela de entrada.',
        'google' => 'Não foi possível vincular o Google. Use o mesmo e-mail da sua conta de anunciante.',
    ], ['nome', 'categoria', 'descricao', 'cnpj', 'dados', 'endereco', 'cep-fora', 'duplicado', 'midia', 'limite', 'acesso', 'ocupado', 'google']);
    ?>
    <h2>Seus negócios</h2>
    <?php if (!$items) : ?><p>Cadastre seu primeiro negócio e envie o perfil para revisão.</p><?php endif; ?>
    <div class="gsc-dashboard-list">
        <?php foreach ($items as $item) :
            $reason = get_post_meta($item->ID, '_gsc_review_reason', true);
            $state = match ($item->post_status) {
                'publish' => 'Publicado', 'pending' => 'Em revisão', 'gsc_returned' => 'Ajustes solicitados', 'gsc_suspended' => 'Suspenso', default => 'Incompleto',
            };
            ?>
            <article class="gsc-panel">
                <h3><?php echo esc_html($item->post_title); ?></h3>
                <?php
                $subscription = gsc_subscriptions_available() ? gsc_subscription_read($item->ID) : null;
                $subscription_until = $subscription && (int) $subscription->owner_id === (int) $item->post_author
                    ? (int) $subscription->benefit_until : 0;
                $plan_label = $subscription_until > time() && isset(GSC_SUBSCRIPTION_TIERS[$subscription->tier])
                    ? GSC_SUBSCRIPTION_TIERS[$subscription->tier]['label'] . ' até ' . wp_date('d/m/Y', $subscription_until)
                    : (gsc_is_premium($item->ID) ? 'Premium até ' . wp_date('d/m/Y', gsc_plan_until($item->ID)) : 'Plano gratuito');
                ?>
                <p><?php echo esc_html($state . ' · ' . $plan_label); ?></p>
                <?php if ($reason && in_array($item->post_status, ['gsc_returned', 'gsc_suspended'], true)) : ?><p><?php echo esc_html($reason); ?></p><?php endif; ?>
                <?php $completeness = gsc_profile_completeness($item->ID); ?>
                <div class="gsc-completeness">
                    <label for="gsc-comp-<?php echo esc_attr($item->ID); ?>">Perfil <?php echo esc_html((string) $completeness['percent']); ?>% completo</label>
                    <progress id="gsc-comp-<?php echo esc_attr($item->ID); ?>" max="100" value="<?php echo esc_attr((string) $completeness['percent']); ?>"></progress>
                    <?php if ($completeness['missing'] && $item->post_status !== 'gsc_suspended') : ?>
                        <div class="gsc-profile-pending">
                            <p><strong>Para completar seu perfil, falta:</strong></p>
                            <ul><?php foreach ($completeness['missing'] as $missing) :
                                $targets = ['nome' => 'title', 'categoria' => 'category', 'descrição' => 'description', 'foto de capa' => 'gsc_cover', 'contato visível' => 'whatsapp', 'horários' => 'hours', 'endereço ou área de atendimento' => 'area', 'serviços' => 'services']; ?>
                                <li><a href="<?php echo esc_url(gsc_route('painel', ['editar' => $item->ID]) . '#gsc-field-' . $targets[$missing]); ?>"><?php echo esc_html(ucfirst($missing)); ?></a></li>
                            <?php endforeach; ?></ul>
                            <?php if (in_array('contato visível', $completeness['missing'], true)) : ?><p>Preencha um contato e marque a opção “Exibir” para mostrá-lo no perfil.</p><?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="gsc-actions">
                    <?php if ($item->post_status !== 'gsc_suspended') : ?>
                        <a href="<?php echo esc_url(gsc_route('painel', ['editar' => $item->ID])); ?>">Editar perfil</a>
                    <?php endif; ?>
                    <?php if ($item->post_status === 'publish') : ?>
                        <a href="<?php echo esc_url(get_permalink($item)); ?>">Ver perfil</a>
                        <a href="<?php echo esc_url(gsc_route('checkout', ['negocio' => $item->ID])); ?>">Gerenciar plano</a>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
    $can_add = current_user_can('moderate_gsc_directory') || count($items) < gsc_listing_limit($user->ID);
    if ($id) {
        if (gsc_owns($id) && in_array(get_post_status($id), ['draft', 'pending', 'publish', 'gsc_returned'], true)) {
            gsc_listing_form($id);
        }
    } elseif (!$can_add) {
        echo '<p class="gsc-notice">Você atingiu o limite de ' . esc_html((string) count($items)) . ' perfil(is) do seu plano. Para cadastrar outro negócio, <a href="' . esc_url(gsc_route('planos')) . '">conheça os planos</a>.</p>';
    } elseif (!$items || isset($_GET['novo'])) {
        gsc_listing_form(0);
    } else {
        // Quem já tem negócio cadastrado vê um botão, em vez de um formulário vazio no fim da página.
        echo '<p class="gsc-add-business"><a class="gsc-button" href="' . esc_url(gsc_route('painel', ['novo' => 1]) . '#cadastrar-negocio') . '">+ Adicionar outro negócio</a></p>';
    }
    ?>
    <section class="gsc-panel">
        <h2>Sua conta</h2>
        <p><?php echo esc_html($user->user_email); ?></p>
        <form class="gsc-form" action="<?php echo esc_url(gsc_form_action_url('update_account')); ?>" method="post">
            <?php wp_nonce_field('gsc_update_account'); ?>
            <label>Seu nome <input name="name" required maxlength="100" value="<?php echo esc_attr($user->display_name); ?>"></label>
            <button class="gsc-button gsc-button--outline" type="submit">Salvar nome</button>
        </form>
        <div class="gsc-actions">
            <?php if (gsc_google_configured() && gsc_google_advertiser(get_current_user_id())) : ?><a href="<?php echo esc_url(gsc_google_url(gsc_route('painel'), true)); ?>">Vincular conta Google</a><?php endif; ?>
            <a href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">Sair</a>
        </div>
    </section>
    <?php
    return ob_get_clean();
});

add_action('add_meta_boxes_' . GSC_BUSINESS, static function (): void {
    remove_meta_box(GSC_DISTRICT . 'div', GSC_BUSINESS, 'side');
    add_meta_box('gsc-profile', 'Dados do negócio', 'gsc_admin_profile', GSC_BUSINESS, 'normal');
    add_meta_box('gsc-review', 'Revisão e titularidade', 'gsc_review_box', GSC_BUSINESS, 'normal');
});

function gsc_admin_profile(WP_Post $post): void {
    if (!current_user_can('moderate_gsc_directory')) {
        return;
    }
    wp_nonce_field('gsc_admin_profile_' . $post->ID, 'gsc_profile_nonce');
    gsc_location_form($post->ID);
    gsc_profile_form_fields($post->ID, true);
    $point = gsc_point(get_post_meta($post->ID, '_gsc_point', true));
    ?>
    <p><label>Latitude <input name="gsc_lat" value="<?php echo esc_attr($point['lat'] ?? ''); ?>"></label>
       <label>Longitude <input name="gsc_lng" value="<?php echo esc_attr($point['lng'] ?? ''); ?>"></label></p>
    <p>Revise o endereço e salve antes de usar a geocodificação. As coordenadas só aparecem com autorização para endereço e mapa.</p>
    <?php
}

add_action('save_post_' . GSC_BUSINESS, static function (int $id): void {
    if (wp_is_post_revision($id) || !current_user_can('moderate_gsc_directory') || !current_user_can('edit_post', $id)
        || !wp_verify_nonce(gsc_input($_POST, 'gsc_profile_nonce'), 'gsc_admin_profile_' . $id)) {
        return;
    }
    $previous = gsc_profile($id);
    $location = gsc_address_details($_POST, $previous);
    if (is_wp_error($location)) {
        set_transient('gsc_location_error_' . get_current_user_id(), 1, MINUTE_IN_SECONDS);
        return;
    }
    $next = array_replace(gsc_sanitize_profile($_POST, $previous), $location);
    $next['services'] = gsc_services_from_form($_POST, sanitize_title(gsc_input($_POST, 'service_category')));
    $old_point = gsc_point(get_post_meta($id, '_gsc_point', true));
    $point = gsc_point(['lat' => gsc_input($_POST, 'gsc_lat'), 'lng' => gsc_input($_POST, 'gsc_lng')]);
    gsc_save_profile($id, $next, $previous);
    gsc_save_weekly_hours_from_form($id, $_POST);
    gsc_assign_district($id, $next, true);
    if ($next['address'] && ($next['address'] === $previous['address'] || $point !== $old_point)) {
        if ($point) {
            update_post_meta($id, '_gsc_point', $point);
        } else {
            delete_post_meta($id, '_gsc_point');
        }
    }
    gsc_invalidate_map();
    gsc_audit($id, 'admin_edit');
});

function gsc_review_box(WP_Post $item): void {
    if (!current_user_can('moderate_gsc_directory') || $item->post_status === 'auto-draft') {
        return;
    }
    $own = get_user_by('id', (int) $item->post_author);
    ?>
    <p>Proprietário atual: <?php echo esc_html($own ? $own->display_name . ' (ID ' . $own->ID . ')' : 'sem responsável'); ?>.</p>
    <?php if ($own) : ?>
        <p>E-mail do anunciante: <?php echo esc_html(is_email($own->user_email) ? $own->user_email : 'E-mail válido não cadastrado'); ?></p>
    <?php endif; ?>
    <?php if (get_post_meta($item->ID, '_gsc_verified', true)) : ?><p>Titularidade verificada.</p><?php endif; ?>
    <p>As ações abaixo usam o último conteúdo salvo.</p>
    <p><label>Motivo da decisão ou referência da validação <input form="gsc-review-action" class="large-text" name="gsc_reason" maxlength="300"></label></p>
    <p><?php foreach (['approve' => 'Aprovar e publicar', 'return' => 'Devolver', 'suspend' => 'Suspender', 'geocode' => 'Geocodificar endereço salvo'] as $action => $label) : ?>
        <button class="button" type="submit" form="gsc-review-action" name="gsc_review_action" value="<?php echo esc_attr($action); ?>"><?php echo esc_html($label); ?></button>
    <?php endforeach; ?></p>
    <?php if (current_user_can('manage_options')) : ?>
        <p><label>ID do novo responsável <input form="gsc-review-action" type="number" min="1" name="gsc_new_owner"></label>
        <button class="button" type="submit" form="gsc-review-action" name="gsc_review_action" value="transfer">Validar e transferir</button></p>
        <p class="description">Confirme a identidade e a autorização antes de transferir. Registre a referência da verificação no motivo.</p>
    <?php endif; ?>
    <h4>Histórico de decisões</h4>
    <ul><?php foreach (array_slice(array_reverse(get_post_meta($item->ID, '_gsc_audit', false)), 0, 15) as $log) : ?>
        <li><?php echo esc_html($log['at'] . ' · ' . $log['action'] . ' · usuário ' . $log['actor'] . ($log['detail'] ? ' · ' . $log['detail'] : '')); ?></li>
    <?php endforeach; ?></ul>
    <?php
}

add_action('admin_footer', static function (): void {
    $id = absint(gsc_input($_GET, 'post'));
    if (!$id || get_post_type($id) !== GSC_BUSINESS || !current_user_can('edit_post', $id)) {
        return;
    }
    ?>
    <form id="gsc-review-action" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="gsc_review">
        <input type="hidden" name="post_ID" value="<?php echo esc_attr($id); ?>">
        <?php wp_nonce_field('gsc_review_' . $id, 'gsc_review_nonce'); ?>
    </form>
    <?php
});

function gsc_moderate(int $id, string $action, string $reason): bool {
    if ($action === 'geocode') {
        return gsc_geocode($id);
    }
    if ($action === 'transfer') {
        $to = absint(gsc_input($_POST, 'gsc_new_owner'));
        $person = get_user_by('id', $to);
        if (!current_user_can('manage_options') || !$person || !in_array(GSC_ADVERTISER, $person->roles, true) || !$reason || gsc_owns($id, $to)) {
            return false;
        }
        $from = (int) get_post_field('post_author', $id);
        $result = wp_update_post(['ID' => $id, 'post_author' => $to], true);
        if (is_wp_error($result) || !$result) {
            return false;
        }
        update_post_meta($id, '_gsc_verified', gmdate('c'));
        gsc_audit($id, 'transfer', "Responsável {$from} → {$to}. {$reason}");
        return true;
    }
    $status = match ($action) {
        'approve' => 'publish', 'return' => 'gsc_returned', 'suspend' => 'gsc_suspended', default => '',
    };
    if (!$status || ($action !== 'approve' && $reason === '') || ($action === 'approve' && !has_term('', GSC_CATEGORY, $id))) {
        return false;
    }
    if (get_post_status($id) === $status) {
        return true;
    }
    $result = wp_update_post(['ID' => $id, 'post_status' => $status], true);
    if (is_wp_error($result) || !$result) {
        return false;
    }
    update_post_meta($id, '_gsc_review_reason', $reason);
    gsc_audit($id, $action, $reason);
    $person = get_user_by('id', (int) get_post_field('post_author', $id));
    if ($person && $action !== 'approve') {
        $subject = $action === 'return' ? 'Seu perfil precisa de ajustes' : 'Seu perfil foi suspenso';
        gsc_transactional($person->user_email, $subject, $reason . "\n\n" . gsc_route('painel'));
    }
    return true;
}

add_action('admin_post_gsc_review', static function (): void {
    $id = absint(gsc_input($_POST, 'post_ID'));
    check_admin_referer('gsc_review_' . $id, 'gsc_review_nonce');
    if (get_post_type($id) !== GSC_BUSINESS || !current_user_can('moderate_gsc_directory') || !current_user_can('edit_post', $id)) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $action = sanitize_key(gsc_input($_POST, 'gsc_review_action'));
    $reason = trim(sanitize_textarea_field(gsc_input($_POST, 'gsc_reason')));
    $result = gsc_payment_lock($id, static fn (): bool => gsc_moderate($id, $action, $reason));
    gsc_redirect(add_query_arg('gsc_review_result', $result === true ? 'ok' : 'erro', get_edit_post_link($id, 'raw')));
});

add_action('admin_notices', static function (): void {
    $location_key = 'gsc_location_error_' . get_current_user_id();
    if (get_transient($location_key)) {
        delete_transient($location_key);
        echo '<div class="notice notice-warning"><p>A localização anterior foi preservada. Confira a rua, o número e o CEP de São Carlos.</p></div>';
    }
    $result = gsc_input($_GET, 'gsc_review_result');
    if (in_array($result, ['ok', 'erro'], true)) {
        printf('<div class="notice notice-%s"><p>%s</p></div>', $result === 'ok' ? 'success' : 'warning',
            $result === 'ok' ? 'Decisão registrada.' : 'A ação não foi aplicada. Confira o status, a categoria, as permissões e os dados obrigatórios.');
    }
});

add_action('transition_post_status', static function (string $new, string $old, WP_Post $post): void {
    if ($post->post_type !== GSC_BUSINESS || $new === $old) {
        return;
    }
    gsc_invalidate_map();
    if ($new === 'publish') {
        gsc_metric('anuncio_publicado');
        gsc_audit($post->ID, 'published');
        $person = get_user_by('id', (int) $post->post_author);
        if ($person && in_array(GSC_ADVERTISER, $person->roles, true)) {
            gsc_transactional($person->user_email, 'Seu negócio foi publicado no Guia', 'Veja o perfil em ' . get_permalink($post));
        }
    }
}, 10, 3);
