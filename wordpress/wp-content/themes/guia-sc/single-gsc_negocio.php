<?php get_header(); ?>
<div class="gsc-content">
<?php while (have_posts()) : the_post();
    $id = get_the_ID();
    $title = get_the_title();
    gsc_theme_breadcrumb($title);
    if (post_password_required()) {
        the_content();
        continue;
    }
    $public = gsc_public_business($id);
    $links = gsc_contact_links($public['contact']);
    $category = get_the_term_list($id, GSC_CATEGORY, '', ' · ');
    $district = get_the_term_list($id, GSC_DISTRICT, '', ' · ');
    ?>
    <article>
        <header class="gsc-page-head">
            <?php if (is_string($category)) : ?><p class="gsc-kicker"><?php echo wp_kses_post($category); ?></p><?php endif; ?>
            <h1><?php the_title(); ?></h1>
            <?php if (is_string($district)) : ?><p><?php echo wp_kses_post($district); ?> · São Carlos, SP</p><?php endif; ?>
        </header>
        <div class="gsc-profile">
            <div class="gsc-entry">
                <?php if (has_post_thumbnail()) { the_post_thumbnail('large', ['class' => 'gsc-entry-cover']); } ?>
                <?php the_content(); ?>
                <?php if ($public['services']) : ?><h2>Serviços</h2><p><?php echo nl2br(esc_html($public['services'])); ?></p><?php endif; ?>
                <?php $gallery = gsc_profile($id)['gallery']; if ($gallery) : ?>
                    <h2>Fotos</h2><div class="gsc-gallery"><?php foreach ($gallery as $photo) { echo wp_get_attachment_image((int) $photo, 'medium', false, ['loading' => 'lazy']); } ?></div>
                <?php endif; ?>
            </div>
            <aside class="gsc-panel">
                <h2>Informações do negócio</h2>
                <?php if ($public['address']) : ?><p><strong>Endereço</strong><br><?php echo esc_html($public['address']); ?></p><?php endif; ?>
                <?php if ($public['area']) : ?><p><strong>Área de atendimento</strong><br><?php echo esc_html($public['area']); ?></p><?php endif; ?>
                <?php if ($public['hours']) : ?><p><strong>Horário</strong><br><?php echo esc_html($public['hours']); ?></p><?php endif; ?>
                <?php if ($links) : ?><div class="gsc-actions gsc-contact-links"><?php foreach ($links as $key => [$label, $url]) : ?>
                    <a class="gsc-button gsc-button--outline" data-gsc-contact="<?php echo esc_attr($key); ?>" href="<?php echo esc_url($url); ?>" rel="noopener"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?></div>
                <?php else : ?><p>Este perfil ainda não disponibilizou um canal de contato.</p><?php endif; ?>
                <?php if ($public['point']) : ?><p><a href="<?php echo esc_url(gsc_theme_url('mapa', ['busca' => $title])); ?>">Ver no mapa</a></p><?php endif; ?>
            </aside>
        </div>
    </article>
<?php endwhile; ?>
</div>
<?php get_footer(); ?>
