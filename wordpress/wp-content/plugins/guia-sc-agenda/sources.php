<?php

defined('ABSPATH') || exit;

function gsc_event_feed_event(array $item): array {
    $id = sanitize_text_field((string) ($item['id'] ?? ''));
    $title = sanitize_text_field((string) ($item['title'] ?? ''));
    $city = strtolower(remove_accents(sanitize_text_field((string) ($item['city'] ?? ''))));
    $start = gsc_event_parse_date((string) ($item['start'] ?? ''));
    $end = gsc_event_parse_date((string) ($item['end'] ?? ''));
    $state = sanitize_key((string) ($item['status'] ?? 'scheduled'));
    $event = [
        'start' => $start, 'end' => $end, 'place' => sanitize_text_field((string) ($item['place'] ?? '')),
        'organizer' => sanitize_text_field((string) ($item['organizer'] ?? '')),
        'source' => gsc_safe_web_url((string) ($item['source'] ?? '')),
        'link' => gsc_safe_web_url((string) ($item['url'] ?? '')),
        'state' => in_array($state, ['scheduled', 'changed', 'canceled'], true) ? $state : 'scheduled',
        'weekend' => false, 'note' => mb_substr(sanitize_text_field((string) ($item['note'] ?? '')), 0, 250),
    ];
    return $id && strlen($id) <= 160 && $title && $city === 'sao carlos' && gsc_event_ready($event)
        ? [$id, mb_substr($title, 0, 160), $event] : [];
}

function gsc_import_event_feed(): array|WP_Error {
    $url = gsc_safe_web_url(gsc_integration('GSC_AGENDA_FEED_URL'));
    if (!$url || wp_parse_url($url, PHP_URL_SCHEME) !== 'https') {
        return new WP_Error('configuration', 'Configure a URL HTTPS de uma fonte autorizada.');
    }
    $source = 'gsc_event_feed_' . hash('sha256', $url);
    if (!add_option($source . '_lock', time(), '', false)) {
        return new WP_Error('busy', 'Já há uma consulta em andamento.');
    }
    try {
        $previous = (array) get_option($source, []);
        $headers = ['Accept' => 'application/json'];
        foreach (['etag' => 'If-None-Match', 'last-modified' => 'If-Modified-Since'] as $stored => $header) {
            if (!empty($previous[$stored])) {
                $headers[$header] = $previous[$stored];
            }
        }
        $access = gsc_integration('GSC_AGENDA_FEED_TOKEN');
        if ($access) {
            $headers['Authorization'] = 'Bearer ' . $access;
        }
        $response = wp_safe_remote_get($url, ['headers' => $headers, 'timeout' => 10, 'redirection' => 0, 'limit_response_size' => MB_IN_BYTES]);
        $status = wp_remote_retrieve_response_code($response);
        if ($status === 304) {
            return [0, 0];
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($status !== 200 || !is_array($body['events'] ?? null) || !array_is_list($body['events']) || count($body['events']) > 150) {
            return new WP_Error('response', 'A fonte não retornou a lista de eventos esperada.');
        }
        $new = 0;
        $changed = 0;
        foreach ($body['events'] as $item) {
            $normalized = is_array($item) ? gsc_event_feed_event($item) : [];
            if (!$normalized) {
                continue;
            }
            [$external_id, $title, $event] = $normalized;
            $identity = hash('sha256', $source . '|' . $external_id);
            $match = get_posts([
                'post_type' => GSC_EVENT, 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 1,
                'meta_query' => [
                    'relation' => 'OR',
                    ['key' => '_gsc_feed_identity', 'value' => $identity],
                    ['key' => '_gsc_evt_official', 'value' => gsc_event_link_key($event)],
                ],
            ]);
            $digest = hash('sha256', wp_json_encode([$title, $event]));
            if ($match) {
                $id = (int) $match[0];
                if (get_post_meta($id, '_gsc_feed_digest', true) !== $digest) {
                    update_post_meta($id, '_gsc_feed_candidate', ['title' => $title, 'event' => $event, 'found' => time()]);
                    update_post_meta($id, '_gsc_feed_identity', $identity);
                    update_post_meta($id, '_gsc_feed_digest', $digest);
                    $changed++;
                }
                continue;
            }
            if (($event['end'] ?: $event['start']) < time() || $event['state'] === 'canceled') {
                continue;
            }
            $id = wp_insert_post(wp_slash([
                'post_type' => GSC_EVENT, 'post_status' => 'pending', 'post_title' => $title,
                'meta_input' => ['_gsc_feed_identity' => $identity, '_gsc_feed_digest' => $digest],
            ]), true);
            if (is_wp_error($id) || !$id) {
                return new WP_Error('save', 'Um evento não pôde ser salvo. A consulta pode ser repetida.');
            }
            gsc_save_event_meta($id, $event);
            $new++;
        }
        update_option($source, [
            'etag' => (string) wp_remote_retrieve_header($response, 'etag'),
            'last-modified' => (string) wp_remote_retrieve_header($response, 'last-modified'),
        ], false);
        return [$new, $changed];
    } finally {
        delete_option($source . '_lock');
    }
}

function gsc_event_link_key(array $event): string {
    return hash('sha256', trailingslashit($event['link']) . '|' . $event['start']);
}

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_EVENT, 'Fontes de eventos', 'Fontes de eventos', 'manage_options', 'gsc-event-source', 'gsc_event_source_page');
});

function gsc_event_source_page(): void {
    ?>
    <div class="wrap"><h1>Fontes de eventos</h1>
    <?php $notice = get_transient('gsc_agenda_notice_' . get_current_user_id()); if ($notice) {
        delete_transient('gsc_agenda_notice_' . get_current_user_id());
        echo '<p role="status">' . esc_html($notice) . '</p>';
    } ?>
    <?php if (!gsc_integration('GSC_AGENDA_FEED_URL')) : ?>
        <p>O cadastro editorial está disponível. Configure uma fonte HTTPS autorizada para consultar uma lista de eventos.</p>
    <?php else : ?>
        <p>Consulta somente eventos de São Carlos. Novas fichas entram em revisão e alterações de eventos existentes são apresentadas ao editor.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php gsc_action_form('gsc_event_source'); ?><button class="button button-primary">Consultar fonte agora</button>
        </form>
    <?php endif; ?>
    <?php
    $review = get_posts(['post_type' => GSC_EVENT, 'post_status' => 'any', 'meta_key' => '_gsc_feed_candidate', 'numberposts' => 50]);
    if ($review) : ?><h2>Eventos com atualização na fonte</h2><ul>
        <?php foreach ($review as $item) : ?><li><a href="<?php echo esc_url(get_edit_post_link($item->ID, 'raw')); ?>"><?php echo esc_html($item->post_title); ?></a></li><?php endforeach; ?>
    </ul><?php endif; ?>
    </div>
    <?php
}

add_action('admin_post_gsc_event_source', static function (): void {
    check_admin_referer('gsc_event_source');
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $result = gsc_import_event_feed();
    set_transient('gsc_agenda_notice_' . get_current_user_id(), is_wp_error($result) ? $result->get_error_message()
        : sprintf('Eventos novos em revisão: %d. Atualizações para conferir: %d.', ...$result), MINUTE_IN_SECONDS);
    gsc_redirect(admin_url('edit.php?post_type=' . GSC_EVENT . '&page=gsc-event-source'));
});
