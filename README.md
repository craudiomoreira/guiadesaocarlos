# Guia de São Carlos

Portal WordPress para encontrar negócios, profissionais e eventos em São Carlos, SP. O diretório começa vazio. Perfis entram por cadastro manual do responsável ou da equipe e seguem para revisão.

## Componentes

| Componente | Responsabilidade |
| --- | --- |
| wordpress/wp-content/themes/guia-sc | Home, navegação, interface responsiva, páginas internas e dados estruturados |
| wordpress/wp-content/plugins/guia-sc | Diretório, perfis, contas, papéis, moderação, localização, planos, pagamento, mensagens e métricas |
| wordpress/wp-content/plugins/guia-sc-agenda | Agenda, fontes editoriais, curadoria do fim de semana e textos de divulgação |
| wordpress/wp-content/plugins/guia-sc-premium | Banners da página inicial com ordenação e período de exibição |
| wordpress/manifest.json | Inventário SHA-256 dos arquivos publicados |
| tests | Validação em WordPress local com cenários de interface, permissões e pagamentos simulados |

A referência de layout orientou a capa fotográfica, a busca, os cartões de acesso e a chamada final. O tema usa identidade própria, fotos reais da cidade e páginas editáveis no WordPress. O editor do Elementor permanece disponível para conteúdo editorial que o utilize.

## Instalação

1. Prepare uma instalação WordPress 6.6 ou posterior, PHP 8.1 ou posterior com mysqli, cURL, mbstring e fileinfo, MySQL ou MariaDB e HTTPS em produção.
2. Copie os dois plugins e o tema para as respectivas pastas em wp-content. Ative o plugin Guia de São Carlos, o plugin Agenda e o tema, nessa ordem.
3. Configure o idioma Português do Brasil, fuso São Paulo e links permanentes por nome do post. Atualize as regras de rewrite e confirme o suporte a URLs amigáveis no servidor.
4. Em **Configurações → Guia de São Carlos**, defina nome, contatos públicos, limites de anúncios, dias de Premium, preço em centavos e integrações disponíveis.
5. Em **Aparência**, personalize o logo e os menus se for necessário. As páginas iniciais e taxonomias são criadas por slug. Conteúdo existente fica sob decisão editorial e é preservado na ativação.

O guia funciona com plano gratuito e recursos externos opcionais desativados. A página de contato exibe apenas canais definidos pela equipe. Revise os textos iniciais de Termos e Privacidade antes de usar a operação comercial.

### Homologação e testes

Configure uma instalação com WP_ENVIRONMENT_TYPE igual a local. Instale WordPress em .local/wordpress ou defina GSC_TEST_WP_ROOT. Ative os componentes, configure o domínio de teste em 127.0.0.1 ou localhost, ajuste links permanentes e intercepte wp_mail no ambiente local para que a suíte não envie e-mails. Execute com Python e Playwright, usando um Chrome existente em GSC_TEST_CHROME ou Chromium instalado pelo Playwright.

    python -m pip install playwright
    python tests/portal.py
    python scripts/release.py

Variáveis opcionais de teste incluem GSC_TEST_URL, GSC_TEST_PHP e GSC_TEST_WP_CLI. A suíte usa contas e anúncios efêmeros em uma instalação descartável. As capturas ficam em .local/qa.

## Material de operação

- [Configuração e rotinas editoriais](docs/operacao.md)
- [Login com Google e Gmail transacional](docs/google.md)
- [Deploy e rollback](docs/deploy.md)
- [Verificação e cenários de teste](docs/testes.md)
- [Créditos das imagens](docs/creditos.md)
