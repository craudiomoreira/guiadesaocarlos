<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="manifest" href="<?php echo esc_url(get_theme_file_uri('assets/manifest.json')); ?>">
    <?php if (!get_site_icon_url()) : ?>
        <link rel="apple-touch-icon" href="<?php echo esc_url(get_theme_file_uri('assets/icons/guia-192.png')); ?>">
    <?php endif; ?>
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
                $primary_links = ['' => 'Início', 'explorar' => 'Explorar', 'mapa' => 'Mapa', 'agenda' => 'Agenda', 'noticias' => 'Notícias'];
                $plans_page = get_page_by_path('planos');
                if ($plans_page && $plans_page->post_status === 'publish') {
                    $primary_links['planos'] = 'Planos';
                }
                gsc_theme_nav($primary_links);
            } ?>
        </nav>
        <div class="gsc-header__actions">
            <a class="gsc-header__login" href="<?php echo esc_url(gsc_theme_url(is_user_logged_in() ? 'painel' : 'entrar')); ?>"><?php echo is_user_logged_in() ? 'Meu painel' : 'Entrar'; ?></a>
            <a class="gsc-button gsc-button--dark" href="<?php echo esc_url(gsc_theme_url(is_user_logged_in() ? 'painel' : 'cadastro')); ?>">Cadastrar meu negócio</a>
        </div>
    </header>
    <?php if (!is_page(['cadastro', 'entrar', 'recuperar-senha', 'painel', 'checkout', 'planos'])) : ?>
    <dialog id="atalho-guia" class="gsc-home-shortcut" aria-labelledby="gsc-shortcut-title" aria-describedby="gsc-shortcut-description" data-gsc-home-shortcut>
        <button type="button" class="gsc-home-shortcut__close" data-gsc-shortcut-close aria-label="Fechar">×</button>
        <div class="gsc-home-shortcut__summary">
            <img src="<?php echo esc_url(get_theme_file_uri('assets/icons/guia-192.png')); ?>" width="48" height="48" alt="" decoding="async" loading="lazy">
            <div>
                <h2 id="gsc-shortcut-title">Guia na sua tela inicial</h2>
                <p id="gsc-shortcut-description">Adicione um atalho para abrir o Guia de São Carlos com um toque.</p>
            </div>
        </div>
        <div class="gsc-home-shortcut__actions">
            <button class="gsc-button" data-gsc-shortcut-primary type="button" aria-controls="gsc-home-shortcut-steps" aria-expanded="false">Como adicionar</button>
            <button class="gsc-button gsc-button--outline" data-gsc-shortcut-close type="button">Não mostrar novamente</button>
        </div>
        <div id="gsc-home-shortcut-steps" class="gsc-home-shortcut__steps" tabindex="-1" hidden>
            <?php if (!is_front_page()) : ?>
            <p><a href="<?php echo esc_url(home_url('/#atalho-guia')); ?>">Abrir a página inicial do Guia</a> para salvar o atalho principal.</p>
            <?php endif; ?>
            <p data-gsc-shortcut-in-app hidden>Se abriu o Guia dentro de outro app, use o menu desse app para abri-lo no navegador do celular.</p>
            <div data-gsc-shortcut-os="android" hidden>
                <strong>Android · Chrome</strong>
                <ol>
                    <li>Toque no menu de três pontos do Chrome.</li>
                    <li>Toque em <strong>Instalar e criar atalho</strong> e escolha <strong>Instalar</strong> ou <strong>Criar atalho</strong>. Em algumas versões aparece <strong>Adicionar à tela inicial</strong>.</li>
                    <li>Confirme a escolha no celular.</li>
                </ol>
            </div>
            <div data-gsc-shortcut-os="ios" hidden>
                <strong>iPhone ou iPad</strong>
                <ol>
                    <li>Abra o Guia no Safari e toque em <strong>Compartilhar</strong>. Em alguns layouts, essa opção fica no menu da página.</li>
                    <li>Role a lista e toque em <strong>Adicionar à Tela de Início</strong>.</li>
                    <li>Toque em <strong>Adicionar</strong>.</li>
                </ol>
            </div>
            <div data-gsc-shortcut-os="ios-chrome" hidden>
                <strong>iPhone ou iPad · Chrome</strong>
                <ol>
                    <li>Toque em <strong>Compartilhar</strong> ao lado da barra de endereço.</li>
                    <li>Toque em <strong>Adicionar à tela inicial</strong> e depois em <strong>Adicionar</strong>.</li>
                </ol>
            </div>
        </div>
    </dialog>
    <?php endif; ?>
<main id="conteudo" tabindex="-1">
