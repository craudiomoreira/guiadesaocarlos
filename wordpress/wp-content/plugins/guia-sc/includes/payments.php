<?php

defined('ABSPATH') || exit;

function gsc_payments_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'gsc_orders';
}

function gsc_install_payments(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = gsc_payments_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        reference char(36) NOT NULL,
        listing_id bigint unsigned NOT NULL,
        owner_id bigint unsigned NOT NULL,
        method varchar(12) NOT NULL,
        status varchar(15) NOT NULL,
        amount_cents int unsigned NOT NULL,
        duration_days smallint unsigned NOT NULL,
        sandbox tinyint unsigned NOT NULL DEFAULT 0,
        created_at bigint unsigned NOT NULL,
        payable_until bigint unsigned NOT NULL,
        paid_at bigint unsigned NOT NULL DEFAULT 0,
        benefit_until bigint unsigned NOT NULL DEFAULT 0,
        provider_id varchar(64) DEFAULT NULL,
        checkout_url text,
        receipt_mime varchar(32) DEFAULT NULL,
        receipt longblob,
        PRIMARY KEY  (id),
        UNIQUE KEY reference (reference),
        UNIQUE KEY provider_id (provider_id),
        KEY listing_state (listing_id,status,benefit_until),
        KEY pending (owner_id,listing_id,method,status,payable_until)
    ) {$charset};");
}

function gsc_plan_price(): string {
    return 'R$ ' . number_format((int) gsc_options()['premium_cents'] / 100, 2, ',', '.');
}

function gsc_plan_until(int $id): int {
    global $wpdb;
    $owner = (int) get_post_field('post_author', $id);
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT MAX(benefit_until) FROM %i WHERE listing_id = %d AND owner_id = %d AND status = 'paid' AND sandbox = 0",
        gsc_payments_table(), $id, $owner
    ));
}

function gsc_is_premium(int $id): bool {
    return gsc_plan_until($id) > time();
}

function gsc_listing_limit(int $user): int {
    global $wpdb;
    $options = gsc_options();
    $premium = $wpdb->get_var($wpdb->prepare(
        "SELECT 1 FROM %i o JOIN %i p ON p.ID = o.listing_id AND p.post_author = o.owner_id
        WHERE o.owner_id = %d AND o.status = 'paid' AND o.sandbox = 0 AND o.benefit_until > %d LIMIT 1",
        gsc_payments_table(), $wpdb->posts, $user, time()
    ));
    return (int) $options[$premium ? 'premium_limit' : 'free_limit'];
}

function gsc_methods(): array {
    $options = gsc_options();
    if (!$options['premium_cents']) {
        return [];
    }
    $methods = [];
    if ($options['pix_enabled'] && $options['pix_key']) {
        $methods['pix'] = 'Pix com conferência manual';
    }
    if ($options['mp_enabled'] && gsc_integration('GSC_MP_TOKEN') && gsc_integration('GSC_MP_WEBHOOK_SECRET')
        && ctype_digit(gsc_integration('GSC_MP_COLLECTOR_ID'))) {
        $methods['mp'] = $options['mp_sandbox'] ? 'Mercado Pago (teste)' : 'Mercado Pago';
    }
    return $methods;
}

function gsc_order(int|string $key): ?object {
    global $wpdb;
    if (is_int($key)) {
        return $wpdb->get_row($wpdb->prepare(
            'SELECT id, reference, listing_id, owner_id, method, status, amount_cents, duration_days, sandbox, created_at, payable_until, paid_at, benefit_until, provider_id, checkout_url, receipt_mime FROM %i WHERE id = %d',
            gsc_payments_table(), $key
        ));
    }
    return $wpdb->get_row($wpdb->prepare(
        'SELECT id, reference, listing_id, owner_id, method, status, amount_cents, duration_days, sandbox, created_at, payable_until, paid_at, benefit_until, provider_id, checkout_url, receipt_mime FROM %i WHERE reference = %s',
        gsc_payments_table(), $key
    ));
}

function gsc_payment_lock(int $listing, callable $operation): mixed {
    global $wpdb;
    $lock = 'gsc_pay_' . md5($wpdb->prefix . ':' . $listing);
    $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 4)', $lock));
    if ((string) $acquired !== '1') {
        return new WP_Error('busy', 'Pagamento em processamento.');
    }
    try {
        return $operation();
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}

function gsc_payment_record(int $listing, int $user, string $method, string $mime = '', string $receipt = ''): object {
    global $wpdb;
    $options = gsc_options();
    $sandbox = $method === 'mp' && $options['mp_sandbox'] ? 1 : 0;
    $table = gsc_payments_table();
    $existing = $wpdb->get_var($wpdb->prepare(
        "SELECT id FROM %i WHERE listing_id = %d AND owner_id = %d AND method = %s AND status = 'pending'
         AND sandbox = %d AND amount_cents = %d AND duration_days = %d AND payable_until >= %d ORDER BY id DESC LIMIT 1",
        $table, $listing, $user, $method, $sandbox, $options['premium_cents'], $options['premium_days'], time()
    ));
    if ($existing) {
        return gsc_order((int) $existing) ?? new WP_Error('persist', 'Não foi possível consultar a solicitação.');
    }
    $ok = $wpdb->insert($table, [
        'reference' => wp_generate_uuid4(), 'listing_id' => $listing, 'owner_id' => $user, 'method' => $method,
        'status' => 'pending', 'amount_cents' => $options['premium_cents'], 'duration_days' => $options['premium_days'],
        'sandbox' => $sandbox, 'created_at' => time(), 'payable_until' => time() + 2 * DAY_IN_SECONDS,
        'receipt_mime' => $mime ?: null, 'receipt' => $receipt ? base64_encode($receipt) : null,
    ]);
    $order = $ok ? gsc_order((int) $wpdb->insert_id) : null;
    return $order ?? new WP_Error('persist', 'Não foi possível registrar a solicitação.');
}

function gsc_paid_premium_exists_sql(int $now): string {
    global $wpdb;
    return $wpdb->prepare(
        "EXISTS (SELECT 1 FROM %i premium WHERE premium.listing_id = %i.ID
         AND premium.owner_id = %i.post_author AND premium.status = 'paid' AND premium.sandbox = 0 AND premium.benefit_until > %d)",
        gsc_payments_table(), $wpdb->posts, $wpdb->posts, $now
    );
}

add_filter('posts_orderby', static function (string $orderby, WP_Query $query): string {
    if (!$query->get('gsc_premium_first')) {
        return $orderby;
    }
    return '(' . gsc_paid_premium_exists_sql(time()) . ') DESC' . ($orderby ? ', ' . $orderby : '');
}, 10, 2);

function gsc_mp_request(string $path, ?array $payload = null): array|WP_Error {
    $args = [
        'timeout' => 12, 'redirection' => 0, 'headers' => [
            'Authorization' => 'Bearer ' . gsc_integration('GSC_MP_TOKEN'), 'Content-Type' => 'application/json',
        ],
    ];
    if ($payload !== null) {
        $args = array_merge($args, ['method' => 'POST', 'body' => wp_json_encode($payload)]);
    }
    $response = wp_remote_request('https://api.mercadopago.com' . $path, $args);
    $status = wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);
    return $status >= 200 && $status < 300 && is_array($body) ? $body : new WP_Error('gateway', 'Resposta indisponível.');
}

function gsc_mp_checkout(object $order): string|WP_Error {
    global $wpdb;
    if ($order->checkout_url) {
        return $order->checkout_url;
    }
    $back = gsc_route('checkout', ['negocio' => $order->listing_id, 'aviso' => 'retorno']);
    $notification = add_query_arg('source_news', 'webhooks', rest_url('gsc/v1/mercadopago'));
    $response = gsc_mp_request('/checkout/preferences', [
        'items' => [[
            'id' => (string) $order->listing_id, 'title' => 'Guia de São Carlos – Premium',
            'quantity' => 1, 'currency_id' => 'BRL', 'unit_price' => (int) $order->amount_cents / 100,
        ]],
        'external_reference' => $order->reference,
        'notification_url' => $notification,
        'back_urls' => ['success' => $back, 'pending' => $back, 'failure' => $back],
        'expires' => true, 'expiration_date_from' => gmdate('c', (int) $order->created_at - 60),
        'expiration_date_to' => gmdate('c', (int) $order->payable_until),
    ]);
    if (is_wp_error($response)) {
        return $response;
    }
    $url = gsc_safe_web_url($response[(int) $order->sandbox ? 'sandbox_init_point' : 'init_point'] ?? '');
    $host = wp_parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || !preg_match('/(^|\.)mercadopago\.com(\.br)?$/D', $host) || wp_parse_url($url, PHP_URL_SCHEME) !== 'https') {
        return new WP_Error('gateway', 'URL de checkout inesperada.');
    }
    if ($wpdb->update(gsc_payments_table(), ['checkout_url' => $url], ['id' => $order->id]) === false) {
        return new WP_Error('persist', 'Não foi possível salvar o checkout.');
    }
    return $url;
}

function gsc_start_payment(): never {
    check_admin_referer('gsc_start_payment');
    $listing = absint(gsc_input($_POST, 'listing'));
    $method = sanitize_key(gsc_input($_POST, 'method'));
    $user = get_current_user_id();
    $url = gsc_route('checkout', ['negocio' => $listing]);
    if (!gsc_owns($listing, $user) || get_post_status($listing) !== 'publish' || !isset(gsc_methods()[$method])) {
        wp_die('Checkout indisponível para esse perfil.', '', ['response' => 403]);
    }
    $mime = '';
    $receipt = '';
    if ($method === 'pix') {
        $file = $_FILES['receipt'] ?? [];
        if (($file['error'] ?? -1) !== UPLOAD_ERR_OK || $file['size'] > 2 * MB_IN_BYTES || !is_uploaded_file($file['tmp_name'])) {
            gsc_redirect(add_query_arg('aviso', 'arquivo', $url));
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            gsc_redirect(add_query_arg('aviso', 'arquivo', $url));
        }
        $receipt = file_get_contents($file['tmp_name']);
        if (!$receipt) {
            gsc_redirect(add_query_arg('aviso', 'arquivo', $url));
        }
    }
    $result = gsc_payment_lock($listing, static function () use ($listing, $user, $method, $mime, $receipt) {
        if (!gsc_owns($listing, $user) || get_post_status($listing) !== 'publish') {
            return new WP_Error('ownership', 'Perfil indisponível.');
        }
        $order = gsc_payment_record($listing, $user, $method, $mime, $receipt);
        if (is_wp_error($order)) {
            return $order;
        }
        return $method === 'mp' ? gsc_mp_checkout($order) : true;
    });
    if (is_string($result)) {
        wp_redirect($result, 303);
        exit;
    }
    gsc_redirect(add_query_arg('aviso', is_wp_error($result) ? 'pagamento' : 'pendente', $url));
}

add_action('admin_post_gsc_start_payment', 'gsc_start_payment');

function gsc_confirm_payment(object $original, string $payment_id, int $paid_at): bool|WP_Error {
    $result = gsc_payment_lock((int) $original->listing_id, static function () use ($original, $payment_id, $paid_at) {
        global $wpdb;
        $order = gsc_order((int) $original->id);
        if (!$order) {
            return new WP_Error('invalid', 'Pagamento desconhecido.');
        }
        if ($order->status === 'paid') {
            return hash_equals((string) $order->provider_id, $payment_id) ? 'duplicate' : new WP_Error('duplicate', 'Pedido já confirmado.');
        }
        if ($order->status !== 'pending' || $paid_at > (int) $order->payable_until || $paid_at < ((int) $order->created_at - 300)
            || !gsc_owns((int) $order->listing_id, (int) $order->owner_id)) {
            return new WP_Error('invalid', 'Pedido fora da validade ou titularidade alterada.');
        }
        $start = $order->sandbox ? $paid_at : max(time(), gsc_plan_until((int) $order->listing_id));
        $end = $start + (int) $order->duration_days * DAY_IN_SECONDS;
        $updated = $wpdb->update(gsc_payments_table(), [
            'status' => 'paid', 'paid_at' => $paid_at, 'benefit_until' => $end, 'provider_id' => $payment_id,
        ], ['id' => $order->id, 'status' => 'pending']);
        if ($updated !== 1) {
            return new WP_Error('persist', 'Pagamento não confirmado.');
        }
        return $order;
    });
    if (is_wp_error($result)) {
        return $result;
    }
    if (is_object($result) && !$result->sandbox) {
        gsc_metric('plano_convertido');
        gsc_audit((int) $result->listing_id, 'plan_paid', 'Confirmação registrada pelo meio ' . $result->method);
        $owner = get_user_by('id', (int) $result->owner_id);
        if ($owner) {
            gsc_transactional($owner->user_email, 'Pagamento Premium confirmado', 'Consulte a validade no seu painel: ' . gsc_route('painel'));
        }
    }
    return true;
}

function gsc_mp_query_id(): string {
    $matches = [];
    foreach (explode('&', $_SERVER['QUERY_STRING'] ?? '') as $pair) {
        [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
        if (urldecode($key) === 'data.id') {
            $matches[] = urldecode($value);
        }
    }
    return count($matches) === 1 && preg_match('/^\d{1,30}$/D', $matches[0]) ? $matches[0] : '';
}

function gsc_mp_webhook(WP_REST_Request $request): WP_REST_Response|WP_Error {
    $secret = gsc_integration('GSC_MP_WEBHOOK_SECRET');
    $id = gsc_mp_query_id();
    $request_id = (string) $request->get_header('x-request-id');
    $parts = [];
    foreach (explode(',', (string) $request->get_header('x-signature')) as $pair) {
        [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
        $parts[$key] = $value;
    }
    $ts = $parts['ts'] ?? '';
    $sig = $parts['v1'] ?? '';
    $valid = $secret && $id && preg_match('/^[a-z0-9_-]{1,120}$/iD', $request_id) && preg_match('/^\d{10,13}$/D', $ts)
        && preg_match('/^[a-f0-9]{64}$/D', $sig)
        && abs(time() - (strlen($ts) > 10 ? intdiv((int) $ts, 1000) : (int) $ts)) <= 1200
        && hash_equals(hash_hmac('sha256', "id:{$id};request-id:{$request_id};ts:{$ts};", $secret), $sig);
    if (!$valid) {
        return new WP_Error('gsc_signature', 'Assinatura inválida.', ['status' => 401]);
    }
    $event = $request->get_json_params();
    if (($event['type'] ?? '') !== 'payment' || (string) ($event['data']['id'] ?? '') !== $id) {
        return new WP_REST_Response(['received' => true], 200);
    }
    $payment = gsc_mp_request('/v1/payments/' . $id);
    if (is_wp_error($payment)) {
        return new WP_Error('gsc_provider', 'Resposta do provedor indisponível.', ['status' => 503]);
    }
    $reference = (string) ($payment['external_reference'] ?? '');
    $order = wp_is_uuid($reference) ? gsc_order($reference) : null;
    if (!$order || $order->method !== 'mp' || ($payment['status'] ?? '') !== 'approved') {
        return new WP_REST_Response(['received' => true], 200);
    }
    $paid_at = strtotime((string) ($payment['date_approved'] ?? ''));
    $amount = $payment['transaction_amount'] ?? null;
    if ((string) ($payment['id'] ?? '') !== $id || ($payment['currency_id'] ?? '') !== 'BRL'
        || (string) ($payment['collector_id'] ?? '') !== gsc_integration('GSC_MP_COLLECTOR_ID')
        || ($payment['live_mode'] ?? null) !== !(bool) $order->sandbox
        || !$paid_at || $paid_at > time() + 300 || !is_numeric($amount) || abs((float) $amount * 100 - $order->amount_cents) > 0.001) {
        return new WP_Error('gsc_payment', 'Dados do pagamento divergentes.', ['status' => 422]);
    }
    $confirmed = gsc_confirm_payment($order, 'mp:' . $id, $paid_at);
    if (is_wp_error($confirmed)) {
        $status = in_array($confirmed->get_error_code(), ['busy', 'persist'], true) ? 503 : 422;
        return new WP_Error('gsc_confirmation', 'Não foi possível confirmar o pagamento.', ['status' => $status]);
    }
    return new WP_REST_Response(['received' => true], 200);
}

add_action('rest_api_init', static function (): void {
    register_rest_route('gsc/v1', '/mercadopago', [
        'methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'gsc_mp_webhook',
    ]);
});

add_shortcode('gsc_checkout', static function (): string {
    global $wpdb;
    $listing = absint(gsc_input($_GET, 'negocio'));
    $tier = gsc_input($_GET, 'assinatura');
    if (isset(GSC_SUBSCRIPTION_TIERS[$tier]) && gsc_subscriptions_available()) {
        return gsc_subscription_checkout_page($tier, $listing);
    }
    if (!gsc_owns($listing) || get_post_status($listing) !== 'publish') {
        return '<p>Selecione um negócio publicado no <a href="' . esc_url(gsc_route('painel')) . '">seu painel</a>.</p>';
    }
    $methods = gsc_methods();
    $orders = $wpdb->get_results($wpdb->prepare(
        'SELECT method, status, sandbox, payable_until FROM %i WHERE listing_id = %d AND owner_id = %d ORDER BY id DESC LIMIT 5',
        gsc_payments_table(), $listing, get_current_user_id()
    ));
    ob_start();
    gsc_request_notice([
        'arquivo' => 'Envie um comprovante PDF, JPG ou PNG de até 2 MB.',
        'pendente' => 'Comprovante recebido. O pagamento está pendente de conferência.',
        'pagamento' => 'Não foi possível iniciar o pagamento. Tente novamente.',
        'retorno' => 'Retorno do pagamento recebido. A ativação depende da confirmação do provedor.',
    ]);
    ?>
    <h2><?php echo esc_html(get_the_title($listing)); ?></h2>
    <p><?php echo gsc_is_premium($listing) ? esc_html('Premium ativo até ' . wp_date('d/m/Y', gsc_plan_until($listing))) : 'Plano gratuito ativo'; ?>.</p>
    <?php if ($orders) : ?><h3>Pagamentos recentes</h3><ul><?php foreach ($orders as $order) : ?>
        <li><?php echo esc_html(($order->method === 'pix' ? 'Pix' : 'Mercado Pago') . ($order->sandbox ? ' (teste)' : '') . ' · ' . ($order->status === 'paid' ? 'Confirmado' : ($order->payable_until < time() ? 'Expirado' : 'Pendente'))); ?></li>
    <?php endforeach; ?></ul><?php endif; ?>
    <?php if (!$methods) : ?><div class="gsc-empty"><p>O checkout ainda não está disponível. Você pode continuar usando o plano gratuito.</p></div><?php endif; ?>
    <?php foreach ($methods as $method => $label) : ?>
        <section class="gsc-panel"><h3><?php echo esc_html($label); ?></h3>
        <p><?php echo esc_html(gsc_plan_price() . ' por ' . gsc_options()['premium_days'] . ' dias de destaque. Renovação por novo pagamento.'); ?></p>
        <form class="gsc-form" action="<?php echo esc_url(gsc_form_action_url('start_payment')); ?>" method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('gsc_start_payment'); ?>
            <input type="hidden" name="listing" value="<?php echo esc_attr($listing); ?>">
            <input type="hidden" name="method" value="<?php echo esc_attr($method); ?>">
            <?php if ($method === 'pix') : ?>
                <p>Chave Pix: <code><?php echo esc_html(gsc_options()['pix_key']); ?></code></p>
                <label>Comprovante <input type="file" required name="receipt" accept="application/pdf,image/jpeg,image/png"></label>
            <?php endif; ?>
            <button class="gsc-button"><?php echo esc_html($method === 'pix' ? 'Enviar para conferência' : 'Abrir checkout'); ?></button>
        </form></section>
    <?php endforeach; ?>
    <?php return ob_get_clean();
});

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_BUSINESS, 'Pagamentos', 'Pagamentos', 'manage_options', 'gsc-payments', 'gsc_payments_page');
});

function gsc_payments_page(): void {
    global $wpdb;
    $orders = $wpdb->get_results($wpdb->prepare(
        "SELECT id, listing_id, amount_cents, created_at, payable_until, status, receipt_mime FROM %i WHERE method = 'pix' ORDER BY id DESC LIMIT 100",
        gsc_payments_table()
    ));
    ?>
    <div class="wrap"><h1>Conferência Pix</h1><?php gsc_request_notice(['confirmado' => 'Pagamento confirmado.', 'erro' => 'Não foi possível confirmar. Confira o pedido, a validade e a titularidade.']); ?>
    <table class="widefat striped"><thead><tr><th>Pedido</th><th>Negócio</th><th>Valor</th><th>Situação</th><th>Comprovante</th><th>Conferência</th></tr></thead><tbody>
    <?php foreach ($orders as $order) : ?>
        <tr><td><?php echo esc_html($order->id); ?></td><td><?php echo esc_html(get_the_title((int) $order->listing_id)); ?></td>
        <td><?php echo esc_html('R$ ' . number_format($order->amount_cents / 100, 2, ',', '.')); ?></td>
        <td><?php echo esc_html($order->status === 'paid' ? 'Confirmado' : ($order->payable_until < time() ? 'Expirado' : 'Pendente')); ?></td>
        <td><?php if ($order->receipt_mime) : ?><a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'gsc_receipt', 'id' => $order->id], admin_url('admin-post.php')), 'gsc_receipt_' . $order->id)); ?>">Baixar</a><?php endif; ?></td>
        <td><?php if ($order->status === 'pending' && $order->payable_until >= time()) : ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php gsc_action_form('gsc_confirm_pix'); ?><input type="hidden" name="id" value="<?php echo esc_attr($order->id); ?>">
                <label><input type="checkbox" name="checked" required> Crédito conferido</label> <button class="button">Confirmar</button>
            </form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php
}

add_action('admin_post_gsc_receipt', static function (): void {
    global $wpdb;
    $id = absint(gsc_input($_GET, 'id'));
    check_admin_referer('gsc_receipt_' . $id);
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $row = $wpdb->get_row($wpdb->prepare('SELECT receipt, receipt_mime FROM %i WHERE id = %d', gsc_payments_table(), $id));
    $ext = $row ? match ($row->receipt_mime) {
        'image/png' => 'png', 'image/jpeg' => 'jpg', 'application/pdf' => 'pdf', default => '',
    } : '';
    if (!$ext || !$row->receipt) {
        wp_die('Comprovante indisponível.', '', ['response' => 404]);
    }
    nocache_headers();
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="comprovante-' . $id . '.' . $ext . '"');
    echo base64_decode($row->receipt, true);
    exit;
});

add_action('admin_post_gsc_confirm_pix', static function (): void {
    check_admin_referer('gsc_confirm_pix');
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $order = gsc_order(absint(gsc_input($_POST, 'id')));
    $result = $order && $order->method === 'pix' && !empty($_POST['checked']) && $order->receipt_mime
        ? gsc_confirm_payment($order, 'pix:' . $order->id, time()) : false;
    gsc_redirect(add_query_arg([
        'post_type' => GSC_BUSINESS, 'page' => 'gsc-payments', 'aviso' => $result === true ? 'confirmado' : 'erro',
    ], admin_url('edit.php')));
});
