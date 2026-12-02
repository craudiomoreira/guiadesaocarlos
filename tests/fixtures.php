<?php

if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') {
    exit(2);
}

function gsc_test_check(bool $condition, string $description): void {
    if (!$condition) {
        WP_CLI::error($description);
    }
    WP_CLI::log('OK: ' . $description);
}

$mode = $args[0] ?? '';
$suffix = getenv('GSC_TEST_SUFFIX');
if (!preg_match('/^[a-f0-9]{8}$/D', $suffix ?: '')) {
    WP_CLI::error('Identificador de teste inválido.');
}

$account = static function (string $role) use ($suffix): WP_User|false {
    return get_user_by('login', 'gsc_qa_' . $role . '_' . $suffix);
};

if ($mode === 'plain-links') {
    $previous = (string) get_option('permalink_structure', '');
    update_option('permalink_structure', '');
    flush_rewrite_rules(false);
    $routes = [];
    foreach (['explorar', 'agenda', 'fim-de-semana', 'painel', 'entrar'] as $slug) {
        $routes[$slug] = get_page_by_path($slug)->ID;
    }
    WP_CLI::log('LINKS:' . wp_json_encode(['routes' => $routes, 'previous' => base64_encode($previous)]));
    return;
}

if ($mode === 'restore-links') {
    update_option('permalink_structure', base64_decode($args[1], true));
    flush_rewrite_rules(false);
    return;
}

if ($mode === 'prepare') {
    set_transient('gsc_cep_13560010', [
        'street' => 'Avenida São Carlos', 'district' => 'Centro', 'city' => 'São Carlos', 'state' => 'SP',
    ], HOUR_IN_SECONDS);
    set_transient('gsc_cep_01001000', new WP_Error('gsc_cep_outside', 'Esse CEP não pertence ao município de São Carlos, SP.', ['status' => 422]), HOUR_IN_SECONDS);
    set_transient('gsc_cep_13576970', [
        'street' => '', 'district' => '', 'city' => 'São Carlos', 'state' => 'SP',
    ], HOUR_IN_SECONDS);
    foreach (['signup', 'login', 'recover', 'reset'] as $purpose) {
        $key = 'gsc_rl_' . substr(hash_hmac('sha256', $purpose . '|127.0.0.1', wp_salt('nonce')), 0, 32);
        delete_transient($key);
    }
    foreach (['administrator', GSC_MODERATOR, GSC_ADVERTISER] as $role) {
        $login = 'gsc_qa_' . $role . '_' . $suffix;
        $id = wp_insert_user([
            'user_login' => $login, 'user_email' => $login . '@guia-sc.test',
            'user_pass' => getenv('GSC_TEST_PASSWORD'), 'role' => $role,
        ]);
        gsc_test_check(!is_wp_error($id), 'Conta local para ' . $role);
    }
    $moderator = $account(GSC_MODERATOR);
    gsc_test_check(user_can($moderator, 'moderate_gsc_directory') && !user_can($moderator, 'manage_options'), 'Papel de moderador separado da administração');
    return;
}

if ($mode === 'recovery') {
    $message = get_option('gsc_local_last_mail', []);
    gsc_test_check(in_array('owner-' . $suffix . '@guia-sc.test', (array) ($message['to'] ?? []), true), 'Mensagem de recuperação foi capturada localmente');
    if (!preg_match('~https?://[^\s]+/recuperar-senha/\?[^\s]+~', $message['message'] ?? '', $matches)) {
        WP_CLI::error('A mensagem não trouxe o link de recuperação local.');
    }
    WP_CLI::log('RECOVERY:' . $matches[0]);
    return;
}

if ($mode === 'listings') {
    $id = absint($args[1] ?? 0);
    $listing = get_post($id);
    gsc_test_check($listing && $listing->post_type === GSC_BUSINESS && str_contains($listing->post_title, $suffix), 'Anúncio de teste identificado');
    $profile = gsc_profile($id);
    $public = gsc_public_business($id);
    gsc_test_check($profile['address_parts']['cep'] === '13560010' && $profile['address_parts']['number'] === '1051'
        && has_term('centro', GSC_DISTRICT, $id), 'Endereço dividido e bairro do CEP persistidos');
    gsc_test_check($profile['cnpj'] === '27865757000102' && !$public['address'] && !$public['point'], 'Endereço e CNPJ preservados como privados');
    $old = array_replace(gsc_profile(), ['address' => 'Rua anterior, 20', 'address_mode' => 'address']);
    $same = gsc_address_details(['address_mode' => 'auto'], $old);
    gsc_test_check($same['address'] === $old['address'], 'Endereço antigo preservado ao editar outros campos');
    $removed = gsc_address_details(['address_mode' => 'auto', 'remove_legacy_address' => '1'], $old);
    gsc_test_check($removed['address'] === '', 'Remoção de endereço antigo por escolha explícita');
    $blank = gsc_address_details(['address_mode' => 'auto', 'address_public' => 'on', 'map_public' => 'on'], $profile);
    gsc_test_check($blank['address_mode'] === 'area' && !$blank['address'] && !$blank['address_parts']
        && !$blank['address_public'] && !$blank['map_public'], 'Formulário aceita endereço em branco e mantém a privacidade');
    $manual = gsc_address_details(['address_mode' => 'auto', 'address_cep' => '13576970', 'address_street' => 'Rua preenchida pelo anunciante', 'address_number' => 's/n'], gsc_profile());
    gsc_test_check(is_array($manual) && $manual['address_parts']['number'] === 's/n', 'CEP genérico aceita endereço manual');
    $outside = gsc_address_details(['address_mode' => 'auto', 'address_cep' => '01001000', 'address_street' => 'Praça da Sé', 'address_number' => '10'], gsc_profile());
    gsc_test_check(is_wp_error($outside) && $outside->get_error_code() === 'cep-fora', 'CEP de outro município recusado no servidor');
    $other = $account(GSC_ADVERTISER);
    gsc_test_check(gsc_owns($id, (int) $listing->post_author) && !gsc_owns($id, $other->ID), 'Propriedade verificada por registro');
    update_post_meta($id, '_gsc_point', ['lat' => -22.021, 'lng' => -47.893]);
    gsc_test_check(!gsc_public_business($id)['point'], 'Coordenada privada não aparece mesmo se já geocodificada');
    gsc_test_check(gsc_map_entries(gsc_location_filters([]))[0] === [], 'Mapa não inclui localização sem autorização');
    $next = $profile;
    $next['address_public'] = $next['map_public'] = true;
    gsc_save_profile($id, $next, $profile);
    gsc_test_check(count(gsc_map_entries(gsc_location_filters([]))[0]) === 1, 'Mapa inclui coordenada autorizada');
    gsc_save_profile($id, $profile, $next);
    gsc_test_check(gsc_map_entries(gsc_location_filters([]))[0] === [], 'Retirada do consentimento invalida o mapa');

    $options = gsc_options();
    try {
        update_option('gsc_options', array_replace($options, ['premium_cents' => 990, 'premium_days' => 30]));
        $owner = (int) $listing->post_author;
        $order = gsc_payment_lock($id, static fn () => gsc_payment_record($id, $owner, 'pix', 'image/png', 'test-proof'));
        gsc_test_check(is_object($order) && !is_wp_error($order) && $order->status === 'pending', 'Pix começa pendente');
        $again = gsc_payment_lock($id, static fn () => gsc_payment_record($id, $owner, 'pix', 'image/png', 'test-proof'));
        gsc_test_check($again->id === $order->id, 'Reenvio Pix reaproveita o pedido pendente');
        gsc_test_check(gsc_confirm_payment($order, 'pix:' . $order->id, time()) === true, 'Conferência confirma o pagamento');
        $until = gsc_plan_until($id);
        gsc_test_check($until > time(), 'Premium tem validade após confirmação');
        gsc_test_check(gsc_confirm_payment($order, 'pix:' . $order->id, time()) === true && gsc_plan_until($id) === $until, 'Repetição não duplica benefício');
        global $wpdb;
        $wpdb->update(gsc_payments_table(), ['benefit_until' => time() - 1], ['id' => $order->id]);
        gsc_test_check(!gsc_is_premium($id), 'Benefício expirado deixa de valer');
        $bad = gsc_mp_webhook(new WP_REST_Request('POST', '/gsc/v1/mercadopago'));
        gsc_test_check(is_wp_error($bad) && $bad->get_error_code() === 'gsc_signature', 'Webhook rejeita assinatura ausente');
        define('GSC_MP_TOKEN', 'qa-mock-only');
        define('GSC_MP_WEBHOOK_SECRET', bin2hex(random_bytes(32)));
        define('GSC_MP_COLLECTOR_ID', '9981');
        update_option('gsc_options', array_replace($options, ['premium_cents' => 990, 'premium_days' => 30, 'mp_sandbox' => 1]));
        $mp = gsc_payment_lock($id, static fn () => gsc_payment_record($id, $owner, 'mp'));
        $payment_id = (string) random_int(1000000000, 1999999999);
        $request_id = 'qa-hook-' . $suffix;
        $ts = (string) time();
        $_SERVER['QUERY_STRING'] = 'data.id=' . $payment_id;
        $packet = new WP_REST_Request('POST', '/gsc/v1/mercadopago');
        $packet->set_header('content-type', 'application/json');
        $packet->set_header('x-request-id', $request_id);
        $packet->set_header('x-signature', 'ts=' . $ts . ',v1=' . hash_hmac('sha256', "id:{$payment_id};request-id:{$request_id};ts:{$ts};", GSC_MP_WEBHOOK_SECRET));
        $packet->set_body(wp_json_encode(['type' => 'payment', 'data' => ['id' => $payment_id]]));
        $provider = [
            'id' => $payment_id, 'external_reference' => $mp->reference, 'status' => 'approved',
            'currency_id' => 'BRL', 'collector_id' => '9981', 'live_mode' => false,
            'date_approved' => gmdate('c'), 'transaction_amount' => 9.89,
        ];
        add_filter('pre_http_request', static function ($pre, $request, string $url) use (&$provider, $payment_id) {
            if ($url !== 'https://api.mercadopago.com/v1/payments/' . $payment_id) {
                return $pre;
            }
            return ['headers' => [], 'response' => ['code' => 200], 'body' => wp_json_encode($provider)];
        }, 10, 3);
        $wrong = gsc_mp_webhook($packet);
        gsc_test_check(is_wp_error($wrong) && $wrong->get_error_code() === 'gsc_payment', 'Webhook assinado rejeita valor divergente');
        $provider['transaction_amount'] = 9.9;
        $ok = gsc_mp_webhook($packet);
        $end = gsc_order((int) $mp->id)->benefit_until;
        gsc_test_check($ok instanceof WP_REST_Response && $ok->get_status() === 200 && $end > 0, 'Webhook assinado aprova pagamento de teste');
        gsc_test_check(gsc_mp_webhook($packet) instanceof WP_REST_Response && $end === gsc_order((int) $mp->id)->benefit_until
            && !gsc_is_premium($id), 'Webhook repetido é idempotente e sandbox não concede plano real');
    } finally {
        update_option('gsc_options', $options);
    }
    return;
}

if ($mode === 'event') {
    [$start] = gsc_weekend_bounds();
    $ts = max($start, time()) + HOUR_IN_SECONDS;
    $id = wp_insert_post(['post_type' => GSC_EVENT, 'post_status' => 'pending', 'post_title' => 'Evento QA ' . $suffix]);
    $event = [
        'start' => $ts, 'end' => $ts + HOUR_IN_SECONDS, 'place' => 'Local de teste', 'organizer' => 'Organizador de teste',
        'source' => 'https://example.test/', 'link' => 'https://example.test/evento', 'state' => 'scheduled', 'weekend' => true, 'note' => '',
    ];
    gsc_save_event_meta($id, $event);
    wp_update_post(['ID' => $id, 'post_status' => 'publish']);
    gsc_test_check(get_post_status($id) === 'publish' && gsc_event_query()->have_posts(), 'Evento válido aparece na agenda');
    WP_CLI::log('EVENT:' . $id);
    return;
}

if ($mode === 'cancel') {
    $id = absint($args[1] ?? 0);
    $event = gsc_event_fields($id);
    $event['state'] = 'canceled';
    gsc_save_event_meta($id, $event);
    gsc_test_check(!in_array($id, wp_list_pluck(gsc_event_query()->posts, 'ID'), true), 'Evento cancelado sai dos próximos eventos');
    return;
}

if ($mode === 'feed') {
    define('GSC_AGENDA_FEED_URL', 'https://agenda.guia-sc.test/feed/' . $suffix);
    [$start] = gsc_weekend_bounds();
    $date = wp_date('Y-m-d\TH:i', max(time(), $start) + HOUR_IN_SECONDS, gsc_event_zone());
    $row = [
        'id' => 'source-' . $suffix, 'title' => 'Evento de fonte QA ' . $suffix, 'city' => 'São Carlos',
        'start' => $date, 'place' => 'Local de teste', 'organizer' => 'Organizador de teste',
        'source' => 'https://agenda.guia-sc.test/fonte', 'url' => 'https://agenda.guia-sc.test/evento/' . $suffix,
    ];
    $revision = 1;
    add_filter('pre_http_request', static function ($pre, array $request, string $url) use (&$row, &$revision) {
        if ($url !== GSC_AGENDA_FEED_URL) {
            return $pre;
        }
        $etag = '"qa-' . $revision . '"';
        return [
            'headers' => ['etag' => $etag],
            'response' => ['code' => ($request['headers']['If-None-Match'] ?? '') === $etag ? 304 : 200],
            'body' => wp_json_encode(['events' => [$row, array_replace($row, ['id' => 'outside', 'city' => 'Outra cidade'])]]),
        ];
    }, 10, 3);
    gsc_test_check(gsc_import_event_feed() === [1, 0], 'Fonte editorial importa apenas evento de São Carlos para revisão');
    gsc_test_check(gsc_import_event_feed() === [0, 0], 'Consulta incremental evita duplicatas');
    $row['place'] = 'Outro local';
    $revision = 2;
    gsc_test_check(gsc_import_event_feed() === [0, 1], 'Mudança na fonte aparece para conferência editorial');
    return;
}

if ($mode === 'public-listing-address') {
    $id = absint($args[1] ?? 0);
    gsc_test_check(get_post_type($id) === GSC_BUSINESS && str_contains(get_the_title($id), $suffix), 'Perfil local para validar endereço público');
    $previous = gsc_profile($id);
    gsc_save_profile($id, array_replace($previous, ['address_public' => true]), $previous);
    wp_set_current_user($account('administrator')->ID);
    $request = new WP_REST_Request('POST', '/wp/v2/gsc_negocio/' . $id);
    $request->set_param('gsc_weekly_hours', ['mon' => 'Fechado', 'fri' => '9h às 18h']);
    $request->set_param('gsc_public_whatsapp', '+55 16 99999-0000');
    $response = rest_do_request($request);
    gsc_test_check($response->get_status() === 200 && gsc_weekly_hours($id)['fri'] === '9h às 18h'
        && gsc_public_business($id)['contact']['whatsapp'] === '5516999990000', 'Edição REST autorizada preserva horários e WhatsApp público');
    return;
}

if ($mode === 'search-plans') {
    global $wpdb;
    $admin = $account('administrator');
    $category = (int) get_term_by('slug', 'casa-e-servicos', GSC_CATEGORY)->term_id;
    $other_category = (int) get_term_by('slug', 'gastronomia', GSC_CATEGORY)->term_id;
    $keyword = 'busca-' . $suffix;
    $today = wp_date('Y-m-d');
    $ids = [];
    foreach (['premium-destaque', 'premium-pago', 'basico', 'free', 'vencido', 'sandbox', 'categoria-diferente'] as $offset => $name) {
        $created = time() - (7 - $offset) * DAY_IN_SECONDS;
        $id = wp_insert_post([
            'post_type' => GSC_BUSINESS, 'post_status' => 'draft', 'post_author' => $admin->ID,
            'post_title' => $name . ' ' . $suffix, 'post_content' => $keyword,
            'post_date' => wp_date('Y-m-d H:i:s', $created), 'post_date_gmt' => gmdate('Y-m-d H:i:s', $created),
        ], true);
        gsc_test_check(!is_wp_error($id), 'Perfil criado para validar a busca');
        wp_set_object_terms($id, [$name === 'categoria-diferente' ? $other_category : $category], GSC_CATEGORY);
        wp_update_post(['ID' => $id, 'post_status' => 'publish']);
        $ids[$name] = $id;
    }
    wp_set_current_user($admin->ID);
    foreach (['premium-destaque' => 'premium', 'basico' => 'basic', 'categoria-diferente' => 'premium'] as $name => $plan) {
        $id = $ids[$name];
        $_POST = ['gsc_search_plan_nonce' => wp_create_nonce('gsc_search_plan_' . $id), 'gsc_search_plan' => [$plan => $today]];
        do_action('save_post_' . GSC_BUSINESS, $id);
        gsc_test_check((int) get_post_meta($id, GSC_SEARCH_PLAN_DATES[$plan], true) > time(), 'Data do plano salva pelo administrador');
    }
    $_POST = [];
    update_post_meta($ids['vencido'], GSC_SEARCH_PLAN_DATES['premium'], time() - 1);
    foreach (['premium-pago' => 0, 'sandbox' => 1] as $name => $sandbox) {
        $insert = $wpdb->insert(gsc_payments_table(), [
            'reference' => wp_generate_uuid4(), 'listing_id' => $ids[$name], 'owner_id' => $admin->ID,
            'method' => 'pix', 'status' => 'paid', 'amount_cents' => 6990, 'duration_days' => 30,
            'created_at' => time(), 'payable_until' => time(), 'paid_at' => time(), 'benefit_until' => time() + DAY_IN_SECONDS,
            'sandbox' => $sandbox,
        ]);
        gsc_test_check($insert === 1, 'Pagamento local preparado para verificar a origem da prioridade');
    }
    wp_set_current_user(0);
    $expected = ['premium-pago', 'premium-destaque', 'basico', 'sandbox', 'vencido', 'free'];
    $results = gsc_search_posts(['text' => $keyword, 'category' => 'casa-e-servicos', 'district' => ''], 1);
    gsc_test_check(wp_list_pluck($results->posts, 'ID') === array_map(static fn ($name) => $ids[$name], $expected), 'Premium, Básico e Free ordenados dentro dos filtros');
    WP_CLI::log('SEARCH_PLANS:' . wp_json_encode(['keyword' => $keyword, 'titles' => array_map(static fn ($name) => $name . ' ' . $suffix, $expected)]));
    return;
}

if ($mode === 'premium') {
    $admin = $account('administrator');
    $business = wp_insert_post(['post_type' => GSC_BUSINESS, 'post_title' => 'Negócio Premium ' . $suffix,
        'post_status' => 'draft', 'post_author' => $admin->ID], true);
    gsc_test_check(!is_wp_error($business), 'Negócio Premium de teste criado');
    $category = get_term_by('slug', 'gastronomia', GSC_CATEGORY);
    wp_set_object_terms($business, [$category->term_id], GSC_CATEGORY);
    wp_update_post(['ID' => $business, 'post_status' => 'publish']);
    gsc_test_check((bool) gsc_premium_business($business), 'Negócio Premium publicado com categoria');
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $filename = 'premium-' . $suffix . '.webp';
    $temporary = wp_tempnam($filename);
    copy(get_theme_file_path('assets/images/praca-xv.webp'), $temporary);
    $image = media_handle_sideload(['name' => $filename, 'tmp_name' => $temporary], $business, 'Foto Premium ' . $suffix);
    gsc_test_check(!is_wp_error($image), 'Imagem Premium de teste cadastrada');
    $today = new DateTimeImmutable('today', gsc_premium_zone());
    $windows = [
        'Primeiro' => [0, 1], 'Segundo' => [-1, 0], 'Agendado' => [1, 2], 'Expirado' => [-2, -1],
    ];
    $ids = [];
    foreach ($windows as $name => [$start, $end]) {
        $title = $name . ' ' . $suffix;
        $id = wp_insert_post(['post_type' => GSC_PREMIUM_SLIDE, 'post_status' => 'publish', 'post_title' => $title], true);
        gsc_test_check(!is_wp_error($id), 'Banner criado para ' . $name);
        update_post_meta($id, '_thumbnail_id', $image);
        update_post_meta($id, '_gsc_premium_campaign', [
            'business' => $business, 'headline' => $title, 'invitation' => 'Convite de teste.', 'cta' => 'Conhecer o negócio',
            'start' => $today->modify("$start days")->format('Y-m-d'), 'last_day' => $today->modify("$end days")->format('Y-m-d'),
        ]);
        $ids[$name] = $id;
    }
    $before = gsc_premium_public_slides($today->getTimestamp() - 1);
    $now = gsc_premium_public_slides($today->getTimestamp());
    $tomorrow = gsc_premium_public_slides($today->modify('+1 day')->getTimestamp());
    gsc_test_check(count($before['slides']) === 2 && count($now['slides']) === 2
        && !str_contains(implode($now['slides']), 'Expirado ' . $suffix)
        && !str_contains(implode($now['slides']), 'Agendado ' . $suffix)
        && str_contains(implode($tomorrow['slides']), 'Agendado ' . $suffix)
        && !str_contains(implode($tomorrow['slides']), 'Segundo ' . $suffix), 'Janelas entram e saem à meia-noite de São Carlos ('
        . count($before['slides']) . ', ' . count($now['slides']) . ', ' . count($tomorrow['slides']) . ')');
    WP_CLI::log('SLIDES:' . wp_json_encode($ids));
    return;
}

if ($mode === 'cleanup') {
    global $wpdb;
    $types = [GSC_EVENT, GSC_BUSINESS];
    if (defined('GSC_PREMIUM_SLIDE')) {
        $types[] = GSC_PREMIUM_SLIDE;
    }
    $types[] = 'attachment';
    $removed = [];
    foreach ($types as $type) {
        $status = $type === 'attachment' ? 'inherit' : 'any';
        $posts = get_posts(['post_type' => $type, 'post_status' => $status, 's' => $suffix, 'numberposts' => -1]);
        foreach ($posts as $post) {
            if (str_contains($post->post_title, $suffix)) {
                if ($type === GSC_BUSINESS) {
                    $wpdb->delete(gsc_payments_table(), ['listing_id' => $post->ID]);
                }
                wp_delete_post($post->ID, true);
                $removed[] = $post->ID;
            }
        }
    }
    $order = get_option('gsc_premium_order', false);
    if (is_array($order)) {
        update_option('gsc_premium_order', array_values(array_diff($order, $removed)), false);
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach (['administrator', GSC_MODERATOR, GSC_ADVERTISER] as $role) {
        if ($user = $account($role)) {
            wp_delete_user($user->ID);
        }
    }
    $owner = get_user_by('email', 'owner-' . $suffix . '@guia-sc.test');
    if ($owner) {
        wp_delete_user($owner->ID);
    }
    return;
}

WP_CLI::error('Modo de teste inválido.');
