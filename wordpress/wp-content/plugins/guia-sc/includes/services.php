<?php

defined('ABSPATH') || exit;

function gsc_service_catalog(): array {
    return [
        'automotivo' => [
            'Mecânica', 'Lavagem de carros', 'Funilaria e pintura', 'Elétrica automotiva',
            'Pneus e alinhamento', 'Troca de óleo', 'Martelinho de ouro', 'Estética automotiva',
            'Higienização interna', 'Polimento e vitrificação', 'Ar-condicionado automotivo', 'Suspensão e freios',
            'Injeção eletrônica', 'Vidros e películas', 'Som e acessórios', 'Guincho',
            'Autopeças', 'Serviços para motos', 'Vistoria veicular', 'Chaveiro automotivo',
            'Câmbio e transmissão', 'Baterias',
        ],
        'beleza-e-bem-estar' => [
            'Cabeleireiro', 'Barbearia', 'Manicure e pedicure', 'Estética',
            'Massagem', 'Depilação', 'Design de sobrancelhas', 'Extensão de cílios',
            'Maquiagem', 'Podologia', 'Estética facial', 'Estética corporal',
            'Spa', 'Tatuagem e piercing', 'Tranças e penteados', 'Micropigmentação',
        ],
        'casa-e-servicos' => [
            'Elétrica', 'Hidráulica', 'Pintura', 'Limpeza',
            'Marcenaria', 'Reformas', 'Alvenaria', 'Gesso e drywall',
            'Serralheria', 'Vidraçaria', 'Telhados e calhas', 'Impermeabilização',
            'Jardinagem', 'Dedetização', 'Mudanças e fretes', 'Montagem de móveis',
            'Instalação de ar-condicionado', 'Conserto de eletrodomésticos', 'Chaveiro', 'Energia solar',
            'Limpeza de piscina', 'Tapeçaria', 'Segurança eletrônica', 'Lavanderia',
            'Costura e ajustes', 'Cuidados para pets',
        ],
        'compras' => [
            'Moda e acessórios', 'Presentes', 'Casa e decoração', 'Mercado',
            'Produtos para pets', 'Calçados', 'Ótica', 'Papelaria',
            'Livraria', 'Floricultura', 'Materiais de construção', 'Móveis',
            'Eletrodomésticos', 'Eletrônicos', 'Informática', 'Farmácia',
            'Produtos naturais', 'Açougue', 'Hortifrúti', 'Brechó',
            'Artigos esportivos', 'Brinquedos', 'Cosméticos', 'Joias e relógios',
            'Artigos para festas', 'Bebidas', 'Artesanato',
        ],
        'educacao' => [
            'Aulas particulares', 'Idiomas', 'Reforço escolar', 'Cursos profissionalizantes',
            'Música', 'Educação infantil', 'Escola de ensino básico', 'Ensino superior',
            'Preparatório para vestibular e concursos', 'Informática', 'Dança', 'Artes',
            'Esportes', 'Educação especial', 'Orientação pedagógica', 'Alfabetização',
            'Cursos online',
        ],
        'gastronomia' => [
            'Restaurante', 'Lanches', 'Pizzaria', 'Padaria',
            'Cafeteria', 'Confeitaria', 'Hamburgueria', 'Churrascaria',
            'Comida japonesa', 'Comida brasileira', 'Comida vegetariana e vegana', 'Marmitas',
            'Sorveteria', 'Bar', 'Buffet', 'Salgados',
            'Doces e bolos', 'Cozinha por encomenda', 'Food truck', 'Rotisseria',
            'Comida regional',
        ],
        'profissionais' => [
            'Contabilidade', 'Advocacia', 'Arquitetura', 'Consultoria',
            'Fotografia', 'Engenharia', 'Design', 'Marketing',
            'Publicidade', 'Produção de vídeo', 'Tradução', 'Corretagem de imóveis',
            'Seguros', 'Assessoria financeira', 'Assessoria de eventos', 'Despachante',
            'Serviços administrativos', 'Projetos de interiores', 'Topografia', 'Recursos humanos',
        ],
        'saude' => [
            'Clínica médica', 'Odontologia', 'Psicologia', 'Fisioterapia',
            'Nutrição', 'Veterinária', 'Enfermagem', 'Fonoaudiologia',
            'Terapia ocupacional', 'Exames laboratoriais', 'Diagnóstico por imagem', 'Pediatria',
            'Ginecologia', 'Cardiologia', 'Dermatologia', 'Oftalmologia',
            'Ortopedia', 'Psiquiatria', 'Medicina do trabalho', 'Atendimento domiciliar',
            'Reabilitação', 'Clínica popular',
        ],
        'tecnologia' => [
            'Assistência técnica', 'Desenvolvimento de software', 'Criação de sites', 'Redes e infraestrutura',
            'Conserto de celulares', 'Conserto de computadores', 'Suporte de TI', 'Hospedagem de sites',
            'Internet e telecomunicações', 'Automação', 'Segurança da informação', 'Recuperação de dados',
            'Sistemas de gestão', 'Comércio eletrônico', 'Impressão 3D', 'Consultoria em TI',
        ],
        'turismo-e-lazer' => [
            'Hospedagem', 'Passeios e visitas', 'Eventos', 'Esportes e recreação',
            'Agência de viagens', 'Hotelaria', 'Turismo rural', 'Ecoturismo',
            'Guia de turismo', 'Transporte turístico', 'Espaço para festas', 'Recreação infantil',
            'Parques e trilhas', 'Cinema', 'Teatro', 'Museus e centros culturais',
            'Música ao vivo', 'Academias', 'Escolas de esporte', 'Aluguel de equipamentos',
        ],
    ];
}

function gsc_service_options(string $category): array {
    if ($category === '') {
        return [];
    }
    $labels = gsc_service_catalog()[$category] ?? [];
    $options = array_combine(array_map('sanitize_title', $labels), $labels);
    $term = get_term_by('slug', $category, GSC_CATEGORY);
    if ($term instanceof WP_Term) {
        foreach (get_term_meta($term->term_id) as $key => $values) {
            if (str_starts_with($key, '_gsc_service_') && !empty($values[0])) {
                $options[substr($key, strlen('_gsc_service_'))] ??= $values[0];
            }
        }
    }
    return $options;
}

function gsc_services_from_form(array $input, string $category = ''): string {
    $custom = sanitize_textarea_field(gsc_input($input, 'services'));
    $selected = $input['service_choices'] ?? [];
    if ($category === '') {
        $term = get_term(absint(gsc_input($input, 'category')), GSC_CATEGORY);
        $category = $term instanceof WP_Term ? $term->slug : '';
    }
    if (!$selected || !is_array($selected)) {
        return $custom;
    }
    $labels = array_intersect_key(gsc_service_options($category), array_flip(array_filter($selected, 'is_string')));
    $lines = preg_split('/\R/u', $custom) ?: [];
    return implode("\n", array_unique(array_filter([...$labels, ...$lines], static fn ($value) => $value !== '')));
}

function gsc_services_data(): string {
    $catalog = [];
    foreach (gsc_terms(GSC_CATEGORY) as $term) {
        $catalog[$term->slug] = gsc_service_options($term->slug);
    }
    wp_enqueue_script('gsc-services', plugins_url('assets/services.js', GSC_PLUGIN), [], GSC_VERSION, true);
    return (string) wp_json_encode($catalog);
}

add_action('admin_menu', static function (): void {
    add_submenu_page('edit.php?post_type=' . GSC_BUSINESS, 'Serviços por categoria', 'Serviços por categoria',
        'manage_gsc_directory', 'gsc-services', 'gsc_services_admin');
});

add_action('admin_post_gsc_add_service', static function (): void {
    if (!current_user_can('manage_gsc_directory')) {
        wp_die('Acesso restrito.', '', ['response' => 403]);
    }
    check_admin_referer('gsc_add_service');
    $term = get_term(absint(gsc_input($_POST, 'category')), GSC_CATEGORY);
    $label = sanitize_text_field(gsc_input($_POST, 'label'));
    $slug = sanitize_title($label);
    $result = 'invalid';
    if ($term instanceof WP_Term && $slug !== '' && mb_strlen($label) <= 80) {
        if (isset(gsc_service_options($term->slug)[$slug])) {
            $result = 'duplicate';
        } else {
            $saved = add_term_meta($term->term_id, '_gsc_service_' . $slug, wp_slash($label), true);
            $result = is_int($saved) ? 'added' : 'invalid';
        }
    }
    wp_safe_redirect(add_query_arg(['post_type' => GSC_BUSINESS, 'page' => 'gsc-services', 'result' => $result], admin_url('edit.php')));
    exit;
});

function gsc_services_admin(): void {
    $terms = gsc_terms(GSC_CATEGORY);
    $messages = ['added' => 'Serviço adicionado.', 'duplicate' => 'Já existe um serviço com esse nome nesta categoria.', 'invalid' => 'Não foi possível adicionar o serviço. Confira a categoria e o nome.'];
    $message = $messages[gsc_input($_GET, 'result')] ?? '';
    ?>
    <div class="wrap">
        <h1>Serviços por categoria</h1>
        <?php if ($message !== '') : ?><div class="notice notice-info"><p><?php echo esc_html($message); ?></p></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="gsc_add_service">
            <?php wp_nonce_field('gsc_add_service'); ?>
            <label>Categoria <select name="category" required>
                <option value="">Selecione</option>
                <?php foreach ($terms as $term) : ?>
                    <option value="<?php echo esc_attr((string) $term->term_id); ?>"><?php echo esc_html($term->name); ?></option>
                <?php endforeach; ?>
            </select></label>
            <label>Novo serviço <input name="label" maxlength="80" required></label>
            <?php submit_button('Adicionar serviço'); ?>
        </form>
        <?php foreach ($terms as $term) : ?>
            <h2><?php echo esc_html($term->name); ?></h2>
            <p><?php echo esc_html(implode(' · ', gsc_service_options($term->slug))); ?></p>
        <?php endforeach; ?>
    </div>
    <?php
}
