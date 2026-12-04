# Melhorias de menu e completude — 04/12/2026

## Celular

- Menu principal em painel lateral modal até 900 px, com links de pelo menos 48 px, foco contido pelo dialog nativo e bloqueio de rolagem do fundo.
- Fecha pelo botão, Escape, fundo, escolha de um link e gesto horizontal para a direita. A abertura usa o botão Menu para evitar conflito com gestos nativos do navegador.
- Sem suporte a dialog ou sem JavaScript, mantém a navegação original visível.

## Desktop

- Navegação permanece visível. Entre 901 e 1180 px passa para uma segunda linha, corrigindo o transbordamento observado em 901 px na prévia.
- A lista de campos faltantes, antes em texto pequeno, agora recebe destaque e links para a edição tanto no desktop quanto no celular.

## Perfil

- Cartão do negócio lista cada pendência em link próprio.
- Início da edição mostra a porcentagem e links para os campos, atualizados durante o preenchimento.
- Contato visível informa que é necessário preencher um contato e marcar Exibir.
- Não altera requisitos de publicação nem autorizações de contato.

## Conferência realizada

- Sintaxe JavaScript: node --check nos dois arquivos alterados; git diff --check sem erros.
- Prévia local de componentes usando os scripts e o CSS reais, com formulário de dados fictícios (não é uma instalação WordPress).
- Larguras: 320, 390, 430, 900, 901, 1024, 1180 e 1440 px. Sem transbordamento horizontal após ajuste; 901 px também conferido isoladamente.
- Menu: abertura modal, links de 48 px, fechamento por botão/Escape/escolha de link; retorno ao menu de desktop e liberação da rolagem ao mudar de largura.
- Pendências: link leva foco ao WhatsApp; preenchimento de contato visível, horários e serviços atualiza 63% para 100% e remove pendências.
- Gesto por toque implementado, ainda sem validação em aparelho físico.

## Limites e publicação

- Os dois arquivos PHP passaram pelo analisador sintático php-parser (PHP 8.3). Não há PHP CLI local; após o deploy, páginas públicas e o painel autenticado renderizaram normalmente.
- Publicado no WordPress e enviado à main do GitHub na revisão de código 4da35d5. Cinco backups DPAPI validados; cinco hashes conferidos e cache limpo.
- Conferência de produção: menu em 390 px, desktop 1024/1440 px sem overflow, pendência Serviços no painel leva foco ao campo correto, resumo no início da edição exibe 88%. Nenhum perfil real foi salvo durante a conferência.
- Tema 1.0.13; plugin principal 1.1.13 para atualizar o cache dos assets na futura publicação.
