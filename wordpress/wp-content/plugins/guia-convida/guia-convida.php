<?php
/**
 * Plugin Name: Guia Convida
 * Description: Piloto de prospecção local do Guia de São Carlos.
 * Version: 0.4.1
 */

defined('ABSPATH') || exit;

function gsc_convida_register() {
    register_post_type('gsc_lead', array(
        'label' => 'Guia Convida',
        'public' => false,
        'show_ui' => true,
        'capability_type' => 'post',
        'capabilities' => array(
            'edit_post' => 'manage_options', 'read_post' => 'manage_options',
            'delete_post' => 'manage_options', 'edit_posts' => 'manage_options',
            'edit_others_posts' => 'manage_options', 'publish_posts' => 'manage_options',
            'read_private_posts' => 'manage_options', 'create_posts' => 'do_not_allow',
        ),
        'supports' => array('title'),
    ));
}
add_action('init', 'gsc_convida_register');

function gsc_convida_import() {
    if (! defined('GSC_CNPJA_KEY') || ! GSC_CNPJA_KEY) {
        return new WP_Error('missing_key', 'Configure GSC_CNPJA_KEY no wp-config.php.');
    }
    if (! add_option('gsc_convida_lock', time(), '', false)) {
        return new WP_Error('locked', 'Há uma importação em andamento. Se ela foi interrompida, desative e reative o plugin.');
    }

    $added = 0;
    try {
        foreach (array('4721102', '4321500') as $activity) {
            $url = add_query_arg(array(
                'address.municipality.in' => '3548906',
                'status.code.in' => 'ACTIVE',
                'economicActivities.code.some' => $activity,
                'emails.gte' => 1,
                'sort' => 'incorporationDate',
                'limit' => 25,
            ), 'https://api.cnpja.com/v2/establishments');
            $response = wp_remote_get($url, array(
                'headers' => array('Authorization' => GSC_CNPJA_KEY),
                'timeout' => 20,
                'redirection' => 0,
            ));
            $status = wp_remote_retrieve_response_code($response);
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if (200 !== $status || ! isset($body['records']) || ! is_array($body['records'])) {
                return new WP_Error('import_failed', sprintf(
                    'Consulta interrompida (HTTP %s). Fichas novas salvas nesta rodada: %d.',
                    $status ?: 'indisponível',
                    $added
                ));
            }

            foreach (array_slice($body['records'], 0, 25) as $record) {
                $cnpj = strtoupper((string) ($record['taxId'] ?? ''));
                if (! preg_match('/^[A-Z0-9]{12}[0-9]{2}$/D', $cnpj)
                    || '3548906' !== (string) ($record['address']['municipality'] ?? '')
                    || 'ACTIVE' !== ($record['status']['code'] ?? '')
                    || get_posts(array(
                        'post_type' => 'gsc_lead', 'post_status' => array('private', 'draft', 'publish', 'pending', 'trash'),
                        'meta_key' => '_gsc_convida_cnpj', 'meta_value' => $cnpj,
                        'fields' => 'ids', 'posts_per_page' => 1,
                    ))) {
                    continue;
                }

                $email = '';
                foreach (($record['emails'] ?? array()) as $contact) {
                    if (in_array($contact['type']['code'] ?? '', array('ACCOUNTING', 'ACADEMIC', 'GOVERNMENT'), true)) {
                        continue;
                    }
                    $email = sanitize_email($contact['address'] ?? '');
                    if (is_email($email)) {
                        break;
                    }
                    $email = '';
                }
                $name = sanitize_text_field(($record['tradeName'] ?? '') ?: ($record['company']['legalName'] ?? ''));
                if (! $name || ! $email) {
                    continue;
                }

                $post = wp_insert_post(array(
                    'post_type' => 'gsc_lead',
                    'post_status' => 'private',
                    'post_title' => $name,
                    'meta_input' => array(
                        '_gsc_convida_cnpj' => $cnpj,
                        '_gsc_convida_email' => $email,
                        '_gsc_convida_activity' => sanitize_text_field($record['primaryActivity']['label'] ?? ''),
                        '_gsc_convida_district' => sanitize_text_field($record['address']['district'] ?? ''),
                    ),
                ), true);
                if (is_wp_error($post)) {
                    return new WP_Error('save_failed', sprintf('Falha ao salvar uma ficha. Fichas novas salvas: %d.', $added));
                }
                ++$added;
            }
        }
        return $added;
    } finally {
        delete_option('gsc_convida_lock');
    }
}

function gsc_convida_run_import() {
    $result = gsc_convida_import();
    update_option('gsc_convida_last', is_wp_error($result) ? $result->get_error_message() : sprintf('%d novas fichas.', $result), false);
}

add_action('gsc_convida_weekly', function () {
    if (defined('GSC_CONVIDA_AUTO_IMPORT') && GSC_CONVIDA_AUTO_IMPORT) {
        gsc_convida_run_import();
    }
});

register_activation_hook(__FILE__, function () {
    if (! defined('GSC_CONVIDA_AUTO_IMPORT') || ! GSC_CONVIDA_AUTO_IMPORT) {
        return;
    }
    if (! wp_next_scheduled('gsc_convida_weekly')) {
        wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', 'gsc_convida_weekly');
    }
});
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('gsc_convida_weekly');
    delete_option('gsc_convida_lock');
});

add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=gsc_lead', 'Importação', 'Importação', 'manage_options', 'gsc-convida-import', function () {
        if (! current_user_can('manage_options')) {
            wp_die('Acesso restrito.');
        }
        if (isset($_POST['gsc_convida_run'])) {
            check_admin_referer('gsc_convida_import');
            gsc_convida_run_import();
        }
        echo '<div class="wrap"><h1>Importação do Guia Convida</h1>';
        echo '<p>Fonte: CNPJá. São Carlos, padarias e instalações elétricas. Até 50 resultados por rodada.</p>';
        echo '<p>Configure a constante GSC_CNPJA_KEY no wp-config.php. A coleta automática fica desligada por padrão.</p>';
        echo '<p>Última importação: ' . esc_html(get_option('gsc_convida_last', 'Aguardando primeira execução.')) . '</p>';
        echo '<form method="post">';
        wp_nonce_field('gsc_convida_import');
        submit_button('Buscar contatos agora', 'primary', 'gsc_convida_run');
        echo '</form></div>';
    });
});

add_action('add_meta_boxes_gsc_lead', function () {
    add_meta_box('gsc_convida_contact', 'Contato e rascunhos', 'gsc_convida_render_contact', 'gsc_lead');
});

function gsc_convida_render_contact($post) {
    $email = get_post_meta($post->ID, '_gsc_convida_email', true);
    $name = $post->post_title;
    $invite = "Olá, equipe de {$name}!\n\nEncontramos seu negócio em uma consulta a cadastros públicos de empresas de São Carlos via CNPJá. O Guia São Carlos ajuda moradores a encontrar comércios e profissionais da cidade. Queremos convidar vocês a criar um perfil para mostrar o que fazem, onde atendem e como os clientes podem entrar em contato.\n\n[Cadastrar meu perfil]\n\nSe quiser ajuda, responda a este e-mail.\n\n[Assinatura]\n[Descadastro]";
    $website = "Olá, equipe de {$name}!\n\nAqui é [nome], do Guia São Carlos. Se vocês ainda não têm um site próprio, podemos criar uma página com seus serviços e contatos, ou um catálogo onde o cliente escolhe itens e envia o pedido por WhatsApp ou formulário. Vocês combinam o valor, o pagamento e a entrega diretamente com ele.\n\nO site reúne as informações que o cliente precisa e dá a vocês um endereço para compartilhar na bio, no Guia e no WhatsApp. Querem ver como isso ficaria para o negócio? Respondam a este e-mail e podemos preparar uma proposta.\n\n[Assinatura]\n[Descadastro]";
    $origin = get_post_meta($post->ID, '_gsc_convida_origin', true) ?: 'CNPJá';
    $cnpj = get_post_meta($post->ID, '_gsc_convida_cnpj', true);
    echo '<p>' . esc_html($origin) . ($cnpj ? ' · ' . esc_html($cnpj) : '') . ' · ' . esc_html($email) . '</p>';
    echo '<p>' . esc_html(get_post_meta($post->ID, '_gsc_convida_activity', true)) . ' · ' . esc_html(get_post_meta($post->ID, '_gsc_convida_district', true)) . '</p>';
    echo '<p>Confirme o endereço, a elegibilidade do contato e os links antes do envio. Use a oferta do site após revisar se o negócio já tem um.</p>';

    $contact_review = get_post_meta($post->ID, '_gsc_convida_contact_review', true);
    if (is_array($contact_review) && ! empty($contact_review['summary'])) {
        echo '<h3>Verificação do canal de contato</h3>';
        echo '<p>' . esc_html($contact_review['summary']) . '</p>';
        foreach (($contact_review['sources'] ?? array()) as $source) {
            echo '<p><a target="_blank" rel="noopener noreferrer" href="' . esc_url($source[1]) . '">' . esc_html($source[0]) . '</a></p>';
        }
    }

    $subject = get_post_meta($post->ID, '_gsc_convida_draft_subject', true);
    $saved_invite = get_post_meta($post->ID, '_gsc_convida_draft_body', true);
    $invite = $saved_invite ?: $invite;

    if ($subject && $saved_invite) {
        wp_nonce_field('gsc_convida_draft_' . $post->ID, 'gsc_convida_draft_nonce');
        echo '<p><label for="gsc-convida-subject"><strong>Assunto do primeiro convite</strong></label><br>';
        echo '<input type="text" class="large-text" id="gsc-convida-subject" name="gsc_convida_subject" value="' . esc_attr($subject) . '" required></p>';
        echo '<p><label for="gsc-convida-body"><strong>Texto do primeiro convite</strong></label><br>';
        echo '<textarea rows="12" class="large-text" id="gsc-convida-body" name="gsc_convida_body" required>' . esc_textarea($saved_invite) . '</textarea></p>';
        echo '<h3>Prévia em HTML do primeiro convite</h3>';
        echo '<p><strong>Assunto:</strong> <span id="gsc-convida-preview-subject">' . esc_html($subject) . '</span></p>';
        echo '<p>Os links abrem em outra aba. O descadastro nesta prévia é uma demonstração e não bloqueia endereços. Clique em Atualizar para salvar suas alterações.</p>';
        echo '<iframe id="gsc-convida-preview" title="Prévia HTML do primeiro convite" sandbox="allow-popups allow-popups-to-escape-sandbox" style="display:block;width:100%;height:680px;border:1px solid #ddd;margin-bottom:16px" srcdoc="'
            . esc_attr(gsc_convida_invite_preview($saved_invite)) . '"></iframe>';
        $approved = (bool) get_post_meta($post->ID, '_gsc_convida_text_approved_at', true);
        echo '<p><strong>' . ($approved ? 'Texto aprovado' : 'Texto aguardando revisão') . '</strong></p>';
        echo '<p>Troque [nome] pelo nome de quem envia o convite e [Nome da equipe] pela assinatura.</p>';
        echo '<p><button class="button" type="submit" name="gsc_convida_approve_text" value="1">Aprovar texto</button> Salva e aprova o rascunho para revisão editorial.</p>';
        gsc_convida_preview_script();
    } else {
        echo '<label><strong>Convite para o Guia São Carlos</strong><textarea rows="9" class="large-text" readonly>' . esc_textarea($invite) . '</textarea></label>';
    }
    echo '<label><strong>Um site para apresentar seu trabalho e receber pedidos</strong><textarea rows="9" class="large-text" readonly>' . esc_textarea($website) . '</textarea></label>';

}



// Derive a stable identifier without exposing the recipient in the URL.
function gsc_convida_recipient_key($email) {
    return hash_hmac('sha256', strtolower(trim($email)), wp_salt('auth'));
}

function gsc_convida_optout_url($email) {
    $key = gsc_convida_recipient_key($email);
    return add_query_arg(array(
        'action' => 'gsc_convida_optout',
        'gsc_convida_sair' => $key,
        'assinatura' => hash_hmac('sha256', 'convida-optout:' . $key, wp_salt('nonce')),
    ), admin_url('admin-post.php'));
}

function gsc_convida_email_blocked($email) {
    return (bool) get_option('gsc_convida_block_' . gsc_convida_recipient_key($email));
}

function gsc_convida_handle_optout() {
    if (! isset($_GET['gsc_convida_sair'])) {
        return;
    }
    $key = isset($_GET['gsc_convida_sair']) && is_string($_GET['gsc_convida_sair']) ? $_GET['gsc_convida_sair'] : '';
    $signature = isset($_GET['assinatura']) && is_string($_GET['assinatura']) ? $_GET['assinatura'] : '';
    $expected = hash_hmac('sha256', 'convida-optout:' . $key, wp_salt('nonce'));
    nocache_headers();
    if (! preg_match('/^[a-f0-9]{64}$/D', $key) || ! hash_equals($expected, $signature)) {
        wp_die('Este link de descadastro é inválido.', 'Guia São Carlos', array('response' => 400));
    }
    $option = 'gsc_convida_block_' . $key;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ! get_option($option)) {
        add_option($option, 1, '', false);
        if (! get_option($option)) {
            wp_die('Não foi possível salvar sua preferência. Tente novamente.', 'Guia São Carlos', array('response' => 503));
        }
    }
    status_header(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Referrer-Policy: no-referrer');
    echo '<!doctype html><html lang="pt-BR"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Convites do Guia São Carlos</title>';
    echo '<body style="font:1rem system-ui;background:#f5f2fa;color:#272038"><main style="max-width:32rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:1rem">';
    echo '<h1>Convites do Guia São Carlos</h1>';
    if (get_option($option)) {
        echo '<p>Seu descadastro foi registrado. Este endereço foi bloqueado para novos convites do Guia Convida.</p>';
    } else {
        echo '<p>Confirme se deseja parar de receber convites do Guia Convida.</p><form method="post"><button type="submit">Confirmar descadastro</button></form>';
    }
    echo '</main></body></html>';
    exit;
}
add_action('admin_post_gsc_convida_optout', 'gsc_convida_handle_optout');
add_action('admin_post_nopriv_gsc_convida_optout', 'gsc_convida_handle_optout');


/* Campaign review stays separate from delivery. */
function gsc_convida_workflow($id) {
    $saved = get_post_meta($id, '_gsc_convida_workflow', true);
    $state = wp_parse_args(is_array($saved) ? $saved : array(), array(
        'stage' => 'review', 'eligible' => false, 'reminder_allowed' => false,
        'sent_at' => 0, 'reminded_at' => 0, 'replied_at' => 0,
    ));
    $state['auto_reply_at'] = (int) get_post_meta($id, '_gsc_convida_auto_reply_at', true);
    return $state;
}

function gsc_convida_stages() {
    return array('review' => 'Em triagem', 'ready' => 'Aprovado para envio',
        'sent' => 'Enviado', 'delivered' => 'Entrega registrada', 'failed' => 'Falha',
        'replied' => 'Respondeu', 'started' => 'Cadastro iniciado', 'published' => 'Perfil publicado');
}

function gsc_convida_reminder_due($state, $confirmed, $blocked, $now) {
    return $confirmed && ! $blocked && $state['eligible'] && $state['reminder_allowed']
        && in_array($state['stage'], array('sent', 'delivered'), true)
        && $state['sent_at'] && ! $state['reminded_at'] && empty($state['replied_at']) && empty($state['auto_reply_at'])
        && $now >= $state['sent_at'] + WEEK_IN_SECONDS;
}

add_action('add_meta_boxes_gsc_lead', function () {
    add_meta_box('gsc_convida_workflow', 'Revisão e acompanhamento', function ($post) {
        $state = gsc_convida_workflow($post->ID);
        $email = get_post_meta($post->ID, '_gsc_convida_email', true);
        $confirmed = 'confirmed' === get_post_meta($post->ID, '_gsc_convida_email_status', true);
        wp_nonce_field('gsc_convida_workflow_' . $post->ID, 'gsc_convida_workflow_nonce');
        if (gsc_convida_email_blocked($email)) {
            echo '<p><strong>Descadastrado. Este endereço está bloqueado.</strong></p>';
        }
        echo '<p><label><input type="checkbox" name="gsc_convida_confirmed" value="1" ';
        checked($confirmed);
        echo '> Confirmei que o endereço é do negócio</label></p>';
        echo '<p><label><input type="checkbox" name="gsc_convida_eligible" value="1" ';
        checked($state['eligible']);
        echo '> Contato elegível para receber este convite</label></p>';
        echo '<p><label><input type="checkbox" name="gsc_convida_reminder_allowed" value="1" ';
        checked($state['reminder_allowed']);
        echo '> Contato autorizou receber lembrete</label></p>';
        echo '<p><label>Situação <select name="gsc_convida_stage">';
        foreach (gsc_convida_stages() as $key => $label) {
            printf('<option value="%s" %s>%s</option>', esc_attr($key), selected($state['stage'], $key, false), esc_html($label));
        }
        echo '</select></label></p>';
        echo '<p><label><input type="checkbox" name="gsc_convida_reply_received" value="1" ';
        checked(! empty($state['replied_at']) || $state['stage'] === 'replied');
        echo '> Resposta recebida na caixa do Guia</label></p>';
        if ($state['sent_at']) {
            echo '<p>Primeiro envio registrado em ' . esc_html(wp_date('d/m/Y H:i', $state['sent_at'])) . '.</p>';
        }
        if ($state['reminded_at']) {
            echo '<p>Lembrete registrado em ' . esc_html(wp_date('d/m/Y H:i', $state['reminded_at'])) . '.</p>';
        } elseif (gsc_convida_reminder_due($state, $confirmed, gsc_convida_email_blocked($email), time())) {
            echo '<p><label><input type="checkbox" name="gsc_convida_reminded" value="1"> Registrar lembrete já realizado</label></p>';
        }
        echo '<p>O acompanhamento desta versão é atualizado pela equipe. Salvar a ficha não dispara e-mails.</p>';
    }, 'gsc_lead', 'side');
});

add_action('save_post_gsc_lead', function ($id) {
    if (! current_user_can('manage_options') || wp_is_post_revision($id)
        || ! isset($_POST['gsc_convida_workflow_nonce'])
        || ! is_string($_POST['gsc_convida_workflow_nonce'])
        || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gsc_convida_workflow_nonce'])), 'gsc_convida_workflow_' . $id)) {
        return;
    }
    $state = gsc_convida_workflow($id);
    $stage = isset($_POST['gsc_convida_stage']) && is_string($_POST['gsc_convida_stage'])
        ? sanitize_key(wp_unslash($_POST['gsc_convida_stage'])) : 'review';
    $confirmed = isset($_POST['gsc_convida_confirmed']);
    $blocked = gsc_convida_email_blocked(get_post_meta($id, '_gsc_convida_email', true));
    $state['eligible'] = $confirmed && ! $blocked && isset($_POST['gsc_convida_eligible']);
    $state['reminder_allowed'] = $state['eligible'] && isset($_POST['gsc_convida_reminder_allowed']);
    if (isset($_POST['gsc_convida_reply_received']) || $stage === 'replied') {
        $state['replied_at'] = $state['replied_at'] ?: time();
    } else {
        $state['replied_at'] = 0;
    }
    $state['stage'] = isset(gsc_convida_stages()[$stage]) ? $stage : 'review';
    if ('ready' === $state['stage'] && ! $state['eligible']) {
        $state['stage'] = 'review';
    }
    if (! $state['sent_at'] && $state['eligible'] && in_array($state['stage'], array('sent', 'delivered'), true)) {
        $state['sent_at'] = time();
    }
    if (isset($_POST['gsc_convida_reminded']) && gsc_convida_reminder_due($state, $confirmed, $blocked, time())) {
        $state['reminded_at'] = time();
    }
    update_post_meta($id, '_gsc_convida_email_status', $confirmed ? 'confirmed' : 'pending');
    update_post_meta($id, '_gsc_convida_workflow', $state);
});

function gsc_convida_panel($report) {
    if (! current_user_can('manage_options')) {
        wp_die('Acesso restrito.');
    }
    $contacts = get_posts(array('post_type' => 'gsc_lead', 'post_status' => 'private', 'numberposts' => -1));
    $stages = gsc_convida_stages();
    $counts = array_fill_keys(array_keys($stages), 0);
    $counts += array('pending' => 0, 'blocked' => 0, 'due' => 0, 'sent_total' => 0, 'reminded' => 0);
    $queue = array();
    $now = time();
    foreach ($contacts as $contact) {
        $state = gsc_convida_workflow($contact->ID);
        $confirmed = 'confirmed' === get_post_meta($contact->ID, '_gsc_convida_email_status', true);
        $blocked = gsc_convida_email_blocked(get_post_meta($contact->ID, '_gsc_convida_email', true));
        $due = gsc_convida_reminder_due($state, $confirmed, $blocked, $now);
        ++$counts[$state['stage']];
        $counts['pending'] += (int) ! $confirmed;
        $counts['blocked'] += (int) $blocked;
        $counts['due'] += (int) $due;
        $counts['sent_total'] += (int) (bool) $state['sent_at'];
        $counts['reminded'] += (int) (bool) $state['reminded_at'];
        $ready = 'ready' === $state['stage'] && $state['eligible'] && $confirmed && ! $blocked;
        if ($due || $ready) {
            $queue[] = array($contact, $due ? 'Lembrete elegível' : 'Convite aprovado');
        }
    }
    echo '<div class="wrap"><h1>' . ($report ? 'Relatórios do Guia Convida' : 'Convites do Guia Convida') . '</h1>';
    echo '<p>O acompanhamento é registrado pela equipe. O envio selecionado exige uma confirmação.</p>';
    if (! $report) {
        gsc_convida_delivery_notice();
        $batch = get_option('gsc_convida_send_batch');
        if (is_array($batch)) {
            printf('<p><strong>Lote em processamento.</strong> %d convite(s) ainda na fila. Atualize a página para conferir o resultado.</p>', count($batch['rows']));
        }
        gsc_convida_release_panel($contacts);
    }
    if ($report) {
        gsc_convida_render_dispatch_report();
        echo '<h2>Resumo da operação</h2>';
        $labels = array('pending' => 'E-mails não confirmados', 'blocked' => 'Contatos bloqueados', 'due' => 'Lembretes elegíveis',
            'sent_total' => 'Convites enviados', 'reminded' => 'Lembretes registrados') + $stages;
        unset($labels['review'], $labels['sent']);
        echo '<p>Fichas privadas: ' . esc_html((string) count($contacts)) . '.</p><table class="widefat striped" style="max-width:42rem"><thead><tr><th>Indicador</th><th>Total</th></tr></thead><tbody>';
        foreach ($labels as $key => $label) {
            printf('<tr><th scope="row">%s</th><td>%d</td></tr>', esc_html($label), $counts[$key]);
        }
        echo '</tbody></table>';
    } else {
        echo '<p>Os lembretes aparecem após sete dias, se autorizados e sem resposta, início de cadastro ou descadastro.</p>';
        if (! $queue) {
            echo '<p>Nenhum convite aprovado ou lembrete elegível.</p>';
        } else {
            echo '<table class="widefat striped"><thead><tr><th>Contato</th><th>Etapa</th><th>Envio individual</th></tr></thead><tbody>';
            foreach ($queue as list($contact, $action)) {
                printf('<tr><td><a href="%s">%s</a></td><td>%s</td><td>',
                    esc_url(get_edit_post_link($contact->ID, 'raw')), esc_html($contact->post_title), esc_html($action));
                if ($action === 'Convite aprovado' && gsc_convida_delivery_allowed($contact->ID)) {
                    printf('<label><input form="gsc-convida-send-selected" type="checkbox" name="gsc_dispatch[%d]" value="%s"> Incluir no envio em lote</label>',
                        $contact->ID, esc_attr(gsc_convida_review_digest($contact->ID)));
                }
                if ($action === 'Convite aprovado') {
                    gsc_convida_delivery_form($contact->ID);
                }
                echo '</td></tr>';
            }
            echo '</tbody></table>';
            foreach ($queue as list($contact, $action)) {
                if ($action === 'Convite aprovado' && gsc_convida_delivery_allowed($contact->ID)) {
                    gsc_convida_batch_send_form();
                    break;
                }
            }
        }
    }
    echo '</div>';
}

add_action('admin_menu', function () {
    $parent = 'edit.php?post_type=gsc_lead';
    add_submenu_page($parent, 'Contatos', 'Contatos', 'manage_options', $parent);
    add_submenu_page($parent, 'Convites', 'Convites', 'manage_options', 'gsc-convida-invites', function () {
        gsc_convida_panel(false);
    });
    add_submenu_page($parent, 'Relatórios', 'Relatórios', 'manage_options', 'gsc-convida-reports', function () {
        gsc_convida_panel(true);
    });
}, 9);


add_filter('manage_gsc_lead_posts_columns', function ($columns) {
    return array_slice($columns, 0, -1, true) + array(
        'gsc_convida_email_state' => 'Confirmação do e-mail',
        'gsc_convida_stage' => 'Acompanhamento',
    ) + $columns;
});

add_action('manage_gsc_lead_posts_custom_column', function ($column, $id) {
    if ('gsc_convida_email_state' === $column) {
        $email = get_post_meta($id, '_gsc_convida_email', true);
        $confirmed = 'confirmed' === get_post_meta($id, '_gsc_convida_email_status', true);
        echo esc_html(gsc_convida_email_blocked($email) ? 'Descadastrado' : ($confirmed ? 'Confirmado' : 'Pendente'));
    }
    if ('gsc_convida_stage' === $column) {
        $state = gsc_convida_workflow($id);
        echo esc_html(gsc_convida_stages()[$state['stage']] ?? 'Em triagem');
    }
}, 10, 2);


function gsc_convida_privacy_url() {
    $page = get_page_by_path('privacidade');
    return $page && $page->post_status === 'publish' ? get_permalink($page) : get_privacy_policy_url();
}

function gsc_convida_invite_preview($body, $optout = '', $heading = 'Seu trabalho pode ser o que alguém em São Carlos está procurando') {
    $button = '[Cadastrar meu perfil no Guia São Carlos]';
    $footer = '[Não quero receber novos convites] · [Política de privacidade]';
    $signature = 'Claudio Moreira · Guia São Carlos';
    $signature_image = '';
    $signature_path = __DIR__ . '/assinatura-claudio.png';
    if (is_readable($signature_path)) {
        $signature_image = '<img data-convida-signature alt="Claudio Moreira" width="180" style="display:block;width:180px;max-width:100%;height:auto;border-radius:4px" src="data:image/png;base64,'
            . base64_encode(file_get_contents($signature_path)) . '"><span>Guia São Carlos</span>';
    }
    $content = '';
    foreach (preg_split('/\R{2,}/u', trim($body)) as $paragraph) {
        if (trim($paragraph) === $button) {
            $content .= '<table role="presentation" cellspacing="0" cellpadding="0"><tr><td bgcolor="#5932a1" style="border-radius:8px"><a href="https://guiadesaocarlos.com.br/?page_id=17" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:13px 20px;color:#fff;font-weight:bold;text-decoration:none">Cadastrar meu perfil</a></td></tr></table>';
            continue;
        }
        $paragraph = trim(str_replace($footer, '', $paragraph));
        if ($paragraph === $signature && $signature_image !== '') {
            $content .= '<div data-convida-signature-block style="margin:18px 0 0">' . $signature_image . '</div>';
            continue;
        }
        if ($paragraph !== '') {
            $portal = 'https://guiadesaocarlos.com.br/';
            $link = '<a href="' . esc_url($portal) . '" target="_blank" rel="noopener noreferrer" style="color:#5932a1">visite o Guia</a>';
            $text = str_replace(esc_html($portal), $link, esc_html($paragraph));
            $content .= '<p style="margin:0 0 17px">' . nl2br($text, false) . '</p>';
        }
    }
    if ($optout && $signature_image !== '') {
        $image_url = plugins_url('assinatura-claudio.png', __FILE__) . '?v=' . substr(hash_file('sha256', $signature_path), 0, 12);
        $signature_image = preg_replace('~data:image/png;base64,[A-Za-z0-9+/=]+~', esc_url($image_url), $signature_image, 1);
        $content = preg_replace('~data:image/png;base64,[A-Za-z0-9+/=]+~', esc_url($image_url), $content, 1);
    }
    $demo = add_query_arg('action', 'gsc_convida_optout_demo', admin_url('admin-post.php'));
    $privacy = gsc_convida_privacy_url();
    $footer_links = '<a href="' . esc_url($optout ?: $demo) . '" target="_blank" rel="noopener noreferrer" style="color:#5932a1">Não quero receber novos convites</a>';
    if ($privacy) {
        $footer_links .= ' · <a href="' . esc_url($privacy) . '" target="_blank" rel="noopener noreferrer" style="color:#5932a1">Política de privacidade</a>';
    }
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Prévia do convite</title></head>'
        . '<body style="margin:0;background:#f5f2fa;color:#272038;font:16px Arial,sans-serif">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#fff;border:1px solid #e3daef;border-radius:16px">'
        . '<tr><td style="padding:24px 28px;background:#392064;border-radius:15px 15px 0 0;color:#fff;font-size:19px;font-weight:bold">Guia São Carlos</td></tr>'
        . '<tr><td style="padding:28px;line-height:1.55"><h1 style="margin:0 0 20px;color:#30204a;font-size:28px;line-height:1.18">' . esc_html($heading) . '</h1>'
        . '<div id="convida-preview-content">' . $content . '</div></td></tr><tr><td style="padding:16px 28px;background:#f4effa;border-radius:0 0 15px 15px;color:#5932a1;font-size:13px">' . $footer_links . '</td></tr>'
        . '</table></td></tr></table></body></html>';
}


function gsc_convida_preview_meta_query() {
    return array(
        'relation' => 'AND',
        array('key' => '_gsc_convida_draft_subject', 'value' => '', 'compare' => '!='),
        array('key' => '_gsc_convida_draft_body', 'value' => '', 'compare' => '!='),
    );
}

function gsc_convida_pending_text_meta_query() {
    $conditions = gsc_convida_preview_meta_query();
    $conditions[] = array('key' => '_gsc_convida_text_approved_at', 'compare' => 'NOT EXISTS');
    return $conditions;
}

function gsc_convida_preview_filter_selected() {
    $value = $_GET['gsc_convida_preview'] ?? '';
    return in_array($value, array('1', 'pending'), true) ? $value : '';
}

add_filter('views_edit-gsc_lead', function ($views) {
    $selected = gsc_convida_preview_filter_selected();
    if ($selected) {
        foreach ($views as &$view) {
            $view = str_replace(array(' class="current"', ' aria-current="page"'), '', $view);
        }
        unset($view);
    }
    foreach (array('1' => 'Com prévia HTML', 'pending' => 'Aguardando revisão do texto') as $value => $label) {
        $query = new WP_Query(array(
            'post_type' => 'gsc_lead', 'post_status' => 'private',
            'fields' => 'ids', 'posts_per_page' => 1,
            'meta_query' => $value === 'pending' ? gsc_convida_pending_text_meta_query() : gsc_convida_preview_meta_query(),
        ));
        $url = add_query_arg(array('post_type' => 'gsc_lead', 'gsc_convida_preview' => $value), admin_url('edit.php'));
        $views['gsc_convida_preview_' . $value] = sprintf('<a href="%s"%s>%s <span class="count">(%s)</span></a>',
            esc_url($url), $selected === (string) $value ? ' class="current" aria-current="page"' : '',
            esc_html($label), esc_html(number_format_i18n($query->found_posts)));
    }
    return $views;
});

add_action('pre_get_posts', function ($query) {
    if (! is_admin() || ! $query->is_main_query() || $query->get('post_type') !== 'gsc_lead'
        || ! current_user_can('manage_options') || ! gsc_convida_preview_filter_selected()) {
        return;
    }
    $query->set('post_status', 'private');
    $conditions = gsc_convida_preview_filter_selected() === 'pending'
        ? gsc_convida_pending_text_meta_query() : gsc_convida_preview_meta_query();
    $existing = $query->get('meta_query');
    if (is_array($existing) && $existing) {
        $conditions = array('relation' => 'AND', $existing, $conditions);
    }
    $query->set('meta_query', $conditions);
});


function gsc_convida_preview_script() {
    ?>
    <script>
    (() => {
        const subject = document.getElementById('gsc-convida-subject');
        const body = document.getElementById('gsc-convida-body');
        const preview = document.getElementById('gsc-convida-preview');
        const heading = document.getElementById('gsc-convida-preview-subject');
        const layout = new DOMParser().parseFromString(preview.srcdoc, 'text/html');
        const content = layout.getElementById('convida-preview-content');
        const signature = content.querySelector('[data-convida-signature-block]')?.cloneNode(true);
        let renderTimer;

        subject.addEventListener('input', () => {
            heading.textContent = subject.value;
        });
        body.addEventListener('input', () => {
            clearTimeout(renderTimer);
            renderTimer = setTimeout(() => {
                content.replaceChildren();
                const buttonText = '[Cadastrar meu perfil no Guia São Carlos]';
                const footerText = '[Não quero receber novos convites] · [Política de privacidade]';
                for (const block of body.value.trim().split(/(?:\r?\n){2,}/)) {
                    const text = block.replace(footerText, '').trim();
                    if (!text) continue;
                    if (text === 'Claudio Moreira · Guia São Carlos' && signature) {
                        content.append(signature.cloneNode(true));
                        continue;
                    }
                    const paragraph = layout.createElement('p');
                    paragraph.style.cssText = 'margin:0 0 17px;white-space:pre-line;overflow-wrap:anywhere';
                    if (text === buttonText) {
                        const button = layout.createElement('a');
                        button.href = 'https://guiadesaocarlos.com.br/?page_id=17';
                        button.target = '_blank';
                        button.rel = 'noopener noreferrer';
                        button.style.cssText = 'display:inline-block;border-radius:8px;padding:13px 20px;background:#5932a1;color:#fff;font-weight:bold;text-decoration:none';
                        button.textContent = 'Cadastrar meu perfil';
                        paragraph.append(button);
                    } else {
                        const portal = 'https://guiadesaocarlos.com.br/';
                        for (const [index, segment] of text.split(portal).entries()) {
                            if (index > 0) {
                                const link = layout.createElement('a');
                                link.href = portal;
                                link.target = '_blank';
                                link.rel = 'noopener noreferrer';
                                link.style.color = '#5932a1';
                                link.textContent = 'visite o Guia';
                                paragraph.append(link);
                            }
                            paragraph.append(layout.createTextNode(segment));
                        }
                    }
                    content.append(paragraph);
                }
                preview.srcdoc = '<!doctype html>' + layout.documentElement.outerHTML;
            }, 120);
        });
    })();
    </script>
    <?php
}

add_action('save_post_gsc_lead', function ($id) {
    if (! current_user_can('manage_options') || wp_is_post_revision($id) || wp_is_post_autosave($id)
        || ! isset($_POST['gsc_convida_draft_nonce'], $_POST['gsc_convida_subject'], $_POST['gsc_convida_body'])
        || ! is_string($_POST['gsc_convida_draft_nonce']) || ! is_string($_POST['gsc_convida_subject']) || ! is_string($_POST['gsc_convida_body'])
        || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gsc_convida_draft_nonce'])), 'gsc_convida_draft_' . $id)) {
        return;
    }
    $subject = sanitize_text_field(wp_unslash($_POST['gsc_convida_subject']));
    $body = sanitize_textarea_field(wp_unslash($_POST['gsc_convida_body']));
    if ($subject === '' || $body === '') {
        return;
    }
    $changed = $subject !== get_post_meta($id, '_gsc_convida_draft_subject', true)
        || $body !== get_post_meta($id, '_gsc_convida_draft_body', true);
    update_post_meta($id, '_gsc_convida_draft_subject', wp_slash($subject));
    update_post_meta($id, '_gsc_convida_draft_body', wp_slash($body));
    if (get_post_meta($id, '_gsc_convida_draft_subject', true) !== $subject
        || get_post_meta($id, '_gsc_convida_draft_body', true) !== $body) {
        delete_post_meta($id, '_gsc_convida_text_approved_at');
    } elseif (isset($_POST['gsc_convida_approve_text']) && $_POST['gsc_convida_approve_text'] === '1') {
        update_post_meta($id, '_gsc_convida_text_approved_at', time());
    } elseif ($changed) {
        delete_post_meta($id, '_gsc_convida_text_approved_at');
    }
}, 20);


function gsc_convida_handle_optout_demo() {
    nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=UTF-8');
    header('Referrer-Policy: no-referrer');
    $confirmed = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Teste de descadastro do Guia São Carlos</title></head>';
    echo '<body style="font:1rem system-ui;background:#f5f2fa;color:#272038"><main style="max-width:32rem;margin:3rem auto;padding:1.5rem;background:white;border-radius:1rem">';
    echo '<h1>Teste de descadastro</h1>';
    if ($confirmed) {
        echo '<p>Teste concluído. Nenhum endereço foi bloqueado.</p>';
    } else {
        echo '<p>Esta é uma demonstração. Confirmar o teste não altera a preferência de nenhum endereço.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="gsc_convida_optout_demo"><button type="submit">Confirmar descadastro de teste</button></form>';
    }
    echo '</main></body></html>';
    exit;
}

add_action('admin_post_gsc_convida_optout_demo', 'gsc_convida_handle_optout_demo');
add_action('admin_post_nopriv_gsc_convida_optout_demo', 'gsc_convida_handle_optout_demo');

function gsc_convida_delivery_allowed($id) {
    if (get_post_type($id) !== 'gsc_lead' || get_post_status($id) !== 'private') {
        return false;
    }
    $state = gsc_convida_workflow($id);
    $email = get_post_meta($id, '_gsc_convida_email', true);
    return $state['stage'] === 'ready' && $state['eligible'] && ! $state['sent_at']
        && is_email($email) && get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed'
        && get_post_meta($id, '_gsc_convida_text_approved_at', true)
        && trim(get_post_meta($id, '_gsc_convida_draft_subject', true)) !== ''
        && trim(get_post_meta($id, '_gsc_convida_draft_body', true)) !== ''
        && ! gsc_convida_email_blocked($email);
}

function gsc_convida_delivery_form($id) {
    if (! gsc_convida_delivery_allowed($id)) {
        echo '<p>Aguardando aprovação do texto ou confirmação do contato.</p>';
        return;
    }
    $email = get_post_meta($id, '_gsc_convida_email', true);
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="gsc_convida_send_one"><input type="hidden" name="lead" value="' . esc_attr((string) $id) . '">';
    wp_nonce_field('gsc_convida_send_one_' . $id);
    echo '<p><label><input type="checkbox" name="confirm_send" value="1" required> Confirmo o envio somente para ' . esc_html($email) . '</label></p>';
    echo '<button class="button button-primary" type="submit">Enviar convite individual</button></form>';
}

function gsc_convida_send_invite($id) {
    if (! gsc_convida_delivery_allowed($id)) {
        return 'ineligible';
    }
    $email = get_post_meta($id, '_gsc_convida_email', true);
    $subject = get_post_meta($id, '_gsc_convida_draft_subject', true);
    $body = get_post_meta($id, '_gsc_convida_draft_body', true);
    $optout = gsc_convida_optout_url($email);
    $html = gsc_convida_invite_preview($body, $optout);
    $plain = strtr($body, array(
        '[Cadastrar meu perfil no Guia São Carlos]' => 'Cadastro: https://guiadesaocarlos.com.br/?page_id=17',
        '[Não quero receber novos convites]' => 'Descadastro: ' . $optout,
        '[Política de privacidade]' => 'Política de privacidade: ' . gsc_convida_privacy_url(),
    ));
    if (! function_exists('gsc_mail') || ! str_contains($html, esc_url($optout)) || ! gsc_convida_privacy_url()) {
        return 'unavailable';
    }
    if (! gsc_convida_delivery_allowed($id)) {
        return 'ineligible';
    }
    $result = gsc_mail('convida', $email, $subject, $plain, 0, $id, 'guia-convida-primeiro-' . $id, $html);
    if (in_array($result, array('smtp_accepted', 'transport_accepted', 'failed'), true)) {
        $state = gsc_convida_workflow($id);
        $state['stage'] = $result === 'failed' ? 'failed' : 'sent';
        if ($result !== 'failed') {
            $state['sent_at'] = time();
        }
        update_post_meta($id, '_gsc_convida_workflow', $state);
    }
    return $result;
}

add_action('admin_post_gsc_convida_send_one', function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    $id = isset($_POST['lead']) && is_string($_POST['lead']) ? absint($_POST['lead']) : 0;
    check_admin_referer('gsc_convida_send_one_' . $id);
    $result = ($_POST['confirm_send'] ?? '') === '1' ? gsc_convida_send_invite($id) : 'ineligible';
    set_transient('gsc_convida_dispatch_' . get_current_user_id(), $result, MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-invites'));
    exit;
});

function gsc_convida_batch_send_limit() {
    return 20;
}

function gsc_convida_batch_send_form($kind = 'invite') {
    $label = $kind === 'site' ? 'ofertas' : 'convites';
    echo '<form id="gsc-convida-send-selected" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="gsc_convida_send_selected">';
    echo '<input type="hidden" name="dispatch_kind" value="' . esc_attr($kind) . '">';
    wp_nonce_field('gsc_convida_send_selected_' . $kind);
    echo '<p><label><input type="checkbox" id="gsc-convida-send-all"> Selecionar todas as opções disponíveis (até 20)</label></p>';
    echo '<input type="hidden" name="confirm_batch" value="">';
    echo '<p><button type="submit" class="button button-primary">Enviar ' . esc_html($label) . ' selecionados</button></p></form>';
    ?>
    <script>
    (() => {
        const form = document.getElementById('gsc-convida-send-selected');
        const selectAll = document.getElementById('gsc-convida-send-all');
        const boxes = [...document.querySelectorAll('input[form="gsc-convida-send-selected"][type="checkbox"]')];
        const max = <?php echo (int) gsc_convida_batch_send_limit(); ?>;
        const refresh = () => {
            const count = boxes.filter(box => box.checked).length;
            selectAll.checked = count > 0 && count === Math.min(max, boxes.length);
            selectAll.indeterminate = count > 0 && !selectAll.checked;
        };
        selectAll.addEventListener('change', () => {
            boxes.forEach((box, index) => { box.checked = selectAll.checked && index < max; });
            refresh();
        });
        boxes.forEach(box => box.addEventListener('change', () => {
            if (boxes.filter(item => item.checked).length > max) box.checked = false;
            refresh();
        }));
        form.addEventListener('submit', event => {
            const count = boxes.filter(box => box.checked).length;
            if (!count || !window.confirm('Confirmar o envio agora? Total selecionado: ' + count)) {
                event.preventDefault();
                return;
            }
            form.elements.confirm_batch.value = '1';
        });
    })();
    </script>
    <?php
}


function gsc_convida_batch_worker($batch_id) {
    $key = 'gsc_convida_send_batch';
    $job = get_option($key);
    if (! is_array($job) || $job['id'] !== $batch_id) {
        return;
    }
    // Keep a recovery event until the job is complete.
    if (! wp_next_scheduled('gsc_convida_process_batch', array($batch_id))
        && ! wp_schedule_single_event(time() + 45, 'gsc_convida_process_batch', array($batch_id))) {
        return;
    }
    $lock = 'gsc_convida_send_lock_' . $batch_id;
    $expires = (int) get_option($lock);
    if ($expires && time() > $expires) {
        delete_option($lock);
    }
    if (! add_option($lock, time() + 90, '', false)) {
        return;
    }
    try {
        $job = get_option($key);
        if (! is_array($job) || $job['id'] !== $batch_id) {
            return;
        }
        $started = microtime(true);
        foreach ($job['rows'] as $id => $digest) {
            if (microtime(true) - $started >= 12) {
                break;
            }
            $id = absint($id);
            $site = ($job['kind'] ?? 'invite') === 'site';
            $expected = $site ? gsc_convida_offer_dispatch_digest($id) : gsc_convida_review_digest($id);
            $status = 'ineligible';
            if (is_string($digest) && hash_equals($expected, $digest)) {
                $status = $site ? gsc_convida_send_site_offer($id) : gsc_convida_send_invite($id);
            }
            if (in_array($status, array('smtp_accepted', 'transport_accepted'), true)) {
                ++$job['result']['accepted'];
            } elseif ($status === 'failed') {
                ++$job['result']['failed'];
            } else {
                ++$job['result']['skipped'];
            }
            unset($job['rows'][$id]);
            update_option($key, $job, false);
        }
        if (! $job['rows']) {
            set_transient('gsc_convida_dispatch_' . (($job['kind'] ?? 'invite') === 'site' ? 'site_' : '') . $job['user'], $job['result'], DAY_IN_SECONDS);
            delete_option($key);
            wp_clear_scheduled_hook('gsc_convida_process_batch', array($batch_id));
        }
    } finally {
        delete_option($lock);
    }
}
add_action('gsc_convida_process_batch', 'gsc_convida_batch_worker');

add_action('admin_post_gsc_convida_send_selected', function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    $kind = ($_POST['dispatch_kind'] ?? '') === 'site' ? 'site' : 'invite';
    $site = $kind === 'site';
    check_admin_referer('gsc_convida_send_selected_' . $kind);
    $user = get_current_user_id();
    $rows = isset($_POST['gsc_dispatch']) && is_array($_POST['gsc_dispatch']) ? $_POST['gsc_dispatch'] : array();
    $notice = 'ineligible';
    if (($_POST['confirm_batch'] ?? '') === '1' && $rows && count($rows) <= gsc_convida_batch_send_limit()) {
        $selected = array();
        foreach ($rows as $id => $digest) {
            $id = absint($id);
            $expected = $site ? gsc_convida_offer_dispatch_digest($id) : gsc_convida_review_digest($id);
            $allowed = $site ? gsc_convida_offer_send_allowed($id) : gsc_convida_delivery_allowed($id);
            if (is_string($digest) && hash_equals($expected, $digest) && $allowed) {
                $selected[$id] = $digest;
            }
        }
        if ($selected) {
            $batch_id = wp_generate_uuid4();
            $job = array('id' => $batch_id, 'rows' => $selected, 'user' => $user, 'kind' => $kind,
                'result' => array('accepted' => 0, 'failed' => 0, 'skipped' => count($rows) - count($selected)));
            if (! add_option('gsc_convida_send_batch', $job, '', false)) {
                $notice = 'batch_running';
            } elseif (! wp_schedule_single_event(time(), 'gsc_convida_process_batch', array($batch_id))) {
                delete_option('gsc_convida_send_batch');
                $notice = 'unavailable';
            } else {
                $notice = 'batch_queued';
            }
        }
    }
    set_transient('gsc_convida_dispatch_' . ($site ? 'site_' : '') . $user, $notice, MINUTE_IN_SECONDS);
    if ($notice === 'batch_queued') {
        spawn_cron();
    }
    wp_safe_redirect(admin_url('edit.php?post_type=gsc_lead&page=' . ($site ? 'gsc-convida-sites' : 'gsc-convida-invites')));
    exit;
});


function gsc_convida_delivery_notice($kind = 'invite') {
    $key = 'gsc_convida_dispatch_' . ($kind === 'site' ? 'site_' : '') . get_current_user_id();
    $result = get_transient($key);
    if (! $result) {
        return;
    }
    delete_transient($key);
    if (is_array($result)) {
        printf('<p class="notice notice-info">%d aceito(s) pelo transporte, %d falha(s), %d sem envio nesta rodada.</p>',
            $result['accepted'], $result['failed'], $result['skipped']);
        return;
    }
    $messages = array(
        'batch_queued' => 'Lote confirmado e encaminhado para processamento.',
        'batch_running' => 'Já existe um lote em processamento. Aguarde a conclusão.',
        'smtp_accepted' => 'O servidor SMTP aceitou o convite.',
        'transport_accepted' => 'O transporte aceitou o convite.',
        'failed' => 'O transporte retornou falha. Confira o registro antes de tentar novamente.',
        'skipped' => 'Já existe um registro para este convite. Nenhum novo envio foi iniciado.',
        'unavailable' => 'O envio ou os links obrigatórios estão indisponíveis.',
        'ineligible' => 'O contato não atende às condições de envio.',
    );
    echo '<p class="notice notice-info">' . esc_html($messages[$result] ?? $messages['unavailable']) . '</p>';
}


add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=gsc_lead', 'Revisão de convites', 'Revisar textos', 'manage_options',
        'gsc-convida-review', 'gsc_convida_review_page');
}, 12);

function gsc_convida_review_digest($id) {
    return hash('sha256', get_post_meta($id, '_gsc_convida_draft_subject', true) . "\n"
        . get_post_meta($id, '_gsc_convida_draft_body', true) . "\n"
        . get_post_meta($id, '_gsc_convida_email', true));
}

function gsc_convida_review_page() {
    if (! current_user_can('manage_options')) {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    $base = admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-review');
    $key = 'gsc_convida_review_notice_' . get_current_user_id();
    $notice = get_transient($key);
    if ($notice) {
        delete_transient($key);
    }
    $page = max(1, absint($_GET['review_page'] ?? 1));
    $query = new WP_Query(array('post_type' => 'gsc_lead', 'post_status' => 'private',
        'posts_per_page' => 20, 'paged' => $page, 'meta_query' => array(
            'relation' => 'AND',
            gsc_convida_preview_meta_query(),
            array('relation' => 'OR',
                array('key' => '_gsc_convida_text_approved_at', 'compare' => 'NOT EXISTS'),
                array('key' => '_gsc_convida_email_status', 'compare' => 'NOT EXISTS'),
                array('key' => '_gsc_convida_email_status', 'value' => 'confirmed', 'compare' => '!=')),
        )));
    echo '<div class="wrap"><h1>Revisar textos e e-mails</h1>';
    if ($notice) {
        printf('<p class="notice notice-info">%d ficha(s) com revisão aprovada. %d seleção(ões) sem alteração.</p>', $notice[0], $notice[1]);
    }
    echo '<p>Marque as fichas já conferidas. Aprovar a revisão salva o texto como aprovado e registra que você confirmou o e-mail do negócio.</p>';
    if (! $query->posts) {
        echo '<p>Nenhum texto ou e-mail aguardando revisão nesta página.</p></div>';
        return;
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="gsc_convida_approve_selected">';
    wp_nonce_field('gsc_convida_approve_selected');
    echo '<p><label><input type="checkbox" id="gsc-convida-select-all"> Selecionar todos nesta página</label></p>';
    echo '<p><button class="button button-primary" type="submit">Aprovar revisão dos selecionados</button></p>';
    foreach ($query->posts as $post) {
        $id = $post->ID;
        $subject = get_post_meta($id, '_gsc_convida_draft_subject', true);
        $body = get_post_meta($id, '_gsc_convida_draft_body', true);
        $note = get_post_meta($id, '_gsc_convida_contact_review', true);
        printf('<section style="background:#fff;border:1px solid #ccd0d4;margin:12px 0;padding:14px"><label><input type="checkbox" name="gsc_texts[%d]" value="%s"> <strong>%s</strong></label>',
            $id, esc_attr(gsc_convida_review_digest($id)), esc_html($post->post_title));
        printf('<p>%s · <a href="%s">Editar ficha</a></p>', esc_html($subject), esc_url(get_edit_post_link($id, 'raw')));
        $email = get_post_meta($id, '_gsc_convida_email', true);
        $confirmed = get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed';
        $status = gsc_convida_email_blocked($email) ? 'Descadastrado' : ($confirmed ? 'Confirmado' : 'Pendente');
        $text_status = get_post_meta($id, '_gsc_convida_text_approved_at', true) ? 'Aprovado' : 'Em revisão';
        printf('<p><strong>E-mail:</strong> %s · %s <br><strong>Texto:</strong> %s</p>', esc_html($email), esc_html($status), esc_html($text_status));
        $origin = get_post_meta($id, '_gsc_convida_origin', true) ?: 'CNPJá';
        echo '<p><strong>Origem do endereço:</strong> ' . esc_html($origin) . '</p>';
        if (is_array($note) && ! empty($note['summary'])) {
            echo '<p>' . esc_html($note['summary']) . '</p>';
            foreach (($note['sources'] ?? array()) as $source) {
                echo '<p><a href="' . esc_url($source[1]) . '" target="_blank" rel="noopener noreferrer">' . esc_html($source[0]) . '</a></p>';
            }
        }
        echo '<details><summary>Ver prévia HTML</summary><iframe loading="lazy" title="' . esc_attr($subject)
            . '" sandbox="allow-popups allow-popups-to-escape-sandbox" style="display:block;width:100%;height:650px;border:0;max-width:720px" srcdoc="'
            . esc_attr(gsc_convida_invite_preview($body)) . '"></iframe></details></section>';
    }
    echo '<p><button class="button button-primary" type="submit">Aprovar revisão dos selecionados</button></p></form>';
    ?>
    <script>
    (() => {
        const all = document.getElementById('gsc-convida-select-all');
        if (!all) return;
        const form = all.form;
        const boxes = [...form.querySelectorAll('input[type="checkbox"][name^="gsc_texts["]')];
        const buttons = [...form.querySelectorAll('button[type="submit"]')];
        const refresh = () => {
            const count = boxes.filter(box => box.checked).length;
            all.checked = count > 0 && count === boxes.length;
            all.indeterminate = count > 0 && count < boxes.length;
            buttons.forEach(button => { button.disabled = count === 0; });
        };
        all.addEventListener('change', () => {
            boxes.forEach(box => { box.checked = all.checked; });
            refresh();
        });
        boxes.forEach(box => box.addEventListener('change', refresh));
        refresh();
    })();
    </script>
    <?php
    if ($query->max_num_pages > 1) {
        echo wp_kses_post(paginate_links(array('base' => add_query_arg('review_page', '%#%', $base),
            'format' => '', 'current' => $page, 'total' => $query->max_num_pages)));
    }
    echo '</div>';
}

add_action('admin_post_gsc_convida_approve_selected', function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    check_admin_referer('gsc_convida_approve_selected');
    $rows = isset($_POST['gsc_texts']) && is_array($_POST['gsc_texts']) ? array_slice($_POST['gsc_texts'], 0, 20, true) : array();
    $updated = 0;
    foreach ($rows as $id => $digest) {
        $id = absint($id);
        if (! is_string($digest) || get_post_type($id) !== 'gsc_lead' || get_post_status($id) !== 'private'
            || ! get_post_meta($id, '_gsc_convida_draft_subject', true) || ! get_post_meta($id, '_gsc_convida_draft_body', true)
            || ! hash_equals(gsc_convida_review_digest($id), $digest)) {
            continue;
        }
        $email = get_post_meta($id, '_gsc_convida_email', true);
        if (! is_email($email) || gsc_convida_email_blocked($email)) {
            continue;
        }
        $confirmed = get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed';
        $approved = (bool) get_post_meta($id, '_gsc_convida_text_approved_at', true);
        if ($confirmed && $approved) {
            continue;
        }
        if (! $confirmed) {
            update_post_meta($id, '_gsc_convida_email_status', 'confirmed');
        }
        if (! $approved && get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed') {
            add_post_meta($id, '_gsc_convida_text_approved_at', time(), true);
        }
        if (get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed'
            && get_post_meta($id, '_gsc_convida_text_approved_at', true)) {
            ++$updated;
        }
    }
    set_transient('gsc_convida_review_notice_' . get_current_user_id(), array($updated, count($rows) - $updated), MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-review'));
    exit;
});


function gsc_convida_can_release($id) {
    if (get_post_type($id) !== 'gsc_lead' || get_post_status($id) !== 'private') {
        return false;
    }
    $state = gsc_convida_workflow($id);
    $email = get_post_meta($id, '_gsc_convida_email', true);
    return in_array($state['stage'], array('review', 'ready'), true)
        && ! $state['sent_at'] && ! $state['reminded_at'] && empty($state['replied_at']) && empty($state['auto_reply_at']) && ! gsc_convida_delivery_allowed($id)
        && is_email($email) && ! gsc_convida_email_blocked($email)
        && get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed'
        && get_post_meta($id, '_gsc_convida_text_approved_at', true)
        && trim(get_post_meta($id, '_gsc_convida_draft_subject', true)) !== ''
        && trim(get_post_meta($id, '_gsc_convida_draft_body', true)) !== '';
}

function gsc_convida_release_panel($contacts) {
    $candidates = array_values(array_filter($contacts, static function ($post) {
        return gsc_convida_can_release($post->ID);
    }));
    $notice_key = 'gsc_convida_release_' . get_current_user_id();
    $notice = get_transient($notice_key);
    if (is_array($notice)) {
        delete_transient($notice_key);
        printf('<p class="notice notice-info">%d ficha(s) liberada(s). %d seleção(ões) sem alteração.</p>', $notice[0], $notice[1]);
    }
    echo '<h2>Liberar convites em lote</h2>';
    if (! $candidates) {
        echo '<p>Nenhum convite revisado aguarda liberação.</p>';
        return;
    }
    $page = max(1, absint($_GET['release_page'] ?? 1));
    $pages = (int) ceil(count($candidates) / 20);
    $page = min($page, $pages);
    echo '<p>Selecione os contatos elegíveis. Liberar coloca a ficha na fila de envio individual.</p>';
    echo '<form id="gsc-convida-release-form" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    echo '<input type="hidden" name="action" value="gsc_convida_release_selected">';
    wp_nonce_field('gsc_convida_release_selected');
    echo '<p><label><input type="checkbox" id="gsc-convida-release-all"> Selecionar todos nesta página</label></p>';
    echo '<table class="widefat striped"><thead><tr><th>Contato</th><th>E-mail confirmado</th></tr></thead><tbody>';
    foreach (array_slice($candidates, ($page - 1) * 20, 20) as $post) {
        $id = $post->ID;
        printf('<tr><td><label><input type="checkbox" name="gsc_release[%d]" value="%s"> %s</label> · <a href="%s">Ver ficha</a></td><td>%s</td></tr>',
            $id, esc_attr(gsc_convida_review_digest($id)), esc_html($post->post_title),
            esc_url(get_edit_post_link($id, 'raw')), esc_html(get_post_meta($id, '_gsc_convida_email', true)));
    }
    echo '</tbody></table><p><button type="submit" class="button button-primary">Liberar selecionados para envio individual</button></p></form>';
    if ($pages > 1) {
        $base = admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-invites');
        echo wp_kses_post(paginate_links(array('base' => add_query_arg('release_page', '%#%', $base),
            'format' => '', 'current' => $page, 'total' => $pages)));
    }
    ?>
    <script>
    (() => {
        const all = document.getElementById('gsc-convida-release-all');
        const boxes = [...all.form.querySelectorAll('input[name^="gsc_release["]')];
        const button = all.form.querySelector('button[type="submit"]');
        const refresh = () => {
            const checked = boxes.filter(box => box.checked).length;
            all.checked = checked === boxes.length;
            all.indeterminate = checked > 0 && checked < boxes.length;
            button.disabled = checked === 0;
        };
        all.addEventListener('change', () => {
            boxes.forEach(box => { box.checked = all.checked; });
            refresh();
        });
        boxes.forEach(box => box.addEventListener('change', refresh));
        refresh();
    })();
    </script>
    <?php
}

add_action('admin_post_gsc_convida_release_selected', function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    check_admin_referer('gsc_convida_release_selected');
    $rows = isset($_POST['gsc_release']) && is_array($_POST['gsc_release'])
        ? array_slice($_POST['gsc_release'], 0, 20, true) : array();
    $released = 0;
    foreach ($rows as $id => $digest) {
        $id = absint($id);
        if (! is_string($digest) || ! hash_equals(gsc_convida_review_digest($id), $digest)
            || ! gsc_convida_can_release($id)) {
            continue;
        }
        $state = gsc_convida_workflow($id);
        $state['eligible'] = true;
        $state['stage'] = 'ready';
        if (update_post_meta($id, '_gsc_convida_workflow', $state)) {
            ++$released;
        }
    }
    set_transient('gsc_convida_release_' . get_current_user_id(), array($released, count($rows) - $released), MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-invites'));
    exit;
});


function gsc_convida_dispatch_rows($page = 1) {
    global $wpdb;
    if (! function_exists('gsc_mail_table')) {
        return array();
    }
    return $wpdb->get_results($wpdb->prepare(
        'SELECT contact_id, email_hash, created_at, updated_at, status FROM %i WHERE kind = %s ORDER BY id DESC LIMIT 51 OFFSET %d',
        gsc_mail_table('mail_log'), 'convida', (max(1, $page) - 1) * 50
    ));
}

function gsc_convida_contact_outcome($log) {
    $id = (int) $log->contact_id;
    $post = get_post($id);
    $contact = $post && $post->post_type === 'gsc_lead';
    $email = $contact ? get_post_meta($id, '_gsc_convida_email', true) : '';
    $matches = is_email($email) && hash_equals($log->email_hash, hash_hmac('sha256', strtolower($email), wp_salt('auth')));
    $state = $contact ? gsc_convida_workflow($id) : array('stage' => '', 'replied_at' => 0);
    $reply = ! empty($state['replied_at']) || $state['stage'] === 'replied';
    $registration = '';
    if ($state['stage'] === 'published') {
        $registration = 'Perfil publicado · registro da equipe';
    } elseif ($state['stage'] === 'started') {
        $registration = 'Cadastro iniciado · registro da equipe';
    }
    if ($matches && in_array($log->status, array('smtp_accepted', 'transport_accepted'), true)) {
        $account = get_user_by('email', $email);
        if ($account && strtotime($account->user_registered . ' UTC') >= (int) $log->created_at) {
            $registration = 'Conta criada após o convite · mesmo e-mail';
            if (defined('GSC_BUSINESS') && get_posts(array('post_type' => GSC_BUSINESS, 'post_status' => 'publish',
                'author' => $account->ID, 'numberposts' => 1, 'fields' => 'ids'))) {
                $registration = 'Perfil publicado · conta com o mesmo e-mail';
            }
        }
    }
    return array(
        'id' => $contact ? $id : 0, 'name' => $contact ? $post->post_title : 'Ficha indisponível',
        'email' => $matches ? $email : 'Endereço original indisponível',
        'reply' => $reply || ! empty($state['auto_reply_at']), 'auto_reply_at' => $state['auto_reply_at'] ?? 0, 'registration' => $registration,
        'blocked' => $matches && gsc_convida_email_blocked($email),
    );
}

function gsc_convida_render_dispatch_report() {
    $page = max(1, absint($_GET['dispatch_page'] ?? 1));
    $rows = gsc_convida_dispatch_rows($page);
    $internal = get_option('gsc_convida_internal_reply_test');
    if (is_array($internal) && ! empty($internal['received_at'])) {
        echo '<h2>Validação interna de respostas</h2>';
        printf('<p>Resposta ao teste interno identificada em %s. Esta verificação fica fora das métricas dos convites comerciais.</p>',
            esc_html(wp_date('d/m/Y H:i', (int) $internal['received_at'])));
    }
    echo '<h2>Histórico de convites por contato</h2>';
    echo '<p>A leitura da caixa identifica respostas pelo mesmo endereço e assunto do convite. Respostas por outro endereço podem ser registradas na ficha. O cadastro é associado pelo mesmo e-mail ou pelo registro da equipe.</p>';
    $sync = get_option('gsc_convida_reply_sync_status');
    if (is_array($sync)) {
        $labels = array('ok' => 'concluída', 'partial' => 'parcial', 'unavailable' => 'caixa indisponível');
        printf('<p>Última consulta à caixa: %s · %s · %d endereço(s) verificado(s).</p>', esc_html(wp_date('d/m/Y H:i', $sync['at'])),
            esc_html($labels[$sync['status']] ?? 'sem resultado'), $sync['checked']);
    }
    echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="gsc_convida_reply_sync">';
    wp_nonce_field('gsc_convida_reply_sync');
    echo '<p><button type="submit" class="button">Atualizar respostas agora</button></p></form>';
    if (! $rows) {
        echo '<p>Nenhum envio registrado nesta página.</p>';
        return;
    }
    $states = array('smtp_accepted' => 'Aceito pelo SMTP', 'transport_accepted' => 'Aceito pelo transporte',
        'failed' => 'Falha no envio', 'processing' => 'Processamento sem resultado');
    echo '<table class="widefat striped"><thead><tr><th>Contato</th><th>Destinatário</th><th>Data e hora</th><th>Envio</th><th>Resposta</th><th>Cadastro</th></tr></thead><tbody>';
    foreach (array_slice($rows, 0, 50) as $log) {
        $outcome = gsc_convida_contact_outcome($log);
        $link = $outcome['id'] ? get_edit_post_link($outcome['id'], 'raw') : '';
        $name = esc_html($outcome['name']);
        if ($link) {
            $name = '<a href="' . esc_url($link) . '">' . $name . '</a>';
        }
        printf('<tr><td>%s</td><td>%s%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',
            $name, esc_html($outcome['email']), $outcome['blocked'] ? ' · Descadastrado' : '',
            esc_html(wp_date('d/m/Y H:i', (int) $log->updated_at)),
            esc_html($states[$log->status] ?? 'Sem resultado'),
            esc_html($outcome['auto_reply_at'] ? 'Resposta identificada em ' . wp_date('d/m/Y H:i', $outcome['auto_reply_at']) : ($outcome['reply'] ? 'Resposta registrada pela equipe' : 'Sem resposta registrada')),
            esc_html($outcome['registration'] ?: 'Sem cadastro identificado'));
    }
    echo '</tbody></table>';
    $base = admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-reports');
    if ($page > 1) {
        echo '<p><a href="' . esc_url(add_query_arg('dispatch_page', $page - 1, $base)) . '">Página anterior</a></p>';
    }
    if (count($rows) > 50) {
        echo '<p><a href="' . esc_url(add_query_arg('dispatch_page', $page + 1, $base)) . '">Próxima página</a></p>';
    }
}


/** Read only message headers from the Guide inbox, using the same TLS host as SMTP. */
function gsc_convida_imap_quote($value) {
    if (strpbrk($value, "\r\n\0") !== false) {
        throw new RuntimeException('invalid_imap_value');
    }
    return '"' . addcslashes($value, "\\\"") . '"';
}

function gsc_convida_imap_command($socket, $command) {
    static $next_tag = 0;
    $tag = 'G' . ++$next_tag;
    $request = $tag . ' ' . $command . "\r\n";
    if (fwrite($socket, $request) !== strlen($request)) {
        throw new RuntimeException('imap_write');
    }
    $lines = array();
    $literals = array();
    for ($count = 0; $count < 150; ++$count) {
        $line = fgets($socket, 65536);
        if ($line === false) {
            throw new RuntimeException('imap_read');
        }
        if (str_starts_with($line, $tag . ' ')) {
            if (! str_starts_with($line, $tag . ' OK ')) {
                throw new RuntimeException('imap_rejected');
            }
            return array($lines, $literals);
        }
        $lines[] = $line;
        if (preg_match('/\{([0-9]+)\}\r?\n$/D', $line, $match)) {
            $remaining = (int) $match[1];
            if ($remaining > 65536) {
                throw new RuntimeException('imap_header_too_large');
            }
            $literal = '';
            while ($remaining > 0) {
                $chunk = fread($socket, $remaining);
                if ($chunk === false || $chunk === '') {
                    throw new RuntimeException('imap_literal');
                }
                $literal .= $chunk;
                $remaining -= strlen($chunk);
            }
            $literals[] = $literal;
        }
    }
    throw new RuntimeException('imap_response_limit');
}

function gsc_convida_reply_headers($raw) {
    $fields = array();
    $unfolded = preg_replace('/\r?\n[ \t]+/', ' ', $raw);
    foreach (preg_split('/\r?\n/', $unfolded) as $line) {
        if (preg_match('/^([a-z-]+):\s*(.*)$/i', $line, $entry)) {
            $fields[strtolower($entry[1])] = trim($entry[2]);
        }
    }
    return $fields;
}

function gsc_convida_reply_matches($header, $email, $subject) {
    $auto = strtolower($header['auto-submitted'] ?? 'no');
    $precedence = strtolower($header['precedence'] ?? '');
    if ($auto !== 'no' || in_array($precedence, array('bulk', 'junk', 'list', 'auto_reply'), true)
        || ! empty($header['x-autoreply']) || ! empty($header['x-autorespond'])) {
        return false;
    }
    $from = trim($header['from'] ?? '');
    if (preg_match('/<([^<>]+)>\s*$/', $from, $match)) {
        $from = $match[1];
    }
    if (strtolower($from) !== strtolower($email)) {
        return false;
    }
    $incoming = $header['subject'] ?? '';
    if (function_exists('iconv_mime_decode')) {
        $incoming = iconv_mime_decode($incoming, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $incoming;
    }
    $normalized = preg_replace('/^(?:(?:re|res|aw)\s*:\s*)+/iu', '', trim($incoming), -1, $prefixes);
    return ($prefixes || ! empty($header['in-reply-to'])) && trim($normalized) === trim($subject);
}

function gsc_convida_sync_replies() {
    $lock = 'gsc_convida_reply_sync_lock';
    $expiry = (int) get_option($lock);
    if ($expiry && $expiry < time()) {
        delete_option($lock);
    }
    if (! add_option($lock, time() + MINUTE_IN_SECONDS, '', false)) {
        return;
    }
    $matched = 0;
    $checked = 0;
    $status = 'ok';
    $socket = null;
    try {
        $host = gsc_integration('GSC_SMTP_HOST');
        $user = gsc_integration('GSC_SMTP_USER');
        $from = gsc_integration('GSC_SMTP_FROM');
        if ($host !== 'mail.guiadesaocarlos.com.br' || strtolower($from) !== 'contato@guiadesaocarlos.com.br'
            || strtolower($user) !== strtolower($from) || ! defined('GSC_SMTP_PASSWORD') || ! GSC_SMTP_PASSWORD) {
            throw new RuntimeException('mailbox_unavailable');
        }
        $contacts = array();
        foreach (gsc_convida_dispatch_rows() as $log) {
            if (! in_array($log->status, array('smtp_accepted', 'transport_accepted'), true)
                || (int) $log->created_at < time() - 90 * DAY_IN_SECONDS) {
                continue;
            }
            $outcome = gsc_convida_contact_outcome($log);
            $id = $outcome['id'];
            if (! $id || ! is_email($outcome['email']) || $outcome['reply']) {
                continue;
            }
            $email = strtolower($outcome['email']);
            $contacts[$email][] = array($id, (int) $log->created_at, get_post_meta($id, '_gsc_convida_draft_subject', true));
        }
        if (! $contacts) {
            return;
        }
        $socket = @stream_socket_client('tls://' . $host . ':993', $errno, $error, 4);
        if (! is_resource($socket)) {
            throw new RuntimeException('imap_connect');
        }
        stream_set_timeout($socket, 3);
        if (! str_starts_with((string) fgets($socket, 8192), '* OK')) {
            throw new RuntimeException('imap_greeting');
        }
        gsc_convida_imap_command($socket, 'LOGIN ' . gsc_convida_imap_quote($user) . ' ' . gsc_convida_imap_quote(GSC_SMTP_PASSWORD));
        gsc_convida_imap_command($socket, 'EXAMINE INBOX');
        $started = microtime(true);
        foreach ($contacts as $email => $leads) {
            if (microtime(true) - $started > 15) {
                $status = 'partial';
                break;
            }
            ++$checked;
            $since = min(array_column($leads, 1)) - DAY_IN_SECONDS;
            list($lines) = gsc_convida_imap_command($socket,
                'UID SEARCH SINCE ' . gmdate('d-M-Y', $since) . ' HEADER FROM ' . gsc_convida_imap_quote($email));
            $uids = array();
            foreach ($lines as $line) {
                if (preg_match('/^\* SEARCH(?:\s+([0-9 ]+))?\s*$/D', trim($line), $hits) && ! empty($hits[1])) {
                    $uids = preg_split('/ +/', trim($hits[1]));
                }
            }
            foreach (array_slice($uids, -20) as $uid) {
                list($details, $headers) = gsc_convida_imap_command($socket, 'UID FETCH ' . (int) $uid
                    . ' (INTERNALDATE BODY.PEEK[HEADER.FIELDS (FROM SUBJECT IN-REPLY-TO AUTO-SUBMITTED PRECEDENCE X-AUTOREPLY X-AUTORESPOND)])');
                if (! $headers || ! preg_match('/INTERNALDATE "([^"]+)"/i', implode('', $details), $date)) {
                    continue;
                }
                $received = strtotime($date[1]);
                $fields = gsc_convida_reply_headers($headers[0]);
                $matching = array_filter($leads, static function ($lead) use ($received, $fields, $email) {
                    return $received >= $lead[1] && gsc_convida_reply_matches($fields, $email, $lead[2]);
                });
                if (count($matching) === 1) {
                    $id = reset($matching)[0];
                    if (add_post_meta($id, '_gsc_convida_auto_reply_at', $received, true)) {
                        ++$matched;
                    }
                }
            }
        }
    } catch (Throwable $error) {
        $status = 'unavailable';
    } finally {
        if (is_resource($socket)) {
            fclose($socket);
        }
        delete_option($lock);
        update_option('gsc_convida_reply_sync_status', array(
            'status' => $status, 'checked' => $checked, 'matched' => $matched, 'at' => time(),
        ), false);
    }
}
add_action('gsc_convida_reply_sync', 'gsc_convida_sync_replies');
register_activation_hook(__FILE__, function () {
    if (function_exists('gsc_integration') && gsc_integration('GSC_SMTP_HOST') === 'mail.guiadesaocarlos.com.br'
        && ! wp_next_scheduled('gsc_convida_reply_sync')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'gsc_convida_reply_sync');
    }
});
register_deactivation_hook(__FILE__, function () {
    wp_clear_scheduled_hook('gsc_convida_reply_sync');
});

add_action('admin_post_gsc_convida_reply_sync', function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    check_admin_referer('gsc_convida_reply_sync');
    gsc_convida_sync_replies();
    wp_safe_redirect(admin_url('edit.php?post_type=gsc_lead&page=gsc-convida-reports'));
    exit;
});

require_once __DIR__ . '/insights.php';
