<?php

if (!defined('WP_CLI') || !WP_CLI || wp_get_environment_type() !== 'local') {
    exit(1);
}

function gsc_google_check(bool $passed, string $label): void {
    if (!$passed) {
        throw new RuntimeException($label);
    }
}

$signing = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
gsc_google_check($signing !== false, 'Geração da chave de teste');
$public_key = openssl_pkey_get_details($signing)['key'];
$kid = 'fixture-' . wp_generate_password(12, false);
$client = 'login-fixture.apps.googleusercontent.com';
$nonce = wp_generate_password(48, false);
$claims = [
    'iss' => 'https://accounts.google.com', 'aud' => $client, 'exp' => time() + 300,
    'iat' => time() - 10, 'nonce' => $nonce, 'sub' => '876543210',
    'email' => 'login@example.test', 'email_verified' => true,
];
$jwt = static function (array $claims, string $algorithm = 'RS256') use ($signing, $kid): string {
    $data = gsc_google_base64url(wp_json_encode(['alg' => $algorithm, 'kid' => $kid])) . '.' . gsc_google_base64url(wp_json_encode($claims));
    openssl_sign($data, $signature, $signing, OPENSSL_ALGO_SHA256);
    return $data . '.' . gsc_google_base64url($signature);
};

putenv('GSC_GOOGLE_CLIENT_ID=' . $client);
putenv('GSC_GOOGLE_CLIENT_SECRET=local-login-placeholder');
putenv('GSC_GMAIL_CLIENT_ID=gmail-fixture.apps.googleusercontent.com');
putenv('GSC_GMAIL_CLIENT_SECRET=local-placeholder');
putenv('GSC_GMAIL_FROM_EMAIL=sender@example.test');
putenv('GSC_GMAIL_REPLY_TO=support@example.test');
putenv('GSC_GMAIL_TOKEN_KEY=' . base64_encode(random_bytes(32)));
putenv('GSC_TRANSACTIONAL_TRANSPORT=gmail');

$fixture_option = get_option(GSC_GMAIL_REFRESH_OPTION, null);
$fixture_certs = get_transient('gsc_google_certificates');
$fixture_retry = get_transient('gsc_google_certificates_retry');
$mode = 'ok';
$refreshes = 0;
$sends = 0;
$certs = 0;
$mock = static function ($pre, array $request, string $url) use ($kid, $public_key, &$mode, &$refreshes, &$sends, &$certs) {
    $respond = static fn (array $body, int $code = 200, array $headers = []): array => [
        'headers' => $headers, 'body' => wp_json_encode($body), 'response' => ['code' => $code],
    ];
    if ($url === 'https://www.googleapis.com/oauth2/v1/certs') {
        $certs++;
        return $respond([$kid => $public_key], headers: ['cache-control' => 'public, max-age=3600']);
    }
    if ($url === 'https://oauth2.googleapis.com/token') {
        $refreshes++;
        gsc_google_check($request['body']['grant_type'] === 'refresh_token', 'Renovação do Gmail');
        gsc_google_check($request['body']['client_id'] === 'gmail-fixture.apps.googleusercontent.com', 'Cliente Gmail separado');
        gsc_google_check($request['body']['refresh_token'] === 'local-refresh-token', 'Refresh token recuperado da cifra');
        return $mode === 'revoked'
            ? $respond(['error' => 'invalid_grant'], 400)
            : $respond(['access_token' => 'test-access-' . $refreshes, 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => GSC_GMAIL_SEND_SCOPE]);
    }
    if ($url === 'https://gmail.googleapis.com/gmail/v1/users/sender%40example.test/messages/send') {
        $sends++;
        gsc_google_check($request['headers']['Authorization'] === 'Bearer test-access-' . $refreshes, 'Bearer usado pela API');
        $raw = json_decode($request['body'], true)['raw'];
        $message = gsc_google_decode($raw);
        gsc_google_check(is_string($message) && str_contains($message, "\r\nTo: customer@example.test"), 'Destinatário no MIME');
        gsc_google_check(str_contains($message, "\r\nReply-To: support@example.test"), 'Reply-To no MIME');
        gsc_google_check(str_contains($message, "\r\nSubject: =?UTF-8?") && str_contains($message, 'Content-Type: text/html'), 'Assunto Unicode e HTML');
        gsc_google_check(str_contains($message, base64_encode('<p>Confirmação</p>')) && str_contains($message, 'Content-Type: text/plain'), 'HTML e texto em formato MIME');
        if ($mode === 'timeout') {
            return new WP_Error('http_request_failed');
        }
        if ($mode === 'unauthorized') {
            $mode = 'ok';
            return $respond([], 401);
        }
        return $respond(['id' => 'gmail-test-id']);
    }
    return new WP_Error('test_forbids_external_requests');
};

add_filter('pre_http_request', $mock, 99, 3);
$users = [];
$cache_key = '';
try {
    delete_transient('gsc_google_certificates');
    delete_transient('gsc_google_certificates_retry');
    gsc_google_check(gsc_google_verify_id_token($jwt($claims), $client, $nonce)['sub'] === $claims['sub'], 'ID token válido');
    foreach ([
        ['aud' => 'other-client'], ['iss' => 'https://example.test'], ['nonce' => 'other-browser'],
        ['exp' => time() - 1], ['iat' => time() + 90], ['nbf' => time() + 120],
        ['azp' => 'other-client'], ['email_verified' => false],
    ] as $changes) {
        gsc_google_check(is_wp_error(gsc_google_verify_id_token($jwt($changes + $claims), $client, $nonce)), 'Claim rejeitada ' . key($changes));
    }
    gsc_google_check(is_wp_error(gsc_google_verify_id_token($jwt($claims, 'none'), $client, $nonce)), 'Algoritmo inválido');
    $parts = explode('.', $jwt($claims));
    $parts[1] = gsc_google_base64url(wp_json_encode(['sub' => 'forged'] + $claims));
    gsc_google_check(is_wp_error(gsc_google_verify_id_token(implode('.', $parts), $client, $nonce)), 'Assinatura inválida');
    gsc_google_check($certs === 1, 'Cache da chave pública');

    foreach (['login', 'register'] as $screen) {
        $markup = gsc_account_form($screen);
        gsc_google_check(preg_match('/class="gsc-google-signin" href="([^"]+)"/', $markup, $button) === 1, 'Botão Google disponível');
        parse_str(wp_parse_url(html_entity_decode($button[1]), PHP_URL_QUERY), $arguments);
        gsc_google_check(($arguments['cadastro'] ?? '') === '1' && str_contains($markup, 'Política de privacidade'), 'Primeiro acesso Google disponível em ambas as telas');
    }

    $first_identity = ['sub' => 'fixture-' . wp_generate_password(24, false), 'email' => wp_generate_password(16, false) . '@example.test'];
    $first_account = gsc_google_account($first_identity, 0, true);
    gsc_google_check(is_int($first_account), 'Primeiro acesso cria a conta com o Google');
    $users[] = $first_account;
    gsc_google_check(get_user_meta($first_account, '_gsc_terms_accepted', true) !== '', 'Aceite registrado');
    gsc_google_check(gsc_google_account($first_identity, 0, true) === $first_account, 'Próximo acesso abre a mesma conta');
    gsc_google_check(wp_update_user(['ID' => $first_account, 'user_email' => '']) === $first_account, 'Conta antiga de teste sem e-mail');
    gsc_google_check(is_wp_error(gsc_google_account($first_identity, 0, true)), 'Acesso exige e-mail registrado também com Google');

    $email = wp_generate_password(16, false) . '@example.test';
    $identity = ['sub' => 'fixture-' . wp_generate_password(24, false), 'email' => $email];
    $advertiser = gsc_create_advertiser($email, 'Teste', wp_generate_password(32), false);
    gsc_google_check(is_int($advertiser), 'Conta de teste');
    $users[] = $advertiser;
    gsc_google_check(is_wp_error(gsc_google_account($identity, 0, true)), 'Colisão de e-mail sem vínculo é bloqueada');
    gsc_google_check(gsc_google_account($identity, $advertiser, false) === $advertiser, 'Vinculação explícita');
    gsc_google_check(gsc_google_account(['email' => 'updated@example.test'] + $identity, 0, false) === $advertiser, 'Login preservado após troca de e-mail no Google');
    gsc_google_check(is_wp_error(gsc_google_account(['sub' => 'other-sub'] + $identity, $advertiser, false)), 'Vínculo anterior protegido');
    (new WP_User($advertiser))->set_role('administrator');
    gsc_google_check(is_wp_error(gsc_google_account($identity, 0, false)), 'Conta promovida não entra via login de anunciante');

    $config = gsc_gmail_config();
    gsc_google_check($config !== [] && gsc_gmail_selected(), 'Configuração Gmail permitida');
    $encrypted = gsc_gmail_encrypt('local-refresh-token', $config, 'refresh');
    gsc_google_check(gsc_gmail_decrypt($encrypted, $config, 'access') === '', 'Cifra vinculada ao tipo do token');
    gsc_google_check(gsc_gmail_decrypt($encrypted, ['from' => 'other@example.test'] + $config, 'refresh') === '', 'Cifra vinculada ao remetente');
    $tampered = base64_decode($encrypted);
    $tampered[20] = chr(ord($tampered[20]) ^ 1);
    gsc_google_check(gsc_gmail_decrypt(base64_encode($tampered), $config, 'refresh') === '', 'Cifra adulterada é rejeitada');
    update_option(GSC_GMAIL_REFRESH_OPTION, $encrypted, false);
    $cache_key = 'gsc_gmail_access_' . hash('sha256', $encrypted);
    $send = static fn () => gsc_gmail_send('customer@example.test', 'Confirmação São Carlos', '<p>Confirmação</p>', plain: 'Confirmação');
    gsc_google_check($send() === 'gmail-test-id', 'Envio pela API simulada');
    $cache = get_transient($cache_key);
    gsc_google_check(is_string($cache) && $cache !== 'test-access-1', 'Access token em cache cifrado');
    gsc_google_check($send() === 'gmail-test-id' && $refreshes === 1, 'Reutilização do access token');
    $mode = 'unauthorized';
    gsc_google_check($send() === 'gmail-test-id' && $refreshes === 2 && $sends === 4, '401 renova uma vez e tenta novamente');
    $mode = 'timeout';
    gsc_google_check(is_wp_error($send()) && $sends === 5, 'Timeout não repete o envio');
    $mode = 'revoked';
    delete_transient($cache_key);
    gsc_google_check($send()->get_error_code() === 'gmail_reauthorize' && $sends === 5, 'Token revogado exige autorização');
    gsc_google_check(is_wp_error(gsc_gmail_mime($config, 'customer@example.test', "Assunto\r\nBcc: x@example.test", 'teste', null, null, false)), 'Injeção de cabeçalho bloqueada');
    WP_CLI::success('Validação OpenID Connect e Gmail API concluída com respostas locais simuladas.');
} finally {
    remove_filter('pre_http_request', $mock, 99);
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($users as $id) {
        wp_delete_user($id);
    }
    if ($cache_key !== '') {
        delete_transient($cache_key);
    }
    if ($fixture_option === null) {
        delete_option(GSC_GMAIL_REFRESH_OPTION);
    } else {
        update_option(GSC_GMAIL_REFRESH_OPTION, $fixture_option, false);
    }
    delete_transient('gsc_google_certificates');
    delete_transient('gsc_google_certificates_retry');
    if ($fixture_certs !== false) {
        set_transient('gsc_google_certificates', $fixture_certs, 15);
    }
    if ($fixture_retry !== false) {
        set_transient('gsc_google_certificates_retry', $fixture_retry, 15);
    }
}
