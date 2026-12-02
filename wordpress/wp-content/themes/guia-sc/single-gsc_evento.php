<?php get_header(); ?>
<div class="gsc-content">
<?php while (have_posts()) : the_post(); gsc_theme_breadcrumb(get_the_title()); ?>
    <article>
        <header class="gsc-page-head"><p class="gsc-kicker">Agenda de São Carlos</p><h1><?php the_title(); ?></h1></header>
        <?php if (post_password_required()) { the_content(); continue; } ?>
        <?php $event = gsc_event_fields(get_the_ID()); ?>
        <div class="gsc-profile">
            <div class="gsc-entry">
                <?php if (has_post_thumbnail()) { the_post_thumbnail('large', ['class' => 'gsc-entry-cover']); } ?>
                <?php if ($event['state'] === 'canceled') : ?><p class="gsc-notice">Evento cancelado pelo organizador.</p>
                <?php elseif ($event['state'] === 'changed') : ?><p class="gsc-notice">A programação foi alterada. Confira a confirmação na fonte oficial.</p>
                <?php elseif (($event['end'] ?: $event['start']) < time()) : ?><p class="gsc-notice">Evento encerrado.</p><?php endif; ?>
                <?php if ($event['note']) : ?><p><?php echo esc_html($event['note']); ?></p><?php endif; ?>
                <?php the_content(); ?>
            </div>
            <aside class="gsc-panel"><h2>Data e local</h2>
                <p><?php echo esc_html(gsc_event_date($event)); ?><br><?php echo esc_html($event['place']); ?></p>
                <p><strong>Organização</strong><br><?php echo esc_html($event['organizer']); ?></p>
                <div class="gsc-actions">
                    <a class="gsc-button" href="<?php echo esc_url($event['link']); ?>">Site do evento</a>
                    <a href="<?php echo esc_url($event['source']); ?>">Consultar fonte</a>
                </div>
            </aside>
        </div>
    </article>
<?php endwhile; ?>
</div>
<?php get_footer(); ?>
