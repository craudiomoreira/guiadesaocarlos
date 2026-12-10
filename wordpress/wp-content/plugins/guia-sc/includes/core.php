<?php

defined('ABSPATH') || exit;

function gsc_page_definitions(): array {
    return [
        'explorar' => ['Explorar negócios', '[gsc_directory]'],
        'mapa' => ['Mapa de negócios', '[gsc_map]'],
        'cadastro' => ['Crie sua conta', '[gsc_register]'],
        'entrar' => ['Entre na sua conta', '[gsc_login]'],
        'recuperar-senha' => ['Recuperar senha', '[gsc_recover]'],
        'painel' => ['Painel do anunciante', '[gsc_dashboard]'],
        'planos' => ['Planos', '[gsc_public_plans]'],
        'checkout' => ['Plano Premium', '[gsc_checkout]'],
        'noticias' => ['Notícias do Guia', '[gsc_news]'],
        'sobre' => ['Sobre o Guia', '<!-- wp:paragraph --><p>O Guia de São Carlos ajuda moradores e visitantes a descobrir o comércio, os serviços e a programação da cidade. Negócios e profissionais locais podem cadastrar um perfil gratuito e enviá-lo para revisão.</p><!-- /wp:paragraph -->'],
        'contato' => ['Contato', '[gsc_contact]'],
        'ajuda' => ['Ajuda', '<!-- wp:heading --><h2 class="wp-block-heading">Como faço meu cadastro?</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Crie uma conta, preencha os dados do negócio e envie para revisão pelo painel. Você pode acompanhar a decisão e complementar seu perfil no mesmo lugar.</p><!-- /wp:paragraph --><!-- wp:heading --><h2 class="wp-block-heading">Posso ocultar meu endereço?</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Sim. Informe somente a área de atendimento ou mantenha a opção de publicar endereço desmarcada. O mapa também exige autorização específica.</p><!-- /wp:paragraph -->'],
        'termos' => ['Termos de uso', '<!-- wp:paragraph --><p>O Guia oferece divulgação de negócios e serviços em São Carlos. O responsável pelo cadastro deve ter autorização para publicar os dados e as imagens enviados e deve manter as informações atualizadas.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Os anúncios passam por moderação. Informações enganosas, ilícitas ou incompatíveis com a proposta local podem ser devolvidas para correção ou suspensas. Negociações e atendimentos são conduzidos diretamente com o anunciante.</p><!-- /wp:paragraph -->'],
        'privacidade' => ['Privacidade', '<!-- wp:paragraph --><p>Usamos dados de conta para autenticação, gestão de perfis e comunicações operacionais. Você escolhe quais dados de contato e localização aparecem no perfil. Endereço oculto e CNPJ não são exibidos no diretório.</p><!-- /wp:paragraph --><!-- wp:paragraph --><p>Para solicitar acesso, correção ou exclusão de dados, use os canais em Contato. O consentimento para receber novidades e para métricas opcionais pode ser retirado a qualquer momento.</p><!-- /wp:paragraph -->'],
    ];
}

function gsc_seed_pages(array $pages): void {
    foreach ($pages as $slug => [$title, $content]) {
        if (get_page_by_path($slug)) {
            continue;
        }
        wp_insert_post([
            'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug,
            'post_title' => $title, 'post_content' => $content, 'comment_status' => 'closed',
        ]);
    }
}

function gsc_install(): void {
    gsc_register_directory();
    gsc_ensure_roles();
    gsc_install_payments();
    gsc_install_subscriptions();
    gsc_install_notifications();
    gsc_install_metrics();
    gsc_seed_pages(gsc_page_definitions());
    gsc_seed_terms();
    flush_rewrite_rules(false);
    update_option('gsc_version', GSC_VERSION, false);
}

add_action('admin_init', static function (): void {
    if (current_user_can('activate_plugins') && GSC_VERSION !== get_option('gsc_version')) {
        gsc_install();
    }
});

function gsc_route(string $slug, array $args = []): string {
    $page = get_page_by_path($slug);
    $url = $page ? get_permalink($page) : home_url('/' . trim($slug, '/') . '/');
    return $args ? add_query_arg($args, $url) : $url;
}

function gsc_input(array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? wp_unslash($source[$key]) : '';
}

function gsc_options(): array {
    return wp_parse_args((array) get_option('gsc_options', []), [
        'name' => 'Guia de São Carlos', 'email' => '', 'whatsapp' => '', 'instagram' => '',
        'premium_cents' => 0, 'premium_days' => 30, 'free_limit' => 1, 'premium_limit' => 3,
        'pix_enabled' => 0, 'pix_key' => '', 'mp_enabled' => 0, 'mp_sandbox' => 1,
        'geo_enabled' => 0, 'campaign_limit' => 20, 'ga4' => '', 'meta_pixel' => '', 'search_console' => '',
    ]);
}

function gsc_integration(string $constant): string {
    if (!defined($constant)) {
        return '';
    }
    return trim((string) constant($constant));
}

function gsc_safe_web_url(string $url): string {
    $url = esc_url_raw(trim($url), ['https', 'http']);
    $parts = wp_parse_url($url);
    return is_array($parts) && !empty($parts['host']) && in_array($parts['scheme'] ?? '', ['https', 'http'], true) ? $url : '';
}

function gsc_audit(int $post_id, string $action, string $detail = ''): void {
    add_post_meta($post_id, '_gsc_audit', [
        'action' => $action, 'actor' => get_current_user_id(), 'at' => gmdate('c'),
        'detail' => sanitize_textarea_field($detail),
    ]);
}

function gsc_redirect(string $url): never {
    wp_safe_redirect($url, 303);
    exit;
}

add_action('admin_menu', static function (): void {
    add_options_page('Guia de São Carlos', 'Guia de São Carlos', 'manage_options', 'gsc-settings', 'gsc_settings_page');
});

add_action('admin_init', static function (): void {
    register_setting('gsc_settings', 'gsc_options', ['sanitize_callback' => 'gsc_sanitize_options']);
});

function gsc_sanitize_options(array $raw): array {
    $out = [];
    foreach (['name', 'pix_key', 'search_console'] as $key) {
        $out[$key] = sanitize_text_field((string) ($raw[$key] ?? ''));
    }
    $out['name'] = $out['name'] ?: 'Guia de São Carlos';
    $out['email'] = sanitize_email((string) ($raw['email'] ?? ''));
    $out['whatsapp'] = preg_replace('/\D/', '', (string) ($raw['whatsapp'] ?? ''));
    $out['instagram'] = gsc_safe_web_url((string) ($raw['instagram'] ?? ''));
    $out['premium_cents'] = min(10000000, absint($raw['premium_cents'] ?? 0));
    $out['premium_days'] = max(1, min(730, absint($raw['premium_days'] ?? 30)));
    $out['free_limit'] = max(1, min(50, absint($raw['free_limit'] ?? 1)));
    $out['premium_limit'] = max($out['free_limit'], min(100, absint($raw['premium_limit'] ?? 3)));
    $out['campaign_limit'] = max(1, min(200, absint($raw['campaign_limit'] ?? 20)));
    foreach (['pix_enabled', 'mp_enabled', 'mp_sandbox', 'geo_enabled'] as $key) {
        $out[$key] = empty($raw[$key]) ? 0 : 1;
    }
    $out['ga4'] = preg_match('/^G-[A-Z0-9]+$/', $raw['ga4'] ?? '') ? $raw['ga4'] : '';
    $out['meta_pixel'] = preg_match('/^\d{5,30}$/', $raw['meta_pixel'] ?? '') ? $raw['meta_pixel'] : '';
    return $out;
}

function gsc_settings_page(): void {
    $fields = [
        'name' => 'Nome público', 'email' => 'E-mail público de contato', 'whatsapp' => 'WhatsApp com código do país', 'instagram' => 'URL do Instagram',
        'premium_cents' => 'Preço Premium em centavos (zero desativa o checkout)', 'premium_days' => 'Validade em dias',
        'free_limit' => 'Limite de perfis no plano gratuito', 'premium_limit' => 'Limite de perfis com Premium',
        'pix_enabled' => 'Oferecer Pix com conferência manual', 'pix_key' => 'Chave Pix pública de cobrança',
        'mp_enabled' => 'Habilitar Checkout Pro do Mercado Pago', 'mp_sandbox' => 'Usar checkout de teste do Mercado Pago',
        'geo_enabled' => 'Permitir geocodificação administrativa (Nominatim)', 'campaign_limit' => 'Máximo de envios por lote',
        'ga4' => 'ID de medição GA4', 'meta_pixel' => 'ID do Meta Pixel', 'search_console' => 'Código de verificação Search Console',
    ];
    $options = gsc_options();
    ?>
    <div class="wrap"><h1>Guia de São Carlos</h1><form method="post" action="options.php">
    <?php settings_fields('gsc_settings'); ?>
    <table class="form-table"><tbody>
    <?php foreach ($fields as $key => $label) : ?>
        <?php $kind = in_array($key, ['pix_enabled', 'mp_enabled', 'mp_sandbox', 'geo_enabled'], true) ? 'checkbox' : (is_int($options[$key]) ? 'number' : 'text'); ?>
        <tr><th scope="row"><label for="gsc-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th><td>
            <input class="regular-text" id="gsc-<?php echo esc_attr($key); ?>" type="<?php echo esc_attr($kind); ?>" name="gsc_options[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($kind === 'checkbox' ? '1' : $options[$key]); ?>" <?php if ($kind === 'checkbox') { checked($options[$key], 1); } ?>>
        </td></tr>
    <?php endforeach; ?>
    </tbody></table><?php submit_button(); ?></form></div>
    <?php
}

function gsc_private_request(): bool {
    return is_page(['cadastro', 'entrar', 'recuperar-senha', 'painel', 'checkout', 'contato']);
}

add_action('template_redirect', static function (): void {
    if (gsc_private_request() || is_user_logged_in() || is_page('mapa') || is_singular(GSC_BUSINESS)) {
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
    }
});

add_filter('wp_robots', static function (array $robots): array {
    if (gsc_private_request() && !is_page('contato')) {
        $robots['noindex'] = true;
    }
    return $robots;
});

add_filter('wp_sitemaps_posts_query_args', static function (array $args, string $type): array {
    if ($type === 'page') {
        $ids = [];
        foreach (['cadastro', 'entrar', 'recuperar-senha', 'painel', 'checkout'] as $slug) {
            $page = get_page_by_path($slug);
            if ($page) {
                $ids[] = $page->ID;
            }
        }
        $args['post__not_in'] = array_merge($args['post__not_in'] ?? [], $ids);
    }
    return $args;
}, 10, 2);
