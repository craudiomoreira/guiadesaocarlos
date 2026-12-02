<?php

defined('ABSPATH') || exit;

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('automatic-feed-links');
    add_theme_support('align-wide');
    add_theme_support('custom-logo', ['height' => 80, 'width' => 240, 'flex-height' => true, 'flex-width' => true]);
    add_theme_support('html5', ['search-form', 'comment-form', 'gallery', 'caption', 'style', 'script']);
    register_nav_menus(['primary' => 'Menu principal', 'footer' => 'Menu do rodapé']);
});

add_action('wp_enqueue_scripts', static function (): void {
    $theme = wp_get_theme();
    wp_enqueue_style(
        'guia-sc-fonts',
        'https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Figtree:wght@400..700&display=swap',
        [],
        null
    );
    wp_enqueue_style('guia-sc', get_stylesheet_uri(), ['guia-sc-fonts'], $theme->get('Version'));
    wp_enqueue_script('guia-sc', get_theme_file_uri('assets/site.js'), [], $theme->get('Version'), true);
});

function gsc_theme_url(string $slug, array $filters = []): string {
    if (function_exists('gsc_route')) {
        return gsc_route($slug, $filters);
    }
    $url = home_url('/' . trim($slug, '/') . '/');
    return $filters ? add_query_arg($filters, $url) : $url;
}

function gsc_theme_name(): string {
    return function_exists('gsc_options') ? gsc_options()['name'] : get_bloginfo('name');
}

function gsc_theme_brand(): void {
    if (has_custom_logo()) {
        the_custom_logo();
        return;
    }
    ?>
    <a class="gsc-brand" href="<?php echo esc_url(home_url('/')); ?>">
        <span class="gsc-brand__marker" aria-hidden="true"></span>
        <span><span class="gsc-brand__micro">GUIA DE</span><strong><?php echo esc_html(gsc_theme_name() === 'Guia de São Carlos' ? 'São Carlos' : gsc_theme_name()); ?></strong></span>
    </a>
    <?php
}

function gsc_theme_local_asset(string $filename): string {
    return get_theme_file_uri('assets/images/' . $filename);
}

function gsc_theme_nav(array $items): void {
    echo '<ul class="gsc-nav-list">';
    foreach ($items as $slug => $label) {
        $active = $slug === '' ? is_front_page() : is_page($slug);
        $url = $slug === '' ? home_url('/') : gsc_theme_url($slug);
        echo '<li><a href="' . esc_url($url) . '"' . ($active ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a></li>';
    }
    echo '</ul>';
}

function gsc_theme_breadcrumb(string $title): void {
    ?><nav class="gsc-breadcrumb" aria-label="Caminho da página"><a href="<?php echo esc_url(home_url('/')); ?>">Início</a><span aria-hidden="true">/</span><span aria-current="page"><?php echo esc_html($title); ?></span></nav><?php
}

function gsc_theme_excerpt(int $id): string {
    $post = get_post($id);
    if (!$post) {
        return '';
    }
    $source = $post->post_excerpt ?: $post->post_content;
    return wp_trim_words(trim(wp_strip_all_tags(strip_shortcodes($source))), 23, '…');
}

add_action('wp_head', static function (): void {
    $description = '';
    if (is_front_page()) {
        $description = 'Encontre negócios, serviços e a programação de São Carlos, SP. Explore por bairro e categoria ou cadastre seu negócio no guia local.';
        if (!is_singular()) {
            echo '<link rel="canonical" href="' . esc_url(home_url('/')) . '">' . "\n";
        }
    } elseif (is_singular()) {
        $description = gsc_theme_excerpt(get_queried_object_id());
        if (!$description && is_page()) {
            $description = match (get_post_field('post_name', get_queried_object_id())) {
                'explorar' => 'Busque serviços, profissionais e lojas locais por categoria e bairro em São Carlos, SP.',
                'mapa' => 'Consulte no mapa do Guia os negócios de São Carlos que publicaram sua localização.',
                'agenda' => 'Acompanhe a programação de cultura, lazer, esportes e outros eventos em São Carlos, SP.',
                'fim-de-semana' => 'Veja os eventos confirmados para o fim de semana em São Carlos, SP.',
                'noticias' => 'Leia notícias e matérias sobre São Carlos no guia local.',
                'contato' => 'Fale com a equipe do Guia de São Carlos e gerencie suas preferências de e-mail.',
                default => '',
            };
        }
    } elseif (is_tax()) {
        $term = get_queried_object();
        $description = 'Explore ' . $term->name . ' no Guia de São Carlos, SP.';
        $term_url = get_term_link($term);
        if (!is_wp_error($term_url)) {
            $canonical = is_paged() ? get_pagenum_link() : $term_url;
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }
    }
    if ($description) {
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }
    $schema = ['@context' => 'https://schema.org'];
    if (is_front_page()) {
        $schema += ['@type' => 'WebSite', 'name' => gsc_theme_name(), 'url' => home_url('/'), 'inLanguage' => 'pt-BR'];
    } elseif (function_exists('gsc_public_business') && is_singular(GSC_BUSINESS) && !post_password_required()) {
        $id = get_queried_object_id();
        $profile = gsc_public_business($id);
        $schema += ['@type' => 'LocalBusiness', 'name' => get_the_title($id), 'url' => get_permalink($id)];
        if ($description) {
            $schema['description'] = $description;
        }
        if ($profile['address']) {
            $schema['address'] = ['@type' => 'PostalAddress', 'streetAddress' => $profile['address'], 'addressLocality' => 'São Carlos', 'addressRegion' => 'SP', 'addressCountry' => 'BR'];
        }
        if ($profile['point']) {
            $schema['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $profile['point']['lat'], 'longitude' => $profile['point']['lng']];
        }
        if (isset($profile['contact']['phone'])) {
            $schema['telephone'] = $profile['contact']['phone'];
        }
        if (has_post_thumbnail($id)) {
            $schema['image'] = get_the_post_thumbnail_url($id, 'large');
        }
    } elseif (function_exists('gsc_event_fields') && is_singular(GSC_EVENT) && !post_password_required()) {
        $id = get_queried_object_id();
        $event = gsc_event_fields($id);
        if (gsc_event_ready($event)) {
            $schema += [
                '@type' => 'Event', 'name' => get_the_title($id), 'url' => get_permalink($id),
                'startDate' => wp_date(DATE_ATOM, $event['start'], gsc_event_zone()),
                'eventStatus' => 'https://schema.org/' . match ($event['state']) {
                    'canceled' => 'EventCancelled', 'changed' => 'EventRescheduled', default => 'EventScheduled',
                },
                'location' => ['@type' => 'Place', 'name' => $event['place'], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'São Carlos', 'addressRegion' => 'SP', 'addressCountry' => 'BR']],
                'organizer' => ['@type' => 'Organization', 'name' => $event['organizer']],
            ];
            if ($event['end']) {
                $schema['endDate'] = wp_date(DATE_ATOM, $event['end'], gsc_event_zone());
            }
            if (has_post_thumbnail($id)) {
                $schema['image'] = get_the_post_thumbnail_url($id, 'large');
            }
        }
    }
    if (isset($schema['@type'])) {
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . "\n";
    }
}, 5);
