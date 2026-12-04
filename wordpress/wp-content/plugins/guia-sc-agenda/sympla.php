<?php
/** Importação editorial de um link público Sympla; nunca publica automaticamente. */
defined('ABSPATH') || exit;

/** Remove apenas o aviso editorial legado; preserva observações destinadas ao visitante. */
function gsc_sympla_public_note(string $note): string {
    return trim($note) === 'Importado da Sympla; confira as informações antes de aprovar.' ? '' : $note;
}


/** @return array{url:string,id:string}|WP_Error */
function gsc_sympla_url(string $input): array|WP_Error {
    $p = wp_parse_url(trim($input));
    if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || !in_array(strtolower($p['host'] ?? ''), ['sympla.com.br', 'www.sympla.com.br'], true)
        || isset($p['user']) || isset($p['pass']) || isset($p['port']) || strlen($input) > 2000) {
        return new WP_Error('sympla_url', 'Use o link HTTPS de um evento no site sympla.com.br.');
    }
    $path = $p['path'] ?? '';
    if (!preg_match('#^/evento/[a-zA-Z0-9_-]+/([1-9][0-9]{0,11})/?$#D', $path, $m)
        && !preg_match('#^/[a-zA-Z0-9_-]+__([1-9][0-9]{0,11})/?$#D', $path, $m)) {
        return new WP_Error('sympla_url', 'Informe o link de um evento, não a busca ou a página de um produtor.');
    }
    return ['url' => 'https://www.sympla.com.br' . rtrim($path, '/'), 'id' => $m[1]];
}

/** Somente imagens públicas do CDN da Sympla; não aceita SVG, hosts externos nem credenciais. */
function gsc_sympla_image_url(string $url): string {
    $p = wp_parse_url($url);
    return is_array($p) && ($p['scheme'] ?? '') === 'https' && strtolower($p['host'] ?? '') === 'images.sympla.com.br'
        && !isset($p['user']) && !isset($p['pass']) && !isset($p['port']) && strlen($url) <= 2000
        && preg_match('~\.(?:jpe?g|png|webp)$~i', $p['path'] ?? '')
        ? 'https://images.sympla.com.br' . $p['path'] : '';
}

/** Falha de capa não impede a criação do evento pendente; nunca substitui uma capa já escolhida. */
function gsc_sympla_cover(int $post, string $url, string $title): int|WP_Error {
    $existing = (int) get_post_thumbnail_id($post);
    if ($existing) return $existing;
    $url = gsc_sympla_image_url($url);
    if (!$url) return new WP_Error('sympla_cover_url', 'A fonte não forneceu uma capa válida.');
    $limit = 3 * MB_IN_BYTES;
    $res = wp_safe_remote_get($url, ['timeout' => 12, 'redirection' => 0, 'limit_response_size' => $limit, 'user-agent' => gsc_imp_agent()]);
    if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) return new WP_Error('sympla_cover_http', 'Não foi possível baixar a capa.');
    $body = (string) wp_remote_retrieve_body($res);
    if ($body === '' || strlen($body) >= $limit) return new WP_Error('sympla_cover_size', 'A capa está vazia ou ultrapassa o limite de 3 MB.');
    $image = @getimagesizefromstring($body);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!$image || !isset($extensions[$image['mime'] ?? '']) || $image[0] * $image[1] > 40000000) return new WP_Error('sympla_cover_type', 'A capa não é uma imagem JPG, PNG ou WebP válida.');
    if (!function_exists('media_handle_sideload')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
    }
    $temp = wp_tempnam('sympla-cover');
    if (!$temp) return new WP_Error('sympla_cover_temp', 'Não foi possível preparar a imagem.');
    try {
        if (file_put_contents($temp, $body) !== strlen($body)) return new WP_Error('sympla_cover_write', 'Não foi possível salvar a capa.');
        $attachment = media_handle_sideload(['name' => 'sympla-' . $post . '-' . substr(hash('sha256', $body), 0, 12) . '.' . $extensions[$image['mime']], 'tmp_name' => $temp], $post, $title);
        if (is_wp_error($attachment)) return new WP_Error('sympla_cover_upload', 'Não foi possível adicionar a capa à biblioteca.');
        update_post_meta((int) $attachment, '_wp_attachment_image_alt', $title);
        update_post_meta((int) $attachment, '_gsc_sympla_image_source', $url);
        if (!set_post_thumbnail($post, (int) $attachment)) return new WP_Error('sympla_cover_attach', 'A capa foi salva na biblioteca, mas precisa ser vinculada ao evento.');
        return (int) $attachment;
    } finally { if (is_file($temp)) wp_delete_file($temp); }
}

/** Datas públicas locais da Sympla; valida também dias e horários impossíveis. */
function gsc_sympla_date(string $value): int {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, gsc_event_zone());
    $errors = DateTimeImmutable::getLastErrors();
    return $date && (!$errors || (!$errors['warning_count'] && !$errors['error_count'])) && $date->format('Y-m-d H:i:s') === $value ? $date->getTimestamp() : 0;
}

/** Lê somente metadados públicos. HTML/scripts/descrição da fonte nunca são executados ou copiados. */
function gsc_sympla_parse(string $html, array $source): array|WP_Error {
    if (!preg_match_all('#<script\b([^>]*)>(.*?)</script\s*>#is', $html, $scripts, PREG_SET_ORDER)) {
        return new WP_Error('sympla_format', 'A página não forneceu os dados do evento. Confira o link ou cadastre o evento manualmente.');
    }
    $data = null;
    foreach ($scripts as $script) {
        if (preg_match('~\bid\s*=\s*[\x22\x27]__NEXT_DATA__[\x22\x27]~i', $script[1])) {
            $data = json_decode($script[2], true, 128);
            break;
        }
    }
    $e = $data['props']['pageProps']['hydrationData']['eventHydration']['event'] ?? null;
    if (!is_array($e) || (string) ($e['id'] ?? '') !== $source['id']) {
        return new WP_Error('sympla_format', 'Não foi possível confirmar os dados deste evento. Confira a fonte ou cadastre manualmente.');
    }
    if (($e['published'] ?? null) !== true || ($e['privateEvent'] ?? null) !== false || ($e['visible'] ?? null) !== true || !empty($e['isPreview']) || ($e['eventType'] ?? '') !== 'NORMAL') {
        return new WP_Error('sympla_private', 'Importe apenas eventos presenciais públicos e publicados.');
    }
    if (($e['cancelled'] ?? null) !== false) {
        return new WP_Error('sympla_canceled', 'Este evento está cancelado ou seu estado não pôde ser confirmado.');
    }
    $address = $e['eventsAddress'] ?? [];
    if (!is_array($address) || gsc_imp_norm(trim((string) ($address['city'] ?? ''))) !== 'sao carlos' || strtoupper(trim((string) ($address['state'] ?? ''))) !== 'SP') {
        return new WP_Error('sympla_city', 'O local deve estar confirmado em São Carlos, SP.');
    }
    $title = mb_substr(sanitize_text_field((string) ($e['name'] ?? '')), 0, 160);
    $start = gsc_sympla_date((string) ($e['startDate'] ?? ''));
    $end = empty($e['endDate']) ? 0 : gsc_sympla_date((string) $e['endDate']);
    if (!$start || (!empty($e['endDate']) && !$end) || ($end && $end < $start) || ($end ?: $start) < time()) {
        return new WP_Error('sympla_date', 'O evento está encerrado ou suas datas não são válidas.');
    }
    $place = sanitize_text_field((string) ($address['name'] ?? ''));
    $organizer = sanitize_text_field((string) ($e['eventsHost']['name'] ?? ''));
    $event = ['start' => $start, 'end' => $end, 'place' => mb_substr($place, 0, 180), 'organizer' => mb_substr($organizer, 0, 160),
        'source' => $source['url'], 'link' => $source['url'], 'state' => 'scheduled', 'weekend' => false, 'note' => ''];
    if (!$title || !gsc_event_ready($event)) {
        return new WP_Error('sympla_missing', 'Faltam título, local ou organizador na fonte. Cadastre manualmente após conferir.');
    }
    return ['id' => $source['id'], 'title' => $title, 'event' => $event, 'image' => gsc_sympla_image_url((string) ($e['logoUrl'] ?? ''))];
}

function gsc_sympla_existing(string $id): int {
    $identity = hash('sha256', 'import|sympla|' . $id);
    $existing = gsc_imp_identity_post($identity);
    if ($existing) return $existing;
    // Também identifica links cadastrados manualmente ou por outras fontes, mesmo com outro slug/query.
    $ids = get_posts(['post_type' => GSC_EVENT, 'post_status' => ['publish','pending','draft','future','private','trash'], 'fields' => 'ids', 'numberposts' => -1,
        'meta_key' => '_gsc_event', 'meta_value' => $id, 'meta_compare' => 'LIKE']);
    foreach ($ids as $post) {
        $event = gsc_event_fields((int) $post);
        foreach (['link', 'source'] as $key) {
            $known = gsc_sympla_url((string) ($event[$key] ?? ''));
            if (!is_wp_error($known) && $known['id'] === $id) return (int) $post;
        }
    }
    return 0;
}

/** Capacidade verificada aqui também: outros pontos de chamada não podem importar como visitante. */
function gsc_sympla_import(string $input): array|WP_Error {
    if (!current_user_can('manage_options')) return new WP_Error('sympla_permission', 'Acesso restrito.');
    $source = gsc_sympla_url($input);
    if (is_wp_error($source)) return $source;
    $lock = 'gsc_sympla_lock_' . $source['id'];
    if (!add_option($lock, time(), '', false)) return new WP_Error('sympla_busy', 'Este evento já está sendo consultado. Aguarde a conclusão.');
    try {
        $existing = gsc_sympla_existing($source['id']);
        if ($existing) return ['id' => $existing, 'new' => false];
        if (!gsc_imp_robots_allows($source['url'])) return new WP_Error('sympla_robots', 'A fonte não permite a consulta automática. Cadastre o evento manualmente com o link oficial.');
        $res = wp_safe_remote_get($source['url'], ['timeout' => 12, 'redirection' => 0, 'limit_response_size' => 2 * MB_IN_BYTES,
            'user-agent' => gsc_imp_agent(), 'headers' => ['Accept' => 'text/html']]);
        if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) return new WP_Error('sympla_http', 'A Sympla não disponibilizou a página para consulta. Confira o link ou cadastre manualmente.');
        $parsed = gsc_sympla_parse((string) wp_remote_retrieve_body($res), $source);
        if (is_wp_error($parsed)) return $parsed;
        $event = $parsed['event'];
        $category = gsc_imp_category($parsed['title'], gsc_imp_settings());
        $identity = hash('sha256', 'import|sympla|' . $source['id']);
        $content = '<p>Evento em São Carlos, SP. Confira a programação e os ingressos na fonte oficial.</p><p>Fonte: <a href="' . esc_url($source['url']) . '" rel="noopener nofollow">Sympla</a>.</p>';
        $post = wp_insert_post(wp_slash(['post_type' => GSC_EVENT, 'post_status' => 'pending', 'post_title' => $parsed['title'], 'post_content' => $content,
            'meta_input' => ['_gsc_feed_identity' => $identity, '_gsc_import_source' => 'sympla', '_gsc_feed_digest' => hash('sha256', wp_json_encode([$parsed['title'], $event])),
                '_gsc_evt_priority' => in_array($category, GSC_IMP_PRIORITY, true) ? 1 : 0]]), true);
        if (is_wp_error($post) || !$post) return new WP_Error('sympla_save', 'Não foi possível salvar o evento para revisão.');
        gsc_save_event_meta((int) $post, $event);
        $term = gsc_imp_term_id($category);
        if ($term) wp_set_object_terms((int) $post, [$term], GSC_EVENT_CATEGORY);
        $cover = $parsed['image'] !== '' ? gsc_sympla_cover((int) $post, $parsed['image'], $parsed['title']) : new WP_Error('sympla_no_cover', 'A fonte não forneceu capa.');
        return ['id' => (int) $post, 'new' => true, 'cover' => is_wp_error($cover) ? 0 : $cover, 'cover_error' => is_wp_error($cover) ? $cover->get_error_message() : ''];
    } finally { delete_option($lock); }
}

function gsc_sympla_import_form(): void { ?>
    <h2>Importar link da Sympla</h2>
    <p>Cole o link de um evento presencial de São Carlos, SP. Ele entrará na fila de revisão com a capa disponível na fonte, sem publicação automática. O mesmo evento não será cadastrado duas vezes.</p>
    <p><a href="https://www.sympla.com.br/eventos?s=sao%20carlos" target="_blank" rel="noopener noreferrer">Buscar eventos de São Carlos na Sympla</a> para localizar o link oficial.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php gsc_action_form('gsc_sympla_import'); ?>
        <p><label for="gsc-sympla-url">Link do evento na Sympla</label><br>
        <input id="gsc-sympla-url" name="sympla_url" type="url" class="large-text" required maxlength="2000" placeholder="https://www.sympla.com.br/evento/nome-do-evento/123456"></p>
        <p><button class="button button-secondary">Importar para revisão</button></p>
    </form>
<?php }

add_action('admin_post_gsc_sympla_import', static function (): void {
    if (!current_user_can('manage_options')) wp_die('Acesso restrito.', '', ['response' => 403]);
    check_admin_referer('gsc_sympla_import');
    $input = $_POST['sympla_url'] ?? '';
    if (!is_string($input)) gsc_imp_notice('Informe um link válido da Sympla.');
    $result = gsc_sympla_import(wp_unslash($input));
    if (is_wp_error($result)) gsc_imp_notice($result->get_error_message());
    gsc_imp_notice($result['new'] ? 'Evento da Sympla importado para revisão. ' . (!empty($result['cover_error']) ? 'Sem capa: ' . $result['cover_error'] . ' ' : 'Capa adicionada. ') . 'Confira na fila abaixo antes de publicar.' : 'Este evento já está cadastrado (inclusive se estiver na lixeira). Nenhuma cópia foi criada.');
});
