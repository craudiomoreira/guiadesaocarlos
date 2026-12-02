<?php get_header(); ?>
<section class="gsc-content gsc-content--narrow">
    <div class="gsc-empty">
        <h1>Página não encontrada</h1>
        <p>Você pode voltar ao início ou procurar um negócio no diretório.</p>
        <div class="gsc-actions">
            <a class="gsc-button" href="<?php echo esc_url(gsc_theme_url('explorar')); ?>">Buscar no Guia</a>
            <a href="<?php echo esc_url(home_url('/')); ?>">Voltar ao início</a>
        </div>
    </div>
</section>
<?php get_footer(); ?>
