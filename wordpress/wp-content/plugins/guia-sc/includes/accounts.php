<?php

defined('ABSPATH') || exit;

const GSC_ADVERTISER = 'gsc_advertiser';
const GSC_MODERATOR = 'gsc_moderator';

function gsc_ensure_roles(): void {
    add_role(GSC_ADVERTISER, 'Anunciante do Guia', ['read' => true, 'gsc_submit_business' => true]);
    add_role(GSC_MODERATOR, 'Moderador do Guia', ['read' => true, 'upload_files' => true]);
    $business = get_post_type_object(GSC_BUSINESS);
    foreach (['administrator', GSC_MODERATOR] as $key) {
        $role = get_role($key);
        if (!$role || !$business) {
            continue;
        }
        foreach ((array) $business->cap as $capability) {
            if (str_contains($capability, '_gsc_businesses') && ($key === 'administrator' || !str_starts_with($capability, 'delete_'))) {
                $role->add_cap($capability);
            }
        }
        foreach (['moderate_gsc_directory', 'manage_gsc_directory', 'gsc_submit_business'] as $cap) {
            $role->add_cap($cap);
        }
    }
}

function gsc_next_url(string $requested = ''): string {
    $fallback = is_user_logged_in() && current_user_can('moderate_gsc_directory') ? admin_url('edit.php?post_type=' . GSC_BUSINESS) : gsc_route('painel');
    if (trim($requested) === '') {
        return $fallback;
    }
    $url = wp_validate_redirect($requested, $fallback);
    $parts = wp_parse_url($url);
    $home = wp_parse_url(home_url('/'));
    if (!is_array($parts) || (!empty($parts['host']) && strcasecmp($parts['host'], $home['host'] ?? '') !== 0)) {
        return $fallback;
    }
    if (!empty($parts['scheme']) && $parts['scheme'] !== ($home['scheme'] ?? null)) {
        return $fallback;
    }
    if (!empty($parts['port']) && ($parts['port'] !== ($home['port'] ?? null))) {
        return $fallback;
    }
    if (!current_user_can('moderate_gsc_directory') && str_starts_with($parts['path'] ?? '', wp_parse_url(admin_url(), PHP_URL_PATH))) {
        return $fallback;
    }
    return $url;
}

function gsc_limit_requests(string $purpose, int $limit = 8, int $minutes = 15): bool {
    $remote = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $key = 'gsc_rl_' . substr(hash_hmac('sha256', $purpose . '|' . $remote, wp_salt('nonce')), 0, 32);
    $count = (int) get_transient($key);
    if ($count >= $limit) {
        return false;
    }
    set_transient($key, $count + 1, $minutes * MINUTE_IN_SECONDS);
    return true;
}

function gsc_action_form(string $action): void {
    echo '<input type="hidden" name="action" value="' . esc_attr($action) . '">';
    wp_nonce_field($action);
}

/** Aviso da página. Chaves em $alerts são erros (role="alert"); as demais são informativas (role="status"). */
function gsc_request_notice(array $notices, array $alerts = []): void {
    $key = sanitize_key(gsc_input($_GET, 'aviso'));
    if (isset($notices[$key])) {
        $is_alert = in_array($key, $alerts, true);
        echo '<p class="gsc-notice' . ($is_alert ? ' gsc-notice--error' : '') . '" role="' . ($is_alert ? 'alert' : 'status') . '" tabindex="-1" data-gsc-notice>' . esc_html($notices[$key]) . '</p>';
    }
}

/** Campo isca anti-robô: nome neutro, oculto por display:none (não é lido nem recebe foco). */
function gsc_honeypot_field(): string {
    return '<div class="gsc-honeypot" hidden><label>Deixe em branco <input name="gsc_hp" tabindex="-1" autocomplete="off"></label></div>';
}

function gsc_honeypot_tripped(array $source): bool {
    return !empty($source['gsc_hp']) || !empty($source['fax']);
}

/** Guarda dados digitados (nunca senhas) por alguns minutos para repovoar o formulário após um erro. */
function gsc_flash_store(array $data): string {
    $token = wp_generate_password(16, false, false);
    set_transient('gsc_flash_' . $token, $data, 10 * MINUTE_IN_SECONDS);
    return $token;
}

function gsc_flash_old(): array {
    $token = sanitize_key(gsc_input($_GET, 'r'));
    $data = $token !== '' ? get_transient('gsc_flash_' . $token) : false;
    return is_array($data) ? $data : [];
}

/** Separa o nome em first_name/last_name, usados pela coluna "Nome" da tela Usuários. */
function gsc_name_fields(string $name): array {
    $parts = preg_split('/\s+/u', trim($name), 2) ?: [];
    return ['display_name' => $name, 'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? ''];
}

/** Preenche uma única vez o nome dos anunciantes criados antes de first_name/last_name serem gravados. */
function gsc_backfill_advertiser_names(): void {
    if (get_option('gsc_advertiser_names_filled') || !current_user_can('list_users')) {
        return;
    }
    foreach (get_users(['role' => GSC_ADVERTISER, 'fields' => ['ID', 'display_name', 'user_login']]) as $user) {
        $name = trim($user->display_name);
        if ($name === '' || $name === $user->user_login || get_user_meta($user->ID, 'first_name', true) !== '') {
            continue;
        }
        wp_update_user(['ID' => $user->ID] + gsc_name_fields($name));
    }
    update_option('gsc_advertiser_names_filled', time(), false);
}

add_action('admin_init', 'gsc_backfill_advertiser_names');

/**
 * Trava por nome que expira: se uma requisição morrer no meio, a trava não fica presa para sempre.
 * Assume uma trava vencida (mais antiga que $ttl segundos) de forma atômica.
 */
function gsc_lock_acquire(string $name, int $ttl = 120): bool {
    global $wpdb;
    $now = time();
    if (add_option($name, $now, '', false)) {
        return true;
    }
    $taken = $wpdb->query($wpdb->prepare(
        "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
        (string) $now, $name, $now - $ttl
    ));
    wp_cache_delete($name, 'options');
    wp_cache_delete('notoptions', 'options');
    wp_cache_delete('alloptions', 'options');
    return (bool) $taken;
}

/** Executa a tarefa depois de enviar a resposta ao navegador (e-mails não atrasam nem derrubam o salvamento). */
function gsc_after_response(callable $task): void {
    add_action('shutdown', static function () use ($task): void {
        ignore_user_abort(true);
        if (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            $task();
        } catch (Throwable $e) {
            error_log('guia-sc: tarefa pós-resposta falhou: ' . $e->getMessage());
        }
    }, 0);
}

function gsc_create_advertiser(string $email, string $name, string $password, bool $welcome = true): int|WP_Error {
    if (!is_email($email) || strlen($email) > 100 || $name === '' || strlen($password) < 8 || strlen($password) > 128) {
        return new WP_Error('invalid', 'Dados inválidos.');
    }
    $key = 'gsc_signup_' . hash('sha256', strtolower($email));
    if (!gsc_lock_acquire($key, 60)) {
        return new WP_Error('try_again', 'Tente novamente.');
    }
    try {
        if (email_exists($email)) {
            return new WP_Error('email_exists', 'E-mail indisponível.');
        }
        $id = wp_insert_user([
            'user_login' => 'gsc_' . wp_generate_password(20, false, false), 'user_email' => $email,
            'user_pass' => $password, 'role' => GSC_ADVERTISER,
        ] + gsc_name_fields($name));
        if (!is_wp_error($id)) {
            gsc_metric('cadastro_concluido');
            update_user_meta($id, '_gsc_conversion_pending', time());
            if ($welcome) {
                gsc_after_response(static fn() => gsc_welcome_advertiser($email));
            }
        }
        return $id;
    } finally {
        delete_option($key);
    }
}

function gsc_welcome_advertiser(string $email, string $dispatch = ''): string {
    $panel_url = gsc_route('painel');
    $user = get_user_by('email', $email);
    $name = $user ? sanitize_text_field($user->display_name) : '';
    $first_name = preg_split('/\s+/u', $name, 2)[0] ?? '';
    $greeting = $first_name !== '' ? 'Olá, ' . $first_name . '!' : 'Olá!';
    $intro = 'Agora você pode cadastrar seu negócio ou serviço e acompanhar o perfil pelo painel do anunciante.';
    $launch_title = '6 meses grátis na inauguração';
    $launch_note = 'Ao fim do período, seu perfil aprovado segue disponível na busca pelo plano Free. Contratar um plano pago é opcional.';
    $steps = [
        'Cadastre seu negócio' => 'Informe o nome, a categoria e os dados que você quer exibir no perfil.',
        'Envie para revisão' => 'Depois da aprovação, seu perfil fica disponível na busca do Guia.',
    ];
    $message = implode("\n\n", [$greeting, $intro, $launch_title . "\n" . $launch_note, "Abrir meu painel\n" . $panel_url]);
    foreach ($steps as $title => $description) {
        $message .= "\n\n" . $title . "\n" . $description;
    }
    $message .= "\n\nEquipe do Guia de São Carlos";

    ob_start();
    require dirname(__DIR__) . '/templates/welcome-email.php';
    $html = (string) ob_get_clean();
    return gsc_mail('transactional', $email, 'Sua conta no Guia de São Carlos', $message, dispatch: $dispatch, html: $html);
}

function gsc_open_session(int $id): void {
    wp_set_current_user($id);
    wp_set_auth_cookie($id, false, is_ssl());
    $user = get_user_by('id', $id);
    do_action('wp_login', $user->user_login, $user);
}

function gsc_register_user(): never {
    check_admin_referer('gsc_register');
    $next = gsc_input($_POST, 'redirect_to');
    $email = trim(gsc_input($_POST, 'email'));
    $name = trim(sanitize_text_field(gsc_input($_POST, 'name')));
    $password = gsc_input($_POST, 'password');
    $fail = static fn(string $code) => gsc_redirect(gsc_route('cadastro', [
        'redirect_to' => gsc_next_url($next), 'aviso' => $code, 'r' => gsc_flash_store(['name' => $name, 'email' => $email]),
    ]));
    if (gsc_honeypot_tripped($_POST)) {
        $fail('cadastro');
    }
    if (!gsc_limit_requests('signup', 10)) {
        $fail('tentativas');
    }
    if ($name === '') {
        $fail('nome');
    }
    if (!is_email($email) || strlen($email) > 100) {
        $fail('email');
    }
    if (strlen($password) < 8 || strlen($password) > 128) {
        $fail('senha_curta');
    }
    if ($password !== gsc_input($_POST, 'password_confirm')) {
        $fail('senhas');
    }
    if (empty($_POST['terms'])) {
        $fail('termos');
    }
    $user = gsc_create_advertiser($email, $name, $password);
    if (is_wp_error($user)) {
        $fail($user->get_error_code() === 'email_exists' ? 'email_existe' : ($user->get_error_code() === 'try_again' ? 'aguarde' : 'cadastro'));
    }
    update_user_meta($user, '_gsc_terms_accepted', gmdate('c'));
    gsc_open_session($user);
    gsc_redirect(gsc_next_url($next));
}

function gsc_login_user(): never {
    check_admin_referer('gsc_login');
    $next = gsc_input($_POST, 'redirect_to');
    $email = trim(gsc_input($_POST, 'email'));
    $failure = static fn(string $code = 'login') => gsc_route('entrar', [
        'redirect_to' => gsc_next_url($next), 'aviso' => $code, 'r' => gsc_flash_store(['email' => $email]),
    ]);
    if (!gsc_limit_requests('login', 15)) {
        gsc_redirect($failure('tentativas'));
    }
    if (strlen($email) > 100 || !is_email($email)) {
        gsc_redirect($failure('email'));
    }
    $account = get_user_by('email', $email);
    if (!$account) {
        gsc_redirect($failure());
    }
    $user = wp_signon([
        'user_login' => $account->user_login,
        'user_password' => gsc_input($_POST, 'password'), 'remember' => !empty($_POST['remember']),
    ], is_ssl());
    if (is_wp_error($user)) {
        gsc_redirect($failure());
    }
    wp_set_current_user($user->ID);
    gsc_redirect(gsc_next_url($next));
}

function gsc_recover_user(): never {
    check_admin_referer('gsc_recover');
    if (gsc_limit_requests('recover', 5) && !gsc_honeypot_tripped($_POST)) {
        $email = sanitize_email(gsc_input($_POST, 'email'));
        if (gsc_gmail_selected() && is_email($email)) {
            $send = static function ($pre, array $mail) use ($email) {
                return $pre === null && is_string($mail['to']) && strcasecmp($email, $mail['to']) === 0
                    ? gsc_mail('transactional', $email, $mail['subject'], $mail['message']) === 'transport_accepted'
                    : $pre;
            };
            add_filter('pre_wp_mail', $send, 10, 2);
            try {
                retrieve_password($email);
            } finally {
                remove_filter('pre_wp_mail', $send, 10);
            }
        } else {
            retrieve_password($email);
        }
    }
    gsc_redirect(gsc_route('recuperar-senha', ['aviso' => 'recuperacao']));
}

// Ao sair sem destino definido (ex.: botão "Sair" da barra do WordPress), volta para a página inicial
// em vez da tela wp-login.php, que fica atrás da senha de diretório do cPanel.
add_filter('logout_redirect', static fn (string $redirect, string $requested): string => $requested === '' ? home_url('/') : $redirect, 10, 2);

add_filter('retrieve_password_message', static function (string $message, string $key, string $login, WP_User $user): string {
    if (!in_array(GSC_ADVERTISER, $user->roles, true)) {
        return $message;
    }
    $url = gsc_route('recuperar-senha', ['chave' => $key, 'conta' => $login]);
    return "Você solicitou uma nova senha para o Guia de São Carlos.\n\n" . $url . "\n\nSe não fez esta solicitação, ignore este e-mail.";
}, 10, 4);

add_filter('retrieve_password_title', static function (string $title, string $login, WP_User $user): string {
    return in_array(GSC_ADVERTISER, $user->roles, true) ? 'Redefina sua senha no Guia de São Carlos' : $title;
}, 10, 3);

function gsc_reset_request(array $source): array {
    $key = gsc_input($source, 'chave');
    $login = gsc_input($source, 'conta');
    if (!preg_match('/^[A-Za-z0-9]{8,100}$/D', $key) || $login === '') {
        return [];
    }
    $user = check_password_reset_key($key, $login);
    return is_wp_error($user) || !in_array(GSC_ADVERTISER, $user->roles, true) ? [] : [$key, $login, $user];
}

function gsc_reset_user(): never {
    check_admin_referer('gsc_reset');
    $reset = gsc_reset_request($_POST);
    if (!$reset || !gsc_limit_requests('reset', 8)) {
        gsc_redirect(gsc_route('recuperar-senha', ['aviso' => 'chave']));
    }
    [$key, $login, $user] = $reset;
    $password = gsc_input($_POST, 'password');
    if ($password !== gsc_input($_POST, 'password_confirm') || strlen($password) < 8 || strlen($password) > 128) {
        gsc_redirect(gsc_route('recuperar-senha', ['chave' => $key, 'conta' => $login, 'aviso' => 'senhas']));
    }
    reset_password($user, $password);
    gsc_redirect(gsc_route('entrar', ['aviso' => 'redefinida']));
}

add_action('admin_post_nopriv_gsc_reset', 'gsc_reset_user');

foreach (['register', 'login', 'recover'] as $gsc_action) {
    add_action('admin_post_nopriv_gsc_' . $gsc_action, 'gsc_' . $gsc_action . '_user');
    add_action('admin_post_gsc_' . $gsc_action, static function (): void {
        gsc_redirect(gsc_next_url());
    });
}
unset($gsc_action);

function gsc_form_action_url(string $action): string {
    return add_query_arg('gsc_account', $action, home_url('/index.php'));
}

add_action('template_redirect', static function (): void {
    $action = gsc_input($_GET, 'gsc_account');
    $guest_handlers = [
        'register' => 'gsc_register_user',
        'login' => 'gsc_login_user',
        'recover' => 'gsc_recover_user',
        'reset' => 'gsc_reset_user',
    ];
    $member_handlers = [
        'submit_profile' => 'gsc_submit_profile_request',
        'update_account' => 'gsc_update_account_user',
        'start_payment' => 'gsc_start_payment',
    ];
    $handlers = $guest_handlers + $member_handlers + [
        'subscribe' => 'gsc_subscribe',
        'contact_preference' => 'gsc_contact_preference',
    ];
    if (!isset($handlers[$action])) {
        return;
    }
    // The hosting provider protects /wp-admin. Submit visitor forms on the public site.
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        wp_die('Método não permitido.', '', ['response' => 405]);
    }
    if (isset($guest_handlers[$action]) && is_user_logged_in()) {
        gsc_redirect(gsc_next_url());
    }
    if (isset($member_handlers[$action]) && !is_user_logged_in()) {
        wp_die('Entre em sua conta do Guia.', '', ['response' => 403]);
    }
    $handlers[$action]();
}, 0);

add_action('template_redirect', static function (): void {
    if (is_page(['painel', 'checkout']) && !is_user_logged_in()) {
        $checkout = is_page('checkout');
        $field = $checkout ? 'negocio' : 'editar';
        $id = absint(gsc_input($_GET, $field));
        $args = $id ? [$field => $id] : [];
        $tier = gsc_input($_GET, 'assinatura');
        if ($checkout && isset(GSC_SUBSCRIPTION_TIERS[$tier]) && gsc_subscriptions_available()) {
            $args['assinatura'] = $tier;
        }
        $next = gsc_route($checkout ? 'checkout' : 'painel', $args);
        gsc_redirect(gsc_route('entrar', ['redirect_to' => $next]));
    }
    if (is_user_logged_in() && is_page(['cadastro', 'entrar', 'recuperar-senha'])) {
        gsc_redirect(gsc_next_url(gsc_input($_GET, 'redirect_to')));
    }
    if (is_page('recuperar-senha') && isset($_GET['chave'])) {
        header('Referrer-Policy: no-referrer');
    }
}, 20);

function gsc_google_configured(): bool {
    return (is_ssl() || wp_get_environment_type() === 'local')
        && function_exists('openssl_verify') && gsc_google_setting('GSC_GOOGLE_CLIENT_ID') !== ''
        && gsc_google_setting('GSC_GOOGLE_CLIENT_SECRET') !== '';
}

add_action('wp_enqueue_scripts', static function (): void {
    if (is_page(['entrar', 'cadastro']) && gsc_google_configured()) {
        wp_enqueue_style('gsc-google-signin', plugins_url('assets/google-signin.css', GSC_PLUGIN), [], GSC_VERSION);
    }
});

function gsc_google_advertiser(int $id): bool {
    $user = get_user_by('id', $id);
    return $user && $user->roles === [GSC_ADVERTISER] && !user_can($user, 'manage_options')
        && !user_can($user, 'moderate_gsc_directory') && !user_can($user, 'edit_users');
}

function gsc_google_callback_url(): string {
    return gsc_google_route_url('google_return');
}

function gsc_google_url(string $next, bool $link = false, bool $register = false): string {
    $args = ['redirect_to' => $next];
    if ($register) {
        $args['cadastro'] = '1';
    }
    $url = gsc_google_route_url('google_start', $args);
    return $link ? wp_nonce_url($url, 'gsc_google_link') : $url;
}

function gsc_oauth_cookie(string $value, int $expires): void {
    setcookie('gsc_oauth', $value, [
        'expires' => $expires, 'path' => wp_parse_url(gsc_google_callback_url(), PHP_URL_PATH),
        'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function gsc_google_start(): never {
    nocache_headers();
    if (!gsc_google_configured()) {
        gsc_redirect(gsc_route('entrar', ['aviso' => 'google']));
    }
    if (!gsc_limit_requests('oauth', 30)) {
        update_option('gsc_google_last_failure', ['reason' => 'limite_de_tentativas_no_inicio', 'time' => time()], false);
        gsc_redirect(gsc_route(get_current_user_id() ? 'painel' : 'entrar', ['aviso' => get_current_user_id() ? 'google' : 'tentativas']));
    }
    $user = get_current_user_id();
    if ($user) {
        check_admin_referer('gsc_google_link');
        if (!gsc_google_advertiser($user)) {
            gsc_redirect(gsc_route('painel', ['aviso' => 'google']));
        }
    }
    $state = bin2hex(random_bytes(24));
    $verifier = bin2hex(random_bytes(32));
    $nonce = bin2hex(random_bytes(24));
    if (!set_transient('gsc_google_' . $state, [
        'verifier' => $verifier, 'next' => gsc_next_url(gsc_input($_GET, 'redirect_to')), 'user' => $user,
        'nonce' => $nonce, 'binding' => $user ? gsc_google_session_binding() : '',
        'register' => !$user && gsc_input($_GET, 'cadastro') === '1',
    ], 8 * MINUTE_IN_SECONDS)) {
        gsc_redirect(gsc_route($user ? 'painel' : 'entrar', ['aviso' => 'google']));
    }
    gsc_oauth_cookie($state, time() + 8 * MINUTE_IN_SECONDS);
    gsc_google_authorize([
        'client_id' => gsc_google_setting('GSC_GOOGLE_CLIENT_ID'), 'redirect_uri' => gsc_google_callback_url(),
        'scope' => 'openid email profile', 'state' => $state, 'nonce' => $nonce, 'prompt' => 'select_account',
    ], $verifier);
}

function gsc_google_return(): never {
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    $state = gsc_input($_GET, 'state');
    $cookie = gsc_input($_COOKIE, 'gsc_oauth');
    $failure = gsc_route(is_user_logged_in() ? 'painel' : 'entrar', ['aviso' => 'google']);
    // Registra só o motivo técnico da falha (sem dados pessoais) para diagnóstico: opção gsc_google_last_failure.
    $fail = static function (string $reason) use ($failure): never {
        update_option('gsc_google_last_failure', ['reason' => $reason, 'time' => time()], false);
        gsc_redirect($failure);
    };
    if (!gsc_google_configured()) {
        $fail('nao_configurado');
    }
    if (!preg_match('/^[a-f0-9]{48}$/D', $state)) {
        $fail(isset($_GET['error']) ? 'google_recusou:' . sanitize_key(gsc_input($_GET, 'error')) : 'state_invalido');
    }
    if (!hash_equals($cookie, $state)) {
        $fail('cookie_ausente_ou_diferente');
    }
    gsc_oauth_cookie('', time() - 3600);
    $cache_key = 'gsc_google_' . $state;
    $session = get_transient($cache_key);
    $code = gsc_input($_GET, 'code');
    if (!is_array($session) || !delete_transient($cache_key)) {
        $fail('sessao_expirada');
    }
    if ($session['user'] !== get_current_user_id()) {
        $fail('usuario_da_sessao_diferente');
    }
    if (empty($session['nonce']) || $code === '' || strlen($code) > 4096 || isset($_GET['error'])) {
        $fail(isset($_GET['error']) ? 'google_recusou:' . sanitize_key(gsc_input($_GET, 'error')) : 'codigo_ausente');
    }
    if ($session['user'] && (empty($session['binding']) || !hash_equals($session['binding'], gsc_google_session_binding()))) {
        $fail('vinculo_de_sessao');
    }
    $client = gsc_google_setting('GSC_GOOGLE_CLIENT_ID');
    $payload = gsc_google_token([
        'code' => $code, 'code_verifier' => $session['verifier'], 'grant_type' => 'authorization_code',
        'redirect_uri' => gsc_google_callback_url(),
    ], $client, gsc_google_setting('GSC_GOOGLE_CLIENT_SECRET'));
    if (is_wp_error($payload) || !is_string($payload['id_token'] ?? null)) {
        $fail('troca_de_codigo:' . (is_wp_error($payload) ? $payload->get_error_code() : 'sem_id_token'));
    }
    $person = gsc_google_verify_id_token($payload['id_token'], $client, $session['nonce']);
    if (is_wp_error($person)) {
        $fail('id_token_invalido');
    }
    $account = gsc_google_account($person, $session['user'], $session['register']);
    if (is_wp_error($account)) {
        if ($account->get_error_code() === 'google_register') {
            gsc_redirect(gsc_route('cadastro', ['redirect_to' => $session['next']]));
        }
        if ($account->get_error_code() === 'google_admin') {
            gsc_redirect(gsc_route('entrar', ['aviso' => 'google_admin']));
        }
        $fail('conta:' . $account->get_error_code());
    }
    if ($session['user']) {
        gsc_redirect(gsc_route('painel', ['aviso' => 'conta']));
    }
    gsc_open_session($account);
    if (time() - (int) get_user_meta($account, '_gsc_google_linked_at', true) < 60) {
        gsc_redirect(gsc_route('painel', ['aviso' => 'google_vinculado']));
    }
    gsc_redirect(gsc_next_url($session['next']));
}

function gsc_google_account(array $person, int $link, bool $register): int|WP_Error {
    global $wpdb;
    $subject = $person['sub'];
    $email = $person['email'];
    $failure = new WP_Error('google_account');
    // User metadata has no unique index on the Google subject. Serialize identity writes.
    $lock = 'gsc_google_' . substr(hash('sha256', DB_NAME . '|' . $wpdb->base_prefix), 0, 40);
    if ((string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 3)', $lock)) !== '1') {
        return new WP_Error('trava_ocupada');
    }
    try {
        $owners = get_users(['meta_key' => '_gsc_google_sub', 'meta_value' => $subject, 'fields' => 'ID', 'number' => 2, 'blog_id' => 0]);
        if (count($owners) > 1) {
            return new WP_Error('google_em_varias_contas');
        }
        $owner = (int) ($owners[0] ?? 0);
        if ($link) {
            if (!gsc_google_advertiser($link) || strcasecmp(get_userdata($link)->user_email, $email) !== 0) {
                return $failure;
            }
            if ($owner === $link) {
                return $link;
            }
            return !$owner && add_user_meta($link, '_gsc_google_sub', $subject, true) ? $link : $failure;
        }
        if ($owner) {
            return gsc_google_advertiser($owner) && is_email(get_userdata($owner)->user_email) ? $owner : new WP_Error('conta_vinculada_invalida');
        }
        $existing = get_user_by('email', $email);
        if ($existing) {
            // O Google confirmou que a pessoa controla este e-mail (email_verified), então vinculamos
            // a conta que já existe em vez de recusar. Só contas de anunciante, nunca administradores.
            if (!gsc_google_advertiser($existing->ID)) {
                return new WP_Error('google_admin');
            }
            if (get_user_meta($existing->ID, '_gsc_google_sub', true) !== ''
                || !add_user_meta($existing->ID, '_gsc_google_sub', $subject, true)) {
                return new WP_Error('email_ja_vinculado_a_outro_google');
            }
            // Proteção contra "cadastro prévio": quem tinha criado a conta com este e-mail sem confirmá-lo
            // perde a senha antiga e as sessões abertas. O dono real recupera o acesso pelo Google ou por "Esqueci minha senha".
            wp_set_password(wp_generate_password(32, true, true), $existing->ID);
            WP_Session_Tokens::get_instance($existing->ID)->destroy_all();
            update_user_meta($existing->ID, '_gsc_google_linked_at', time());
            return $existing->ID;
        }
        if (!$register) {
            return new WP_Error('google_register');
        }
        $name = is_string($person['name'] ?? null) ? sanitize_text_field($person['name']) : '';
        $owner = gsc_create_advertiser($email, $name ?: strtok($email, '@'), wp_generate_password(32, true, true), false);
        if (is_wp_error($owner) || !add_user_meta($owner, '_gsc_google_sub', $subject, true)) {
            return $failure;
        }
        update_user_meta($owner, '_gsc_terms_accepted', gmdate('c'));
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
    gsc_after_response(static fn() => gsc_welcome_advertiser($email));
    return $owner;
}

add_action('gsc_oauth_google_start', 'gsc_google_start');
add_action('gsc_oauth_google_return', 'gsc_google_return');

function gsc_account_form(string $mode): string {
    $destination = gsc_input($_GET, 'redirect_to');
    $next = $destination !== '' ? gsc_next_url($destination) : '';
    $new = $mode === 'register';
    $recover = $mode === 'recover';
    $reset = $recover ? gsc_reset_request($_GET) : [];
    $old = gsc_flash_old();
    $old_name = is_string($old['name'] ?? null) ? $old['name'] : '';
    $old_email = is_string($old['email'] ?? null) ? $old['email'] : '';
    ob_start();
    $existing = sanitize_key(gsc_input($_GET, 'aviso'));
    if (in_array($existing, ['email_existe', 'google_existe'], true)) {
        echo '<p class="gsc-notice gsc-notice--error" role="alert" tabindex="-1" data-gsc-notice>'
            . ($existing === 'google_existe'
                ? 'Já existe uma conta com o e-mail do seu Google, criada com senha. Por segurança, o Google não entra direto nela: use o formulário abaixo para entrar com e-mail e senha e, no painel, toque em “Vincular conta Google”. Sem lembrar a senha? '
                : 'Já existe uma conta com este e-mail. ')
            . ($existing === 'google_existe' ? '' : '<a href="' . esc_url(gsc_route('entrar', ['redirect_to' => $next])) . '">Entrar</a> ou ')
            . '<a href="' . esc_url(gsc_route('recuperar-senha')) . '">' . ($existing === 'google_existe' ? 'Recupere a senha aqui' : 'recuperar a senha') . '</a>.</p>';
    }
    gsc_request_notice([
        'login' => 'E-mail ou senha incorretos. Confira os dados e tente de novo, ou use “Esqueci minha senha”.',
        'cadastro' => 'Não foi possível criar a conta agora. Confira os dados e tente novamente em instantes.',
        'nome' => 'Informe seu nome.',
        'email' => 'Informe um e-mail válido, como nome@exemplo.com.',
        'senha_curta' => 'A senha precisa ter de 8 a 128 caracteres.',
        'senhas' => 'As duas senhas precisam ser iguais.',
        'termos' => 'Para criar a conta, marque que leu os Termos de uso e a Política de privacidade.',
        'tentativas' => 'Muitas tentativas seguidas. Aguarde alguns minutos e tente de novo.',
        'aguarde' => 'Sua solicitação ainda está sendo processada. Aguarde um instante e tente de novo.',
        'recuperacao' => 'Se houver uma conta para este e-mail, enviaremos o link de recuperação.',
        'chave' => 'O link de recuperação expirou ou já foi usado. Solicite um novo.',
        'redefinida' => 'Senha atualizada. Entre com a nova senha.',
        'google' => 'Não foi possível entrar com o Google. Tente de novo; se continuar, entre com e-mail e senha.',
        'google_admin' => 'O e-mail dessa conta do Google pertence a uma conta de administração do site, que não pode entrar pelo Google. Use outra conta do Google (a de anunciante) ou entre com e-mail e senha.',
    ], ['google_admin', 'login', 'cadastro', 'nome', 'email', 'senha_curta', 'senhas', 'termos', 'tentativas', 'aguarde', 'chave', 'google']);
    if ($reset) {
        ?>
        <form class="gsc-form" action="<?php echo esc_url(gsc_form_action_url('reset')); ?>" method="post">
            <?php wp_nonce_field('gsc_reset'); ?>
            <input type="hidden" name="chave" value="<?php echo esc_attr($reset[0]); ?>">
            <input type="hidden" name="conta" value="<?php echo esc_attr($reset[1]); ?>">
            <label>Nova senha <input type="password" name="password" required minlength="8" maxlength="128" autocomplete="new-password"></label>
            <label>Repita a nova senha <input type="password" name="password_confirm" required minlength="8" maxlength="128" autocomplete="new-password"></label>
            <button class="gsc-button" type="submit">Atualizar senha</button>
        </form>
        <?php
        return ob_get_clean();
    }
    if ($recover && isset($_GET['chave'])) {
        echo '<p class="gsc-notice gsc-notice--error" role="alert">O link de recuperação expirou ou já foi usado. Solicite um novo.</p>';
    }
    if (!$recover) :
        ?>
    <h2 class="gsc-form-title"><?php echo $new ? 'Criar minha conta' : 'Entrar na minha conta'; ?></h2>
    <?php if (gsc_google_configured()) : ?>
        <a class="gsc-google-signin" href="<?php echo esc_url(gsc_google_url($next, register: true)); ?>"><span class="gsc-google-signin__mark" aria-hidden="true"></span><?php echo $new ? 'Criar conta com Google' : 'Entrar com Google'; ?></a>
        <p class="gsc-help"><?php echo $new ? '' : 'Se for seu primeiro acesso com o Google, criamos sua conta. '; ?>Ao continuar com o Google, você aceita os <a href="<?php echo esc_url(gsc_route('termos')); ?>">Termos</a> e a <a href="<?php echo esc_url(gsc_route('privacidade')); ?>">Política de privacidade</a>.</p>
        <p class="gsc-or"><span>ou use seu e-mail</span></p>
    <?php endif; ?>
    <?php endif; ?>
    <form class="gsc-form" action="<?php echo esc_url(gsc_form_action_url($mode)); ?>" method="post">
        <?php wp_nonce_field('gsc_' . $mode); ?>
        <input type="hidden" name="redirect_to" value="<?php echo esc_attr($next); ?>">
        <?php echo gsc_honeypot_field(); ?>
        <?php if ($new) : ?><label>Seu nome <input name="name" required autocomplete="name" maxlength="100" value="<?php echo esc_attr($old_name); ?>"></label><?php endif; ?>
        <label>E-mail <input type="email" name="email" required autocomplete="email" maxlength="100" inputmode="email" autocapitalize="none" spellcheck="false" value="<?php echo esc_attr($old_email); ?>"></label>
        <?php if (!$recover) : ?>
            <label>Senha <input type="password" name="password" required autocomplete="<?php echo $new ? 'new-password' : 'current-password'; ?>" <?php echo $new ? 'minlength="8" maxlength="128" aria-describedby="gsc-pw-hint"' : ''; ?>></label>
            <?php if ($new) : ?>
                <p class="gsc-help" id="gsc-pw-hint">Use pelo menos 8 caracteres.</p>
                <label>Repita a senha <input type="password" name="password_confirm" required minlength="8" maxlength="128" autocomplete="new-password"></label>
                <label class="gsc-check"><input type="checkbox" name="terms" required> <span>Li os <a href="<?php echo esc_url(gsc_route('termos')); ?>">Termos de uso</a> e a <a href="<?php echo esc_url(gsc_route('privacidade')); ?>">Política de privacidade</a>.</span></label>
            <?php else : ?>
                <a class="gsc-forgot" href="<?php echo esc_url(gsc_route('recuperar-senha')); ?>">Esqueci minha senha</a>
                <label class="gsc-check"><input type="checkbox" name="remember"> Manter minha sessão</label>
            <?php endif; ?>
        <?php endif; ?>
        <button class="gsc-button" type="submit"><?php echo esc_html($new ? 'Criar conta' : ($recover ? 'Enviar link de recuperação' : 'Entrar')); ?></button>
    </form>
    <?php if ($recover) : ?>
        <div class="gsc-actions"><a href="<?php echo esc_url(gsc_route('entrar', ['redirect_to' => $next])); ?>">Voltar ao login</a></div>
    <?php else : ?>
        <p class="gsc-switch"><?php if ($new) : ?>Já tem conta? <a class="gsc-button gsc-button--outline" href="<?php echo esc_url(gsc_route('entrar', ['redirect_to' => $next])); ?>">Entrar</a><?php else : ?>Novo por aqui? <a class="gsc-button gsc-button--outline" href="<?php echo esc_url(gsc_route('cadastro', ['redirect_to' => $next])); ?>">Criar conta grátis</a><?php endif; ?></p>
    <?php endif; ?>
    <?php
    return ob_get_clean();
}

add_shortcode('gsc_register', static fn (): string => gsc_account_form('register'));
add_shortcode('gsc_login', static fn (): string => gsc_account_form('login'));
add_shortcode('gsc_recover', static fn (): string => gsc_account_form('recover'));

function gsc_update_account_user(): never {
    check_admin_referer('gsc_update_account');
    $name = sanitize_text_field(gsc_input($_POST, 'name'));
    if ($name !== '') {
        wp_update_user(['ID' => get_current_user_id()] + gsc_name_fields($name));
    }
    gsc_redirect(gsc_route('painel', ['aviso' => 'conta']));
}

add_action('admin_post_gsc_update_account', 'gsc_update_account_user');
