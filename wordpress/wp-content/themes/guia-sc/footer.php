</main>
<footer class="gsc-footer">
    <div class="gsc-footer__main">
        <div><?php gsc_theme_brand(); ?><p>Comércio, serviços e agenda em São Carlos, SP.</p></div>
        <nav aria-label="Sobre e suporte">
            <?php if (has_nav_menu('footer')) {
                wp_nav_menu(['theme_location' => 'footer', 'container' => false, 'menu_class' => 'gsc-nav-list', 'fallback_cb' => false]);
            } else {
                gsc_theme_nav(['sobre' => 'Sobre', 'contato' => 'Contato', 'ajuda' => 'Ajuda', 'termos' => 'Termos', 'privacidade' => 'Privacidade']);
            } ?>
        </nav>
    </div>
    <div class="gsc-footer__bottom">
        <span>© <?php echo esc_html(wp_date('Y')); ?> <?php echo esc_html(gsc_theme_name()); ?></span>
        <?php $plans_page = get_page_by_path('planos'); ?>
        <?php if ($plans_page && $plans_page->post_status === 'publish') : ?>
            <a href="<?php echo esc_url(gsc_theme_url('planos')); ?>">Planos para anunciantes</a>
        <?php endif; ?>
        <a href="<?php echo esc_url(home_url('/#atalho-guia')); ?>" data-gsc-home-shortcut-link hidden>Adicionar Guia à tela inicial</a>
        <?php if (function_exists('gsc_options')) : ?>
        <div class="gsc-consent" data-gsc-consent>
            <button type="button" data-gsc-edit-consent hidden>Preferências de privacidade</button>
            <div data-gsc-choices hidden>
                <p>Autoriza métricas opcionais para ajudar a entender como o Guia é usado?</p>
                <button type="button" data-gsc-decision="yes">Permitir métricas</button>
                <button type="button" data-gsc-decision="no">Usar só o essencial</button>
            </div>
        </div>
        <?php endif; ?>
    </div>
</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
