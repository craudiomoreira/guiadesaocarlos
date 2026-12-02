<?php

defined('ABSPATH') || exit;

function gsc_mail_table(string $name): string {
    global $wpdb;
    return $wpdb->prefix . 'gsc_' . $name;
}

function gsc_install_notifications(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $contacts = gsc_mail_table('contacts');
    $journal = gsc_mail_table('mail_log');
    dbDelta("CREATE TABLE {$contacts} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        email varchar(190) NOT NULL,
        source varchar(40) NOT NULL,
        status varchar(16) NOT NULL,
        requested_at bigint unsigned NOT NULL,
        opted_in_at bigint unsigned NOT NULL DEFAULT 0,
        opted_out_at bigint unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY email (email),
        KEY status (status)
    ) {$charset};");
    dbDelta("CREATE TABLE {$journal} (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        kind varchar(20) NOT NULL,
        campaign_id bigint unsigned NOT NULL DEFAULT 0,
        contact_id bigint unsigned NOT NULL DEFAULT 0,
        email_hash char(64) NOT NULL,
        dispatch_key char(64) NOT NULL,
        status varchar(24) NOT NULL,
        created_at bigint unsigned NOT NULL,
        updated_at bigint unsigned NOT NULL,
        evidence varchar(190) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        UNIQUE KEY dispatch_key (dispatch_key),
        KEY campaign (campaign_id,status)
    ) {$charset};");
}

function gsc_configure_smtp(\PHPMailer\PHPMailer\PHPMailer $mailer): void {
    $host = gsc_integration('GSC_SMTP_HOST');
    if (!$host) {
        return;
    }
    $mailer->isSMTP();
    $mailer->Host = $host;
    $mailer->Port = (int) (gsc_integration('GSC_SMTP_PORT') ?: 587);
    $mailer->SMTPSecure = $mailer->Port === 465 ? 'ssl' : 'tls';
    $mailer->SMTPAuth = gsc_integration('GSC_SMTP_USER') !== '';
    $mailer->Username = gsc_integration('GSC_SMTP_USER');
    $mailer->Password = defined('GSC_SMTP_PASSWORD') ? (string) GSC_SMTP_PASSWORD : '';
    $mailer->Timeout = 12;
    $from = sanitize_email(gsc_integration('GSC_SMTP_FROM'));
    if ($from) {
        $mailer->setFrom($from, gsc_options()['name'], false);
    }
}

add_action('phpmailer_init', 'gsc_configure_smtp');

function gsc_probe_smtp(): string {
    if (gsc_integration('GSC_SMTP_HOST') === '') {
        return 'host';
    }
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    gsc_configure_smtp($mailer);
    if (!$mailer->SMTPAuth || $mailer->Password === '' || $mailer->Password === 'SENHA_DA_CAIXA_DE_EMAIL') {
        return 'credentials';
    }
    try {
        // smtpConnect negotiates TLS and authenticates. Only send() would send a message.
        return $mailer->smtpConnect() ? 'connected' : 'connection';
    } catch (\PHPMailer\PHPMailer\Exception $error) {
        // Record only a category. Provider responses may contain private information.
        return str_contains($error->getMessage(), 'Could not authenticate') ? 'authentication' : 'connection';
    } finally {
        $mailer->smtpClose();
    }
}

function gsc_mail_report_url(): string {
    return admin_url('edit.php?post_type=' . GSC_BUSINESS . '&page=gsc-mail');
}

function gsc_mail_report_request(): void {
    $action = gsc_input($_POST, 'action');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !in_array($action, ['gsc_verify_smtp', 'gsc_send_welcome'], true)) {
        return;
    }
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    check_admin_referer($action);
    if ($action === 'gsc_verify_smtp') {
        $key = 'gsc_smtp_probe_';
        $result = gsc_probe_smtp();
    } else {
        $key = 'gsc_welcome_notice_';
        $email = trim(gsc_input($_POST, 'email'));
        $dispatch = gsc_input($_POST, 'dispatch');
        $user = is_email($email) ? get_user_by('email', $email) : false;
        $result = $user && gsc_google_advertiser($user->ID) && wp_is_uuid($dispatch, 4)
            ? gsc_welcome_advertiser($user->user_email, $dispatch)
            : 'account';
    }
    set_transient($key . get_current_user_id(), $result, MINUTE_IN_SECONDS);
    gsc_redirect(gsc_mail_report_url());
}

function gsc_send_wp_mail(string $email, string $subject, string $message, ?string $html): bool {
    if ($html === null) {
        return wp_mail($email, $subject, $message);
    }
    $alternative = static function (\PHPMailer\PHPMailer\PHPMailer $mailer) use ($message): void {
        $mailer->AltBody = $message;
    };
    add_action('phpmailer_init', $alternative, 20);
    try {
        return wp_mail($email, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);
    } finally {
        remove_action('phpmailer_init', $alternative, 20);
    }
}

function gsc_mail(string $kind, string $email, string $subject, string $message, int $campaign = 0, int $contact = 0, string $dispatch = '', ?string $html = null): string {
    global $wpdb;
    if (!is_email($email)) {
        return 'failed';
    }
    $key = hash('sha256', $kind === 'campaign' ? $campaign . '|' . $contact : $kind . '|' . ($dispatch ?: wp_generate_uuid4()));
    $table = gsc_mail_table('mail_log');
    $now = time();
    $added = $wpdb->query($wpdb->prepare(
        "INSERT IGNORE INTO %i (kind,campaign_id,contact_id,email_hash,dispatch_key,status,created_at,updated_at)
         VALUES (%s,%d,%d,%s,%s,'processing',%d,%d)",
        $table, $kind, $campaign, $contact, hash_hmac('sha256', strtolower($email), wp_salt('auth')), $key, $now, $now
    ));
    if ($added !== 1) {
        return 'skipped';
    }
    $evidence = '';
    if (in_array($kind, ['transactional', 'consent'], true) && gsc_gmail_selected()) {
        $result = gsc_gmail_send($email, $subject, $html ?? $message, plain: $message, html: $html !== null);
        $status = is_wp_error($result) ? 'failed' : 'transport_accepted';
        $evidence = is_wp_error($result) ? $result->get_error_code() : 'Gmail ' . $result;
    } else {
        $sent = gsc_send_wp_mail($email, $subject, $message, $html);
        $status = $sent ? (gsc_integration('GSC_SMTP_HOST') ? 'smtp_accepted' : 'transport_accepted') : 'failed';
    }
    $wpdb->update($table, ['status' => $status, 'updated_at' => time(), 'evidence' => $evidence], ['dispatch_key' => $key]);
    return $status;
}

function gsc_transactional(string $email, string $subject, string $message): void {
    gsc_mail('transactional', $email, $subject, $message);
}

function gsc_outreach_token(object $contact, string $intent): string {
    return hash_hmac('sha256', $intent . '|' . $contact->id . '|' . $contact->email . '|' . $contact->requested_at, wp_salt('nonce'));
}

function gsc_outreach_link(object $contact, string $intent): string {
    return gsc_route('contato', ['preferencia' => $intent, 'contato' => $contact->id, 'chave' => gsc_outreach_token($contact, $intent)]);
}

add_action('admin_post_nopriv_gsc_subscribe', 'gsc_subscribe');
add_action('admin_post_gsc_subscribe', 'gsc_subscribe');

function gsc_subscribe(): never {
    global $wpdb;
    check_admin_referer('gsc_subscribe');
    $email = strtolower(sanitize_email(gsc_input($_POST, 'email')));
    if (!gsc_limit_requests('subscribe', 4) || !isset($_POST['consent']) || !empty($_POST['fax']) || !is_email($email) || strlen($email) > 190) {
        gsc_redirect(gsc_route('contato', ['aviso' => 'newsletter']));
    }
    $table = gsc_mail_table('contacts');
    $now = time();
    $wpdb->query($wpdb->prepare(
        "INSERT INTO %i (email,source,status,requested_at) VALUES (%s,'formulario-contato','pending',%d)
        ON DUPLICATE KEY UPDATE requested_at = IF(status <> 'subscribed' AND requested_at < %d, %d, requested_at),
        status = IF(status <> 'subscribed' AND requested_at = %d, 'pending', status)",
        $table, $email, $now, $now - 600, $now, $now
    ));
    $contact = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE email = %s', $table, $email));
    if ($contact && $contact->status === 'pending' && (int) $contact->requested_at === $now) {
        gsc_mail('consent', $email, 'Confirme sua inscrição no Guia de São Carlos', "Para receber novidades, confirme:\n" . gsc_outreach_link($contact, 'confirmar'));
    }
    gsc_redirect(gsc_route('contato', ['aviso' => 'newsletter']));
}

function gsc_preference(array $source): array {
    global $wpdb;
    $intent = sanitize_key(gsc_input($source, 'preferencia'));
    $token = gsc_input($source, 'chave');
    $id = absint(gsc_input($source, 'contato'));
    if (!$id || !in_array($intent, ['confirmar', 'sair'], true) || !preg_match('/^[0-9a-f]{64}$/D', $token)) {
        return [];
    }
    $contact = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', gsc_mail_table('contacts'), $id));
    if (!$contact || !hash_equals(gsc_outreach_token($contact, $intent), $token)
        || ($intent === 'confirmar' && ($contact->status !== 'pending' || (int) $contact->requested_at < time() - 3 * DAY_IN_SECONDS))) {
        return [];
    }
    return [$intent, $contact, $token];
}

add_action('admin_post_gsc_contact_preference', 'gsc_contact_preference');
add_action('admin_post_nopriv_gsc_contact_preference', 'gsc_contact_preference');

function gsc_contact_preference(): never {
    global $wpdb;
    check_admin_referer('gsc_contact_preference');
    $preference = gsc_preference($_POST);
    if (!$preference) {
        gsc_redirect(gsc_route('contato', ['aviso' => 'preferencia']));
    }
    [$intent, $contact] = $preference;
    $data = $intent === 'confirmar' ? ['status' => 'subscribed', 'opted_in_at' => time()] : ['status' => 'unsubscribed', 'opted_out_at' => time()];
    $updated = $wpdb->update(gsc_mail_table('contacts'), $data, ['id' => $contact->id, 'requested_at' => $contact->requested_at, 'status' => $contact->status]);
    gsc_redirect(gsc_route('contato', ['aviso' => $updated ? 'alterada' : 'preferencia']));
}

add_shortcode('gsc_contact', static function (): string {
    $options = gsc_options();
    $preference = gsc_preference($_GET);
    ob_start();
    gsc_request_notice([
        'newsletter' => 'Se o e-mail puder ser inscrito, você receberá um link de confirmação.',
        'preferencia' => 'O link não está mais disponível. Você pode solicitar uma nova inscrição.',
        'alterada' => 'Sua preferência de e-mail foi atualizada.',
    ]);
    if ($preference) :
        [$intent, $contact, $token] = $preference;
        ?>
        <form class="gsc-form" method="post" action="<?php echo esc_url(gsc_form_action_url('contact_preference')); ?>">
            <?php wp_nonce_field('gsc_contact_preference'); ?>
            <input type="hidden" name="preferencia" value="<?php echo esc_attr($intent); ?>">
            <input type="hidden" name="contato" value="<?php echo esc_attr($contact->id); ?>">
            <input type="hidden" name="chave" value="<?php echo esc_attr($token); ?>">
            <button class="gsc-button"><?php echo $intent === 'confirmar' ? 'Confirmar inscrição' : 'Cancelar inscrição'; ?></button>
        </form>
        <?php
    else :
        ?>
        <p>Use os canais oficiais para falar com a equipe ou acesse a central de ajuda do Guia.</p>
        <div class="gsc-actions">
        <?php if ($options['email']) : ?><a href="<?php echo esc_url('mailto:' . $options['email']); ?>"><?php echo esc_html($options['email']); ?></a><?php endif; ?>
        <?php foreach (gsc_contact_links(array_filter(['whatsapp' => $options['whatsapp'], 'instagram' => $options['instagram']])) as [$label, $url]) : ?>
            <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
        <a href="<?php echo esc_url(gsc_route('ajuda')); ?>">Central de ajuda</a>
        </div>
        <section class="gsc-panel"><h2>Receba novidades do Guia</h2>
        <form class="gsc-form" method="post" action="<?php echo esc_url(gsc_form_action_url('subscribe')); ?>">
            <?php wp_nonce_field('gsc_subscribe'); ?>
            <div class="gsc-honeypot" aria-hidden="true"><label>Fax <input name="fax" tabindex="-1" autocomplete="off"></label></div>
            <label>E-mail <input type="email" name="email" required autocomplete="email" maxlength="190"></label>
            <label class="gsc-check"><input type="checkbox" name="consent" required> Quero receber novidades do Guia de São Carlos por e-mail.</label>
            <button class="gsc-button">Solicitar inscrição</button>
        </form></section>
        <?php
    endif;
    return ob_get_clean();
});

add_action('init', static function (): void {
    register_post_type('gsc_campanha', [
        'labels' => ['name' => 'Campanhas do Guia', 'singular_name' => 'Campanha'],
        'public' => false, 'show_ui' => true, 'show_in_menu' => 'edit.php?post_type=' . GSC_BUSINESS,
        'menu_icon' => 'dashicons-email', 'supports' => ['title', 'editor'],
        'capabilities' => array_fill_keys(['edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts',
            'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts',
            'edit_private_posts', 'edit_published_posts', 'create_posts'], 'manage_options'),
        'map_meta_cap' => false,
    ]);
});

function gsc_campaign_fingerprint(WP_Post $post): string {
    return hash('sha256', $post->post_title . "\n" . $post->post_content);
}

add_action('add_meta_boxes_gsc_campanha', static function (): void {
    add_meta_box('gsc-campaign-sending', 'Prévia e envio', 'gsc_campaign_box', 'gsc_campanha', 'normal');
});

function gsc_campaign_box(WP_Post $post): void {
    if ($post->post_status === 'auto-draft') {
        echo '<p>Salve o rascunho antes de visualizar ou aprovar.</p>';
        return;
    }
    $valid = hash_equals((string) get_post_meta($post->ID, '_gsc_approved_copy', true), gsc_campaign_fingerprint($post));
    ?>
    <p><?php echo $valid ? 'Conteúdo atual aprovado para envio.' : 'Conteúdo atual aguardando aprovação.'; ?> As ações usam o último conteúdo salvo.</p>
    <p>
    <button type="submit" class="button" form="gsc-campaign-action" name="job" value="preview">Enviar prévia ao administrador</button>
    <button type="submit" class="button" form="gsc-campaign-action" name="job" value="approve">Aprovar texto salvo</button>
    <?php if ($valid) : ?><button type="submit" class="button" form="gsc-campaign-action" name="job" value="send">Enviar próximo lote autorizado</button><?php endif; ?>
    </p>
    <?php
}

add_action('admin_footer', static function (): void {
    $post = get_post(absint(gsc_input($_GET, 'post')));
    if (!$post || $post->post_type !== 'gsc_campanha' || !current_user_can('manage_options')) {
        return;
    }
    ?>
    <form id="gsc-campaign-action" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php gsc_action_form('gsc_campaign'); ?><input type="hidden" name="id" value="<?php echo esc_attr($post->ID); ?>">
    </form>
    <?php
});

add_action('admin_post_gsc_campaign', static function (): void {
    global $wpdb;
    check_admin_referer('gsc_campaign');
    $id = absint(gsc_input($_POST, 'id'));
    $post = $id ? get_post($id) : null;
    if (!current_user_can('manage_options') || !$post || $post->post_type !== 'gsc_campanha' || $post->post_status === 'trash') {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $job = sanitize_key(gsc_input($_POST, 'job'));
    $copy = gsc_campaign_fingerprint($post);
    $subject = sanitize_text_field($post->post_title);
    $body = trim(wp_strip_all_tags(strip_shortcodes($post->post_content)));
    if ($subject === '' || $body === '') {
        wp_die('Salve assunto e corpo da mensagem.', '', ['response' => 400]);
    }
    $message = 'Ação não aplicada.';
    if ($job === 'preview') {
        $status = gsc_mail('preview', wp_get_current_user()->user_email, '[PRÉVIA] ' . $subject, $body . "\n\n[Link individual de descadastro]");
        $message = 'Prévia: ' . $status;
    } elseif ($job === 'approve') {
        update_post_meta($id, '_gsc_approved_copy', $copy);
        update_post_meta($id, '_gsc_campaign_approval', ['user' => get_current_user_id(), 'at' => gmdate('c')]);
        $message = 'Texto aprovado.';
    } elseif ($job === 'send' && hash_equals((string) get_post_meta($id, '_gsc_approved_copy', true), $copy)) {
        $lock = 'gsc_campaign_run_' . $id;
        if (add_option($lock, time(), '', false)) {
            try {
                $limit = (int) gsc_options()['campaign_limit'];
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT c.* FROM %i c LEFT JOIN %i l ON l.campaign_id = %d AND l.contact_id = c.id AND l.kind = 'campaign'
                     WHERE c.status = 'subscribed' AND l.id IS NULL ORDER BY c.id LIMIT %d",
                    gsc_mail_table('contacts'), gsc_mail_table('mail_log'), $id, $limit
                ));
                $accepted = 0;
                $failed = 0;
                foreach ($rows as $contact) {
                    $latest = get_post($id);
                    if (!$latest || gsc_campaign_fingerprint($latest) !== $copy || !hash_equals((string) get_post_meta($id, '_gsc_approved_copy', true), $copy)) {
                        break;
                    }
                    $state = $wpdb->get_var($wpdb->prepare('SELECT status FROM %i WHERE id = %d', gsc_mail_table('contacts'), $contact->id));
                    if ($state === 'subscribed') {
                        $result = gsc_mail('campaign', $contact->email, $subject, $body . "\n\nCancelar inscrição:\n" . gsc_outreach_link($contact, 'sair'), $id, (int) $contact->id);
                        $accepted += (int) in_array($result, ['transport_accepted', 'smtp_accepted'], true);
                        $failed += (int) ($result === 'failed');
                    }
                }
                $message = sprintf('Lote processado. Aceitos pelo transporte: %d. Falhas: %d. Consulte o histórico.', $accepted, $failed);
            } finally {
                delete_option($lock);
            }
        }
    }
    set_transient('gsc_campaign_notice_' . get_current_user_id(), $message, 60);
    gsc_redirect(get_edit_post_link($id, 'raw'));
});

add_action('admin_menu', static function (): void {
    $page = add_submenu_page('edit.php?post_type=' . GSC_BUSINESS, 'Relacionamento e envios', 'Relacionamento e envios', 'manage_options', 'gsc-mail', 'gsc_mail_report');
    if ($page) {
        add_action('load-' . $page, 'gsc_mail_report_request');
    }
});

function gsc_mail_report(): void {
    global $wpdb;
    $contacts = $wpdb->get_results($wpdb->prepare('SELECT id,email,source,status,requested_at,opted_in_at,opted_out_at FROM %i ORDER BY id DESC LIMIT 100', gsc_mail_table('contacts')));
    $logs = $wpdb->get_results($wpdb->prepare('SELECT id,kind,campaign_id,contact_id,status,updated_at,evidence FROM %i ORDER BY id DESC LIMIT 100', gsc_mail_table('mail_log')));
    $probe_key = 'gsc_smtp_probe_' . get_current_user_id();
    $probe = (string) get_transient($probe_key);
    if ($probe !== '') {
        delete_transient($probe_key);
    }
    $welcome_key = 'gsc_welcome_notice_' . get_current_user_id();
    $welcome = (string) get_transient($welcome_key);
    if ($welcome !== '') {
        delete_transient($welcome_key);
    }
    $smtp_notices = [
        'host' => 'O WordPress não encontrou o servidor SMTP (GSC_SMTP_HOST).',
        'credentials' => 'O WordPress não encontrou o usuário ou a senha de SMTP.',
        'connection' => 'O WordPress não conseguiu estabelecer conexão SMTP segura.',
        'authentication' => 'O servidor SMTP recusou a autenticação. Confira o usuário e a senha da caixa.',
        'connected' => 'Conexão segura e autenticação SMTP confirmadas.',
    ];
    $welcome_notices = [
        'account' => 'Informe o e-mail de uma conta de anunciante válida.',
        'failed' => 'Falha ao encaminhar o e-mail de boas-vindas.',
        'skipped' => 'Este envio já foi processado. Confira o histórico.',
        'smtp_accepted' => 'O servidor SMTP aceitou o e-mail de boas-vindas.',
        'transport_accepted' => 'O transporte aceitou o e-mail de boas-vindas.',
    ];
    ?>
    <div class="wrap"><h1>Relacionamento e envios</h1>
    <?php if (isset($smtp_notices[$probe])) : ?>
        <div id="gsc-smtp-result" class="notice <?php echo $probe === 'connected' ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html($smtp_notices[$probe]); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(gsc_mail_report_url()); ?>">
        <?php gsc_action_form('gsc_verify_smtp'); ?>
        <?php submit_button('Verificar conexão SMTP', 'secondary'); ?>
    </form>
    <?php if (isset($welcome_notices[$welcome])) : ?>
        <div id="gsc-welcome-result" class="notice <?php echo in_array($welcome, ['smtp_accepted', 'transport_accepted'], true) ? 'notice-success' : 'notice-info'; ?>"><p><?php echo esc_html($welcome_notices[$welcome]); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(gsc_mail_report_url()); ?>">
        <?php gsc_action_form('gsc_send_welcome'); ?>
        <input type="hidden" name="dispatch" value="<?php echo esc_attr(wp_generate_uuid4()); ?>">
        <label>E-mail da conta de anunciante <input type="email" name="email" maxlength="100" required></label>
        <?php submit_button('Reenviar boas-vindas', 'secondary', 'submit', false); ?>
    </form>
    <h2>Contatos recentes</h2><table class="widefat striped"><thead><tr><th>ID</th><th>E-mail</th><th>Origem</th><th>Situação</th><th>Solicitação</th><th>Aceite</th><th>Descadastro</th></tr></thead><tbody>
    <?php foreach ($contacts as $contact) : ?><tr><?php foreach ((array) $contact as $field => $value) : ?>
        <td><?php echo esc_html(str_ends_with($field, '_at') ? ($value ? wp_date('d/m/Y H:i', (int) $value) : '—') : $value); ?></td>
    <?php endforeach; ?></tr><?php endforeach; ?></tbody></table>
    <h2>Histórico de mensagens</h2>
    <table class="widefat striped"><thead><tr><th>ID</th><th>Tipo</th><th>Campanha</th><th>Contato</th><th>Estado</th><th>Atualização</th><th>Referência do envio e entrega</th></tr></thead><tbody>
    <?php foreach ($logs as $log) : ?><tr>
        <?php foreach (['id', 'kind', 'campaign_id', 'contact_id', 'status', 'updated_at'] as $field) : ?>
            <td><?php echo esc_html($field === 'updated_at' ? wp_date('d/m/Y H:i', (int) $log->$field) : $log->$field); ?></td>
        <?php endforeach; ?>
        <td><?php if (in_array($log->status, ['smtp_accepted', 'transport_accepted'], true)) : ?>
            <?php if ($log->evidence !== '') : ?><p><?php echo esc_html($log->evidence); ?></p><?php endif; ?>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
            <?php gsc_action_form('gsc_mail_delivery'); ?><input type="hidden" name="id" value="<?php echo esc_attr($log->id); ?>">
            <input type="text" name="evidence" maxlength="180" required aria-label="Referência verificável do provedor"><button class="button">Confirmar entrega</button>
            </form>
        <?php else : echo esc_html($log->evidence); endif; ?></td>
    </tr><?php endforeach; ?></tbody></table></div>
    <?php
}

add_action('admin_post_gsc_mail_delivery', static function (): void {
    global $wpdb;
    check_admin_referer('gsc_mail_delivery');
    if (!current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    $reference = mb_substr(sanitize_text_field(gsc_input($_POST, 'evidence')), 0, 180);
    if ($reference) {
        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = 'delivered', evidence = %s, updated_at = %d WHERE id = %d AND status IN ('smtp_accepted','transport_accepted')",
            gsc_mail_table('mail_log'), $reference, time(), absint(gsc_input($_POST, 'id'))
        ));
    }
    gsc_redirect(gsc_mail_report_url());
});

add_action('admin_notices', static function (): void {
    $key = 'gsc_campaign_notice_' . get_current_user_id();
    $message = get_transient($key);
    if ($message) {
        delete_transient($key);
        echo '<div class="notice notice-info"><p>' . esc_html($message) . '</p></div>';
    }
});
