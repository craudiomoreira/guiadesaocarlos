<?php

defined('ABSPATH') || exit;

function gsc_metric_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'gsc_metrics';
}

function gsc_install_metrics(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = gsc_metric_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        event_date date NOT NULL,
        event_name varchar(32) NOT NULL,
        total bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (event_date,event_name)
    ) {$charset};");
}

function gsc_metric(string $event): void {
    global $wpdb;
    if (!in_array($event, ['cadastro_concluido', 'anuncio_enviado', 'anuncio_publicado', 'agenda_visitada', 'contato_clicado', 'plano_convertido'], true)) {
        return;
    }
    $wpdb->query($wpdb->prepare(
        'INSERT INTO %i (event_date,event_name,total) VALUES (%s,%s,1) ON DUPLICATE KEY UPDATE total = total + 1',
        gsc_metric_table(), wp_date('Y-m-d'), $event
    ));
}

add_action('wp_enqueue_scripts', static function (): void {
    if (is_page('recuperar-senha') && isset($_GET['chave'])) {
        return;
    }
    $options = gsc_options();
    wp_enqueue_script('gsc-metrics', plugins_url('assets/metrics.js', GSC_PLUGIN), [], GSC_VERSION, true);
    $signed_in = is_user_logged_in();
    $pending = $signed_in ? (int) get_user_meta(get_current_user_id(), '_gsc_conversion_pending', true) : 0;
    wp_localize_script('gsc-metrics', 'gscMetrics', [
        'endpoint' => rest_url('gsc/v1/metric'), 'nonce' => $signed_in ? wp_create_nonce('wp_rest') : '',
        'ga' => $options['ga4'], 'meta' => $options['meta_pixel'], 'agenda' => is_page(['agenda', 'fim-de-semana']) || is_singular('gsc_evento'),
        'listing' => is_singular(GSC_BUSINESS) && get_post_status(get_queried_object_id()) === 'publish' ? get_queried_object_id() : 0,
        'registered' => $pending >= time() - DAY_IN_SECONDS,
    ]);
});

add_action('rest_api_init', static function (): void {
    register_rest_route('gsc/v1', '/metric', [
        'methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $request): WP_REST_Response {
            $data = $request->get_json_params();
            $event = $data['event'] ?? '';
            if ($event === 'cadastro_concluido') {
                $id = get_current_user_id();
                $pending = $id ? (int) get_user_meta($id, '_gsc_conversion_pending', true) : 0;
                $sent = $pending >= time() - DAY_IN_SECONDS && delete_user_meta($id, '_gsc_conversion_pending', $pending);
                return new WP_REST_Response(['recorded' => $sent], 200);
            }
            if (!in_array($event, ['agenda_visitada', 'contato_clicado'], true) || !gsc_limit_requests('metrics', 80, 10)) {
                return new WP_REST_Response(['recorded' => false], 400);
            }
            if ($event === 'contato_clicado') {
                $listing = absint($data['listing'] ?? 0);
                $contact = gsc_public_business($listing)['contact'];
                $channel = $data['channel'] ?? null;
                if (!is_string($channel) || get_post_type($listing) !== GSC_BUSINESS || get_post_status($listing) !== 'publish' || !isset($contact[$channel])) {
                    return new WP_REST_Response(['recorded' => false], 404);
                }
            }
            gsc_metric($event);
            return new WP_REST_Response(['recorded' => true], 200);
        },
    ]);
});

add_action('wp_head', static function (): void {
    $verification = gsc_options()['search_console'];
    if ($verification !== '') {
        printf('<meta name="google-site-verification" content="%s">' . "\n", esc_attr($verification));
    }
});

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_BUSINESS, 'Métricas', 'Métricas', 'manage_options', 'gsc-metrics', 'gsc_metrics_report');
});

function gsc_metrics_report(): void {
    global $wpdb;
    $from = wp_date('Y-m-d', time() - 29 * DAY_IN_SECONDS);
    $rows = $wpdb->get_results($wpdb->prepare(
        'SELECT event_name, SUM(total) AS total FROM %i WHERE event_date >= %s GROUP BY event_name',
        gsc_metric_table(), $from
    ));
    ?>
    <div class="wrap"><h1>Métricas do Guia</h1><p>Totais agregados dos últimos 30 dias. Visitas e cliques opcionais dependem do consentimento.</p>
    <table class="widefat striped"><thead><tr><th>Evento</th><th>Total</th></tr></thead><tbody>
    <?php foreach ($rows as $row) : ?><tr><td><?php echo esc_html(ucfirst(str_replace('_', ' ', $row->event_name))); ?></td><td><?php echo esc_html($row->total); ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php
}
