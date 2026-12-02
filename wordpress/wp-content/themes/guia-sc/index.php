<?php get_header(); ?>
<div class="gsc-content">
    <?php while (have_posts()) : the_post(); ?>
        <article class="gsc-page">
        <?php if (is_singular()) : gsc_theme_breadcrumb(get_the_title()); endif; ?>
        <header class="gsc-page-head">
            <?php if (is_singular()) : ?><h1><?php the_title(); ?></h1>
            <?php else : ?><h2><a href="<?php echo esc_url(get_permalink()); ?>"><?php the_title(); ?></a></h2><?php endif; ?>
        </header>
        <?php if (has_post_thumbnail()) { the_post_thumbnail('large', ['class' => 'gsc-entry-cover']); } ?>
        <div class="gsc-entry"><?php if (is_singular()) { the_content(); } else { the_excerpt(); } ?></div>
        </article>
    <?php endwhile; ?>
    <?php the_posts_pagination(); ?>
</div>
<?php get_footer(); ?>
