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
    $week = function_exists('gsc_weekly_hours') ? gsc_weekly_hours($id) : [];
    $share_url = get_post_status($id) === 'publish' && get_post_field('post_password', $id) === '' ? get_permalink($id) : '';
    $whatsapp = $links['whatsapp'][1] ?? '';
    if ($share_url && $whatsapp) {
        unset($links['whatsapp']);
    }
    $maps_url = $share_url && $public['address'] !== '' ? 'https://www.google.com/maps/search/?' . http_build_query([
        'api' => 1, 'query' => $title . ', ' . $public['address'],
    ], '', '&', PHP_QUERY_RFC3986) : '';
    $category = get_the_term_list($id, GSC_CATEGORY, '', ' · ');
    $district = get_the_term_list($id, GSC_DISTRICT, '', ' · ');
    ?>
    <article>
        <header class="gsc-page-head">
            <?php if (is_string($category)) : ?><p class="gsc-kicker"><?php echo wp_kses_post($category); ?></p><?php endif; ?>
            <h1><?php the_title(); ?></h1>
            <?php if (is_string($district)) : ?><p><?php echo wp_kses_post($district); ?> · São Carlos, SP</p><?php endif; ?>
            <?php if ($share_url) : ?>
                <div class="gsc-profile-actions" data-gsc-share data-share-title="<?php echo esc_attr($title); ?>" data-share-url="<?php echo esc_url($share_url); ?>">
                    <?php if ($whatsapp) : ?><a class="gsc-button" data-gsc-contact="whatsapp" href="<?php echo esc_url($whatsapp); ?>" rel="noopener">Falar no WhatsApp</a><?php endif; ?>
                    <?php if ($maps_url) : ?><a class="gsc-button gsc-button--dark" href="<?php echo esc_url($maps_url); ?>">Abrir no Google Maps</a><?php endif; ?>
                    <button class="gsc-button gsc-button--outline" type="button" data-gsc-share-native hidden>Compartilhar</button>
                    <a class="gsc-button gsc-button--outline" href="<?php echo esc_url('https://wa.me/?text=' . rawurlencode($title . ' ' . $share_url)); ?>">Enviar no WhatsApp</a>
                    <button class="gsc-button gsc-button--outline" type="button" data-gsc-share-copy hidden>Copiar link</button>
                    <label class="gsc-profile-actions__manual" data-gsc-share-manual hidden>Link do perfil
                        <input type="url" readonly value="<?php echo esc_url($share_url); ?>">
                    </label>
                    <p class="gsc-profile-actions__status" role="status"></p>
                </div>
            <?php endif; ?>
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
                <?php if ($week) : ?>
                    <section class="gsc-profile-hours" aria-labelledby="gsc-profile-hours-title">
                        <h3 id="gsc-profile-hours-title">Horários de funcionamento</h3>
                        <dl>
                            <?php foreach (gsc_weekdays() as $day => $label) : ?>
                                <?php if (isset($week[$day])) : ?>
                                    <div><dt><?php echo esc_html($label); ?></dt><dd><?php echo implode('<br>', array_map('esc_html', gsc_hours_lines($week[$day]))); ?></dd></div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </dl>
                    </section>
                <?php elseif ($public['hours']) : ?><p><strong>Horário</strong><br><?php echo esc_html($public['hours']); ?></p><?php endif; ?>
                <?php if ($links) : ?><div class="gsc-actions gsc-contact-links"><?php foreach ($links as $key => [$label, $url]) : ?>
                    <a class="gsc-button gsc-button--outline" data-gsc-contact="<?php echo esc_attr($key); ?>" href="<?php echo esc_url($url); ?>" rel="noopener"><?php echo esc_html($key === 'whatsapp' ? 'Falar no WhatsApp' : $label); ?></a>
                <?php endforeach; ?></div>
                <?php elseif (!$whatsapp) : ?><p>Este perfil ainda não disponibilizou um canal de contato.</p><?php endif; ?>
                <?php if ($public['point']) : ?><p><a href="<?php echo esc_url(gsc_theme_url('mapa', ['busca' => $title])); ?>">Ver no mapa</a></p><?php endif; ?>
            </aside>
        </div>
    </article>
<?php endwhile; ?>
</div>
<?php get_footer(); ?>
