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

function gsc_request_notice(array $notices): void {
    $key = sanitize_key(gsc_input($_GET, 'aviso'));
    if (isset($notices[$key])) {
        echo '<p class="gsc-notice" role="status">' . esc_html($notices[$key]) . '</p>';
    }
}

function gsc_create_advertiser(string $email, string $name, string $password): int|WP_Error {
    if (!is_email($email) || strlen($email) > 100 || $name === '' || strlen($password) < 8 || strlen($password) > 128) {
        return new WP_Error('invalid', 'Dados inválidos.');
    }
    $key = 'gsc_signup_' . hash('sha256', strtolower($email));
    if (!add_option($key, time(), '', false)) {
        return new WP_Error('try_again', 'Tente novamente.');
    }
    try {
        if (email_exists($email)) {
            return new WP_Error('email_exists', 'E-mail indisponível.');
        }
        $id = wp_insert_user([
            'user_login' => 'gsc_' . wp_generate_password(20, false, false), 'user_email' => $email,
            'user_pass' => $password, 'display_name' => $name, 'role' => GSC_ADVERTISER,
        ]);
        if (!is_wp_error($id)) {
            gsc_metric('cadastro_concluido');
            update_user_meta($id, '_gsc_conversion_pending', time());
            gsc_transactional($email, 'Sua conta no Guia de São Carlos', 'Sua conta foi criada. Acesse o painel para cadastrar seu negócio.' . "\n\n" . gsc_route('painel'));
        }
        return $id;
    } finally {
        delete_option($key);
    }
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
    $fallback = gsc_route('cadastro', ['redirect_to' => gsc_next_url($next), 'aviso' => 'cadastro']);
    if (!gsc_limit_requests('signup', 6) || !empty($_POST['fax']) || empty($_POST['terms'])) {
        gsc_redirect($fallback);
    }
    $email = sanitize_email(gsc_input($_POST, 'email'));
    $name = trim(sanitize_text_field(gsc_input($_POST, 'name')));
    $password = gsc_input($_POST, 'password');
    if ($password !== gsc_input($_POST, 'password_confirm')) {
        gsc_redirect(add_query_arg('aviso', 'senhas', $fallback));
    }
    $user = gsc_create_advertiser($email, $name, $password);
    if (is_wp_error($user)) {
        gsc_redirect($fallback);
    }
    update_user_meta($user, '_gsc_terms_accepted', gmdate('c'));
    gsc_open_session($user);
    gsc_redirect(gsc_next_url($next));
}

function gsc_login_user(): never {
    check_admin_referer('gsc_login');
    $next = gsc_input($_POST, 'redirect_to');
    $failure = gsc_route('entrar', ['redirect_to' => gsc_next_url($next), 'aviso' => 'login']);
    if (!gsc_limit_requests('login', 15)) {
        gsc_redirect($failure);
    }
    $user = wp_signon([
        'user_login' => sanitize_text_field(gsc_input($_POST, 'email')),
        'user_password' => gsc_input($_POST, 'password'), 'remember' => !empty($_POST['remember']),
    ], is_ssl());
    if (is_wp_error($user)) {
        gsc_redirect($failure);
    }
    wp_set_current_user($user->ID);
    gsc_redirect(gsc_next_url($next));
}

function gsc_recover_user(): never {
    check_admin_referer('gsc_recover');
    if (gsc_limit_requests('recover', 5) && empty($_POST['fax'])) {
        retrieve_password(sanitize_email(gsc_input($_POST, 'email')));
    }
    gsc_redirect(gsc_route('recuperar-senha', ['aviso' => 'recuperacao']));
}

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

add_action('admin_post_nopriv_gsc_reset', static function (): void {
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
});

foreach (['register', 'login', 'recover'] as $gsc_action) {
    add_action('admin_post_nopriv_gsc_' . $gsc_action, 'gsc_' . $gsc_action . '_user');
    add_action('admin_post_gsc_' . $gsc_action, static function (): void {
        gsc_redirect(gsc_next_url());
    });
}
unset($gsc_action);

add_action('template_redirect', static function (): void {
    if (is_page(['painel', 'checkout']) && !is_user_logged_in()) {
        $checkout = is_page('checkout');
        $field = $checkout ? 'negocio' : 'editar';
        $id = absint(gsc_input($_GET, $field));
        $next = gsc_route($checkout ? 'checkout' : 'painel', $id ? [$field => $id] : []);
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
        && gsc_integration('GSC_GOOGLE_CLIENT_ID') !== '' && gsc_integration('GSC_GOOGLE_CLIENT_SECRET') !== '';
}

function gsc_google_callback_url(): string {
    return add_query_arg('action', 'gsc_google_return', admin_url('admin-post.php'));
}

function gsc_google_url(string $next, bool $link = false, bool $register = false): string {
    $args = ['action' => 'gsc_google_start', 'redirect_to' => $next];
    if ($register) {
        $args['cadastro'] = '1';
    }
    $url = add_query_arg($args, admin_url('admin-post.php'));
    return $link ? wp_nonce_url($url, 'gsc_google_link') : $url;
}

function gsc_oauth_cookie(string $value, int $expires): void {
    setcookie('gsc_oauth', $value, [
        'expires' => $expires, 'path' => wp_parse_url(admin_url('admin-post.php'), PHP_URL_PATH),
        'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

function gsc_google_start(): never {
    nocache_headers();
    if (!gsc_google_configured() || !gsc_limit_requests('oauth', 12)) {
        gsc_redirect(gsc_route('entrar', ['aviso' => 'google']));
    }
    $user = get_current_user_id();
    if ($user) {
        check_admin_referer('gsc_google_link');
    }
    $state = bin2hex(random_bytes(24));
    $verifier = bin2hex(random_bytes(32));
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    set_transient('gsc_google_' . $state, [
        'verifier' => $verifier, 'next' => gsc_next_url(gsc_input($_GET, 'redirect_to')), 'user' => $user,
        'register' => !$user && gsc_input($_GET, 'cadastro') === '1',
    ], 8 * MINUTE_IN_SECONDS);
    gsc_oauth_cookie($state, time() + 8 * MINUTE_IN_SECONDS);
    $args = [
        'client_id' => gsc_integration('GSC_GOOGLE_CLIENT_ID'), 'redirect_uri' => gsc_google_callback_url(),
        'response_type' => 'code', 'scope' => 'openid email profile', 'state' => $state,
        'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'prompt' => 'select_account',
    ];
    wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($args, '', '&', PHP_QUERY_RFC3986), 303);
    exit;
}

function gsc_google_return(): never {
    nocache_headers();
    $state = gsc_input($_GET, 'state');
    $cookie = gsc_input($_COOKIE, 'gsc_oauth');
    $failure = gsc_route(is_user_logged_in() ? 'painel' : 'entrar', ['aviso' => 'google']);
    if (!gsc_google_configured() || !preg_match('/^[a-f0-9]{48}$/D', $state) || !hash_equals($cookie, $state)) {
        gsc_redirect($failure);
    }
    gsc_oauth_cookie('', time() - 3600);
    $cache_key = 'gsc_google_' . $state;
    $session = get_transient($cache_key);
    delete_transient($cache_key);
    $code = gsc_input($_GET, 'code');
    if (!$session || $session['user'] !== get_current_user_id() || $code === '') {
        gsc_redirect($failure);
    }
    $token = wp_remote_post('https://oauth2.googleapis.com/token', [
        'timeout' => 12, 'redirection' => 0,
        'body' => [
            'code' => $code, 'code_verifier' => $session['verifier'], 'grant_type' => 'authorization_code',
            'client_id' => gsc_integration('GSC_GOOGLE_CLIENT_ID'), 'client_secret' => gsc_integration('GSC_GOOGLE_CLIENT_SECRET'),
            'redirect_uri' => gsc_google_callback_url(),
        ],
    ]);
    $payload = json_decode(wp_remote_retrieve_body($token), true);
    if (wp_remote_retrieve_response_code($token) !== 200 || empty($payload['access_token'])) {
        gsc_redirect($failure);
    }
    $profile = wp_remote_get('https://openidconnect.googleapis.com/v1/userinfo', [
        'timeout' => 12, 'redirection' => 0, 'headers' => ['Authorization' => 'Bearer ' . $payload['access_token']],
    ]);
    $person = json_decode(wp_remote_retrieve_body($profile), true);
    $sub = $person['sub'] ?? '';
    $email = sanitize_email($person['email'] ?? '');
    if (wp_remote_retrieve_response_code($profile) !== 200 || !is_string($sub) || !preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $sub)
        || ($person['email_verified'] ?? false) !== true || !is_email($email)) {
        gsc_redirect($failure);
    }
    $owners = get_users(['meta_key' => '_gsc_google_sub', 'meta_value' => $sub, 'fields' => 'ID', 'number' => 2]);
    if (count($owners) > 1) {
        gsc_redirect($failure);
    }
    $owner = (int) ($owners[0] ?? 0);
    if ($session['user']) {
        if (($owner && $owner !== $session['user']) || strcasecmp(wp_get_current_user()->user_email, $email) !== 0) {
            gsc_redirect($failure);
        }
        update_user_meta($session['user'], '_gsc_google_sub', $sub);
        gsc_redirect(gsc_route('painel', ['aviso' => 'conta']));
    }
    if (!$owner) {
        if (empty($session['register'])) {
            gsc_redirect(gsc_route('cadastro', ['redirect_to' => $session['next']]));
        }
        $name = sanitize_text_field($person['name'] ?? '') ?: strtok($email, '@');
        $owner = gsc_create_advertiser($email, $name, wp_generate_password(32, true, true));
        if (is_wp_error($owner) || !add_user_meta($owner, '_gsc_google_sub', $sub, true)) {
            gsc_redirect($failure);
        }
        update_user_meta($owner, '_gsc_terms_accepted', gmdate('c'));
    }
    gsc_open_session($owner);
    gsc_redirect(gsc_next_url($session['next']));
}

foreach (['start', 'return'] as $gsc_oauth_step) {
    add_action('admin_post_gsc_google_' . $gsc_oauth_step, 'gsc_google_' . $gsc_oauth_step);
    add_action('admin_post_nopriv_gsc_google_' . $gsc_oauth_step, 'gsc_google_' . $gsc_oauth_step);
}
unset($gsc_oauth_step);

function gsc_account_form(string $mode): string {
    $destination = gsc_input($_GET, 'redirect_to');
    $next = $destination !== '' ? gsc_next_url($destination) : '';
    $new = $mode === 'register';
    $recover = $mode === 'recover';
    $reset = $recover ? gsc_reset_request($_GET) : [];
    ob_start();
    gsc_request_notice([
        'login' => 'Não foi possível entrar. Confira seu e-mail e senha, ou solicite a recuperação.',
        'cadastro' => 'Não foi possível criar a conta. Confira os dados ou entre se já tiver um cadastro.',
        'senhas' => 'As senhas precisam ser iguais.',
        'recuperacao' => 'Se houver uma conta para este e-mail, enviaremos o link de recuperação.',
        'chave' => 'O link de recuperação expirou ou já foi usado. Solicite um novo.',
        'redefinida' => 'Senha atualizada. Entre com a nova senha.',
        'google' => 'Não foi possível entrar com o Google. Se já tem conta, entre por e-mail e vincule o Google pelo painel.',
    ]);
    if ($reset) {
        ?>
        <form class="gsc-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <?php gsc_action_form('gsc_reset'); ?>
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
        echo '<p class="gsc-notice">O link de recuperação expirou ou já foi usado. Solicite um novo.</p>';
    }
    ?>
    <form class="gsc-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <?php gsc_action_form('gsc_' . $mode); ?>
        <input type="hidden" name="redirect_to" value="<?php echo esc_attr($next); ?>">
        <div class="gsc-honeypot" aria-hidden="true"><label>Fax <input name="fax" tabindex="-1" autocomplete="off"></label></div>
        <?php if ($new) : ?><label>Seu nome <input name="name" required autocomplete="name" maxlength="100"></label><?php endif; ?>
        <label>E-mail <input type="email" name="email" required autocomplete="email" maxlength="100"></label>
        <?php if (!$recover) : ?>
            <label>Senha <input type="password" name="password" required autocomplete="<?php echo $new ? 'new-password' : 'current-password'; ?>" <?php echo $new ? 'minlength="8" maxlength="128"' : ''; ?>></label>
            <?php if ($new) : ?>
                <label>Repita a senha <input type="password" name="password_confirm" required minlength="8" maxlength="128" autocomplete="new-password"></label>
                <label class="gsc-check"><input type="checkbox" name="terms" required> <span>Li os <a href="<?php echo esc_url(gsc_route('termos')); ?>">Termos de uso</a> e a <a href="<?php echo esc_url(gsc_route('privacidade')); ?>">Política de privacidade</a>.</span></label>
            <?php else : ?>
                <label class="gsc-check"><input type="checkbox" name="remember"> Manter minha sessão</label>
            <?php endif; ?>
        <?php endif; ?>
        <button class="gsc-button" type="submit"><?php echo esc_html($new ? 'Criar conta' : ($recover ? 'Enviar link de recuperação' : 'Entrar')); ?></button>
    </form>
    <div class="gsc-actions">
        <?php if (!$recover && gsc_google_configured()) : ?>
            <?php if ($new) : ?><p class="gsc-help">Ao criar a conta com Google, você aceita os <a href="<?php echo esc_url(gsc_route('termos')); ?>">Termos</a> e a <a href="<?php echo esc_url(gsc_route('privacidade')); ?>">Política de privacidade</a>.</p><?php endif; ?>
            <a class="gsc-button gsc-button--outline" href="<?php echo esc_url(gsc_google_url($next, false, $new)); ?>"><?php echo $new ? 'Criar conta com Google' : 'Entrar com Google'; ?></a>
        <?php endif; ?>
        <?php if (!$new && !$recover) : ?><a href="<?php echo esc_url(gsc_route('recuperar-senha')); ?>">Esqueci minha senha</a><?php endif; ?>
        <a href="<?php echo esc_url(gsc_route($new || $recover ? 'entrar' : 'cadastro', ['redirect_to' => $next])); ?>"><?php echo $new || $recover ? 'Voltar ao login' : 'Criar uma conta'; ?></a>
    </div>
    <?php
    return ob_get_clean();
}

add_shortcode('gsc_register', static fn (): string => gsc_account_form('register'));
add_shortcode('gsc_login', static fn (): string => gsc_account_form('login'));
add_shortcode('gsc_recover', static fn (): string => gsc_account_form('recover'));

add_action('admin_post_gsc_update_account', static function (): void {
    check_admin_referer('gsc_update_account');
    $name = sanitize_text_field(gsc_input($_POST, 'name'));
    if ($name !== '') {
        wp_update_user(['ID' => get_current_user_id(), 'display_name' => $name]);
    }
    gsc_redirect(gsc_route('painel', ['aviso' => 'conta']));
});
