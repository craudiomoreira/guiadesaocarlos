<?php

defined('ABSPATH') || exit;

function gsc_point(mixed $raw): array {
    if (!is_array($raw) || !is_numeric($raw['lat'] ?? null) || !is_numeric($raw['lng'] ?? null)) {
        return [];
    }
    $lat = (float) $raw['lat'];
    $lng = (float) $raw['lng'];
    if (!is_finite($lat) || !is_finite($lng) || $lat < -22.25 || $lat > -21.65 || $lng < -48.25 || $lng > -47.55) {
        return [];
    }
    return ['lat' => round($lat, 6), 'lng' => round($lng, 6)];
}

function gsc_address_key(string $address): string {
    return 'gsc_geo_' . md5(strtolower(remove_accents(trim($address))));
}

function gsc_invalidate_address(int $id, string $old_address): void {
    delete_post_meta($id, '_gsc_point');
    if ($old_address !== '') {
        delete_transient(gsc_address_key($old_address));
    }
    gsc_invalidate_map();
}

function gsc_invalidate_map(): void {
    update_option('gsc_map_revision', wp_generate_uuid4(), false);
}

add_action('deleted_post', static function (int $id, WP_Post $post): void {
    if ($post->post_type === GSC_BUSINESS) {
        gsc_invalidate_map();
    }
}, 10, 2);

add_action('set_object_terms', static function (int $id, $terms, array $ids, string $taxonomy): void {
    if (in_array($taxonomy, [GSC_CATEGORY, GSC_DISTRICT], true)) {
        gsc_invalidate_map();
    }
}, 10, 4);

function gsc_geocode(int $id): bool {
    $options = gsc_options();
    $profile = gsc_profile($id);
    if (!$options['geo_enabled'] || !$options['email'] || !$profile['address'] || !$profile['address_public'] || !$profile['map_public']) {
        return false;
    }
    $address = $profile['address'];
    $key = gsc_address_key($address);
    $point = get_transient($key);
    if ($point === false) {
        global $wpdb;
        add_option('gsc_geo_available', 0, '', false);
        $now = time();
        $reserved = $wpdb->query($wpdb->prepare(
            'UPDATE %i SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) <= %d',
            $wpdb->options, (string) ($now + 2), 'gsc_geo_available', $now
        ));
        wp_cache_delete('gsc_geo_available', 'options');
        if ($reserved !== 1) {
            return false;
        }
        $lookup = $profile['address_parts']
            ? gsc_format_address($profile['address_parts'], $profile['district_input'], true)
            : $address . ', São Carlos, SP';
        $url = add_query_arg([
            'q' => $lookup . ', Brasil', 'format' => 'jsonv2', 'limit' => 1,
            'countrycodes' => 'br', 'viewbox' => '-48.25,-21.65,-47.55,-22.25', 'bounded' => 1,
        ], 'https://nominatim.openstreetmap.org/search');
        $answer = wp_remote_get($url, [
            'timeout' => 7, 'redirection' => 0,
            'user-agent' => 'Guia-de-Sao-Carlos/' . GSC_VERSION . ' (' . $options['email'] . ')',
        ]);
        if (wp_remote_retrieve_response_code($answer) !== 200) {
            return false;
        }
        $locations = json_decode(wp_remote_retrieve_body($answer), true);
        $match = $locations[0] ?? [];
        $point = gsc_point(['lat' => $match['lat'] ?? null, 'lng' => $match['lon'] ?? null]);
        set_transient($key, $point, $point ? 30 * DAY_IN_SECONDS : DAY_IN_SECONDS);
    }
    $current = gsc_profile($id);
    if (!$point || $current['address'] !== $address || !$current['address_public'] || !$current['map_public']) {
        return false;
    }
    update_post_meta($id, '_gsc_point', $point);
    gsc_invalidate_map();
    gsc_audit($id, 'geocoded');
    return true;
}

function gsc_map_entries(array $filters): array {
    $ids = get_posts([
        'post_type' => GSC_BUSINESS, 'post_status' => 'publish', 'has_password' => false,
        'posts_per_page' => 301, 'fields' => 'ids', 'meta_key' => '_gsc_point', 's' => $filters['text'],
        'tax_query' => gsc_filter_tax_query($filters), 'gsc_category_search' => true,
        'suppress_filters' => false,
    ]);
    $key = 'gsc_map_' . md5((string) get_option('gsc_map_revision') . '|' . implode(',', $ids));
    $cached = get_transient($key);
    if (is_array($cached) && count($cached) === 2) {
        // Permission is checked on each read so a cached point can never bypass a new privacy choice.
        $cached[0] = array_values(array_filter($cached[0], static function (array $entry): bool {
            return get_post_status($entry['id']) === 'publish' && gsc_public_business($entry['id'])['point'] === $entry['point'];
        }));
        return $cached;
    }
    update_meta_cache('post', $ids);
    $entries = [];
    foreach (array_slice($ids, 0, 300) as $id) {
        $point = gsc_public_business($id)['point'];
        if ($point) {
            $entries[] = ['id' => $id, 'name' => get_the_title($id), 'url' => get_permalink($id), 'point' => $point];
        }
    }
    $result = [$entries, count($ids) > 300];
    set_transient($key, $result, 20 * MINUTE_IN_SECONDS);
    return $result;
}

add_shortcode('gsc_map', static function (): string {
    [$entries, $truncated] = gsc_map_entries(gsc_location_filters($_GET));
    if ($entries) {
        wp_enqueue_style('gsc-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', [], '1.9.4');
        wp_enqueue_script('gsc-leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', [], '1.9.4', true);
        wp_enqueue_script('gsc-map', plugins_url('assets/map.js', GSC_PLUGIN), ['gsc-leaflet'], GSC_VERSION, true);
    }
    ob_start();
    ?>
    <p>O mapa inclui negócios que autorizaram a divulgação da localização exata. Negócios com área de atendimento também aparecem no diretório.</p>
    <?php if (!$entries) : ?>
        <div class="gsc-empty"><h2>Nenhum ponto no mapa</h2><p>Os endereços autorizados aparecem aqui à medida que novos perfis são publicados.</p><a class="gsc-button" href="<?php echo esc_url(gsc_route('explorar')); ?>">Buscar no diretório</a></div>
    <?php else : ?>
        <div id="gsc-map" class="gsc-map" role="region" aria-label="Mapa de negócios em São Carlos (a lista completa de locais está abaixo)"data-points="<?php echo esc_attr(wp_json_encode($entries)); ?>"></div>
        <?php if ($truncated) : ?><p>Exibindo até 300 resultados. Use o diretório para refinar a busca.</p><?php endif; ?>
        <h2>Locais no mapa</h2>
        <ul class="gsc-location-list"><?php foreach ($entries as $entry) : ?>
            <li><a href="<?php echo esc_url($entry['url']); ?>"><?php echo esc_html($entry['name']); ?></a></li>
        <?php endforeach; ?></ul>
        <noscript><p>Ative o JavaScript para interagir com o mapa.</p></noscript>
    <?php endif; ?>
    <?php
    return ob_get_clean();
});
