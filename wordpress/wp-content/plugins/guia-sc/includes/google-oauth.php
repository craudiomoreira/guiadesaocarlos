<?php

defined('ABSPATH') || exit;

function gsc_google_setting(string $name): string {
    return defined($name) ? gsc_integration($name) : trim((string) getenv($name));
}

function gsc_google_route_url(string $step, array $arguments = []): string {
    return add_query_arg(['gsc_oauth' => $step] + $arguments, home_url('/index.php'));
}

add_action('template_redirect', static function (): void {
    $step = gsc_input($_GET, 'gsc_oauth');
    $methods = [
        'google_start' => 'GET', 'google_return' => 'GET', 'gmail_return' => 'GET',
        'gmail_connect' => 'POST', 'gmail_disconnect' => 'POST',
    ];
    if (!isset($methods[$step])) {
        return;
    }
    // Estas rotas nunca podem vir do cache: cada visita gera um "state" e um cookie próprios.
    // Sem isto o LiteSpeed Cache guardava o redirecionamento ao Google, e o cookie não era enviado.
    do_action('litespeed_control_set_nocache', 'guia-sc oauth');
    if (!headers_sent()) {
        header('X-LiteSpeed-Cache-Control: no-cache');
    }
    // OAuth returns on the public origin, including at hosts that protect /wp-admin.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== $methods[$step]) {
        nocache_headers();
        wp_die('Método não permitido.', '', ['response' => 405]);
    }
    do_action('gsc_oauth_' . $step);
    exit;
}, 0);

function gsc_google_base64url(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function gsc_google_decode(string $part): string|false {
    return preg_match('/^[A-Za-z0-9_-]+$/D', $part)
        ? base64_decode(strtr($part, '-_', '+/'), true)
        : false;
}

function gsc_google_authorize(array $parameters, string $verifier): never {
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    $parameters += [
        'response_type' => 'code',
        'code_challenge' => gsc_google_base64url(hash('sha256', $verifier, true)),
        'code_challenge_method' => 'S256',
    ];
    wp_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986), 303);
    exit;
}

function gsc_google_token(array $grant, string $client_id, string $client_secret): array|WP_Error {
    $response = wp_safe_remote_post('https://oauth2.googleapis.com/token', [
        'timeout' => 12,
        'redirection' => 0,
        'limit_response_size' => 32768,
        'body' => $grant + ['client_id' => $client_id, 'client_secret' => $client_secret],
    ]);
    $payload = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($payload)) {
        // Never expose the Google response, which can contain sensitive parameters.
        return new WP_Error(($payload['error'] ?? '') === 'invalid_grant' ? 'google_invalid_grant' : 'google_token');
    }
    return $payload;
}

function gsc_google_certificates(string $kid): array {
    $certificates = get_transient('gsc_google_certificates');
    if (is_array($certificates) && isset($certificates[$kid])) {
        return $certificates;
    }
    // Allow rotation before the cache expires, without fetching for every unknown key ID.
    if (get_transient('gsc_google_certificates_retry')) {
        return [];
    }
    set_transient('gsc_google_certificates_retry', true, 15);
    $response = wp_safe_remote_get('https://www.googleapis.com/oauth2/v1/certs', [
        'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 65536,
    ]);
    $certificates = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) !== 200 || !is_array($certificates) || !$certificates) {
        return [];
    }
    $cache = (string) wp_remote_retrieve_header($response, 'cache-control');
    if (preg_match('/(?:^|,\s*)max-age=(\d+)/i', $cache, $age)) {
        $seconds = min(DAY_IN_SECONDS, (int) $age[1] - (int) wp_remote_retrieve_header($response, 'age'));
        if ($seconds > 0) {
            set_transient('gsc_google_certificates', $certificates, $seconds);
        }
    }
    return $certificates;
}

function gsc_google_verify_id_token(string $token, string $client_id, string $nonce): array|WP_Error {
    $failure = new WP_Error('google_identity');
    if ($client_id === '' || $nonce === '' || strlen($token) > 16384 || !function_exists('openssl_verify')) {
        return $failure;
    }
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return $failure;
    }
    [$encoded_header, $encoded_claims, $encoded_signature] = $parts;
    $header = json_decode(gsc_google_decode($encoded_header) ?: '', true);
    $claims = json_decode(gsc_google_decode($encoded_claims) ?: '', true);
    $signature = gsc_google_decode($encoded_signature);
    $kid = $header['kid'] ?? '';
    if (($header['alg'] ?? '') !== 'RS256' || isset($header['crit']) || !is_string($kid)
        || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $kid) || !is_array($claims) || $signature === false) {
        return $failure;
    }
    // Select a key only from Google's fixed HTTPS endpoint. Ignore URLs or keys supplied by the JWT.
    $certificate = gsc_google_certificates($kid)[$kid] ?? '';
    if (!is_string($certificate) || $certificate === ''
        || openssl_verify($encoded_header . '.' . $encoded_claims, $signature, $certificate, OPENSSL_ALGO_SHA256) !== 1) {
        return $failure;
    }
    $now = time();
    $subject = $claims['sub'] ?? '';
    $email = $claims['email'] ?? '';
    if (!in_array($claims['iss'] ?? '', ['https://accounts.google.com', 'accounts.google.com'], true)
        || ($claims['aud'] ?? '') !== $client_id || (array_key_exists('azp', $claims) && $claims['azp'] !== $client_id)
        || !is_int($claims['exp'] ?? null) || $claims['exp'] <= $now
        || !is_int($claims['iat'] ?? null) || $claims['iat'] > $now + 60 || $claims['iat'] >= $claims['exp']
        || (array_key_exists('nbf', $claims) && (!is_int($claims['nbf']) || $claims['nbf'] > $now + 60))
        || !is_string($claims['nonce'] ?? null) || !hash_equals($nonce, $claims['nonce'])
        || !is_string($subject) || !preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $subject)
        || ($claims['email_verified'] ?? false) !== true || !is_string($email) || !is_email($email)) {
        return $failure;
    }
    return $claims;
}

function gsc_google_session_binding(): string {
    $token = wp_get_session_token();
    return $token === '' ? '' : hash_hmac('sha256', $token, wp_salt('nonce'));
}
