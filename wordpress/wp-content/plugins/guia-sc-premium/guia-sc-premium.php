<?php
/**
 * Plugin Name: Guia de São Carlos — Destaques Premium
 * Description: Campanhas com fotos, ordem e período de exibição na página inicial.
 * Version: 1.0.4
 * Requires at least: 6.6
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit;

const GSC_PREMIUM_SLIDE = 'gsc_premium_slide';
const GSC_PREMIUM_VERSION = '1.0.4';

add_action('init', static function (): void {
    register_post_type(GSC_PREMIUM_SLIDE, [
        'labels' => [
            'name' => 'Destaques Premium', 'singular_name' => 'Banner',
            'add_new' => 'Novo banner', 'add_new_item' => 'Novo banner',
            'edit_item' => 'Editar banner', 'all_items' => 'Todos os banners',
            'featured_image' => 'Foto do banner', 'set_featured_image' => 'Selecionar foto',
            'remove_featured_image' => 'Remover foto',
        ],
        'public' => false,
        'show_ui' => true,
        'menu_icon' => 'dashicons-images-alt2',
        'supports' => ['title', 'thumbnail'],
        'map_meta_cap' => false,
        'capabilities' => array_fill_keys([
            'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
            'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
            'edit_published_posts', 'create_posts',
        ], 'manage_options'),
    ]);
});

function gsc_premium_zone(): DateTimeZone {
    return new DateTimeZone('America/Sao_Paulo');
}

function gsc_premium_date(string $value): ?DateTimeImmutable {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, gsc_premium_zone());
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

function gsc_premium_campaign(int $id): array {
    return wp_parse_args((array) get_post_meta($id, '_gsc_premium_campaign', true), [
        'business' => 0, 'headline' => '', 'invitation' => '', 'cta' => 'Conhecer o negócio',
        'start' => '', 'last_day' => '', 'logo' => 0, 'position' => 50, 'zoom' => 100,
    ]);
}

function gsc_premium_business(int $id): ?WP_Post {
    $post = $id ? get_post($id) : null;
    return $post && $post->post_type === 'gsc_negocio' && $post->post_status === 'publish' && $post->post_password === '' ? $post : null;
}

function gsc_premium_list(array $statuses): array {
    $posts = get_posts([
        'post_type' => GSC_PREMIUM_SLIDE, 'post_status' => $statuses, 'posts_per_page' => -1,
        'orderby' => 'ID', 'order' => 'ASC',
    ]);
    $positions = array_flip((array) get_option('gsc_premium_order', []));
    usort($posts, static fn (WP_Post $a, WP_Post $b): int =>
        ($positions[$a->ID] ?? PHP_INT_MAX) <=> ($positions[$b->ID] ?? PHP_INT_MAX) ?: $a->ID <=> $b->ID
    );
    return $posts;
}

function gsc_premium_period(array $campaign): ?array {
    $start = gsc_premium_date($campaign['start']);
    $last = gsc_premium_date($campaign['last_day']);
    return $start && $last && $last >= $start
        ? [$start->getTimestamp(), $last->modify('+1 day')->getTimestamp()] : null;
}

function gsc_premium_render_slide(int $id, WP_Post $business, array $campaign, int $image): string {
    $name = get_the_title($business);
    $public = function_exists('gsc_public_business') ? gsc_public_business($business->ID) : [];
    $instagram = $public['contact']['instagram'] ?? '';
    $position = min(100, max(0, (int) $campaign['position']));
    $scale = min(150, max(100, (int) $campaign['zoom'])) / 100;
    ob_start();
    ?>
    <article class="gsc-premium-slide" data-gsc-campaign="<?php echo esc_attr($id); ?>" hidden>
        <div class="gsc-premium-slide__copy">
            <div class="gsc-premium-slide__brand">
                <?php if ($campaign['logo']) {
                    echo wp_get_attachment_image((int) $campaign['logo'], 'medium', false, ['alt' => '', 'class' => 'gsc-premium-slide__logo']);
                } ?>
                <p><?php echo esc_html($name); ?></p>
            </div>
            <h3><?php echo esc_html($campaign['headline']); ?></h3>
            <?php if ($campaign['invitation'] !== '') : ?>
                <p class="gsc-premium-slide__invitation"><?php echo esc_html($campaign['invitation']); ?></p>
            <?php endif; ?>
            <div class="gsc-premium-slide__actions">
                <a class="gsc-premium-slide__cta" href="<?php echo esc_url(get_permalink($business)); ?>"><?php echo esc_html($campaign['cta']); ?> <span aria-hidden="true">↗</span></a>
                <?php if ($instagram) : ?><a class="gsc-premium-slide__social" href="<?php echo esc_url($instagram); ?>">Instagram</a><?php endif; ?>
            </div>
        </div>
        <div class="gsc-premium-slide__media">
            <?php if ($image) {
                echo wp_get_attachment_image($image, 'large', false, [
                    'class' => 'gsc-premium-slide__photo', 'style' => "object-position:center {$position}%;transform:scale({$scale})",
                    'sizes' => '(max-width: 660px) calc(100vw - 44px), 680px', 'loading' => 'lazy',
                ]);
            } elseif (function_exists('gsc_theme_local_asset')) {
                ?>
                <img class="gsc-premium-slide__photo" loading="lazy" alt="" src="<?php echo esc_url(gsc_theme_local_asset('catedral.webp')); ?>">
                <?php
            } ?>
        </div>
    </article>
    <?php
    return (string) ob_get_clean();
}

function gsc_premium_public_slides(int $now): array {
    $slides = [];
    $next = null;
    $featured = [];
    foreach (gsc_premium_list(['publish']) as $post) {
        $campaign = gsc_premium_campaign($post->ID);
        $period = gsc_premium_period($campaign);
        $business = gsc_premium_business((int) $campaign['business']);
        $image = (int) get_post_thumbnail_id($post);
        if ($post->post_password !== '' || !$period || $period[1] <= $now || !$business || !$image || !wp_attachment_is_image($image)
            || $campaign['headline'] === '' || $campaign['invitation'] === '' || $campaign['cta'] === '') {
            continue;
        }
        if ($period[0] <= $now) {
            $slides[] = gsc_premium_render_slide($post->ID, $business, $campaign, $image);
            $featured[$business->ID] = true;
        }
        $change = $period[0] > $now ? $period[0] : $period[1];
        $next = $next === null ? $change : min($next, $change);
    }
    if (function_exists('gsc_subscriptions_available') && gsc_subscriptions_available()) {
        global $wpdb;
        $paid = $wpdb->get_results($wpdb->prepare(
            "SELECT s.listing_id, s.benefit_until FROM %i s JOIN %i p ON p.ID = s.listing_id
             AND p.post_author = s.owner_id WHERE s.tier = 'premium' AND s.benefit_until > %d ORDER BY s.listing_id",
            gsc_subscriptions_table(), $wpdb->posts, $now
        ));
        foreach ($paid as $subscription) {
            $business = gsc_premium_business((int) $subscription->listing_id);
            if (!$business || isset($featured[$business->ID])) {
                continue;
            }
            $image = (int) get_post_thumbnail_id($business);
            $campaign = [
                'headline' => get_the_title($business), 'invitation' => '', 'cta' => 'Conhecer o negócio',
                'logo' => 0, 'position' => 50, 'zoom' => 100,
            ];
            $slides[] = gsc_premium_render_slide(-$business->ID, $business, $campaign, $image && wp_attachment_is_image($image) ? $image : 0);
            $expires = (int) $subscription->benefit_until;
            $next = $next === null ? $expires : min($next, $expires);
        }
    }
    return ['slides' => $slides, 'refresh_in' => $next === null ? null : $next - $now];
}

function gsc_premium_next_start(int $count): int {
    if ($count < 2) {
        return 0;
    }
    global $wpdb;
    $option = 'gsc_premium_opening_turn';
    $advance = $wpdb->prepare(
        'UPDATE %i SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s',
        $wpdb->options,
        $option
    );
    $updated = $wpdb->query($advance);
    if ($updated === 0) {
        add_option($option, '0', '', false);
        $updated = $wpdb->query($advance);
    }
    if ($updated !== 1) {
        return 0;
    }
    // Read the value assigned to this connection, even when visits overlap.
    $turn = (int) $wpdb->get_var('SELECT LAST_INSERT_ID()');
    return max(0, $turn - 1) % $count;
}

add_action('rest_api_init', static function (): void {
    register_rest_route('gsc-premium/v1', '/slides', [
        'methods' => WP_REST_Server::READABLE,
        'permission_callback' => '__return_true',
        'args' => ['new_visit' => ['type' => 'boolean', 'default' => false]],
        'callback' => static function (WP_REST_Request $request): WP_REST_Response {
            $payload = gsc_premium_public_slides(time());
            $payload['start_index'] = $request->get_method() === 'GET' && $request->get_param('new_visit')
                ? gsc_premium_next_start(count($payload['slides'])) : 0;
            $response = new WP_REST_Response($payload);
            $response->header('Cache-Control', 'no-store, max-age=0');
            return $response;
        },
    ]);
});

add_action('wp_enqueue_scripts', static function (): void {
    if (is_front_page() && get_stylesheet() === 'guia-sc') {
        wp_enqueue_style('gsc-premium', plugins_url('assets/premium.css', __FILE__), [], GSC_PREMIUM_VERSION);
        wp_enqueue_script('gsc-premium', plugins_url('assets/premium.js', __FILE__), [], GSC_PREMIUM_VERSION, true);
    }
});

add_action('gsc_home_after_shortcuts', static function (): void {
    ?>
    <section class="gsc-premium" data-gsc-premium="<?php echo esc_url(rest_url('gsc-premium/v1/slides')); ?>" aria-labelledby="gsc-premium-title" hidden>
        <div class="gsc-premium__header">
            <h2 id="gsc-premium-title">Destaques Premium</h2>
            <div class="gsc-premium__controls" hidden>
                <button type="button" data-gsc-premium-toggle aria-label="Pausar rotação">⏸</button>
                <button type="button" data-gsc-premium-prev aria-label="Destaque anterior">←</button>
                <span class="gsc-premium__count"></span>
                <button type="button" data-gsc-premium-next aria-label="Próximo destaque">→</button>
            </div>
        </div>
        <div class="gsc-premium__slides"></div>
        <p class="gsc-premium__sr" aria-live="polite" data-gsc-premium-announcement></p>
    </section>
    <?php
});

if (is_admin()) {
    require __DIR__ . '/admin.php';
}
