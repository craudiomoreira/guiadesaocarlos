<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="gsc-skip" href="#conteudo">Ir para o conteúdo</a>
<div class="gsc-site">
    <header class="gsc-header">
        <?php gsc_theme_brand(); ?>
        <button type="button" class="gsc-menu-toggle" aria-controls="gsc-primary-nav" aria-expanded="false" hidden>Menu<span aria-hidden="true"></span></button>
        <nav id="gsc-primary-nav" class="gsc-primary-nav" aria-label="Navegação principal">
            <?php if (has_nav_menu('primary')) {
                wp_nav_menu(['theme_location' => 'primary', 'container' => false, 'menu_class' => 'gsc-nav-list', 'fallback_cb' => false]);
            } else {
                gsc_theme_nav(['' => 'Início', 'explorar' => 'Explorar', 'mapa' => 'Mapa', 'agenda' => 'Agenda', 'noticias' => 'Notícias']);
            } ?>
        </nav>
        <div class="gsc-header__actions">
            <a class="gsc-header__login" href="<?php echo esc_url(gsc_theme_url(is_user_logged_in() ? 'painel' : 'entrar')); ?>"><?php echo is_user_logged_in() ? 'Meu painel' : 'Entrar'; ?></a>
            <a class="gsc-button gsc-button--dark" href="<?php echo esc_url(gsc_theme_url(is_user_logged_in() ? 'painel' : 'cadastro')); ?>">Cadastrar meu negócio</a>
        </div>
    </header>
<main id="conteudo" tabindex="-1">
