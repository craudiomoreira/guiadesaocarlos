<?php
/**
 * Plugin Name: Guia de São Carlos – Agenda
 * Description: Agenda editorial local, curadoria de fim de semana e rascunhos de divulgação.
 * Version: 1.0.5
 * Requires at least: 6.6
 * Requires PHP: 8.1
 * Requires Plugins: guia-sc
 * Text Domain: guia-sc
 */

defined('ABSPATH') || exit;

const GSC_EVENT = 'gsc_evento';
const GSC_EVENT_CATEGORY = 'gsc_evento_cat';
require_once __DIR__ . '/sources.php';
require_once __DIR__ . '/importer.php';
require_once __DIR__ . '/sympla.php';
require_once __DIR__ . '/bulk-actions.php';

register_deactivation_hook(__FILE__, static function (): void {
    wp_clear_scheduled_hook('gsc_event_import_cron');
});

add_filter('use_block_editor_for_post_type', static function (bool $use, string $type): bool {
    return $type === GSC_EVENT ? false : $use;
}, 10, 2);

function gsc_register_agenda(): void {
    register_post_type(GSC_EVENT, [
        'labels' => ['name' => 'Agenda do Guia', 'singular_name' => 'Evento', 'add_new_item' => 'Cadastrar evento'],
        'public' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-calendar-alt',
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'revisions'],
        'capability_type' => 'post', 'map_meta_cap' => true,
        'rewrite' => ['slug' => 'evento', 'with_front' => false],
    ]);
    register_taxonomy(GSC_EVENT_CATEGORY, GSC_EVENT, [
        'labels' => ['name' => 'Categorias de eventos', 'singular_name' => 'Categoria de evento'],
        'public' => true, 'hierarchical' => true, 'show_in_rest' => true, 'show_admin_column' => true,
        'rewrite' => ['slug' => 'tipo-de-evento', 'with_front' => false],
    ]);
}
add_action('init', 'gsc_register_agenda');

register_activation_hook(__FILE__, static function (): void {
    gsc_register_agenda();
    if (function_exists('gsc_seed_pages')) {
        gsc_seed_pages([
            'agenda' => ['Agenda de São Carlos', '[gsc_agenda]'],
            'fim-de-semana' => ['O que fazer no fim de semana', '[gsc_agenda weekend="yes"]'],
        ]);
    }
    foreach (['Cultura', 'Música', 'Esporte', 'Família', 'Ciência e educação', 'Feiras e gastronomia'] as $name) {
        if (!term_exists($name, GSC_EVENT_CATEGORY)) {
            wp_insert_term($name, GSC_EVENT_CATEGORY);
        }
    }
    flush_rewrite_rules(false);
});

function gsc_event_zone(): DateTimeZone {
    return new DateTimeZone('America/Sao_Paulo');
}

function gsc_event_parse_date(string $value): int {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, gsc_event_zone());
    return $date && $date->format('Y-m-d\TH:i') === $value ? $date->getTimestamp() : 0;
}

function gsc_event_fields(int $id): array {
    $event = wp_parse_args((array) get_post_meta($id, '_gsc_event', true), [
        'start' => 0, 'end' => 0, 'place' => '', 'organizer' => '', 'source' => '', 'link' => '',
        'state' => 'scheduled', 'weekend' => false, 'note' => '',
    ]);
    $event['note'] = gsc_sympla_public_note((string) $event['note']);
    return $event;
}

add_action('add_meta_boxes_' . GSC_EVENT, static function (): void {
    add_meta_box('gsc-event-details', 'Informações para publicação', 'gsc_event_box', GSC_EVENT, 'normal');
});

function gsc_event_box(WP_Post $post): void {
    $event = gsc_event_fields($post->ID);
    $candidate = get_post_meta($post->ID, '_gsc_feed_candidate', true);
    wp_nonce_field('gsc_event_' . $post->ID, 'gsc_event_nonce');
    ?>
    <p>Use o horário de São Carlos. Anexe uma imagem destacada autorizada e confira a data na fonte oficial antes de publicar.</p>
    <?php if (is_array($candidate)) : ?>
        <div class="notice notice-warning inline"><p><strong>Atualização para revisar na fonte.</strong>
            <?php echo esc_html($candidate['title'] . ' · ' . gsc_event_date($candidate['event']) . ' · ' . $candidate['event']['place']); ?>
            <a href="<?php echo esc_url($candidate['event']['source']); ?>">Conferir com o organizador</a></p>
            <p><label><input type="checkbox" name="gsc_feed_reviewed"> Marcar revisão desta atualização ao salvar</label></p>
        </div>
    <?php endif; ?>
    <?php foreach (['start' => 'Início', 'end' => 'Término (opcional)'] as $key => $label) : ?>
        <p><label><?php echo esc_html($label); ?> <input type="datetime-local" name="<?php echo esc_attr('gsc_evt_' . $key); ?>" value="<?php echo esc_attr($event[$key] ? wp_date('Y-m-d\TH:i', $event[$key], gsc_event_zone()) : ''); ?>"></label></p>
    <?php endforeach; ?>
    <?php foreach (['place' => 'Local', 'organizer' => 'Organizador', 'source' => 'URL da fonte oficial', 'link' => 'Link oficial ou inscrição'] as $key => $label) : ?>
        <p><label><?php echo esc_html($label); ?> <input class="regular-text" type="<?php echo in_array($key, ['source', 'link'], true) ? 'url' : 'text'; ?>" name="<?php echo esc_attr('gsc_evt_' . $key); ?>" value="<?php echo esc_attr($event[$key]); ?>"></label></p>
    <?php endforeach; ?>
    <p><label>Situação <select name="gsc_evt_state">
    <?php foreach (['scheduled' => 'Confirmado', 'changed' => 'Alterado', 'canceled' => 'Cancelado'] as $key => $label) : ?>
        <option value="<?php echo esc_attr($key); ?>" <?php selected($event['state'], $key); ?>><?php echo esc_html($label); ?></option>
    <?php endforeach; ?></select></label></p>
    <p><label>Observação pública <input class="regular-text" name="gsc_evt_note" maxlength="250" value="<?php echo esc_attr($event['note']); ?>"></label></p>
    <p><label><input type="checkbox" name="gsc_evt_weekend" <?php checked($event['weekend']); ?>> Incluir na curadoria de fim de semana</label></p>
    <?php if ($post->post_status === 'publish') : ?>
        <h4>Texto para divulgação</h4>
        <?php foreach (['parceiros' => 'Parceiros', 'whatsapp' => 'WhatsApp', 'redes' => 'Redes sociais'] as $channel => $label) : ?>
            <p><label><?php echo esc_html($label); ?><br>
                <textarea class="large-text" readonly rows="3"><?php echo esc_textarea(gsc_event_share_text($post, $channel)); ?></textarea></label></p>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php
}

function gsc_event_from_form(): array {
    $state = sanitize_key(gsc_input($_POST, 'gsc_evt_state'));
    return [
        'start' => gsc_event_parse_date(gsc_input($_POST, 'gsc_evt_start')), 'end' => gsc_event_parse_date(gsc_input($_POST, 'gsc_evt_end')),
        'place' => sanitize_text_field(gsc_input($_POST, 'gsc_evt_place')), 'organizer' => sanitize_text_field(gsc_input($_POST, 'gsc_evt_organizer')),
        'source' => gsc_safe_web_url(gsc_input($_POST, 'gsc_evt_source')), 'link' => gsc_safe_web_url(gsc_input($_POST, 'gsc_evt_link')),
        'state' => in_array($state, ['scheduled', 'changed', 'canceled'], true) ? $state : 'scheduled',
        'weekend' => isset($_POST['gsc_evt_weekend']), 'note' => mb_substr(sanitize_text_field(gsc_input($_POST, 'gsc_evt_note')), 0, 250),
    ];
}

function gsc_event_ready(array $event): bool {
    return $event['start'] && (!$event['end'] || $event['end'] >= $event['start'])
        && $event['place'] !== '' && $event['organizer'] !== '' && $event['source'] !== '' && $event['link'] !== '';
}

add_filter('wp_insert_post_data', static function (array $data, array $requested): array {
    if ($data['post_type'] !== GSC_EVENT || $data['post_status'] !== 'publish') {
        return $data;
    }
    $id = (int) ($requested['ID'] ?? 0);
    $has_form = $id && wp_verify_nonce(gsc_input($_POST, 'gsc_event_nonce'), 'gsc_event_' . $id);
    $event = $has_form ? gsc_event_from_form() : gsc_event_fields($id);
    if (!gsc_event_ready($event)) {
        $data['post_status'] = 'pending';
        if (is_admin() && get_current_user_id()) {
            set_transient('gsc_event_error_' . get_current_user_id(), 1, 60);
        }
    }
    return $data;
}, 10, 2);

function gsc_save_event_meta(int $id, array $event): void {
    update_post_meta($id, '_gsc_event', $event);
    update_post_meta($id, '_gsc_evt_start', (int) $event['start']);
    update_post_meta($id, '_gsc_evt_end', (int) ($event['end'] ?: $event['start']));
    update_post_meta($id, '_gsc_evt_state', $event['state']);
    update_post_meta($id, '_gsc_evt_weekend', $event['weekend'] ? 1 : 0);
    update_post_meta($id, '_gsc_evt_official', gsc_event_link_key($event));
}

add_action('save_post_' . GSC_EVENT, static function (int $id): void {
    if (!wp_is_post_revision($id) && current_user_can('edit_post', $id)
        && wp_verify_nonce(gsc_input($_POST, 'gsc_event_nonce'), 'gsc_event_' . $id)) {
        gsc_save_event_meta($id, gsc_event_from_form());
        if (isset($_POST['gsc_feed_reviewed'])) {
            delete_post_meta($id, '_gsc_feed_candidate');
        }
    }
});

add_action('admin_notices', static function (): void {
    $key = 'gsc_event_error_' . get_current_user_id();
    if (get_transient($key)) {
        delete_transient($key);
        echo '<div class="notice notice-warning"><p>O evento ficou em revisão. Confira a data, o organizador, o local e os links oficiais.</p></div>';
    }
});

function gsc_weekend_bounds(): array {
    $today = new DateTimeImmutable('today', gsc_event_zone());
    $day = (int) $today->format('N');
    $friday = $today->modify((5 - $day) . ' days');
    return [$friday->getTimestamp(), $friday->modify('+3 days')->getTimestamp()];
}

function gsc_event_query(int $limit = 12, string $category = '', string $date = '', bool $weekend = false, int $page = 1): WP_Query {
    $from = time();
    $until = 0;
    if ($weekend) {
        [$start, $until] = gsc_weekend_bounds();
        $from = max($from, $start);
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        $start = gsc_event_parse_date($date . 'T00:00');
        if ($start) {
            $from = max($from, $start);
            $until = (new DateTimeImmutable('@' . $start))->setTimezone(gsc_event_zone())->modify('+1 day')->getTimestamp();
        }
    }
    $meta = [
        'event_start' => ['key' => '_gsc_evt_start', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC'],
        ['key' => '_gsc_evt_end', 'value' => $from, 'compare' => '>=', 'type' => 'NUMERIC'],
        ['key' => '_gsc_evt_state', 'value' => 'canceled', 'compare' => '!='],
    ];
    if ($until) {
        $meta['event_start'] = ['key' => '_gsc_evt_start', 'value' => $until, 'compare' => '<', 'type' => 'NUMERIC'];
    }
    if ($weekend) {
        $meta[] = ['key' => '_gsc_evt_weekend', 'value' => 1];
    }
    return new WP_Query([
        'post_type' => GSC_EVENT, 'post_status' => 'publish', 'posts_per_page' => $limit, 'paged' => $page,
        'meta_query' => $meta, 'orderby' => ['event_start' => 'ASC', 'ID' => 'ASC'],
        'tax_query' => $category ? [['taxonomy' => GSC_EVENT_CATEGORY, 'field' => 'slug', 'terms' => $category]] : [],
    ]);
}

function gsc_event_date(array $event): string {
    if (!$event['start']) {
        return '';
    }
    $zone = gsc_event_zone();
    $label = wp_date('d/m/Y · H:i', $event['start'], $zone);
    if ($event['end'] > $event['start']) {
        $same_day = wp_date('Ymd', $event['start'], $zone) === wp_date('Ymd', $event['end'], $zone);
        $label .= ' a ' . wp_date($same_day ? 'H:i' : 'd/m/Y · H:i', $event['end'], $zone);
    }
    return $label;
}

function gsc_event_share_text(WP_Post $post, string $channel): string {
    $event = gsc_event_fields($post->ID);
    $url = add_query_arg(['utm_source' => $channel, 'utm_medium' => 'compartilhamento', 'utm_campaign' => 'agenda-sao-carlos'], get_permalink($post));
    return $post->post_title . "\n" . gsc_event_date($event) . ' · ' . $event['place'] . "\n" . $url;
}

/** Capa própria tem prioridade; a arte padrão não altera a mídia do evento. */
function gsc_event_cover(WP_Post|int $post, string $size = 'medium_large', array $attr = []): string {
    $thumbnail = get_the_post_thumbnail($post, $size, $attr);
    if ($thumbnail !== '') {
        return $thumbnail;
    }
    $class = isset($attr['class']) ? ' class="' . esc_attr($attr['class']) . '"' : '';
    return '<img src="' . esc_url(plugins_url('assets/eventos-padrao.webp', __FILE__)) . '"'
        . ' alt="Guia de São Carlos — Eventos" width="1672" height="941" loading="lazy" decoding="async"' . $class . '>';
}

function gsc_event_card(WP_Post $item): void {
    $event = gsc_event_fields($item->ID);
    ?>
    <article class="gsc-card gsc-event">
        <a class="gsc-card__cover" href="<?php echo esc_url(get_permalink($item)); ?>" tabindex="-1" aria-hidden="true"><?php echo gsc_event_cover($item, 'medium_large', ['loading' => 'lazy']); ?></a>
        <div class="gsc-card__body">
            <p class="gsc-kicker"><?php echo esc_html(match ($event['state']) {
                'canceled' => 'Cancelado', 'changed' => 'Programação alterada',
                default => wp_date('d M · H:i', $event['start'], gsc_event_zone()),
            }); ?></p>
            <h3><a href="<?php echo esc_url(get_permalink($item)); ?>"><?php echo esc_html($item->post_title); ?></a></h3>
            <p><?php echo esc_html($event['place']); ?></p>
        </div>
    </article>
    <?php
}

add_shortcode('gsc_agenda', static function (array|string $attr = []): string {
    $weekend = ($attr['weekend'] ?? '') === 'yes';
    $category = sanitize_title(gsc_input($_GET, 'tipo'));
    $date = sanitize_text_field(gsc_input($_GET, 'data'));
    $page = max(1, absint(gsc_input($_GET, 'pagina')));
    $route = $weekend ? 'fim-de-semana' : 'agenda';
    $events = gsc_event_query(12, $category, $date, $weekend, $page);
    $terms = gsc_terms(GSC_EVENT_CATEGORY);
    $dir = get_page_by_path($route);
    $plain = !get_option('permalink_structure') && $dir;
    ob_start();
    if ($weekend) {
        [$friday, $monday] = gsc_weekend_bounds();
        echo '<p>De ' . esc_html(wp_date('d/m', $friday, gsc_event_zone()) . ' a ' . wp_date('d/m', $monday - 1, gsc_event_zone())) . '. Confira a programação com os organizadores.</p>';
    }
    ?>
    <form class="gsc-search gsc-search--directory" action="<?php echo esc_url($plain ? home_url('/') : gsc_route($route)); ?>" method="get" aria-label="Filtrar eventos">
        <?php if ($plain) : ?><input type="hidden" name="page_id" value="<?php echo esc_attr($dir->ID); ?>"><?php endif; ?>
        <label><span>Categoria</span><select name="tipo"><option value="">Todas</option><?php foreach ($terms as $term) : ?>
            <option value="<?php echo esc_attr($term->slug); ?>" <?php selected($category, $term->slug); ?>><?php echo esc_html($term->name); ?></option>
        <?php endforeach; ?></select></label>
        <?php if (!$weekend) : ?><label><span>Data</span><input type="date" name="data" value="<?php echo esc_attr($date); ?>"></label><?php endif; ?>
        <button class="gsc-button">Filtrar</button>
    </form>
    <?php if (!$events->have_posts()) : ?>
        <div class="gsc-empty"><h2><?php echo $weekend ? 'A curadoria está sendo preparada' : 'Nenhum evento nesse período'; ?></h2>
        <p>Os próximos eventos entram na agenda depois da conferência com a fonte oficial.</p>
        <a class="gsc-button gsc-button--outline" href="<?php echo esc_url(gsc_route($weekend ? 'agenda' : 'fim-de-semana')); ?>"><?php echo $weekend ? 'Ver agenda completa' : 'Ver fim de semana'; ?></a></div>
    <?php else : ?>
        <div class="gsc-card-grid"><?php foreach ($events->posts as $item) { gsc_event_card($item); } ?></div>
        <?php echo wp_kses_post((string) paginate_links([
            'base' => str_replace('999999999', '%#%', esc_url_raw(gsc_route($route, ['tipo' => $category, 'data' => $date, 'pagina' => 999999999]))),
            'format' => '', 'current' => $page, 'total' => $events->max_num_pages, 'type' => 'list',
        ])); ?>
    <?php endif;
    return ob_get_clean();
});

add_action('transition_post_status', static function (string $new, string $old, WP_Post $post): void {
    if ($post->post_type !== GSC_EVENT || $new !== 'pending' || $old === 'pending') {
        return;
    }
    $editor = sanitize_email(gsc_integration('GSC_EDITORIAL_EMAIL'));
    if ($editor && add_post_meta($post->ID, '_gsc_editor_notified', 1, true)) {
        gsc_transactional($editor, 'Evento para revisão no Guia', $post->post_title . "\n" . admin_url('post.php?action=edit&post=' . $post->ID));
    }
}, 10, 3);
