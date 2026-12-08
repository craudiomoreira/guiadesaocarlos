<?php
defined('ABSPATH') || exit;

add_action('admin_menu', static function () {
    $parent = 'gsc-convida-overview';
    add_menu_page('Guia Convida', 'Guia Convida', 'manage_options', $parent, 'gsc_convida_overview', 'dashicons-megaphone');
    add_submenu_page($parent, 'Visão geral', 'Visão geral', 'manage_options', $parent, 'gsc_convida_overview');
}, 5);

add_action('admin_menu', static function () {
    $parent = 'gsc-convida-overview';
    add_submenu_page($parent, 'Ofertas de site', 'Ofertas de site', 'manage_options', 'gsc-convida-sites', 'gsc_convida_site_offers');
    add_submenu_page($parent, 'Relatório de ofertas', 'Relatório de ofertas', 'manage_options',
        'gsc-convida-site-report', 'gsc_convida_offer_report');
}, 11);

add_action('admin_init', static function () {
    global $pagenow;
    if ($pagenow !== 'edit.php' || ($_GET['post_type'] ?? '') !== 'gsc_lead'
        || ! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        return;
    }
    if (in_array($_GET['page'] ?? '', array('gsc-convida-overview', 'gsc-convida-sites',
        'gsc-convida-site-report', 'gsc-convida-reports', 'gsc-convida-invites',
        'gsc-convida-import', 'gsc-convida-review'), true)) {
        $query = wp_unslash($_GET);
        unset($query['post_type']);
        wp_safe_redirect(admin_url('admin.php?' . http_build_query($query)));
        exit;
    }
});

function gsc_convida_insights_url($page) {
    return admin_url('admin.php?page=' . $page);
}

function gsc_convida_site_review($id) {
    $value = get_post_meta($id, '_gsc_convida_site_review', true);
    return is_array($value) ? $value : array('status' => 'unchecked', 'url' => '', 'date' => 0);
}

function gsc_convida_site_offer($id) {
    $value = get_post_meta($id, '_gsc_convida_site_offer', true);
    return is_array($value) ? $value : array();
}

function gsc_convida_offer_states() {
    return array('draft' => 'Rascunho pronto', 'approved' => 'Oferta aprovada', 'sent' => 'Oferta enviada',
        'failed' => 'Falha no envio', 'proposal' => 'Proposta solicitada', 'contracted' => 'Contratado', 'closed' => 'Encerrado');
}

function gsc_convida_offer_type($type) {
    return $type === 'catalog' ? 'Catálogo com orçamento' : 'Site institucional';
}

function gsc_convida_insights_styles() {
    ?>
    <style>
    .gsc-insights{--ink:#27213a;--muted:#5d556e;--brand:#633eaa;--line:#e6dfef;max-width:1220px;color:var(--ink)}
    .gsc-insights__hero{padding:26px 30px;margin:16px 0;background:#38205f;color:#fff;border-radius:16px;display:flex;gap:16px;align-items:center;justify-content:space-between;flex-wrap:wrap}
    .gsc-insights__hero h1{margin:0;padding:0;color:#fff;font-size:30px;font-weight:700}.gsc-insights__hero p{margin:6px 0 0;color:#eee7fb}
    .gsc-insights__hero > div,.gsc-insights__hero nav{min-width:0}.gsc-insights__hero a{color:#fff;border:1px solid #a591cd;border-radius:8px;text-decoration:none;padding:8px 12px;display:inline-block;margin:4px}
    .gsc-insights a:focus-visible{outline:3px solid #9475e0;outline-offset:3px}
    .gsc-insights__cards,.gsc-insights__grid{display:grid;gap:14px;margin:14px 0}.gsc-insights__cards{grid-template-columns:repeat(auto-fit,minmax(145px,1fr))}.gsc-insights__grid{grid-template-columns:repeat(2,minmax(0,1fr))}
    .gsc-insights__card,.gsc-insights__box{padding:17px 20px;background:#fff;border:1px solid var(--line);border-radius:12px;min-width:0}.gsc-insights__card span{display:block;color:var(--muted)}.gsc-insights__card strong{display:block;font-size:29px;line-height:1.35}
    .gsc-insights__box h2{margin:0 0 12px;font-size:18px;color:var(--ink)}.gsc-insights__box p{color:var(--muted)}
    .gsc-insights__bar{display:grid;grid-template-columns:minmax(85px,1fr) 2fr 33px;align-items:center;gap:9px;margin:12px 0}.gsc-insights__track{height:10px;background:#f0ebf8;border-radius:10px;overflow:hidden}.gsc-insights__track i{display:block;height:100%;background:var(--brand);border-radius:10px}.gsc-insights__bar strong{text-align:right}
    .gsc-insights__days{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:8px;text-align:center}.gsc-insights__day{display:grid;grid-template-rows:auto 112px auto;gap:6px;align-items:end;font-size:12px}.gsc-insights__day i{align-self:end;display:block;margin:0 auto;background:var(--brand);width:min(24px,70%);border-radius:5px 5px 0 0}
    .gsc-insights__rows{overflow:auto}.gsc-insights__rows table{min-width:620px}.gsc-insights__rows td,.gsc-insights__rows th{padding:10px}.gsc-insights__empty{color:var(--muted)}
    @media(max-width:850px){.gsc-insights__grid{grid-template-columns:minmax(0,1fr)}}
    @media(max-width:600px){.gsc-insights__hero{padding:18px}.gsc-insights__box{padding:14px}.gsc-insights__days{gap:4px}}
    </style>
    <?php
}

function gsc_convida_insights_header($title, $description, $links) {
    gsc_convida_insights_styles();
    echo '<div class="wrap gsc-insights"><header class="gsc-insights__hero"><div><h1>' . esc_html($title) . '</h1><p>' . esc_html($description) . '</p></div><nav aria-label="Guia Convida">';
    foreach ($links as $slug => $label) {
        echo '<a href="' . esc_url(gsc_convida_insights_url($slug)) . '">' . esc_html($label) . '</a>';
    }
    echo '</nav></header>';
}

function gsc_convida_chart_bar($label, $count, $max) {
    $width = min(100, (int) round(100 * $count / max(1, $max)));
    printf('<div class="gsc-insights__bar"><span>%s</span><span class="gsc-insights__track" aria-hidden="true"><i style="width:%d%%"></i></span><strong>%d</strong></div>',
        esc_html($label), $width, $count);
}

function gsc_convida_overview() {
    if (! current_user_can('manage_options')) {
        wp_die('Acesso restrito.');
    }
    $contacts = get_posts(array('post_type' => 'gsc_lead', 'post_status' => 'private', 'numberposts' => -1));
    $totals = array('confirmed' => 0, 'accepted' => 0, 'replies' => 0, 'registrations' => 0,
        'published' => 0, 'found' => 0, 'not_found' => 0, 'unchecked' => 0,
        'draft' => 0, 'approved' => 0, 'sent' => 0, 'failed' => 0, 'proposal' => 0, 'contracted' => 0, 'closed' => 0);
    foreach ($contacts as $post) {
        $totals['confirmed'] += (int) (get_post_meta($post->ID, '_gsc_convida_email_status', true) === 'confirmed');
        $review = gsc_convida_site_review($post->ID);
        $key = $review['status'];
        if (in_array($key, array('found', 'not_found', 'unchecked'), true)) {
            ++$totals[$key];
        }
        $offer = gsc_convida_site_offer($post->ID);
        if (isset($offer['state']) && isset(gsc_convida_offer_states()[$offer['state']])) {
            ++$totals[$offer['state']];
        }
    }
    $today = new DateTimeImmutable('today', wp_timezone());
    $days = array();
    for ($offset = 6; $offset >= 0; --$offset) {
        $days[$today->modify('-' . $offset . ' days')->format('Y-m-d')] = 0;
    }
    $seen = array();
    for ($page = 1; ; ++$page) {
        $batch = gsc_convida_dispatch_rows($page);
        foreach (array_slice($batch, 0, 50) as $log) {
            if (! in_array($log->status, array('smtp_accepted', 'transport_accepted'), true)) {
                continue;
            }
            ++$totals['accepted'];
            $day = wp_date('Y-m-d', (int) $log->updated_at);
            if (isset($days[$day])) {
                ++$days[$day];
            }
            if (isset($seen[$log->contact_id])) {
                continue;
            }
            $seen[$log->contact_id] = true;
            $outcome = gsc_convida_contact_outcome($log);
            $totals['replies'] += (int) $outcome['reply'];
            $totals['registrations'] += (int) ($outcome['registration'] !== '');
            $totals['published'] += (int) str_starts_with($outcome['registration'], 'Perfil publicado');
        }
        if (count($batch) < 51) {
            break;
        }
    }
    gsc_convida_insights_header('Guia Convida · Visão geral', 'Acompanhe os convites, os cadastros e as propostas de site.',
        array('gsc-convida-invites'=>'Convites','gsc-convida-reports'=>'Relatório por contato','gsc-convida-sites'=>'Ofertas de site'));
    echo '<div class="gsc-insights__cards">';
    foreach (array('Contatos' => count($contacts), 'E-mails confirmados' => $totals['confirmed'],
        'Convites aceitos' => $totals['accepted'], 'Respostas' => $totals['replies'],
        'Cadastros identificados' => $totals['registrations'], 'Propostas solicitadas' => $totals['proposal']) as $label => $number) {
        printf('<div class="gsc-insights__card"><span>%s</span><strong>%d</strong></div>', esc_html($label), $number);
    }
    echo '</div><div class="gsc-insights__grid"><section class="gsc-insights__box"><h2>Convites aceitos · 7 dias</h2><div class="gsc-insights__days">';
    $max = max(1, max($days));
    foreach ($days as $day => $count) {
        printf('<div class="gsc-insights__day"><strong>%d</strong><i aria-hidden="true" style="height:%dpx"></i><span>%s</span></div>',
            $count, (int) round(112 * $count / $max), esc_html(substr($day, 8, 2) . '/' . substr($day, 5, 2)));
    }
    echo '</div><p>O aceite registra o encaminhamento pelo servidor.</p></section>';
    echo '<section class="gsc-insights__box"><h2>Acompanhamento dos convites</h2>';
    foreach (array('Aceitos' => $totals['accepted'], 'Respostas' => $totals['replies'],
        'Cadastros' => $totals['registrations'], 'Perfis publicados' => $totals['published']) as $label => $count) {
        gsc_convida_chart_bar($label, $count, $totals['accepted']);
    }
    echo '</section><section class="gsc-insights__box"><h2>Presença online</h2>';
    foreach (array('Site localizado' => 'found', 'Site não localizado' => 'not_found', 'A verificar' => 'unchecked') as $label => $key) {
        gsc_convida_chart_bar($label, $totals[$key], count($contacts));
    }
    echo '</section><section class="gsc-insights__box"><h2>Ofertas de site</h2>';
    $offer_total = array_sum(array_intersect_key($totals, gsc_convida_offer_states()));
    foreach (gsc_convida_offer_states() as $key => $label) {
        gsc_convida_chart_bar($label, $totals[$key], $offer_total);
    }
    echo '</section></div></div>';
}

function gsc_convida_site_offers() {
    if (! current_user_can('manage_options')) {
        wp_die('Acesso restrito.');
    }
    $posts = get_posts(array('post_type' => 'gsc_lead', 'post_status' => 'private', 'numberposts' => -1,
        'meta_key' => '_gsc_convida_site_offer'));
    gsc_convida_insights_header('Ofertas de site', 'Rascunhos para os negócios em que ainda não localizamos um site próprio.',
        array('gsc-convida-overview'=>'Visão geral','gsc-convida-site-report'=>'Relatório de ofertas'));
    if (! $posts) {
        echo '<p class="gsc-insights__empty">Nenhuma oferta preparada.</p></div>';
        return;
    }
    gsc_convida_delivery_notice('site');
    $job = get_option('gsc_convida_send_batch');
    if (is_array($job) && ($job['kind'] ?? '') === 'site') {
        printf('<p><strong>Lote em processamento.</strong> %d oferta(s) na fila.</p>', count($job['rows']));
    }
    $states = gsc_convida_offer_states();
    $send_available = false;
    echo '<div class="gsc-insights__box gsc-insights__rows"><table class="widefat striped"><thead><tr><th>Seleção</th><th>Contato</th><th>Formato</th><th>Situação</th><th>Prévia</th></tr></thead><tbody>';
    foreach ($posts as $post) {
        $offer = gsc_convida_site_offer($post->ID);
        if (! $offer) {
            continue;
        }
        $site = gsc_convida_site_review($post->ID);
        $email = get_post_meta($post->ID, '_gsc_convida_email', true);
        $status = gsc_convida_email_blocked($email) ? 'Descadastrado'
            : ($site['status'] === 'found' ? 'Site localizado' : ($states[$offer['state']] ?? $states['draft']));
        $select = '';
        if (gsc_convida_offer_send_allowed($post->ID)) {
            $send_available = true;
            $select = sprintf('<input form="gsc-convida-send-selected" type="checkbox" name="gsc_dispatch[%d]" value="%s" aria-label="%s">',
                $post->ID, esc_attr(gsc_convida_offer_dispatch_digest($post->ID)), esc_attr('Selecionar oferta para ' . $post->post_title));
        }
        if (! empty($offer['sent_at'])) {
            $status .= ' · ' . wp_date('d/m/Y H:i', $offer['sent_at']);
        }
        printf('<tr><td>%s</td><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td><details><summary>%s</summary><p>%s</p></details></td></tr>',
            $select,
            esc_url(get_edit_post_link($post->ID, 'raw')), esc_html($post->post_title),
            esc_html(gsc_convida_offer_type($offer['type'])), esc_html($status), esc_html($offer['subject']),
            nl2br(esc_html($offer['body']), false));
    }
    echo '</tbody></table></div>';
    if ($send_available) {
        echo '<p>A confirmação final autoriza o envio das ofertas selecionadas.</p>';
        gsc_convida_batch_send_form('site');
    }
    echo '</div>';
}

add_action('add_meta_boxes_gsc_lead', static function () {
    add_meta_box('gsc_convida_website', 'Pesquisa de site e oferta', 'gsc_convida_site_box', 'gsc_lead');
});

function gsc_convida_site_box($post) {
    $site = gsc_convida_site_review($post->ID);
    $offer = gsc_convida_site_offer($post->ID);
    $status = array('found'=>'Site localizado','not_found'=>'Site não localizado','unchecked'=>'A verificar');
    wp_nonce_field('gsc_convida_site_' . $post->ID, 'gsc_convida_site_nonce');
    echo '<p><label>Pesquisa de site <select name="gsc_site_status">';
    foreach ($status as $key => $label) {
        printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($site['status'], $key, false), esc_html($label));
    }
    echo '</select></label></p>';
    echo '<p><label>Endereço do site <input type="url" class="large-text" name="gsc_site_url" value="' . esc_attr($site['url']) . '"></label></p>';
    if (! empty($site['date'])) {
        echo '<p>Pesquisa registrada em ' . esc_html(wp_date('d/m/Y', (int) $site['date'])) . '.</p>';
    }
    if (! empty($site['note'])) {
        echo '<p>' . esc_html($site['note']) . '</p>';
    }
    if ($site['status'] === 'not_found' || $offer) {
        echo '<p><label>Formato <select name="gsc_site_type">';
        foreach (array('institutional', 'catalog') as $type) {
            printf('<option value="%s"%s>%s</option>', esc_attr($type), selected($offer['type'] ?? 'institutional', $type, false), esc_html(gsc_convida_offer_type($type)));
        }
        echo '</select></label></p>';
        echo '<p><label>Assunto <input type="text" class="large-text" name="gsc_site_subject" value="' . esc_attr($offer['subject'] ?? '') . '"></label></p>';
        echo '<p><label>Texto <textarea class="large-text" rows="9" name="gsc_site_body">' . esc_textarea($offer['body'] ?? '') . '</textarea></label></p>';
        echo '<p><label>Situação da oferta <select name="gsc_site_offer_state">';
        foreach (gsc_convida_offer_states() as $key => $label) {
            printf('<option value="%s"%s>%s</option>', esc_attr($key), selected($offer['state'] ?? 'draft', $key, false), esc_html($label));
        }
        echo '</select></label></p><p>Salvar registra a revisão e o acompanhamento da oferta.</p>';
    }
}

add_action('save_post_gsc_lead', static function ($id) {
    $nonce = $_POST['gsc_convida_site_nonce'] ?? '';
    if (! current_user_can('manage_options') || wp_is_post_revision($id) || wp_is_post_autosave($id)
        || ! is_string($nonce) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'gsc_convida_site_' . $id)) {
        return;
    }
    $value = static function ($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    };
    $status = $value('gsc_site_status');
    $url = esc_url_raw($value('gsc_site_url'), array('http', 'https'));
    if (! in_array($status, array('found', 'not_found', 'unchecked'), true) || ($status === 'found' && ! $url)) {
        return;
    }
    $site = gsc_convida_site_review($id);
    if ($site['status'] !== $status || $site['url'] !== $url) {
        update_post_meta($id, '_gsc_convida_site_review', array('status' => $status, 'url' => $url, 'date' => time()));
    }
    $subject = sanitize_text_field($value('gsc_site_subject'));
    $body = sanitize_textarea_field($value('gsc_site_body'));
    $state = $value('gsc_site_offer_state');
    if ($subject !== '' && $body !== '' && isset(gsc_convida_offer_states()[$state])) {
        update_post_meta($id, '_gsc_convida_site_offer', wp_slash(array_replace(gsc_convida_site_offer($id), array('subject' => $subject, 'body' => $body,
            'type' => $value('gsc_site_type') === 'catalog' ? 'catalog' : 'institutional', 'state' => $state))));
    }
}, 25);


function gsc_convida_offer_dispatch_digest($id) {
    $offer = gsc_convida_site_offer($id);
    return hash('sha256', wp_json_encode(array(get_post_meta($id, '_gsc_convida_email', true),
        $offer['type'] ?? '', $offer['subject'] ?? '', $offer['body'] ?? '')));
}

function gsc_convida_offer_send_allowed($id) {
    if (get_post_type($id) !== 'gsc_lead' || get_post_status($id) !== 'private') {
        return false;
    }
    $offer = gsc_convida_site_offer($id);
    $site = gsc_convida_site_review($id);
    $state = gsc_convida_workflow($id);
    $email = get_post_meta($id, '_gsc_convida_email', true);
    return $site['status'] === 'not_found' && $state['eligible'] && $state['sent_at']
        && is_email($email) && get_post_meta($id, '_gsc_convida_email_status', true) === 'confirmed'
        && ! gsc_convida_email_blocked($email) && empty($offer['sent_at'])
        && in_array($offer['state'] ?? '', array('draft', 'approved'), true)
        && trim($offer['subject'] ?? '') !== '' && trim($offer['body'] ?? '') !== '';
}

function gsc_convida_send_site_offer($id) {
    if (! gsc_convida_offer_send_allowed($id)) {
        return 'ineligible';
    }
    $offer = gsc_convida_site_offer($id);
    $recipient = get_post_meta($id, '_gsc_convida_email', true);
    $optout = gsc_convida_optout_url($recipient);
    $privacy = gsc_convida_privacy_url();
    $html = gsc_convida_invite_preview($offer['body'], $optout, gsc_convida_offer_type($offer['type']));
    if (! function_exists('gsc_mail') || ! $privacy || ! str_contains($html, esc_url($optout))) {
        return 'unavailable';
    }
    if (! gsc_convida_offer_send_allowed($id)) {
        return 'ineligible';
    }
    $plain = $offer['body'] . "\n\nNão quero receber novos convites: " . $optout . "\nPolítica de privacidade: " . $privacy;
    $result = gsc_mail('convida_site', $recipient, $offer['subject'], $plain, 0, $id, 'guia-convida-site-' . $id, $html);
    if (in_array($result, array('smtp_accepted', 'transport_accepted', 'failed'), true)) {
        $current = gsc_convida_site_offer($id);
        $current['state'] = $result === 'failed' ? 'failed' : 'sent';
        $current['delivery'] = $result;
        if ($result !== 'failed') {
            $current['sent_at'] = time();
            $current['sent_subject'] = $offer['subject'];
        }
        update_post_meta($id, '_gsc_convida_site_offer', wp_slash($current));
    }
    return $result;
}


function gsc_convida_offer_outcome($log) {
    $id = (int) $log->contact_id;
    $post = get_post($id);
    $contact = $post && $post->post_type === 'gsc_lead';
    $email = $contact ? get_post_meta($id, '_gsc_convida_email', true) : '';
    $matches = is_email($email) && hash_equals($log->email_hash, hash_hmac('sha256', strtolower($email), wp_salt('auth')));
    $offer = $contact ? gsc_convida_site_offer($id) : array();
    return array(
        'id' => $contact ? $id : 0, 'name' => $contact ? $post->post_title : 'Ficha indisponível',
        'email' => $matches ? $email : '', 'subject' => $offer['sent_subject'] ?? $offer['subject'] ?? '',
        'reply_at' => $contact ? (int) get_post_meta($id, '_gsc_convida_offer_reply_at', true) : 0,
        'proposal_at' => (int) ($offer['proposal_at'] ?? 0), 'state' => $offer['state'] ?? '',
    );
}

function gsc_convida_reply_targets() {
    $contacts = array();
    $earliest = time() - 90 * DAY_IN_SECONDS;
    foreach (array('convida', 'convida_site') as $kind) {
        $site = $kind === 'convida_site';
        for ($page = 1; ; ++$page) {
            $rows = gsc_convida_dispatch_rows($page, $kind);
            foreach (array_slice($rows, 0, 50) as $log) {
                if (! in_array($log->status, array('smtp_accepted', 'transport_accepted'), true)
                    || (int) $log->created_at < $earliest) {
                    continue;
                }
                $contact = $site ? gsc_convida_offer_outcome($log) : gsc_convida_contact_outcome($log);
                $id = $contact['id'];
                if (! $id || ! is_email($contact['email']) || ($site ? $contact['reply_at'] : $contact['reply'])) {
                    continue;
                }
                $subject = $site ? $contact['subject'] : get_post_meta($id, '_gsc_convida_draft_subject', true);
                if ($subject !== '') {
                    $email = strtolower($contact['email']);
                    $contacts[$email][] = array($id, (int) $log->created_at, $subject,
                        $site ? '_gsc_convida_offer_reply_at' : '_gsc_convida_auto_reply_at');
                }
            }
            if (count($rows) < 51 || (int) end($rows)->created_at < $earliest) {
                break;
            }
        }
    }
    return $contacts;
}

function gsc_convida_offer_report() {
    if (! current_user_can('manage_options')) {
        wp_die('Acesso restrito.');
    }
    $page = max(1, absint($_GET['offer_page'] ?? 1));
    $rows = gsc_convida_dispatch_rows($page, 'convida_site');
    $base = gsc_convida_insights_url('gsc-convida-site-report');
    gsc_convida_insights_header('Relatório de ofertas de site', 'Acompanhe envios, respostas e pedidos de orçamento.',
        array('gsc-convida-overview'=>'Visão geral','gsc-convida-sites'=>'Ofertas de site','gsc-convida-reports'=>'Relatório de convites'));
    echo '<div class="gsc-insights__box gsc-insights__rows"><p>As respostas entram pela leitura da caixa do Guia. Quando uma resposta pede orçamento, registre o pedido na linha do contato.</p>';
    $sync = get_option('gsc_convida_reply_sync_status');
    if (is_array($sync) && ! empty($sync['at'])) {
        echo '<p>Última consulta à caixa em ' . esc_html(wp_date('d/m/Y H:i', $sync['at'])) . '.</p>';
    }
    if (! $rows) {
        echo '<p class="gsc-insights__empty">Nenhuma oferta enviada até agora.</p></div></div>';
        return;
    }
    $statuses = array('smtp_accepted'=>'Aceito pelo SMTP','transport_accepted'=>'Aceito pelo transporte',
        'failed'=>'Falha no envio','processing'=>'Processamento sem resultado');
    echo '<table class="widefat striped"><thead><tr><th>Contato</th><th>Destinatário</th><th>Envio</th><th>Resposta</th><th>Pedido de orçamento</th></tr></thead><tbody>';
    foreach (array_slice($rows, 0, 50) as $log) {
        $entry = gsc_convida_offer_outcome($log);
        $id = $entry['id'];
        $link = $id ? get_edit_post_link($id, 'raw') : '';
        $name = esc_html($entry['name']);
        if ($link) {
            $name = '<a href="' . esc_url($link) . '">' . $name . '</a>';
        }
        $reply = $entry['reply_at'] ? wp_date('d/m/Y H:i', $entry['reply_at']) : 'Sem resposta identificada';
        $proposal = $entry['proposal_at'] ? wp_date('d/m/Y H:i', $entry['proposal_at'])
            : (in_array($entry['state'], array('proposal', 'contracted'), true) ? 'Registrado na ficha' : 'Sem pedido registrado');
        printf('<tr><td>%s</td><td>%s</td><td>%s<br>%s</td><td>%s</td><td>%s',
            $name, esc_html($entry['email'] ?: 'Endereço original indisponível'),
            esc_html($statuses[$log->status] ?? 'Sem resultado'), esc_html(wp_date('d/m/Y H:i', (int) $log->updated_at)),
            esc_html($reply), esc_html($proposal));
        if ($id && $proposal === 'Sem pedido registrado' && in_array($log->status, array('smtp_accepted', 'transport_accepted'), true)) {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            echo '<input type="hidden" name="action" value="gsc_convida_mark_proposal"><input type="hidden" name="lead" value="' . esc_attr((string) $id) . '">';
            wp_nonce_field('gsc_convida_mark_proposal_' . $id);
            echo '<button class="button button-small" type="submit">Registrar pedido</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table>';
    if ($page > 1) {
        echo '<p><a href="' . esc_url(add_query_arg('offer_page', $page - 1, $base)) . '">Página anterior</a></p>';
    }
    if (count($rows) > 50) {
        echo '<p><a href="' . esc_url(add_query_arg('offer_page', $page + 1, $base)) . '">Próxima página</a></p>';
    }
    echo '</div></div>';
}

add_action('admin_post_gsc_convida_mark_proposal', static function () {
    if (! current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        wp_die('Acesso restrito.', '', array('response' => 403));
    }
    $id = isset($_POST['lead']) && is_string($_POST['lead']) ? absint($_POST['lead']) : 0;
    check_admin_referer('gsc_convida_mark_proposal_' . $id);
    $offer = gsc_convida_site_offer($id);
    if (get_post_type($id) === 'gsc_lead' && get_post_status($id) === 'private'
        && ! empty($offer['sent_at']) && empty($offer['proposal_at'])) {
        $offer['proposal_at'] = time();
        if (! in_array($offer['state'], array('contracted', 'closed'), true)) {
            $offer['state'] = 'proposal';
        }
        update_post_meta($id, '_gsc_convida_site_offer', wp_slash($offer));
    }
    wp_safe_redirect(gsc_convida_insights_url('gsc-convida-site-report'));
    exit;
});
