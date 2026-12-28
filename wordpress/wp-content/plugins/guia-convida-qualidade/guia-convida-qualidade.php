<?php
/**
 * Plugin Name: Guia Convida – Qualidade
 * Description: Confere domínios dos convites, destaca o perfil gratuito e conta visitas consentidas.
 * Version: 1.0.0
 * Requires PHP: 8.0
 */
namespace GuiaConvidaQualidade;
defined('ABSPATH') || exit;

function origem(string $padrao): ?string {
    foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 18) as $frame) {
        if (preg_match('/^(gpn|gsc)_convida_(' . $padrao . ')$/D', $frame['function'], $m)) {
            return $m[1];
        }
    }
    return null;
}

function conferir(string $dominio, callable $consulta): string {
    if (!str_contains($dominio, '.') || !filter_var($dominio, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
        || filter_var($dominio, FILTER_VALIDATE_IP)) return 'Formato inválido';
    if (in_array($dominio, ['oi.com.br','brturbo.com.br','superig.com.br'], true)) return 'Serviço encerrado';
    $mx = $consulta($dominio, DNS_MX);
    if ($mx === false) return 'DNS indisponível';
    if (!$mx) return 'Sem MX explícito';
    foreach ($mx as $registro) {
        $host = rtrim($registro['target'] ?? '', '.');
        if ($host === '') continue;
        if ($consulta($host, DNS_A) || $consulta($host, DNS_AAAA)) return 'OK';
    }
    return count($mx) === 1 && trim($mx[0]['target'] ?? '.', '.') === ''
        ? 'MX nulo' : 'Servidor sem endereço confirmado';
}

function verificar($email): string {
    $dominio = strtolower(substr(strrchr($email, '@') ?: '', 1));
    $chave = 'gcq1_' . md5($dominio);
    $status = get_transient($chave);
    if ($status !== false) return $status;
    if (!function_exists('dns_get_record')) return 'DNS indisponível';
    $status = conferir($dominio, static fn($host, $tipo) => @dns_get_record($host . '.', $tipo));
    set_transient($chave, $status, $status === 'OK' ? 21600 : 300);
    return $status;
}

// O plugin principal não oferece filtro próprio. Restringir aos validadores de convite.
add_filter('is_email', static function ($valido, $email) {
    if (!$valido || !origem('maps_candidate|delivery_allowed|invite_can_prepare|send_invite|can_release')) return $valido;
    return verificar($email) === 'OK' ? $valido : false;
}, 99, 2);

function texto($body) {
    if (!is_string($body) || !str_contains($body, '[Cadastrar meu perfil no Guia')) return $body;
    return preg_replace('/O Guia ajuda moradores a encontrar negócios e serviços da cidade\. Gostaria de convidar vocês a criar um perfil para apresentar o trabalho de (.+?) e facilitar o contato dos clientes\./u',
        'Convido vocês a criar um perfil gratuito para $1. Assim, quem procura esse serviço na cidade pode encontrar vocês e entrar em contato. O plano gratuito não exige cartão nem pagamento mensal.', $body, 1);
}
foreach (['gpn','gsc'] as $prefixo) {
    add_filter("sanitize_post_meta__{$prefixo}_convida_draft_body", static function ($body) {
        return origem('maps_insert|maps_save|maps_save_batch') ? texto($body) : $body;
    });
}

function campanha(string $body, string $site, bool $html): string {
    $url = $site === 'gsc' ? 'https://guiadesaocarlos.com.br/?page_id=17' : home_url('/cadastro/');
    $link = add_query_arg(['utm_source'=>'guia_convida','utm_medium'=>'email','utm_campaign'=>'perfil_gratis'], $url);
    return $html ? str_replace('href="'.$url.'"', 'href="'.esc_url($link).'"', $body)
        : str_replace('Cadastro: '.$url, 'Cadastro: '.$link, $body);
}
add_action('phpmailer_init', static function ($mail) {
    $site = origem('send_invite');
    if (!$site) return;
    $mail->Body = campanha($mail->Body, $site, str_contains($mail->Body, 'href='));
    $mail->AltBody = campanha($mail->AltBody, $site, false);
}, 99);

// Contador agregado. Nenhum identificador do convite, contato ou visitante.
add_action('wp_footer', static function () {
    if (!is_page('cadastro') || is_user_logged_in()) return;
    $key = post_type_exists('gsc_lead') ? 'gsc_consent_v1' : 'gpn_consent_v1';
    ?>
    <script>
    (() => {
        const q = new URLSearchParams(location.search);
        if (q.get('utm_source') !== 'guia_convida' || q.get('utm_campaign') !== 'perfil_gratis') return;
        let busy = false;
        async function record() {
            try {
                if (busy || localStorage.getItem(<?php echo wp_json_encode($key); ?>) !== 'yes' || sessionStorage.gcqVisit) return;
                busy = true;
                const res = await fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {
                    method:'POST', body:new URLSearchParams({action:'gcq_visita', consent:'yes'}),
                    credentials:'omit', referrerPolicy:'no-referrer', keepalive:true
                });
                if (res.ok && (await res.json()).success) sessionStorage.gcqVisit = '1';
            } catch {} finally { busy = false; }
        }
        record();
        document.addEventListener('click', () => setTimeout(record, 0));
    })();
    </script>
    <?php
});
add_action('wp_ajax_nopriv_gcq_visita', static function () {
    if (($_POST['consent'] ?? '') !== 'yes' || get_http_origin() !== untrailingslashit(home_url())) wp_send_json_error(null,403);
    global $wpdb;
    $key = 'gcq_visitas';
    add_option($key, '0', '', false);
    $ok = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value=option_value+1 WHERE option_name=%s", $key));
    wp_cache_delete($key, 'options');
    wp_send_json_success((bool)$ok, $ok ? 200 : 500);
});

add_action('admin_menu', static function () {
    add_management_page('Qualidade dos convites','Qualidade dos convites','manage_options','gcq', __NAMESPACE__.'\\painel');
});
function painel() {
    $p = post_type_exists('gsc_lead') ? 'gsc' : 'gpn';
    $meta = "_{$p}_convida_";
    echo '<div class="wrap"><h1>Qualidade dos convites</h1><p>Visitas ao cadastro pelo convite com consentimento (uma por sessão da aba) <strong>'.intval(get_option('gcq_visitas',0)).'</strong></p>';
    echo '<p>Priorize autônomos e pequenos negócios locais com contato comercial público e atividade recente.</p>';
    echo '<p>Fila marcada como pronta. Somente OK passa pela verificação de domínio. Isso não confirma a caixa individual. Reconsulte pendências após cinco minutos.</p>';
    $ids = get_posts(['post_type'=>$p.'_lead','post_status'=>'private','fields'=>'ids','numberposts'=>-1,
        'meta_query'=>[['key'=>$meta.'workflow','compare'=>'LIKE','value'=>'"ready"']]]);
    $grupos = [];
    foreach ($ids as $id) {
        $state = get_post_meta($id,$meta.'workflow',true);
        if (($state['stage'] ?? '') !== 'ready') continue;
        $email = get_post_meta($id,$meta.'email',true);
        $d = strtolower(substr(strrchr($email,'@') ?: '',1));
        $grupos[$d] = ($grupos[$d] ?? 0) + 1;
    }
    echo '<table class="widefat striped"><tr><th>Domínio</th><th>Convites</th><th>DNS</th></tr>';
    foreach ($grupos as $d=>$n) {
        echo '<tr><td>'.esc_html($d).'</td><td>'.$n.'</td><td>'.esc_html(verificar('x@'.$d)).'</td></tr>';
    }
    echo '</table></div>';
}
