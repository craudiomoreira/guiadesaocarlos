<?php get_header(); ?>
<div class="gsc-content">
<?php $term = get_queried_object(); gsc_theme_breadcrumb($term->name); ?>
<header class="gsc-page-head"><h1><?php single_term_title(); ?></h1><p>Explore <?php echo esc_html($term->name); ?> em São Carlos, SP.</p></header>
<?php if (in_array($term->taxonomy, ['gsc_categoria', 'gsc_bairro'], true) && function_exists('gsc_search_form')) {
    gsc_search_form([$term->taxonomy === 'gsc_categoria' ? 'category' : 'district' => $term->slug], 'gsc-search--directory');
} ?>
<?php if (have_posts()) : ?>
    <div class="gsc-card-grid"><?php while (have_posts()) : the_post();
        if (function_exists('gsc_event_card') && get_post_type() === GSC_EVENT) {
            gsc_event_card(get_post());
        } elseif (function_exists('gsc_business_card')) {
            gsc_business_card(get_the_ID());
        }
    endwhile; ?></div>
    <?php the_posts_pagination(); ?>
<?php else : ?>
    <section class="gsc-empty"><h2>Nenhum resultado disponível</h2><p>Explore outras categorias ou busque por nome e bairro.</p><a class="gsc-button" href="<?php echo esc_url(gsc_theme_url('explorar')); ?>">Explorar diretório</a></section>
<?php endif; ?>
</div>
<?php get_footer(); ?>
