<?php

defined('ABSPATH') || exit;

const GSC_GMAIL_SEND_SCOPE = 'https://www.googleapis.com/auth/gmail.send';
const GSC_GMAIL_REFRESH_OPTION = 'gsc_gmail_refresh_token';

function gsc_gmail_callback_url(): string {
    return add_query_arg('action', 'gsc_gmail_return', admin_url('admin-post.php'));
}

function gsc_gmail_selected(): bool {
    return gsc_google_setting('GSC_TRANSACTIONAL_TRANSPORT') === 'gmail';
}

function gsc_gmail_config(): array {
    $client = gsc_google_setting('GSC_GMAIL_CLIENT_ID');
    $secret = gsc_google_setting('GSC_GMAIL_CLIENT_SECRET');
    $from = gsc_google_setting('GSC_GMAIL_FROM_EMAIL');
    $reply_to = gsc_google_setting('GSC_GMAIL_REPLY_TO');
    $key = base64_decode(gsc_google_setting('GSC_GMAIL_TOKEN_KEY'), true);
    if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')
        || $key === false || strlen($key) !== 32 || $client === '' || $client === gsc_google_setting('GSC_GOOGLE_CLIENT_ID')
        || $secret === '' || !is_email($from) || ($reply_to !== '' && !is_email($reply_to))) {
        return [];
    }
    return [
        'client' => $client, 'secret' => $secret, 'from' => $from, 'reply_to' => $reply_to, 'key' => $key,
        'name' => gsc_google_setting('GSC_GMAIL_FROM_NAME') ?: gsc_options()['name'],
    ];
}

function gsc_gmail_token_context(array $config, string $purpose): string {
    // Changing the OAuth client, sender, or token purpose invalidates stored ciphertext.
    return 'gsc-gmail-v1|' . $purpose . '|' . $config['client'] . '|' . strtolower($config['from']);
}

function gsc_gmail_encrypt(string $token, array $config, string $purpose): string {
    $iv = random_bytes(12);
    $encrypted = openssl_encrypt($token, 'aes-256-gcm', $config['key'], OPENSSL_RAW_DATA, $iv, $tag, gsc_gmail_token_context($config, $purpose), 16);
    return $encrypted === false ? '' : base64_encode($iv . $tag . $encrypted);
}

function gsc_gmail_decrypt(string $stored, array $config, string $purpose): string {
    $bytes = base64_decode($stored, true);
    if ($bytes === false || strlen($bytes) <= 28) {
        return '';
    }
    $token = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $config['key'], OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16), gsc_gmail_token_context($config, $purpose));
    return $token === false ? '' : $token;
}

function gsc_gmail_valid_token(mixed $token): bool {
    return is_string($token) && strlen($token) <= 4096 && preg_match('/^[A-Za-z0-9._~+\/-]+=*$/D', $token) === 1;
}

function gsc_gmail_settings_url(string $notice = ''): string {
    $url = add_query_arg('page', 'gsc-gmail', admin_url('options-general.php'));
    return $notice ? add_query_arg('aviso', $notice, $url) : $url;
}

add_action('admin_menu', static function (): void {
    add_options_page('Gmail transacional', 'Gmail transacional', 'manage_options', 'gsc-gmail', 'gsc_gmail_settings');
});

function gsc_gmail_settings(): void {
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $config = gsc_gmail_config();
    $stored = (string) get_option(GSC_GMAIL_REFRESH_OPTION, '');
    $connected = $config && gsc_gmail_valid_token(gsc_gmail_decrypt($stored, $config, 'refresh'));
    $notices = [
        'conectado' => 'Autorização salva. O Gmail renova o acesso automaticamente quando necessário.',
        'desconectado' => 'A autorização foi removida deste site.',
        'erro' => 'Não foi possível salvar a autorização do Gmail. Confira as credenciais, a conta escolhida e a permissão de envio.',
    ];
    ?>
    <div class="wrap">
        <h1>Gmail transacional</h1>
        <?php gsc_request_notice($notices); ?>
        <p>Transporte selecionado para mensagens do Guia <strong><?php echo gsc_gmail_selected() ? 'Gmail' : 'WordPress'; ?></strong></p>
        <p>URL de redirecionamento no Google Cloud <code><?php echo esc_html(gsc_gmail_callback_url()); ?></code></p>
        <?php if ($config) : ?>
            <p>Autorize a conta <strong><?php echo esc_html($config['from']); ?></strong>. A permissão solicitada é de envio de e-mails.</p>
            <p><?php echo $connected ? 'Autorização salva no site.' : 'Aguardando autorização.'; ?></p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <?php gsc_action_form('gsc_gmail_connect'); ?>
                <?php submit_button($connected ? 'Autorizar novamente' : 'Autorizar Gmail', 'primary', 'submit', false); ?>
            </form>
        <?php else : ?>
            <p>Preencha a configuração do Gmail no servidor para autorizar uma conta.</p>
        <?php endif; ?>
        <?php if ($stored !== '') : ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <?php gsc_action_form('gsc_gmail_disconnect'); ?>
                <?php submit_button('Remover autorização do site', 'secondary', 'submit', false); ?>
            </form>
        <?php endif; ?>
    </div>
    <?php
}

function gsc_gmail_admin(?string $action = null): void {
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    if (!current_user_can('manage_options') || gsc_google_session_binding() === '') {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    if ($action !== null) {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('Método não permitido.', '', ['response' => 405]);
        }
        check_admin_referer($action);
    }
}

add_action('admin_post_gsc_gmail_connect', static function (): void {
    gsc_gmail_admin('gsc_gmail_connect');
    $config = gsc_gmail_config();
    if (!$config || (!is_ssl() && wp_get_environment_type() !== 'local')) {
        gsc_redirect(gsc_gmail_settings_url('erro'));
    }
    $state = bin2hex(random_bytes(24));
    $verifier = bin2hex(random_bytes(32));
    if (!set_transient('gsc_gmail_state_' . $state, [
        'verifier' => $verifier, 'user' => get_current_user_id(), 'binding' => gsc_google_session_binding(),
        'config' => gsc_gmail_token_context($config, 'authorization'),
    ], 8 * MINUTE_IN_SECONDS)) {
        gsc_redirect(gsc_gmail_settings_url('erro'));
    }
    gsc_google_authorize([
        'client_id' => $config['client'], 'redirect_uri' => gsc_gmail_callback_url(), 'scope' => GSC_GMAIL_SEND_SCOPE,
        'state' => $state, 'login_hint' => $config['from'], 'access_type' => 'offline', 'prompt' => 'consent',
    ], $verifier);
});

add_action('admin_post_gsc_gmail_return', static function (): void {
    gsc_gmail_admin();
    $config = gsc_gmail_config();
    $state = gsc_input($_GET, 'state');
    $code = gsc_input($_GET, 'code');
    $failure = gsc_gmail_settings_url('erro');
    if (!$config || (!is_ssl() && wp_get_environment_type() !== 'local') || !preg_match('/^[a-f0-9]{48}$/D', $state)) {
        gsc_redirect($failure);
    }
    $key = 'gsc_gmail_state_' . $state;
    $session = get_transient($key);
    if (!is_array($session) || $session['user'] !== get_current_user_id()
        || !hash_equals($session['binding'], gsc_google_session_binding())
        || !delete_transient($key) || $session['config'] !== gsc_gmail_token_context($config, 'authorization')
        || $code === '' || strlen($code) > 4096 || isset($_GET['error'])) {
        gsc_redirect($failure);
    }
    $result = gsc_google_token([
        'grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $session['verifier'],
        'redirect_uri' => gsc_gmail_callback_url(),
    ], $config['client'], $config['secret']);
    if (is_wp_error($result) || ($result['scope'] ?? '') !== GSC_GMAIL_SEND_SCOPE || !gsc_gmail_valid_token($result['refresh_token'] ?? null)) {
        gsc_redirect($failure);
    }
    $encrypted = gsc_gmail_encrypt($result['refresh_token'], $config, 'refresh');
    if ($encrypted === '' || !update_option(GSC_GMAIL_REFRESH_OPTION, $encrypted, false)) {
        gsc_redirect($failure);
    }
    gsc_redirect(gsc_gmail_settings_url('conectado'));
});

add_action('admin_post_gsc_gmail_disconnect', static function (): void {
    gsc_gmail_admin('gsc_gmail_disconnect');
    delete_option(GSC_GMAIL_REFRESH_OPTION);
    gsc_redirect(gsc_gmail_settings_url('desconectado'));
});

function gsc_gmail_access_token(array $config, string $refresh, string $cache_key): string|WP_Error {
    $cached = gsc_gmail_decrypt((string) get_transient($cache_key), $config, 'access');
    if (gsc_gmail_valid_token($cached)) {
        return $cached;
    }
    $result = gsc_google_token([
        'grant_type' => 'refresh_token', 'refresh_token' => $refresh,
    ], $config['client'], $config['secret']);
    if (is_wp_error($result)) {
        return new WP_Error($result->get_error_code() === 'google_invalid_grant' ? 'gmail_reauthorize' : 'gmail_refresh');
    }
    $access = $result['access_token'] ?? null;
    if (!gsc_gmail_valid_token($access) || strcasecmp((string) ($result['token_type'] ?? ''), 'Bearer') !== 0
        || (isset($result['scope']) && $result['scope'] !== GSC_GMAIL_SEND_SCOPE)) {
        return new WP_Error('gmail_refresh');
    }
    $ttl = min(HOUR_IN_SECONDS, (int) ($result['expires_in'] ?? 0)) - 60;
    if ($ttl > 0 && ($encrypted = gsc_gmail_encrypt($access, $config, 'access')) !== '') {
        set_transient($cache_key, $encrypted, $ttl);
    }
    return $access;
}

function gsc_gmail_mime(array $config, string $to, string $subject, string $body, ?string $reply_to, ?string $plain, bool $html): string|WP_Error {
    if (!is_email($to) || $subject === '' || preg_match('/[\r\n\x00]/', $subject) || ($reply_to && !is_email($reply_to))) {
        return new WP_Error('gmail_message');
    }
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    $message = new \PHPMailer\PHPMailer\PHPMailer(true);
    // SMTP formatting includes To/Subject and CRLF. preSend only assembles MIME.
    $message->isSMTP();
    $message->CharSet = 'UTF-8';
    $message->Encoding = 'base64';
    try {
        $message->setFrom($config['from'], $config['name'], false);
        $message->addAddress($to);
        if ($reply_to) {
            $message->addReplyTo($reply_to);
        }
        $message->Subject = $subject;
        $message->isHTML($html);
        $message->Body = $body;
        if ($html) {
            $message->AltBody = $plain ?? wp_strip_all_tags($body);
        }
        return $message->preSend() ? gsc_google_base64url($message->getSentMIMEMessage()) : new WP_Error('gmail_message');
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        return new WP_Error('gmail_message');
    }
}

/** Send one transactional message. A returned ID means Gmail accepted the message. */
function gsc_gmail_send(string $to, string $subject, string $body, ?string $reply_to = null, ?string $plain = null, bool $html = true): string|WP_Error {
    $config = gsc_gmail_config();
    if (!$config) {
        return new WP_Error('gmail_config');
    }
    $stored = (string) get_option(GSC_GMAIL_REFRESH_OPTION, '');
    $refresh = gsc_gmail_decrypt($stored, $config, 'refresh');
    if (!gsc_gmail_valid_token($refresh)) {
        return new WP_Error('gmail_reauthorize');
    }
    $raw = gsc_gmail_mime($config, $to, $subject, $body, $reply_to ?? $config['reply_to'], $plain, $html);
    if (is_wp_error($raw)) {
        return $raw;
    }
    $cache_key = 'gsc_gmail_access_' . hash('sha256', $stored);
    $endpoint = 'https://gmail.googleapis.com/gmail/v1/users/' . rawurlencode($config['from']) . '/messages/send';
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $access = gsc_gmail_access_token($config, $refresh, $cache_key);
        if (is_wp_error($access)) {
            return $access;
        }
        $response = wp_safe_remote_post($endpoint, [
            'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 32768,
            'headers' => ['Authorization' => 'Bearer ' . $access, 'Content-Type' => 'application/json'],
            'body' => wp_json_encode(['raw' => $raw]),
        ]);
        $status = wp_remote_retrieve_response_code($response);
        if ($status !== 401) {
            break;
        }
        // A rejected bearer token can be refreshed and retried once. A timeout may have already sent the message.
        delete_transient($cache_key);
    }
    $result = json_decode(wp_remote_retrieve_body($response), true);
    $id = $result['id'] ?? '';
    if ($status === 200 && is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,170}$/D', $id)) {
        return $id;
    }
    return new WP_Error($status === 401 ? 'gmail_reauthorize' : 'gmail_send');
}
