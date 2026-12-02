<?php get_header(); ?>
<div class="gsc-content">
    <?php while (have_posts()) : the_post();
        $title = get_the_title();
        gsc_theme_breadcrumb($title);
        ?>
        <article class="gsc-page">
            <header class="gsc-page-head"><h1><?php the_title(); ?></h1>
                <?php if (is_page('explorar')) : ?><p>Encontre comércio, profissionais e serviços em São Carlos, SP.</p><?php endif; ?>
            </header>
            <div class="gsc-entry"><?php the_content(); ?></div>
        </article>
    <?php endwhile; ?>
</div>
<?php get_footer(); ?>
