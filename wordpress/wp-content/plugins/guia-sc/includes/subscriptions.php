<?php

defined('ABSPATH') || exit;

const GSC_SUBSCRIPTION_TIERS = [
    'basic' => ['label' => 'Básico', 'cents' => 1990],
    'premium' => ['label' => 'Premium', 'cents' => 3990],
];

function gsc_subscriptions_table(): string {
    global $wpdb;
    return $wpdb->prefix . 'gsc_subscriptions';
}

function gsc_install_subscriptions(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = gsc_subscriptions_table();
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$table} (
        listing_id bigint unsigned NOT NULL,
        owner_id bigint unsigned NOT NULL,
        reference char(36) NOT NULL,
        email_hash char(64) NOT NULL,
        tier varchar(12) NOT NULL,
        amount_cents int unsigned NOT NULL,
        provider_id varchar(64) DEFAULT NULL,
        status varchar(16) NOT NULL,
        benefit_until bigint unsigned NOT NULL DEFAULT 0,
        next_check bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (listing_id),
        UNIQUE KEY reference (reference),
        UNIQUE KEY provider_id (provider_id),
        KEY next_check (next_check),
        KEY tier_validity (tier,benefit_until)
    ) {$charset};");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        update_option('gsc_subscriptions_schema', '1', false);
    }
}

function gsc_subscription_token(): string {
    $token = gsc_integration('GSC_MP_SUBSCRIPTIONS_TOKEN') ?: gsc_integration('GSC_MP_TOKEN');
    return str_starts_with($token, 'APP_USR-') ? $token : '';
}

function gsc_subscriptions_available(): bool {
    return (string) get_option('gsc_subscriptions_schema') === '1'
        && (bool) get_option('gsc_subscriptions_enabled') && gsc_subscription_token() !== '';
}

function gsc_subscription_read(int $listing): ?object {
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE listing_id = %d', gsc_subscriptions_table(), $listing));
}

function gsc_subscription_api(string $path, ?array $payload = null, string $reference = ''): array|WP_Error {
    $token = gsc_subscription_token();
    if ($token === '') {
        return new WP_Error('gsc_subscription_config');
    }
    $args = ['headers' => ['Authorization' => 'Bearer ' . $token], 'timeout' => 8, 'redirection' => 0];
    if ($payload !== null) {
        $args['method'] = 'POST';
        $args['headers']['Content-Type'] = 'application/json';
        $args['headers']['X-Idempotency-Key'] = $reference;
        $args['body'] = wp_json_encode($payload);
    }
    $response = wp_remote_request('https://api.mercadopago.com' . $path, $args);
    if (is_wp_error($response)) {
        return $response;
    }
    $status = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_BIGINT_AS_STRING);
    return $status >= 200 && $status < 300 && is_array($data) ? $data : new WP_Error('gsc_subscription_provider', '', $status);
}

function gsc_subscription_id(string $value): bool {
    return preg_match('/^[a-f0-9]{32}$/D', $value) === 1;
}

function gsc_subscription_cents(mixed $amount): ?int {
    if ((!is_string($amount) && !is_int($amount) && !is_float($amount))
        || !preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', (string) $amount)) {
        return null;
    }
    return (int) round((float) $amount * 100);
}

function gsc_subscription_matches(array $data, object $order): bool {
    $recurring = $data['auto_recurring'] ?? [];
    return gsc_subscription_id((string) ($data['id'] ?? ''))
        && (!$order->provider_id || $data['id'] === $order->provider_id)
        && ($data['external_reference'] ?? '') === $order->reference
        && (int) ($recurring['frequency'] ?? 0) === 1
        && ($recurring['frequency_type'] ?? '') === 'months'
        && ($recurring['currency_id'] ?? '') === 'BRL'
        && gsc_subscription_cents($recurring['transaction_amount'] ?? null) === (int) $order->amount_cents;
}

function gsc_subscription_checkout_url(string $id): string {
    return 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_id=' . $id;
}

function gsc_subscription_create(int $listing, int $owner, string $tier, string $email): string|WP_Error {
    global $wpdb;
    $table = gsc_subscriptions_table();
    $hash = hash_hmac('sha256', strtolower($email), wp_salt('auth'));
    $order = gsc_subscription_read($listing);
    if ($order && $order->status === 'cancelled' && (int) $order->benefit_until <= time()) {
        if ($wpdb->delete($table, ['listing_id' => $listing, 'reference' => $order->reference]) !== 1) {
            return new WP_Error('gsc_subscription_storage');
        }
        $order = null;
    }
    if ($order && ((int) $order->owner_id !== $owner || $order->tier !== $tier)) {
        return new WP_Error('gsc_subscription_existing');
    }
    if ($order && $order->provider_id) {
        return $order->status === 'pending' && gsc_subscription_id($order->provider_id)
            ? gsc_subscription_checkout_url($order->provider_id) : new WP_Error('gsc_subscription_existing');
    }

    $new = $order === null;
    if ($new) {
        $order = (object) [
            'listing_id' => $listing, 'owner_id' => $owner, 'reference' => wp_generate_uuid4(),
            'email_hash' => $hash, 'tier' => $tier, 'amount_cents' => GSC_SUBSCRIPTION_TIERS[$tier]['cents'],
            'status' => 'creating',
        ];
        if ($wpdb->insert($table, (array) $order) !== 1) {
            return new WP_Error('gsc_subscription_storage');
        }
        $order->provider_id = null;
        $details = gsc_subscription_api('/preapproval', [
            'reason' => 'Guia de São Carlos - ' . GSC_SUBSCRIPTION_TIERS[$tier]['label'],
            'external_reference' => $order->reference,
            'payer_email' => $email,
            'status' => 'pending',
            'back_url' => gsc_route('checkout', ['negocio' => $listing, 'assinatura' => $tier, 'assinatura_retorno' => 1]),
            'auto_recurring' => [
                'currency_id' => 'BRL', 'frequency' => 1, 'frequency_type' => 'months',
                'transaction_amount' => $order->amount_cents / 100,
            ],
        ], $order->reference);
        if (is_wp_error($details) && in_array($details->get_error_data(), [400, 401, 403, 422], true)) {
            $wpdb->delete($table, ['listing_id' => $listing, 'reference' => $order->reference]);
        }
    } else {
        if (!hash_equals($order->email_hash, $hash)) {
            return new WP_Error('gsc_subscription_email');
        }
        // Recover the provider record after an ambiguous creation response. Do not create a second subscription.
        $found = gsc_subscription_api('/preapproval/search?' . http_build_query(['payer_email' => $email, 'limit' => 50]));
        $details = new WP_Error('gsc_subscription_retry');
        foreach (($found instanceof WP_Error ? [] : ($found['results'] ?? [])) as $candidate) {
            if (is_array($candidate) && gsc_subscription_matches($candidate, $order)) {
                $details = $candidate;
                break;
            }
        }
    }
    if (is_wp_error($details) || !gsc_subscription_matches($details, $order)
        || !in_array($details['status'] ?? '', ['pending', 'authorized', 'paused', 'cancelled'], true)) {
        return new WP_Error('gsc_subscription_retry');
    }
    if ($wpdb->update($table, ['provider_id' => $details['id'], 'status' => $details['status'], 'next_check' => time()],
        ['listing_id' => $listing, 'reference' => $order->reference]) !== 1) {
        return new WP_Error('gsc_subscription_storage');
    }
    return $details['status'] === 'pending' ? gsc_subscription_checkout_url($details['id']) : new WP_Error('gsc_subscription_existing');
}

function gsc_subscription_period_end(string $billing_date): int {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $billing_date)) {
        return 0;
    }
    try {
        $date = (new DateTimeImmutable($billing_date))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    } catch (Exception $exception) {
        return 0;
    }
    $next = $date->modify('first day of next month');
    return $next->setDate((int) $next->format('Y'), (int) $next->format('n'),
        min((int) $date->format('j'), (int) $next->format('t')))->getTimestamp();
}

function gsc_subscription_invoice_end(array $invoice, object $order, int $now): int {
    if (($invoice['preapproval_id'] ?? '') !== $order->provider_id || ($invoice['currency_id'] ?? '') !== 'BRL'
        || gsc_subscription_cents($invoice['transaction_amount'] ?? null) !== (int) $order->amount_cents
        || ($invoice['payment']['status'] ?? '') !== 'approved'
        || !ctype_digit((string) ($invoice['payment']['id'] ?? ''))) {
        return 0;
    }
    $date = (string) ($invoice['debit_date'] ?? '');
    $debit = strtotime($date);
    if ($debit === false || $debit > $now + DAY_IN_SECONDS) {
        return 0;
    }
    return gsc_subscription_period_end($date);
}

function gsc_subscription_paid_until(object $order, array $provider, int $now): int|WP_Error {
    $last = 0;
    $offset = 0;
    do {
        $invoices = gsc_subscription_api('/authorized_payments/search?' . http_build_query([
            'preapproval_id' => $order->provider_id, 'limit' => 10, 'offset' => $offset,
        ]));
        if (is_wp_error($invoices)) {
            return $invoices;
        }
        $results = $invoices['results'] ?? null;
        if (!is_array($results) || !isset($invoices['paging']['total'])) {
            return new WP_Error('gsc_subscription_invoices');
        }
        foreach ($results as $invoice) {
            if (!is_array($invoice) || ($end = gsc_subscription_invoice_end($invoice, $order, $now)) <= max($now, $last)) {
                continue;
            }
            $payment_id = (string) $invoice['payment']['id'];
            $payment = gsc_subscription_api('/v1/payments/' . $payment_id);
            if (is_wp_error($payment)) {
                return $payment;
            }
            if ((string) ($payment['id'] ?? '') === $payment_id
                && ($payment['status'] ?? '') === 'approved'
                && ($payment['live_mode'] ?? false) === true
                && ($payment['currency_id'] ?? '') === 'BRL'
                && !empty($provider['collector_id'])
                && (string) ($payment['collector_id'] ?? '') === (string) $provider['collector_id']
                && gsc_subscription_cents($payment['transaction_amount'] ?? null) === (int) $order->amount_cents
                && gsc_subscription_cents($payment['transaction_amount_refunded'] ?? 0) === 0) {
                $last = $end;
            }
        }
        $offset += count($results);
        if (!$results && $offset < (int) $invoices['paging']['total']) {
            return new WP_Error('gsc_subscription_pagination');
        }
    } while ($offset < (int) $invoices['paging']['total'] && $offset < 500);
    return $offset < (int) $invoices['paging']['total'] ? new WP_Error('gsc_subscription_pagination') : $last;
}

function gsc_subscription_reconcile(int $listing): bool|WP_Error {
    return gsc_payment_lock($listing, static function () use ($listing): bool|WP_Error {
        global $wpdb;
        $order = gsc_subscription_read($listing);
        if (!$order || !gsc_subscription_id((string) $order->provider_id)) {
            return false;
        }
        $table = gsc_subscriptions_table();
        $key = ['listing_id' => $listing, 'reference' => $order->reference];
        $now = time();
        // Move this row to the back of the queue even if the API is temporarily unavailable.
        if ($wpdb->update($table, ['next_check' => $now + 300], $key) === false) {
            return new WP_Error('gsc_subscription_storage');
        }
        $provider = gsc_subscription_api('/preapproval/' . $order->provider_id);
        if (is_wp_error($provider) || !gsc_subscription_matches($provider, $order)) {
            return new WP_Error('gsc_subscription_provider');
        }
        $status = $provider['status'] ?? '';
        if (!in_array($status, ['pending', 'authorized', 'paused', 'cancelled'], true)) {
            return new WP_Error('gsc_subscription_status');
        }
        $until = 0;
        if ($status !== 'pending') {
            $until = gsc_subscription_paid_until($order, $provider, $now);
            if (is_wp_error($until)) {
                return $until;
            }
        }
        $next_check = $now + 120;
        if ($status === 'pending') {
            $created = strtotime((string) ($provider['date_created'] ?? ''));
            if ($created && $created < $now - HOUR_IN_SECONDS) {
                $next_check = $now + ($created < $now - DAY_IN_SECONDS ? 3600 : 900);
            }
        } elseif ($until) {
            $next_debit = strtotime((string) ($provider['next_payment_date'] ?? '')) ?: $until;
            $next_check = min($now + 3600, max($next_check, min($until, $next_debit)));
        }
        $write = [
            'status' => $status,
            'benefit_until' => $until,
            'next_check' => $status === 'cancelled' && !$until ? 0 : $next_check,
        ];
        return $wpdb->update($table, $write, $key) !== false;
    });
}

add_filter('cron_schedules', static function (array $schedules): array {
    $schedules['gsc_subscription_minute'] = ['interval' => 60, 'display' => 'A cada minuto'];
    return $schedules;
});

add_action('init', static function (): void {
    if ((bool) get_option('gsc_subscriptions_enabled') && gsc_subscription_token() !== ''
        && (string) get_option('gsc_subscriptions_schema') !== '1') {
        gsc_payment_lock(0, static function (): void {
            if ((string) get_option('gsc_subscriptions_schema') !== '1') {
                gsc_install_subscriptions();
            }
        });
    }
    if (gsc_subscriptions_available() && !wp_next_scheduled('gsc_subscriptions_reconcile')) {
        wp_schedule_event(time() + 60, 'gsc_subscription_minute', 'gsc_subscriptions_reconcile');
    }
});

add_action('gsc_subscriptions_reconcile', static function (): void {
    global $wpdb;
    if (!gsc_subscriptions_available()) {
        return;
    }
    $listings = $wpdb->get_col($wpdb->prepare(
        'SELECT listing_id FROM %i WHERE next_check > 0 AND next_check <= %d ORDER BY next_check LIMIT 5',
        gsc_subscriptions_table(), time()
    ));
    $deadline = microtime(true) + 12;
    foreach ($listings as $listing) {
        if (microtime(true) >= $deadline) {
            break;
        }
        gsc_subscription_reconcile((int) $listing);
    }
});

function gsc_subscription_checkout_page(string $tier, int $listing): string {
    $owner = get_current_user_id();
    $url = gsc_route('checkout', ['assinatura' => $tier]);
    $label = GSC_SUBSCRIPTION_TIERS[$tier]['label'];
    if (!$listing) {
        $profiles = get_posts([
            'post_type' => GSC_BUSINESS, 'post_status' => 'publish', 'author' => $owner,
            'has_password' => false, 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC',
        ]);
        $html = '<h2>Escolha o perfil para o plano ' . esc_html($label) . '</h2>';
        if (!$profiles) {
            return $html . '<p>Cadastre um negócio e aguarde a publicação do perfil. <a href="' . esc_url(gsc_route('painel')) . '">Abrir meu painel</a></p>';
        }
        $html .= '<ul>';
        foreach ($profiles as $profile) {
            $html .= '<li><a href="' . esc_url(add_query_arg('negocio', $profile->ID, $url)) . '">'
                . esc_html(get_the_title($profile)) . '</a></li>';
        }
        return $html . '</ul>';
    }
    $post = get_post($listing);
    if (!gsc_owns($listing, $owner) || !$post || $post->post_status !== 'publish' || $post->post_password !== '') {
        return '<p>Selecione um perfil publicado da sua conta. <a href="' . esc_url($url) . '">Escolher perfil</a></p>';
    }

    $order = gsc_subscription_read($listing);
    if ($order && (int) $order->owner_id === $owner && $order->provider_id
        && gsc_input($_GET, 'assinatura_retorno') === '1'
        && !get_transient('gsc_subscription_refresh_' . $listing)) {
        set_transient('gsc_subscription_refresh_' . $listing, 1, MINUTE_IN_SECONDS);
        gsc_subscription_reconcile($listing);
        $order = gsc_subscription_read($listing);
    }
    $messages = [
        'retry' => 'Não foi possível abrir o checkout. Tente novamente com o mesmo e-mail do Mercado Pago.',
        'email' => 'Informe o e-mail do Mercado Pago usado na primeira tentativa.',
        'existing' => 'Este perfil já tem uma assinatura. Gerencie a renovação na sua conta do Mercado Pago.',
        'update' => 'O status mais recente está abaixo.',
        'check_error' => 'O Mercado Pago está indisponível para consulta. Tente novamente em instantes.',
    ];
    $message = $messages[gsc_input($_GET, 'assinatura_aviso')] ?? '';
    $active = $order && (int) $order->owner_id === $owner && (int) $order->benefit_until > time();
    $blocked = $order && ($order->status !== 'cancelled' || $active)
        && ((int) $order->owner_id !== $owner || $order->tier !== $tier || in_array($order->status, ['authorized', 'paused', 'cancelled'], true));
    $action = admin_url('admin-post.php');
    ob_start();
    ?>
    <section class="gsc-panel">
        <h2><?php echo esc_html($label . ' · ' . get_the_title($listing)); ?></h2>
        <p>R$ <?php echo esc_html(number_format(GSC_SUBSCRIPTION_TIERS[$tier]['cents'] / 100, 2, ',', '.')); ?>/mês pelo Mercado Pago.</p>
        <?php if ($message) : ?><p role="status"><?php echo esc_html($message); ?></p><?php endif; ?>
        <?php if ($active) : ?>
            <p><?php echo esc_html(GSC_SUBSCRIPTION_TIERS[$order->tier]['label'] . ' ativo até ' . wp_date('d/m/Y', (int) $order->benefit_until)); ?>.</p>
        <?php elseif ($order && (int) $order->owner_id === $owner && in_array($order->status, ['pending', 'authorized'], true)) : ?>
            <p>Aguardando a confirmação do pagamento pelo Mercado Pago.</p>
        <?php endif; ?>
        <?php if (!$blocked) : ?>
            <form class="gsc-form" method="post" action="<?php echo esc_url($action); ?>">
                <input type="hidden" name="action" value="gsc_subscription_start">
                <input type="hidden" name="listing" value="<?php echo esc_attr($listing); ?>">
                <input type="hidden" name="tier" value="<?php echo esc_attr($tier); ?>">
                <?php wp_nonce_field('gsc_subscription_' . $listing . '_' . $tier); ?>
                <?php if (!$order || !$order->provider_id || $order->status === 'cancelled') : ?>
                    <label>E-mail da sua conta no Mercado Pago
                        <input type="email" name="payer_email" autocomplete="email" required>
                    </label>
                <?php endif; ?>
                <button class="gsc-button">Ir ao Mercado Pago</button>
            </form>
        <?php endif; ?>
        <?php if ($order && (int) $order->owner_id === $owner && $order->provider_id) : ?>
            <form method="post" action="<?php echo esc_url($action); ?>">
                <input type="hidden" name="action" value="gsc_subscription_refresh">
                <input type="hidden" name="listing" value="<?php echo esc_attr($listing); ?>">
                <input type="hidden" name="tier" value="<?php echo esc_attr($tier); ?>">
                <?php wp_nonce_field('gsc_subscription_' . $listing . '_' . $tier); ?>
                <button class="gsc-button gsc-button--outline">Consultar pagamento</button>
            </form>
        <?php endif; ?>
        <p><a href="<?php echo esc_url(gsc_route('painel')); ?>">Voltar ao meu painel</a></p>
    </section>
    <?php
    return (string) ob_get_clean();
}

foreach (['start', 'refresh'] as $gsc_subscription_action) {
    add_action('admin_post_gsc_subscription_' . $gsc_subscription_action, static function () use ($gsc_subscription_action): never {
        $listing = absint(gsc_input($_POST, 'listing'));
        $tier = gsc_input($_POST, 'tier');
        $owner = get_current_user_id();
        $post = get_post($listing);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !$listing || !gsc_subscriptions_available() || !isset(GSC_SUBSCRIPTION_TIERS[$tier])
            || !wp_verify_nonce(gsc_input($_POST, '_wpnonce'), 'gsc_subscription_' . $listing . '_' . $tier)
            || !gsc_owns($listing, $owner) || !$post || $post->post_status !== 'publish' || $post->post_password !== '') {
            wp_die('Assinatura indisponível para este perfil.', '', ['response' => 403]);
        }
        $back = gsc_route('checkout', ['negocio' => $listing, 'assinatura' => $tier]);
        if ($gsc_subscription_action === 'refresh') {
            $order = gsc_subscription_read($listing);
            if ($order && (int) $order->owner_id === $owner && $order->provider_id
                && !get_transient('gsc_subscription_refresh_' . $listing)) {
                set_transient('gsc_subscription_refresh_' . $listing, 1, MINUTE_IN_SECONDS);
                $result = gsc_subscription_reconcile($listing);
            }
            $notice = isset($result) && is_wp_error($result) ? 'check_error' : 'update';
            gsc_redirect(add_query_arg('assinatura_aviso', $notice, $back));
        }
        $email = trim(gsc_input($_POST, 'payer_email'));
        $result = gsc_payment_lock($listing, static function () use ($listing, $owner, $tier, $email): string|WP_Error {
            $order = gsc_subscription_read($listing);
            if ((!$order || !$order->provider_id || $order->status === 'cancelled') && !is_email($email)) {
                return new WP_Error('gsc_subscription_email');
            }
            return gsc_subscription_create($listing, $owner, $tier, $email);
        });
        if (is_string($result)) {
            wp_redirect($result, 303);
            exit;
        }
        $code = $result->get_error_code();
        $message = ['gsc_subscription_existing' => 'existing', 'gsc_subscription_email' => 'email'][$code] ?? 'retry';
        gsc_redirect(add_query_arg('assinatura_aviso', $message, $back));
    });
}
unset($gsc_subscription_action);
