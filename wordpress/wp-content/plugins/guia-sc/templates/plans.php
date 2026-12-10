<?php defined('ABSPATH') || exit; ?>
<div class="gsc-plans">
    <section class="gsc-plans-launch" aria-labelledby="gsc-plans-launch-title">
        <div class="gsc-plans-launch__text">
            <h2 id="gsc-plans-launch-title"><em>6 meses grátis</em> na inauguração</h2>
            <p>Divulgue seu negócio ou serviço em São Carlos. Crie sua conta e envie o perfil para revisão. O cadastro grátis dispensa cartão.</p>
            <p>Ao fim da campanha, seu perfil aprovado segue na busca pelo plano Free. A adesão a um plano pago é opcional.</p>
            <div class="gsc-plans-actions">
                <a class="gsc-button gsc-button--dark" href="<?php echo esc_url($registration); ?>"><?php echo is_user_logged_in() ? 'Abrir meu painel' : 'Cadastrar meu negócio'; ?></a>
                <a href="#gsc-plans-compare">Comparar planos</a>
            </div>
        </div>
        <?php if (function_exists('gsc_theme_local_asset')) : ?>
            <figure class="gsc-plans-launch__photo">
                <img src="<?php echo esc_url(gsc_theme_local_asset('catedral.webp')); ?>" alt="Cúpula da Catedral de São Carlos vista entre árvores" width="1200" height="900" decoding="async">
                <figcaption><a href="https://commons.wikimedia.org/wiki/File:Catedral_da_cidade_de_S%C3%A3o_Carlos.jpg">Catedral de São Carlos · Foto de Sturm, CC BY-SA 4.0</a></figcaption>
            </figure>
        <?php endif; ?>
    </section>

    <section id="gsc-plans-compare" aria-labelledby="gsc-plans-compare-title">
        <div class="gsc-plans-heading">
            <h2 id="gsc-plans-compare-title">Planos para o seu negócio</h2>
            <p>Valores mensais por perfil</p>
        </div>
        <p class="gsc-plans-note" id="gsc-plans-billing"><strong>Cobrança mensal automática pelo Mercado Pago.</strong> Você pode cancelar a renovação na sua conta do Mercado Pago.</p>
        <div class="gsc-plans-grid">
            <?php foreach ($plans as $key => $plan) : ?>
                <article class="gsc-plan gsc-plan--<?php echo esc_attr($key); ?>" aria-labelledby="gsc-plan-<?php echo esc_attr($key); ?>">
                    <h3 id="gsc-plan-<?php echo esc_attr($key); ?>"><?php echo esc_html($plan['name']); ?></h3>
                    <p class="gsc-plan__price"><strong><?php echo esc_html($plan['price'] ? 'R$ ' . number_format($plan['price'] / 100, 2, ',', '.') : 'R$ 0'); ?></strong><span>/mês</span></p>
                    <ul class="gsc-plan__features">
                        <?php foreach ($plan['features'] as $feature) : ?><li><?php echo esc_html($feature); ?></li><?php endforeach; ?>
                    </ul>
                    <a class="gsc-button <?php echo $key === 'premium' ? 'gsc-plan__button' : 'gsc-button--outline'; ?>" href="<?php echo esc_url($plan['url']); ?>"<?php if ($key !== 'free') : ?> aria-describedby="gsc-plans-billing gsc-plans-activation"<?php endif; ?>><?php echo esc_html($plan['button']); ?></a>
                </article>
            <?php endforeach; ?>
        </div>
        <p id="gsc-plans-activation" class="gsc-plans-note">
            <?php if ($automatic) : ?>
                Entre no Guia e selecione o perfil publicado que vai receber o plano. Os benefícios são ativados após a confirmação do pagamento pelo Mercado Pago.
            <?php else : ?>
                Depois de assinar, envie o nome do negócio e o e-mail usado na assinatura para a equipe do Guia.
                <a href="<?php echo esc_url('mailto:' . $support . '?subject=' . rawurlencode('Ativação de assinatura no Guia')); ?>">Solicitar ativação</a>
            <?php endif; ?>
        </p>
    </section>
</div>
