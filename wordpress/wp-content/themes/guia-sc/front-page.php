<?php get_header(); ?>
<section class="gsc-hero" aria-labelledby="gsc-hero-title">
    <picture class="gsc-hero__image">
        <img src="<?php echo esc_url(gsc_theme_local_asset('praca-xv.webp')); ?>" alt="" width="1850" height="1388" fetchpriority="high" decoding="async">
    </picture>
    <div class="gsc-hero__content">
        <p class="gsc-place"><span class="gsc-pin" aria-hidden="true"></span> São Carlos, SP</p>
        <h1 id="gsc-hero-title">Encontre o melhor<br class="gsc-desktop-break"> de <em>São Carlos.</em></h1>
        <p>Descubra bons lugares, encontre quem faz e acompanhe o que acontece na cidade.</p>
    </div>
    <?php if (function_exists('gsc_search_form')) { gsc_search_form([], 'gsc-search--hero'); } ?>
    <a class="gsc-hero__credit" href="https://commons.wikimedia.org/wiki/File:S%C3%A3o_Carlos_-_Pra%C3%A7a_XV_%C3%A0_noite_02.jpg" aria-label="Foto da Praça XV por Sintegrity, Wikimedia Commons">Praça XV · Sintegrity</a>
</section>

<div class="gsc-home-content">
    <nav class="gsc-shortcuts" aria-label="Explore o guia">
        <?php foreach ([
            ['explorar', '⌕', 'Negócios locais', 'Comércio e serviços', 'purple'],
            ['mapa', '⌖', 'Mapa da cidade', 'Encontre por localização', 'blue'],
            ['agenda', '◷', 'Agenda local', 'Veja o que vai acontecer', 'pink'],
            ['fim-de-semana', '✦', 'Fim de semana', 'Descubra o que fazer', 'orange'],
        ] as [$slug, $icon, $label, $detail, $color]) : ?>
        <a class="gsc-shortcut" href="<?php echo esc_url(gsc_theme_url($slug)); ?>">
            <span class="gsc-glyph gsc-glyph--<?php echo esc_attr($color); ?>" aria-hidden="true"><?php echo esc_html($icon); ?></span>
            <span><strong><?php echo esc_html($label); ?></strong><small><?php echo esc_html($detail); ?></small></span>
        </a>
        <?php endforeach; ?>
    </nav>

    <?php do_action('gsc_home_after_shortcuts'); ?>

    <section class="gsc-intro gsc-home-section" aria-labelledby="gsc-intro-title">
        <div class="gsc-intro__copy">
            <p class="gsc-kicker">Feito para São Carlos</p>
            <h2 id="gsc-intro-title">Um guia para<br> viver a nossa cidade.</h2>
            <p>Do café perto de casa a quem resolve aquele serviço, encontre o que você precisa por bairro ou categoria. E quando chegar o fim de semana, a agenda ajuda a escolher o próximo passeio.</p>
            <a class="gsc-button gsc-button--dark" href="<?php echo esc_url(gsc_theme_url('sobre')); ?>">Conheça o Guia</a>
        </div>
        <figure class="gsc-intro__image">
            <img src="<?php echo esc_url(gsc_theme_local_asset('catedral.webp')); ?>" alt="Cúpula da Catedral de São Carlos vista entre árvores" width="1200" height="900" loading="lazy" decoding="async">
            <figcaption><a href="https://commons.wikimedia.org/wiki/File:Catedral_da_cidade_de_S%C3%A3o_Carlos.jpg">Catedral de São Carlos · Sturm</a></figcaption>
        </figure>
    </section>

    <section class="gsc-home-section" id="categorias" aria-labelledby="gsc-category-title">
        <div class="gsc-section-heading">
            <div><p class="gsc-kicker">Diretório local</p><h2 id="gsc-category-title">Explore por categoria</h2></div>
            <a class="gsc-text-link" href="<?php echo esc_url(gsc_theme_url('explorar')); ?>">Ver todas as categorias</a>
        </div>
        <div class="gsc-category-grid">
        <?php foreach ([
            ['gastronomia', '☕︎', 'Gastronomia', 'Restaurantes, cafeterias e sabores locais', 'orange'],
            ['casa-e-servicos', '⌂', 'Casa e serviços', 'Reparos, reformas e cuidados com a casa', 'purple'],
            ['beleza-e-bem-estar', '✧', 'Beleza e bem-estar', 'Cuidados pessoais e qualidade de vida', 'pink'],
            ['compras', '◇', 'Compras', 'Lojas e comércio de São Carlos', 'blue'],
            ['saude', '✚', 'Saúde', 'Clínicas e profissionais de saúde', 'green'],
            ['turismo-e-lazer', '◎', 'Turismo e lazer', 'Passeios e experiências na cidade', 'yellow'],
        ] as [$slug, $icon, $label, $detail, $color]) :
            $term = function_exists('get_term_by') && taxonomy_exists('gsc_categoria') ? get_term_by('slug', $slug, 'gsc_categoria') : null;
            $url = $term ? get_term_link($term) : null;
            ?>
            <a class="gsc-category gsc-category--<?php echo esc_attr($color); ?>" href="<?php echo esc_url(is_string($url) ? $url : gsc_theme_url('explorar', ['categoria' => $slug])); ?>">
                <span class="gsc-glyph gsc-glyph--<?php echo esc_attr($color); ?>" aria-hidden="true"><?php echo esc_html($icon); ?></span>
                <span><strong><?php echo esc_html($term ? $term->name : $label); ?></strong><small><?php echo esc_html($detail); ?></small></span>
            </a>
        <?php endforeach; ?>
        </div>
    </section>

    <?php
    if (function_exists('gsc_business_card')) :
        $featured = new WP_Query(['post_type' => GSC_BUSINESS, 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => 3, 'no_found_rows' => true, 'gsc_premium_first' => true]);
        if ($featured->have_posts()) :
            ?>
            <section class="gsc-home-section" aria-labelledby="gsc-featured-title">
                <div class="gsc-section-heading"><h2 id="gsc-featured-title">Negócios em destaque</h2><a class="gsc-text-link" href="<?php echo esc_url(gsc_theme_url('explorar')); ?>">Explorar diretório</a></div>
                <div class="gsc-card-grid"><?php foreach ($featured->posts as $item) { gsc_business_card($item->ID); } ?></div>
            </section>
        <?php endif;
    endif;
    ?>

    <section class="gsc-home-section gsc-coming" aria-labelledby="gsc-coming-title">
        <div class="gsc-section-heading">
            <div><p class="gsc-kicker">Agenda de São Carlos</p><h2 id="gsc-coming-title">O que acontece por aqui</h2></div>
            <a class="gsc-text-link" href="<?php echo esc_url(gsc_theme_url('agenda')); ?>">Ver agenda completa</a>
        </div>
        <?php $events = function_exists('gsc_event_query') ? gsc_event_query(3) : null;
        if ($events && $events->have_posts()) : ?>
            <div class="gsc-card-grid"><?php foreach ($events->posts as $item) { gsc_event_card($item); } ?></div>
        <?php else : ?>
            <div class="gsc-event-empty">
                <span class="gsc-glyph gsc-glyph--purple" aria-hidden="true">◷</span>
                <div><h3>Planeje seu fim de semana</h3><p>A curadoria reúne a programação confirmada pelos organizadores em São Carlos.</p></div>
                <a class="gsc-button gsc-button--outline" href="<?php echo esc_url(gsc_theme_url('fim-de-semana')); ?>">Abrir curadoria</a>
            </div>
        <?php endif; ?>
    </section>

    <section class="gsc-home-section gsc-how" aria-labelledby="gsc-how-title">
        <div class="gsc-section-heading"><div><p class="gsc-kicker">Para quem trabalha na cidade</p><h2 id="gsc-how-title">Coloque seu negócio no Guia</h2></div></div>
        <ol class="gsc-steps">
            <li><strong>Crie sua conta</strong><span>Comece com seu nome e e-mail.</span></li>
            <li><strong>Monte seu perfil</strong><span>Adicione categoria, serviços e os contatos que deseja publicar.</span></li>
            <li><strong>Envie para revisão</strong><span>Acompanhe o status pelo painel até a publicação.</span></li>
        </ol>
    </section>

    <section class="gsc-cta" aria-labelledby="gsc-cta-title">
        <div><h2 id="gsc-cta-title">Seu negócio merece ser encontrado.</h2>
        <p>Crie um perfil gratuito para divulgar seu trabalho em São Carlos.
            <?php if (function_exists('gsc_subscriptions_available') && gsc_subscriptions_available()) : ?>
                <a href="<?php echo esc_url(gsc_theme_url('planos')); ?>">Conheça os planos de divulgação</a>.
            <?php elseif (function_exists('gsc_methods') && gsc_methods()) : ?>
                <?php echo esc_html('O destaque Premium está disponível a ' . gsc_plan_price() . '.'); ?>
            <?php endif; ?>
        </p></div>
        <a class="gsc-button gsc-button--white" href="<?php echo esc_url(gsc_theme_url(is_user_logged_in() ? 'painel' : 'cadastro')); ?>">Cadastrar meu negócio</a>
    </section>
</div>
<?php get_footer(); ?>
