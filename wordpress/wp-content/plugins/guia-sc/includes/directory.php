<?php

defined('ABSPATH') || exit;

const GSC_BUSINESS = 'gsc_negocio';
const GSC_CATEGORY = 'gsc_categoria';
const GSC_DISTRICT = 'gsc_bairro';

add_action('init', 'gsc_register_directory');

add_filter('rest_prepare_' . GSC_BUSINESS, static function (WP_REST_Response $response, WP_Post $post, WP_REST_Request $request): WP_REST_Response {
    if ($request->get_param('context') !== 'edit') {
        $data = $response->get_data();
        unset($data['author']);
        $response->set_data($data);
        $response->remove_link('author');
    }
    return $response;
}, 10, 3);

function gsc_exclude_advertiser_accounts(array $args): array {
    if (!current_user_can('list_users')) {
        $args['role__not_in'] = array_unique(array_merge((array) ($args['role__not_in'] ?? []), [GSC_ADVERTISER]));
    }
    return $args;
}
add_filter('rest_user_query', 'gsc_exclude_advertiser_accounts');
add_filter('wp_sitemaps_users_query_args', 'gsc_exclude_advertiser_accounts');

add_filter('rest_pre_dispatch', static function ($result, $server, WP_REST_Request $request) {
    if ($result !== null || current_user_can('list_users') || !preg_match('~^/wp/v2/users/(\d+)$~D', $request->get_route(), $match)) {
        return $result;
    }
    $id = (int) $match[1];
    $user = get_user_by('id', $id);
    if ($user && $id !== get_current_user_id() && in_array(GSC_ADVERTISER, $user->roles, true)) {
        return new WP_Error('rest_user_invalid_id', 'Usuário indisponível.', ['status' => 404]);
    }
    return $result;
}, 10, 3);

add_action('template_redirect', static function (): void {
    if (!is_author() || current_user_can('list_users')) {
        return;
    }
    $user = get_queried_object();
    if ($user instanceof WP_User && in_array(GSC_ADVERTISER, $user->roles, true)) {
        global $wp_query;
        $wp_query->set_404();
        remove_action('template_redirect', 'redirect_canonical');
        status_header(404);
        nocache_headers();
    }
}, 1);

function gsc_register_directory(): void {
    register_post_type(GSC_BUSINESS, [
        'labels' => ['name' => 'Negócios', 'singular_name' => 'Negócio', 'add_new_item' => 'Cadastrar negócio'],
        'public' => true, 'show_in_rest' => true, 'menu_icon' => 'dashicons-store',
        'rewrite' => ['slug' => 'negocio', 'with_front' => false], 'has_archive' => false,
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'author', 'revisions'],
        'capability_type' => ['gsc_business', 'gsc_businesses'], 'map_meta_cap' => true,
        'taxonomies' => [GSC_CATEGORY, GSC_DISTRICT],
    ]);
    foreach ([GSC_CATEGORY => ['Categorias', 'Categoria', 'categoria'], GSC_DISTRICT => ['Bairros', 'Bairro', 'bairro']] as $key => [$plural, $single, $slug]) {
        register_taxonomy($key, GSC_BUSINESS, [
            'labels' => ['name' => $plural, 'singular_name' => $single],
            'hierarchical' => true, 'public' => true, 'show_in_rest' => true, 'show_admin_column' => true,
            'rewrite' => ['slug' => $slug, 'with_front' => false],
            'capabilities' => [
                'manage_terms' => 'manage_gsc_directory', 'edit_terms' => 'manage_gsc_directory',
                'delete_terms' => 'manage_gsc_directory', 'assign_terms' => 'edit_gsc_businesses',
            ],
        ]);
    }
    foreach (['gsc_returned' => 'Devolvido', 'gsc_suspended' => 'Suspenso'] as $status => $label) {
        register_post_status($status, [
            'label' => $label, 'public' => false, 'protected' => true, 'exclude_from_search' => true,
            'show_in_admin_all_list' => true, 'show_in_admin_status_list' => true,
        ]);
    }
}

function gsc_seed_terms(): void {
    $terms = [
        GSC_CATEGORY => [
            'gastronomia' => 'Gastronomia', 'casa-e-servicos' => 'Casa e serviços', 'beleza-e-bem-estar' => 'Beleza e bem-estar',
            'compras' => 'Compras', 'saude' => 'Saúde', 'educacao' => 'Educação', 'automotivo' => 'Automotivo',
            'tecnologia' => 'Tecnologia', 'turismo-e-lazer' => 'Turismo e lazer', 'profissionais' => 'Profissionais',
        ],
        GSC_DISTRICT => [
            'centro' => 'Centro', 'vila-prado' => 'Vila Prado', 'vila-nery' => 'Vila Nery',
            'santa-felicia' => 'Santa Felícia', 'cidade-aracy' => 'Cidade Aracy', 'jardim-sao-carlos' => 'Jardim São Carlos',
            'vila-marina' => 'Vila Marina', 'jardim-paulistano' => 'Jardim Paulistano', 'agua-vermelha' => 'Água Vermelha',
            'santa-eudoxia' => 'Santa Eudóxia',
        ],
    ];
    foreach ($terms as $taxonomy => $items) {
        foreach ($items as $slug => $label) {
            if (!term_exists($slug, $taxonomy)) {
                wp_insert_term($label, $taxonomy, ['slug' => $slug]);
            }
        }
    }
}

function gsc_terms(string $taxonomy): array {
    $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
    return is_wp_error($terms) ? [] : $terms;
}

function gsc_location_filters(array $source): array {
    $filters = [
        'text' => sanitize_text_field(gsc_input($source, 'busca')),
        'category' => sanitize_title(gsc_input($source, 'categoria')),
        'district' => sanitize_title(gsc_input($source, 'bairro')),
    ];
    $service = sanitize_title(gsc_input($source, 'servico'));
    $filters['service'] = isset(gsc_service_options($filters['category'])[$service]) ? $service : '';
    return $filters;
}

function gsc_filter_tax_query(array $filters): array {
    $tax = [];
    foreach (['category' => GSC_CATEGORY, 'district' => GSC_DISTRICT] as $key => $taxonomy) {
        if ($filters[$key]) {
            $tax[] = ['taxonomy' => $taxonomy, 'field' => 'slug', 'terms' => $filters[$key]];
        }
    }
    return $tax;
}

function gsc_search_posts(array $filters, int $page = 1): WP_Query {
    $label = gsc_service_options($filters['category'])[$filters['service'] ?? ''] ?? '';
    return new WP_Query([
        'post_type' => GSC_BUSINESS, 'post_status' => 'publish', 'posts_per_page' => 12, 'has_password' => false,
        'meta_query' => $label === '' ? [] : [['key' => '_gsc_search_services', 'value' => $label, 'compare' => 'LIKE']],
        'paged' => $page, 's' => $filters['text'], 'tax_query' => gsc_filter_tax_query($filters),
        'gsc_category_search' => true, 'gsc_search_plan_priority' => true,
    ]);
}

add_filter('posts_search', static function (string $search, WP_Query $query): string {
    global $wpdb;
    $keyword = (string) $query->get('s');
    if (!$keyword || !$search || !$query->get('gsc_category_search')) {
        return $search;
    }
    $like = '%' . $wpdb->esc_like($keyword) . '%';
    return $wpdb->prepare(
        " AND (%i.post_title LIKE %s OR %i.post_content LIKE %s OR EXISTS (
            SELECT 1 FROM %i service WHERE service.post_id = %i.ID AND service.meta_key = '_gsc_search_services' AND service.meta_value LIKE %s
        ) OR EXISTS (
            SELECT 1 FROM %i rel JOIN %i tax ON tax.term_taxonomy_id = rel.term_taxonomy_id
            JOIN %i term ON term.term_id = tax.term_id
            WHERE rel.object_id = %i.ID AND tax.taxonomy = %s AND term.name LIKE %s
        )) AND %i.post_password = ''",
        $wpdb->posts, $like, $wpdb->posts, $like, $wpdb->postmeta, $wpdb->posts, $like, $wpdb->term_relationships,
        $wpdb->term_taxonomy, $wpdb->terms, $wpdb->posts, GSC_CATEGORY, $like, $wpdb->posts
    );
}, 10, 2);

function gsc_search_form(array $filters = [], string $class = ''): void {
    $filters = wp_parse_args($filters, ['text' => '', 'category' => '', 'district' => '', 'service' => '']);
    $dir = get_page_by_path('explorar');
    $plain = !get_option('permalink_structure') && $dir;
    ?>
    <form class="gsc-search <?php echo esc_attr($class); ?>" action="<?php echo esc_url($plain ? home_url('/') : gsc_route('explorar')); ?>" method="get" role="search" aria-label="Buscar negócios">
        <?php if ($plain) : ?><input type="hidden" name="page_id" value="<?php echo esc_attr($dir->ID); ?>"><?php endif; ?>
        <label class="gsc-search__term"><span>O que você procura?</span><input type="search" name="busca" maxlength="100" placeholder="Ex.: café, oficina" value="<?php echo esc_attr($filters['text']); ?>"></label>
        <?php foreach (['category' => [GSC_CATEGORY, 'categoria', 'Categoria', 'Todas'], 'district' => [GSC_DISTRICT, 'bairro', 'Bairro', 'Todos']] as $key => [$taxonomy, $name, $label, $all]) : ?>
            <label><span><?php echo esc_html($label); ?></span><select name="<?php echo esc_attr($name); ?>"><option value=""><?php echo esc_html($all); ?></option>
                <?php $options = $taxonomy === GSC_DISTRICT ? gsc_district_options() : array_column(gsc_terms($taxonomy), 'name', 'slug');
                foreach ($options as $slug => $option) : ?>
                    <option value="<?php echo esc_attr($slug); ?>" <?php selected($slug, $filters[$key]); ?>><?php echo esc_html($option); ?></option>
                <?php endforeach; ?>
            </select></label>
        <?php endforeach; ?>
        <button class="gsc-button" type="submit">Buscar</button>
        <?php $services = gsc_service_options($filters['category']); ?>
        <div data-gsc-services="<?php echo esc_attr(gsc_services_data()); ?>" style="grid-column: 1 / -1" <?php if (!$services) echo 'hidden'; ?>>
        <label>
            <span>Serviço</span>
            <select name="servico">
                <option value="">Todos os serviços</option>
                <?php foreach ($services as $slug => $label) : ?>
                    <option value="<?php echo esc_attr($slug); ?>" <?php selected($slug, $filters['service']); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        </div>
    </form>
    <?php
}

function gsc_public_business(int $id): array {
    $profile = gsc_profile($id);
    $public = ['address' => '', 'area' => $profile['area'], 'services' => $profile['services'], 'hours' => $profile['hours'], 'contact' => [], 'point' => null];
    if ($profile['address_public'] && $profile['address_mode'] === 'address') {
        $public['address'] = $profile['address'];
        if ($profile['map_public']) {
            $point = gsc_point(get_post_meta($id, '_gsc_point', true));
            $public['point'] = $point ?: null;
        }
    }
    foreach (['whatsapp', 'phone', 'website', 'instagram'] as $key) {
        if (in_array($key, $profile['public_contacts'], true) && $profile[$key] !== '') {
            $public['contact'][$key] = $profile[$key];
        }
    }
    return $public;
}

function gsc_profile(int $id = 0): array {
    return wp_parse_args($id ? (array) get_post_meta($id, '_gsc_profile', true) : [], [
        'address_mode' => 'area', 'address' => '', 'area' => '', 'address_public' => false, 'map_public' => false,
        'address_parts' => [], 'district_input' => '',
        'phone' => '', 'whatsapp' => '', 'website' => '', 'instagram' => '', 'public_contacts' => [],
        'services' => '', 'hours' => '', 'cnpj' => '', 'gallery' => [],
    ]);
}

add_action('rest_api_init', static function (): void {
    register_rest_field(GSC_BUSINESS, 'gsc_public_whatsapp', [
        'schema' => [
            'description' => 'Número publicado para contato por WhatsApp.',
            'type' => 'string', 'context' => ['edit'], 'maxLength' => 30,
        ],
        'get_callback' => static fn (array $object): string =>
            gsc_public_business((int) $object['id'])['contact']['whatsapp'] ?? '',
        'update_callback' => static function ($value, WP_Post $post): bool|WP_Error {
            if (!current_user_can('moderate_gsc_directory') || !current_user_can('edit_post', $post->ID)) {
                return new WP_Error('gsc_whatsapp_forbidden', 'Esta edição exige acesso de moderador.', ['status' => 403]);
            }
            $number = preg_replace('/\D/', '', $value);
            if ($value !== '' && !preg_match('/^(?:55)?[1-9]\d{9,10}$/D', $number)) {
                return new WP_Error('gsc_whatsapp_invalid', 'Informe um número com DDD e, se quiser, o código 55.', ['status' => 400]);
            }
            $previous = gsc_profile($post->ID);
            $next = $previous;
            $next['whatsapp'] = $number;
            $contacts = array_values(array_diff($previous['public_contacts'], ['whatsapp']));
            $next['public_contacts'] = $number !== '' ? [...$contacts, 'whatsapp'] : $contacts;
            gsc_save_profile($post->ID, $next, $previous);
            return true;
        },
    ]);
});

function gsc_sanitize_profile(array $input, array $previous): array {
    $data = $previous;
    foreach (['address', 'area', 'hours'] as $key) {
        $data[$key] = sanitize_text_field(gsc_input($input, $key));
    }
    $data['services'] = sanitize_textarea_field(gsc_input($input, 'services'));
    $data['address_mode'] = gsc_input($input, 'address_mode') === 'address' ? 'address' : 'area';
    if ($data['address_mode'] === 'area') {
        $data['address'] = '';
    }
    $data['address_public'] = $data['address'] !== '' && !empty($input['address_public']);
    $data['map_public'] = $data['address_public'] && !empty($input['map_public']);
    $data['cnpj'] = preg_replace('/[^0-9A-Z]/', '', strtoupper(gsc_input($input, 'cnpj')));
    foreach (['whatsapp', 'phone'] as $key) {
        $data[$key] = substr(preg_replace('/\D/', '', gsc_input($input, $key)), 0, 15);
    }
    foreach (['website', 'instagram'] as $key) {
        $data[$key] = gsc_safe_web_url(gsc_input($input, $key));
    }
    $data['public_contacts'] = array_values(array_filter(['phone', 'whatsapp', 'website', 'instagram'], static function (string $key) use ($input, $data): bool {
        return $data[$key] !== '' && isset($input['show_' . $key]);
    }));
    return $data;
}

function gsc_save_profile(int $id, array $next, array $previous): void {
    update_post_meta($id, '_gsc_profile', $next);
    update_post_meta($id, '_gsc_search_services', $next['services']);
    if ($next['address'] !== $previous['address'] || $next['address_mode'] !== $previous['address_mode']) {
        gsc_invalidate_address($id, $previous['address']);
    }
    gsc_invalidate_map();
}

function gsc_contact_links(array $channels): array {
    $out = [];
    foreach ($channels as $channel => $value) {
        [$label, $url] = match ($channel) {
            'whatsapp' => ['WhatsApp', 'https://wa.me/' . (strlen($value) <= 11 ? '55' : '') . $value],
            'phone' => ['Telefone', 'tel:+' . (strlen($value) <= 11 ? '55' : '') . $value],
            'website' => ['Site', $value],
            'instagram' => ['Instagram', $value],
            default => ['', ''],
        };
        if ($url) {
            $out[$channel] = [$label, $url];
        }
    }
    return $out;
}

/** Horário de hoje e um atalho de contato (só canais marcados como públicos) no cartão da lista. */
function gsc_card_hours_contact(int $id): void {
    $days = array_keys(gsc_weekdays());
    $today = $days[((int) wp_date('N')) - 1] ?? '';
    $week = gsc_weekly_hours($id);
    $profile = gsc_profile($id);
    $hours = $week ? ($week[$today] ?? '') : trim((string) $profile['hours']);
    $hours_label = $week ? 'Hoje: ' . ($hours !== '' ? $hours : 'horário não informado') : ($hours !== '' ? 'Horário: ' . $hours : '');
    $links = gsc_contact_links(array_filter(
        array_intersect_key($profile, array_flip($profile['public_contacts'])),
        static fn ($value): bool => is_string($value) && $value !== ''
    ));
    $link = $links['whatsapp'] ?? $links['phone'] ?? null;
    if ($hours_label === '' && !$link) {
        return;
    }
    ?>
    <div class="gsc-card__meta">
        <?php if ($hours_label !== '') : ?><p class="gsc-card__hours"><?php echo esc_html(mb_strimwidth($hours_label, 0, 70, '…')); ?></p><?php endif; ?>
        <?php if ($link) : ?><a class="gsc-card__contact" href="<?php echo esc_url($link[1], ['https', 'http', 'tel']); ?>"<?php echo str_starts_with($link[1], 'http') ? ' rel="noopener" target="_blank"' : ''; ?>><?php echo esc_html($link[0]); ?><span class="screen-reader-text"> de <?php echo esc_html(get_the_title($id)); ?></span></a><?php endif; ?>
    </div>
    <?php
}

function gsc_business_card(int $id): void {
    $categories = get_the_terms($id, GSC_CATEGORY);
    $districts = get_the_terms($id, GSC_DISTRICT);
    ?>
    <article class="gsc-card gsc-listing">
        <a class="gsc-card__cover" href="<?php echo esc_url(get_permalink($id)); ?>" tabindex="-1" aria-hidden="true">
            <?php if (has_post_thumbnail($id)) { echo get_the_post_thumbnail($id, 'medium_large', ['loading' => 'lazy']); } else { ?><span aria-hidden="true">⌖</span><?php } ?>
        </a>
        <div class="gsc-card__body">
            <p class="gsc-kicker"><?php echo esc_html(get_post_type($id) === 'post' ? 'Notícias' : (is_array($categories) ? $categories[0]->name : 'Negócio local')); ?></p>
            <h3><a href="<?php echo esc_url(get_permalink($id)); ?>"><?php echo esc_html(get_the_title($id)); ?></a></h3>
            <?php if (is_array($districts)) : ?><p><?php echo esc_html($districts[0]->name); ?></p><?php endif; ?>
            <?php if (get_post_type($id) === GSC_BUSINESS) { gsc_card_hours_contact($id); } ?>
        </div>
    </article>
    <?php
}

add_shortcode('gsc_directory', static function (): string {
    $filters = gsc_location_filters($_GET);
    $page = max(1, absint(gsc_input($_GET, 'pagina')));
    $results = gsc_search_posts($filters, $page);
    ob_start();
    gsc_search_form($filters, 'gsc-search--directory');
    if (!$results->have_posts()) :
        ?>
        <div class="gsc-empty"><h2>Nenhum negócio encontrado</h2><p>Experimente outro nome ou retire um filtro. Se você atende em São Carlos, seu negócio pode fazer parte do guia.</p><a class="gsc-button" href="<?php echo esc_url(gsc_route('cadastro')); ?>">Cadastrar meu negócio</a></div>
        <?php
    else :
        ?><p class="gsc-help">Entre os negócios encontrados, a ordem de prioridade é Premium, Básico e Free.</p>
        <div class="gsc-card-grid"><?php
        foreach ($results->posts as $item) {
            gsc_business_card($item->ID);
        }
        ?></div><?php
        $links = paginate_links([
            'base' => str_replace('999999999', '%#%', esc_url_raw(gsc_route('explorar', [
                'busca' => $filters['text'], 'categoria' => $filters['category'], 'bairro' => $filters['district'], 'servico' => $filters['service'], 'pagina' => 999999999,
            ]))),
            'format' => '', 'current' => $page, 'total' => $results->max_num_pages, 'type' => 'list',
        ]);
        if ($links) {
            echo '<nav class="gsc-pagination" aria-label="Páginas de resultados">' . wp_kses_post($links) . '</nav>';
        }
    endif;
    return ob_get_clean();
});

add_shortcode('gsc_news', static function (): string {
    $page = max(1, absint(gsc_input($_GET, 'pagina')));
    $news = new WP_Query(['post_type' => 'post', 'post_status' => 'publish', 'paged' => $page, 'posts_per_page' => 9]);
    ob_start();
    if (!$news->have_posts()) {
        echo '<div class="gsc-empty"><p>Novas matérias sobre São Carlos serão publicadas aqui.</p></div>';
    } else {
        echo '<div class="gsc-card-grid">';
        foreach ($news->posts as $item) {
            gsc_business_card($item->ID);
        }
        echo '</div>';
        echo wp_kses_post((string) paginate_links([
            'base' => str_replace('999999999', '%#%', esc_url_raw(gsc_route('noticias', ['pagina' => 999999999]))),
            'format' => '', 'current' => $page, 'total' => $news->max_num_pages,
        ]));
    }
    return ob_get_clean();
});
