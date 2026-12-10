<?php

defined('ABSPATH') || exit;

const GSC_SEARCH_PLAN_DATES = [
    'basic' => '_gsc_search_basic_until',
    'premium' => '_gsc_search_premium_until',
];

add_action('wp_enqueue_scripts', static function (): void {
    if (is_page('planos')) {
        wp_enqueue_style('gsc-public-plans', plugins_url('assets/plans.css', GSC_PLUGIN), [], GSC_VERSION);
    }
});

add_shortcode('gsc_public_plans', static function (): string {
    $registration = is_user_logged_in() ? gsc_route('painel') : gsc_route('cadastro');
    $support = sanitize_email(gsc_options()['email']) ?: 'contato@guiadesaocarlos.com.br';
    $automatic = gsc_subscriptions_available();
    $plans = [
        'free' => [
            'name' => 'Free', 'price' => 0,
            'features' => ['Perfil na busca por serviço, categoria e bairro', 'Foto, descrição e horários', 'WhatsApp e Maps com endereço público'],
            'url' => $registration, 'button' => 'Começar grátis',
        ],
        'basic' => [
            'name' => 'Básico', 'price' => GSC_SUBSCRIPTION_TIERS['basic']['cents'],
            'features' => ['Tudo do Free', 'Prioridade na busca sobre o Free'],
            'url' => $automatic ? gsc_route('checkout', ['assinatura' => 'basic'])
                : 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_plan_id=723d455059bd44dd9cf6b04867dc5806',
            'button' => 'Assinar Básico',
        ],
        'premium' => [
            'name' => 'Premium', 'price' => GSC_SUBSCRIPTION_TIERS['premium']['cents'],
            'features' => ['Tudo do Básico', 'Primeira prioridade entre os resultados da busca', 'Banner no slider de destaques da página inicial, em rodízio durante todo o período pago'],
            'url' => $automatic ? gsc_route('checkout', ['assinatura' => 'premium'])
                : 'https://www.mercadopago.com.br/subscriptions/checkout?preapproval_plan_id=f88e13d5c9a1412f90f3b94505c4e7e4',
            'button' => 'Assinar Premium',
        ],
    ];

    ob_start();
    require dirname(__DIR__) . '/templates/plans.php';
    return (string) ob_get_clean();
});

add_filter('the_title', static function (string $title, $id = 0): string {
    $tier = gsc_input($_GET, 'assinatura');
    if ((int) $id === get_queried_object_id() && is_page('checkout') && gsc_subscriptions_available() && isset(GSC_SUBSCRIPTION_TIERS[$tier])) {
        return 'Assinatura do plano ' . GSC_SUBSCRIPTION_TIERS[$tier]['label'];
    }
    return $title;
}, 10, 2);

add_filter('the_content', static function (string $content): string {
    if (is_page('termos') && in_the_loop() && is_main_query() && gsc_subscriptions_available()) {
        $plans_url = esc_url(gsc_route('planos'));
        $content .= '<h2>Assinaturas Básico e Premium</h2>'
            . '<p>Os valores estão na <a href="' . $plans_url . '">página de Planos</a>. As assinaturas têm cobrança mensal automática pelo Mercado Pago. O cliente pode cancelar a renovação na sua conta do Mercado Pago.</p>'
            . '<p>A ativação e a renovação dos benefícios ocorrem no perfil selecionado após a confirmação de cada pagamento. Ao cancelar a renovação, os benefícios continuam até o fim do período pago, sujeito à confirmação do pagamento.</p>';
    }
    return $content;
});

add_filter('posts_orderby', static function (string $orderby, WP_Query $query): string {
    if (!$query->get('gsc_search_plan_priority')) {
        return $orderby;
    }
    global $wpdb;
    $now = time();
    $paid_premium = gsc_paid_premium_exists_sql($now);
    $manual_priority = $wpdb->prepare(
        "COALESCE((SELECT MAX(CASE WHEN grant_date.meta_key = %s THEN 2 ELSE 1 END)
          FROM %i grant_date WHERE grant_date.post_id = %i.ID
          AND grant_date.meta_key IN (%s, %s) AND CAST(grant_date.meta_value AS UNSIGNED) > %d), 0)",
        GSC_SEARCH_PLAN_DATES['premium'], $wpdb->postmeta, $wpdb->posts,
        GSC_SEARCH_PLAN_DATES['basic'], GSC_SEARCH_PLAN_DATES['premium'], $now
    );
    $recurring_priority = gsc_subscriptions_available() ? $wpdb->prepare(
        "COALESCE((SELECT CASE WHEN subscription.tier = 'premium' THEN 2 ELSE 1 END
          FROM %i subscription WHERE subscription.listing_id = %i.ID
          AND subscription.owner_id = %i.post_author AND subscription.benefit_until > %d), 0)",
        gsc_subscriptions_table(), $wpdb->posts, $wpdb->posts, $now
    ) : '0';
    return "GREATEST(CASE WHEN {$paid_premium} THEN 2 ELSE {$manual_priority} END, {$recurring_priority}) DESC"
        . ($orderby ? ", {$orderby}" : '') . ", {$wpdb->posts}.ID DESC";
}, 10, 2);

add_action('pre_get_posts', static function (WP_Query $query): void {
    if (!is_admin() && $query->is_main_query() && $query->is_tax([GSC_CATEGORY, GSC_DISTRICT])) {
        $query->set('gsc_search_plan_priority', true);
    }
});

add_action('template_redirect', static function (): void {
    if (is_page('explorar') || is_tax([GSC_CATEGORY, GSC_DISTRICT])) {
        nocache_headers();
    }
});

add_action('add_meta_boxes_' . GSC_BUSINESS, static function (): void {
    if (current_user_can('manage_options')) {
        add_meta_box('gsc-search-plan', 'Prioridade na busca', 'gsc_search_plan_fields', GSC_BUSINESS, 'side');
    }
});

function gsc_search_plan_fields(WP_Post $post): void {
    wp_nonce_field('gsc_search_plan_' . $post->ID, 'gsc_search_plan_nonce');
    ?>
    <p>Premium aparece antes de Básico e Free na busca. Informe o último dia de validade da prioridade.</p>
    <?php foreach (['basic' => 'Básico', 'premium' => 'Premium'] as $key => $label) :
        $until = (int) get_post_meta($post->ID, GSC_SEARCH_PLAN_DATES[$key], true);
        ?>
        <p><label><?php echo esc_html($label); ?> até
            <input type="date" name="gsc_search_plan[<?php echo esc_attr($key); ?>]"
                value="<?php echo esc_attr($until > 0 ? wp_date('Y-m-d', $until - 1) : ''); ?>">
        </label></p>
    <?php endforeach; ?>
    <p>Pagamentos Premium confirmados também concedem prioridade durante a validade do benefício.</p>
    <?php
}

add_action('save_post_' . GSC_BUSINESS, static function (int $id): void {
    if (!current_user_can('manage_options') || !current_user_can('edit_post', $id)
        || wp_is_post_revision($id) || wp_is_post_autosave($id)
        || !wp_verify_nonce(gsc_input($_POST, 'gsc_search_plan_nonce'), 'gsc_search_plan_' . $id)
        || !is_array($_POST['gsc_search_plan'] ?? null)) {
        return;
    }
    $dates = [];
    foreach (GSC_SEARCH_PLAN_DATES as $key => $meta) {
        if (!array_key_exists($key, $_POST['gsc_search_plan'])) {
            continue;
        }
        $input = gsc_input($_POST['gsc_search_plan'], $key);
        if ($input === '') {
            $dates[$meta] = 0;
            continue;
        }
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $input) ? DateTimeImmutable::createFromFormat('!Y-m-d', $input, wp_timezone()) : false;
        if (!$date || $date->format('Y-m-d') !== $input) {
            return;
        }
        $dates[$meta] = $date->modify('+1 day')->getTimestamp();
    }
    foreach ($dates as $meta => $until) {
        if ($until > 0) {
            update_post_meta($id, $meta, $until);
        } else {
            delete_post_meta($id, $meta);
        }
    }
});
