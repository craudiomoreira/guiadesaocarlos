<?php

defined('ABSPATH') || exit;

add_action('add_meta_boxes_' . GSC_PREMIUM_SLIDE, static function (): void {
    add_meta_box('gsc-premium-settings', 'Conteúdo e período', 'gsc_premium_metabox', GSC_PREMIUM_SLIDE, 'normal', 'high');
});

function gsc_premium_metabox(WP_Post $post): void {
    $campaign = gsc_premium_campaign($post->ID);
    $businesses = get_posts(['post_type' => 'gsc_negocio', 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC']);
    wp_nonce_field('gsc_premium_fields_' . $post->ID, 'gsc_premium_nonce');
    ?>
    <div class="gsc-premium-edit">
        <label>Negócio no Guia
            <select name="gsc_premium[business]">
                <option value="0">Selecione um negócio publicado</option>
                <?php foreach ($businesses as $business) : ?>
                <option value="<?php echo esc_attr($business->ID); ?>" <?php selected($campaign['business'], $business->ID); ?>><?php echo esc_html($business->post_title); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Título no banner
            <input name="gsc_premium[headline]" value="<?php echo esc_attr($campaign['headline']); ?>" maxlength="100">
        </label>
        <label>Convite
            <textarea name="gsc_premium[invitation]" rows="3" maxlength="260"><?php echo esc_textarea($campaign['invitation']); ?></textarea>
        </label>
        <label>Texto do botão
            <input name="gsc_premium[cta]" value="<?php echo esc_attr($campaign['cta']); ?>" maxlength="40">
        </label>
        <div class="gsc-premium-edit__dates">
            <label>Primeiro dia no ar
                <input name="gsc_premium[start]" type="date" value="<?php echo esc_attr($campaign['start']); ?>">
            </label>
            <label>Último dia no ar
                <input name="gsc_premium[last_day]" type="date" value="<?php echo esc_attr($campaign['last_day']); ?>">
            </label>
            <div>
                <button class="button" type="button" data-gsc-months="1">1 mês</button>
                <button class="button" type="button" data-gsc-months="2">2 meses</button>
                <button class="button" type="button" data-gsc-months="3">3 meses</button>
            </div>
        </div>
        <p class="description">O banner publicado aparece a partir do primeiro dia e sai do ar à meia-noite após o último dia, no horário de São Carlos.</p>
        <label>Posição vertical da foto (%)
            <input name="gsc_premium[position]" type="number" min="0" max="100" value="<?php echo esc_attr($campaign['position']); ?>">
        </label>
        <p class="description">Use a caixa Foto do banner para escolher a imagem principal. A posição 0% mostra o topo da foto, 50% mostra o centro e 100% mostra a base.</p>
        <label>Aproximação da foto (%)
            <input name="gsc_premium[zoom]" type="number" min="100" max="150" value="<?php echo esc_attr($campaign['zoom']); ?>">
        </label>
        <div class="gsc-premium-edit__logo">
            <input name="gsc_premium[logo]" type="hidden" value="<?php echo esc_attr($campaign['logo']); ?>">
            <button class="button" type="button" data-gsc-logo-select>Selecionar logo (opcional)</button>
            <button class="button" type="button" data-gsc-logo-clear <?php echo $campaign['logo'] ? '' : 'hidden'; ?>>Remover logo</button>
            <div data-gsc-logo-preview><?php echo wp_get_attachment_image((int) $campaign['logo'], 'thumbnail', false, ['alt' => 'Logo selecionado']); ?></div>
        </div>
    </div>
    <?php
}

add_action('save_post_' . GSC_PREMIUM_SLIDE, static function (int $id): void {
    if (!current_user_can('manage_options') || wp_is_post_revision($id) || wp_is_post_autosave($id)
        || !isset($_POST['gsc_premium_nonce']) || !is_string($_POST['gsc_premium_nonce'])
        || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gsc_premium_nonce'])), 'gsc_premium_fields_' . $id)
        || !is_array($_POST['gsc_premium'] ?? null)) {
        return;
    }
    $raw = wp_unslash($_POST['gsc_premium']);
    $field = static fn (string $key): string => is_string($raw[$key] ?? null) ? sanitize_text_field($raw[$key]) : '';
    $logo = (int) $field('logo');
    update_post_meta($id, '_gsc_premium_campaign', wp_slash([
        'business' => gsc_premium_business((int) $field('business'))?->ID ?? 0,
        'headline' => mb_substr($field('headline'), 0, 100),
        'invitation' => mb_substr($field('invitation'), 0, 260),
        'cta' => mb_substr($field('cta'), 0, 40),
        'start' => $field('start'), 'last_day' => $field('last_day'),
        'logo' => $logo > 0 && wp_attachment_is_image($logo) ? $logo : 0,
        'position' => min(100, max(0, (int) $field('position'))),
        'zoom' => min(150, max(100, (int) $field('zoom'))),
    ]));
});

function gsc_premium_status(WP_Post $post): string {
    if ($post->post_status !== 'publish') {
        return 'Rascunho';
    }
    $campaign = gsc_premium_campaign($post->ID);
    $period = gsc_premium_period($campaign);
    if ($post->post_password !== '' || !$period || !gsc_premium_business((int) $campaign['business']) || !wp_attachment_is_image(get_post_thumbnail_id($post))
        || !$campaign['headline'] || !$campaign['invitation'] || !$campaign['cta']) {
        return 'Incompleto';
    }
    $now = time();
    return $now < $period[0] ? 'Agendado' : ($now < $period[1] ? 'No ar' : 'Encerrado');
}

function gsc_premium_dates_label(array $campaign): string {
    if (!gsc_premium_period($campaign)) {
        return 'Período pendente';
    }
    return gsc_premium_date($campaign['start'])->format('d/m/Y') . ' a ' . gsc_premium_date($campaign['last_day'])->format('d/m/Y');
}

add_filter('manage_' . GSC_PREMIUM_SLIDE . '_posts_columns', static function (array $columns): array {
    $columns['gsc_campaign_status'] = 'Exibição';
    $columns['gsc_campaign_dates'] = 'Período';
    return $columns;
});
add_action('manage_' . GSC_PREMIUM_SLIDE . '_posts_custom_column', static function (string $column, int $id): void {
    if ($column === 'gsc_campaign_status') {
        echo esc_html(gsc_premium_status(get_post($id)));
    } elseif ($column === 'gsc_campaign_dates') {
        echo esc_html(gsc_premium_dates_label(gsc_premium_campaign($id)));
    }
}, 10, 2);

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_PREMIUM_SLIDE, 'Ordem dos banners', 'Ordenar banners', 'manage_options', 'gsc-premium-order', 'gsc_premium_order_screen');
});

function gsc_premium_order_screen(): void {
    $posts = gsc_premium_list(['publish', 'draft', 'pending', 'private', 'future']);
    ?>
    <div class="wrap">
        <h1>Ordem dos banners</h1>
        <?php if (isset($_GET['gsc_saved'])) : ?><div class="notice notice-success is-dismissible"><p>Ordem salva.</p></div><?php endif; ?>
        <?php if (!$posts) : ?><p>Cadastre um banner para definir a ordem de exibição.</p><?php else : ?>
        <p>Arraste pelas alças ou use as setas. Salve para publicar a nova ordem.</p>
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" data-gsc-premium-order>
            <input type="hidden" name="action" value="gsc_premium_order">
            <?php wp_nonce_field('gsc_premium_order'); ?>
            <ol class="gsc-premium-order">
                <?php foreach ($posts as $post) : ?>
                <li>
                    <input type="hidden" name="order[]" value="<?php echo esc_attr($post->ID); ?>">
                    <span class="gsc-premium-order__handle dashicons dashicons-menu" data-gsc-drag aria-hidden="true"></span>
                    <div><a href="<?php echo esc_url(get_edit_post_link($post->ID)); ?>"><?php echo esc_html($post->post_title ?: '(Sem título)'); ?></a>
                    <span><?php echo esc_html(gsc_premium_status($post) . ' · ' . gsc_premium_dates_label(gsc_premium_campaign($post->ID))); ?></span></div>
                    <div class="gsc-premium-order__buttons">
                        <button class="button" type="button" data-gsc-move="-1" aria-label="Subir <?php echo esc_attr($post->post_title); ?>">↑</button>
                        <button class="button" type="button" data-gsc-move="1" aria-label="Descer <?php echo esc_attr($post->post_title); ?>">↓</button>
                    </div>
                </li>
                <?php endforeach; ?>
            </ol>
            <p class="screen-reader-text" aria-live="polite" data-gsc-order-announcement></p>
            <?php submit_button('Salvar ordem'); ?>
        </form>
        <?php endif; ?>
    </div>
    <?php
}

add_action('admin_post_gsc_premium_order', static function (): void {
    if (!current_user_can('manage_options')) {
        wp_die('Apenas administradores podem alterar a ordem dos banners.', '', ['response' => 403]);
    }
    check_admin_referer('gsc_premium_order');
    $allowed = wp_list_pluck(gsc_premium_list(['publish', 'draft', 'pending', 'private', 'future']), 'ID');
    $sent = is_array($_POST['order'] ?? null) ? array_map('absint', array_filter($_POST['order'], 'is_scalar')) : [];
    $ordered = array_values(array_unique(array_intersect($sent, $allowed)));
    update_option('gsc_premium_order', array_merge($ordered, array_values(array_diff($allowed, $ordered))), false);
    wp_safe_redirect(add_query_arg(['post_type' => GSC_PREMIUM_SLIDE, 'page' => 'gsc-premium-order', 'gsc_saved' => 1], admin_url('edit.php')));
    exit;
});

add_action('admin_enqueue_scripts', static function (): void {
    $screen = get_current_screen();
    $order_screen = ($_GET['page'] ?? '') === 'gsc-premium-order';
    if (!$screen || (!$order_screen && $screen->post_type !== GSC_PREMIUM_SLIDE) || !current_user_can('manage_options')) {
        return;
    }
    if ($screen->base === 'post') {
        wp_enqueue_media();
    }
    wp_enqueue_style('gsc-premium-admin', plugins_url('assets/admin.css', __FILE__), [], GSC_PREMIUM_VERSION);
    wp_enqueue_script('gsc-premium-admin', plugins_url('assets/admin.js', __FILE__), [], GSC_PREMIUM_VERSION, true);
});
