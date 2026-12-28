# Continuidade do Guia de São Carlos

Atualizado em 05/12/2026. Leia junto com AGENTS.md e confirme o estado atual no Git antes de agir.

## Fila de aprovação de negócios — 10/12/2026

O menu Negócios abre em Fila de aprovação. As fichas pendentes e publicadas têm listas próprias com contadores. O atalho Revisar ficha abre a moderação, e os filtros e demais estados continuam disponíveis.

Guia de São Carlos 1.1.17 publicado e conferido por dois hashes, com dois backups recuperáveis por DPAPI. No WordPress, a entrada padrão mostrou Pendentes (0) e a seção Publicados mostrou quatro fichas. O endereço antigo com Todos preservou a busca ao abrir a fila. Home e Planos responderam HTTP 200. As próximas fichas enviadas pelo site podem ser acompanhadas em Negócios → Fila de aprovação.

## Assinaturas automáticas de São Carlos — 10/12/2026

O WordPress recebeu o fluxo de assinatura por perfil, o painel de validade, a prioridade automática e a publicação do banner do Premium durante o período pago. O Básico permanece em R$ 19,90/mês e o Premium em R$ 39,90/mês. Os dois checkouts existentes de São Carlos abriram com os valores confirmados no Mercado Pago. A campanha gratuita da página de Planos continua disponível.

A homologação simulada conferiu a ativação separada dos perfis Básico e Premium e o perfil Gratuito de controle. A busca exibiu Premium, Básico e Gratuito nessa ordem e o carrossel incluiu apenas o Premium entre os perfis de teste. O teste PHP conferiu aprovação, renovação, cancelamento, estorno e repetição segura. A consulta usa o limite de 10 faturas por página validado no sandbox do Guia de Poços.

Os dez hashes foram verificados no WordPress de São Carlos, com Guia SC 1.1.16 e Destaques Premium 1.0.4. Há nove cópias recuperáveis dos arquivos anteriores, criptografadas por DPAPI. Depois da autorização, São Carlos recebeu uma configuração de assinatura com a credencial da conta vendedora também usada por Poços. A API confirmou os dois planos ativos, a titularidade, os valores, a recorrência mensal e a consulta de faturas. A configuração anterior teve backup privado criptografado.

A ativação automática está ligada em São Carlos. O WordPress confirmou a tabela de assinaturas e o agendamento. Os dois botões da página Planos abrem o fluxo de seleção de perfil e preservam o plano ao redirecionar para o login. Os Termos de Uso exibem a cobrança recorrente e o cancelamento. Nenhuma cobrança real foi iniciada durante a conferência.

Na homologação de São Carlos, o Mercado Pago aprovou os checkouts do Básico a R$ 19,90/mês e do Premium a R$ 39,90/mês com vendedor, comprador e cartão fictícios. A conciliação no WordPress de homologação ativou cada plano no respectivo perfil de teste e mostrou as duas assinaturas ativas no painel dos responsáveis. O perfil gratuito de controle permaneceu sem assinatura ativa. A busca ordenou Premium, Básico e Gratuito, e só o Premium entrou no carrossel. A credencial fictícia foi removida da memória do verificador após a conferência.

## Última entrega

Melhorias solicitadas após dois áudios e um vídeo de teste de cadastro no celular:

- Menu lateral em telas de até 900 px, com links maiores e fechamento por botão, Escape, fundo, seleção e gesto para a direita.
- Pendências destacadas no cartão do negócio, com links para o campo correspondente na edição.
- Resumo de completude no início da edição, atualizado ao preencher.
- Cabeçalho corrigido entre 901 e 1180 px para evitar transbordamento.
- Tema 1.0.13 e plugin principal 1.1.13.

## Conferências

Sintaxe dos dois scripts JavaScript e git diff --check passaram. Prévia local de componentes com dados fictícios conferida entre 320 e 1440 px; links para os campos, atualização de 63% a 100%, menu modal, Escape e navegação conferidos. Não equivale a teste integrado autenticado no WordPress. Mais detalhes em docs/ux-menu-perfil-2026-12-04.md.

## Publicação

Publicada e conferida em 04/12/2026 no WordPress público. Revisão de código: `4da35d58a1ef06d2752a3964611b48afb8afb59a`, já enviada à main do GitHub. Foram atualizados somente os cinco arquivos desta entrega; backups DPAPI validados e hashes remotos conferidos. Tema ativo 1.0.13 e plugin principal 1.1.13. Recibo privado: `.local/deploy-ux-20261204.json`.

Home, cadastro, entrada e diretório responderam HTTP 200. Em produção, menu modal com links de 48 px conferido em 390 px; Escape fecha o painel; desktop 1024/1440 px sem transbordamento. No painel autenticado, a pendência Serviços levou o foco ao campo correto e o resumo no início da edição mostrou 88% e o item faltante. Nenhum perfil real foi salvo ou alterado nessa conferência.

O erro inicial de autenticação foi resolvido interpretando corretamente os campos do arquivo local atualizado. Não houve falha de deploy nem necessidade de rollback. As credenciais continuam privadas e fora do Git.

## Sincronização entre computadores

O usuário trabalha em casa e no trabalho, um por vez, e quer iniciar sempre conferindo GitHub, histórico e pendências. As regras estão em AGENTS.md e devem viajar com o repositório.

A base local do claude-mem recebeu 52 observações do JSON de 04/12/2026, 0 duplicadas e 0 rejeitadas. Memória é local, sem Cloud Sync. O JSON privado está em Documentos/Guia de São Carlos.

Arquivos desktop.ini copiados para .git/refs bloquearam fetch. Foram preservados em .local/git-metadata-quarantine (11 nas referências e outros 267 arquivos no restante do .git). Fetch e git fsck --no-reflogs --no-dangling passaram depois da correção. Não copiar pastas .git entre PCs nem usar Google Drive como pasta de trabalho.

## Próximos passos

1. Confirmar main no GitHub e estado local antes de editar.
2. Retomar a próxima tarefa solicitada pelo usuário; esta entrega de menu/pendências já está publicada.
3. Na próxima oportunidade, testar o gesto em aparelho físico. Atualizar este registro a cada entrega.

## Entrega seguinte — Sympla (04/12/2026)

Implementada importação de um link público da Sympla em Agenda do Guia → Importador de eventos. Cria somente pendentes, valida São Carlos/SP e dados públicos, e deduplica por ID/link. Plugin de Agenda 1.0.1. Lint PHP e testes isolados passaram; página pública real também foi extraída corretamente. Ver docs/sympla.md e tests/sympla.php. Publicado no WordPress e enviado ao GitHub na revisão de código ff38c7149a74ce00f74a0bcecf843289f22e8b34. Três arquivos conferidos por hash, dois backups DPAPI validados e páginas públicas HTTP 200. Recibo privado .local/deploy-sympla-20261204.json. O evento real The Black Parade (Sympla 3645503, 05/12/2026 19h, Casarão Grande Rock) foi importado como revisão pendente, ID 88. Reimportação do mesmo link com parâmetro extra não duplicou. Ficha conferida em produção: início, término, local, organizador e status pendente. Nenhum evento foi publicado automaticamente.

## Busca e avisos de novidades

A pedido do usuário, criada automação ativa no Codex deste computador: Eventos de São Carlos, ID eventos-de-s-o-carlos, diária às 9h (America/Sao_Paulo), vinculada a esta conversa. Pesquisa eventos presenciais futuros de São Carlos/SP nos próximos 60 dias em páginas oficiais da Sympla, Prefeitura e ICMC, compara resultados anteriores e produz levantamento incremental. Não grava Git nem eventos do WordPress; não publica. O evento 3645503 já importado é excluído das novas descobertas. A primeira execução fará levantamento dos demais eventos; só um foi importado nesta entrega para validar o fluxo. Não criar automação duplicada ao trocar de PC sem conferir a existente em Agendadas.

O plugin WordPress mantém as fontes RSS a cada 12 horas pelo WP-Cron; Sympla é importação editorial por link. A busca/aviso diário é uma automação separada do Codex deste computador, e não uma busca global automática dentro do plugin.

## Correção de observação pública (04/12/2026)

O usuário aprovou o evento Sympla e apontou o aviso editorial exposto ao público. Corrigida a importação para não preencher a observação pública com instruções de moderação. O leitor de dados da agenda também suprime exatamente a frase legada em eventos já cadastrados, preservando outras observações. Agenda 1.0.2. Testes cobrem nota vazia em novas importações, supressão do texto legado e preservação de nota pública útil. Correção publicada e verificada como visitante: evento 88 responde HTTP 200, título e local preservados e frase ausente do HTML público. Revisão de código 3a7a811, plugin de Agenda 1.0.2, dois backups DPAPI validados e hashes remotos conferidos. Recibo privado .local/deploy-sympla-note-20261204.json.

## Capas e nova coleta Sympla (04/12/2026)

Usuário pediu mais eventos de São Carlos e download de capa. Implementada capa do CDN da Sympla com validação de bytes, tamanho e host, preservando capa existente e mantendo revisão pendente se falhar. Agenda 1.0.3. Testes isolados cobrem sucesso, falhas de mídia e limpeza de temporários. Publicado e conferido no WordPress na revisão de código c8bfeeb66a6000659b955f7597fed842fe022437, Agenda 1.0.3. Coleta concluída: 13 candidatos consultados, 12 novos pendentes, 11 com capa; notas públicas vazias e arquivos de imagem conferidos. Black Parade ID88 recebeu capa113 e permaneceu publicado. Tiny Mess ID110 sem capa na fonte; Pista Retro não importado porque a página não foi disponibilizada. O skincare mudou para 17/01/2027 na fonte atual. Ver docs/coleta-sympla-2026-12-04.md. Novos eventos aguardam revisão do usuário; nenhum aprovado automaticamente.

## Publicação em massa da agenda (04/12/2026)

Usuário pediu opção Publicar/checkbox na tabela da agenda. Adicionada ação nativa Publicar selecionados, usando caixas de seleção já existentes. Agenda 1.0.4. Verifica nonce bulk-posts, capacidade de publicar e editar cada registro, tipo de post e gsc_event_ready; publica somente pending/draft selecionados. Preserva publicados, privados, lixeira e agendados; informa contagens de resultado por usuário/tela. Testes isolados tests/agenda-bulk.php cobrem permissões, nonce, deduplicação de IDs, validações, erros e aviso. Nenhum evento foi selecionado/publicado durante a instalação. Publicado e confirmado no WordPress na revisão de código 3f2e5aaebabe7b4ec8ba27d1648fae47af570c48. O filtro nativo da tabela retornou Publicar selecionados e preservou Edição em massa/Lixeira. Backup DPAPI do arquivo anterior validado, dois arquivos conferidos por hash e páginas públicas HTTP 200. Recibo privado .local/deploy-agenda-bulk-20261204.json. Nenhum evento foi publicado nessa verificação.

## Capa padrão de eventos (04/12/2026)

Criada arte original GUIA DE SÃO CARLOS / EVENTOS em WebP, violeta/lavanda, para eventos sem imagem. Helper compartilhado cobre cartões e página individual, preservando capas próprias e status. Agenda 1.0.5 e tema 1.0.14. Publicada na revisão de código 3ceea95c52e5344df301a8ec34403f4dc21772b6. Quatro arquivos conferidos por hash, três backups DPAPI validados, tema ativo 1.0.14 e páginas públicas HTTP 200. Tiny Mess ID110 já estava publicado pelo usuário, sem imagem destacada: cartões e página individual passaram a usar a arte padrão. Black Parade ID88 manteve a capa113. Conferência como visitante confirmou ambos; nenhum status ou registro alterado. Recibo privado .local/deploy-event-cover-20261204.json. Código enviado à main do GitHub. Ver docs/capa-padrao-eventos.md.

## Aprovação dos eventos da Sympla (05/12/2026)

O usuário aprovou todos os eventos importados da Sympla e confirmou que eles já aparecem na agenda pública do Guia. A conferência no painel do WordPress mostrou que nenhum evento da Sympla segue pendente de revisão.

## Serviços por categoria (05/12/2026)

Implementação local no plugin Guia de São Carlos 1.1.14. Cadastro e edição aceitam múltiplas opções do catálogo inicial das dez categorias e texto livre em Outros serviços. O filtro Serviço aparece após selecionar uma categoria com opções e mantém a seleção na paginação. O texto livre continua pesquisável após a publicação do perfil.

Na revisão, remova o texto livre quando houver uma opção equivalente e marque a opção correspondente. Use Negócios → Serviços por categoria para incluir manualmente uma nova opção. A aprovação do perfil não altera o catálogo.

Sintaxe PHP e JavaScript, testes isolados e fluxo completo no WordPress local 7.1.5 passaram. No cadastro fictício Automotivo, dois serviços marcados e dois digitados foram salvos para revisão. Na moderação, Pintura de lataria foi substituído por Funilaria e pintura antes da aprovação. Reparo de radiador clássico ficou pesquisável por texto após a aprovação e só entrou no filtro e no formulário quando criado manualmente em Negócios → Serviços por categoria. O filtro encontrou o perfil, a opção não apareceu em Tecnologia e o painel recusou nome duplicado. Formulário e busca conferidos a 390 px sem transbordamento. Publicada em 05/12/2026 no WordPress com o plugin Guia de São Carlos 1.1.14 ativo, revisão de código 4fb8584d57015e42c1f5e7273293f6b7d78b8bd3. Backup recuperável do banco e quatro arquivos anteriores conferidos via DPAPI, seis arquivos conferidos por SHA-256 e cache purgado. Home e diretório responderam HTTP 200. Como visitante, em 390 e 1440 px, o filtro Serviço apareceu ao escolher Automotivo ou Tecnologia, sumiu em Todas e manteve Mecânica após a busca. Recibo privado .local/deploy-services-20261205.json.

## Horários por dia e turnos (05/12/2026)

Implementado localmente no plugin Guia de São Carlos 1.1.15 e no template de perfil do tema. O cadastro e a moderação distinguem Aberto, Fechado e Não informado, permitem adicionar ou remover turnos e copiar de um dia para vários dias. A cópia substitui os horários dos destinos ao salvar. O texto já cadastrado é preservado, e turnos separados pelo marcador anterior aparecem em linhas distintas. O cartão informa quando o horário do dia está em branco.

Validação no WordPress local 7.1.5 com dados fictícios: segunda fechada, dois turnos na quarta copiados para quinta e sexta, sábado sem informação e horário antigo de domingo preservado. Cadastro, reabertura, moderação, aprovação e página pública conferidos a partir do formulário atualizado. Sintaxe PHP, JavaScript e Python conferida. Publicada em 05/12/2026 no WordPress na revisão de código 0ca84ecde5e8f6b2d10e2469601d2e3292ca5e91, plugin 1.1.15 ativo. Backup recuperável do banco e seis arquivos anteriores conferidos via DPAPI, sete arquivos conferidos por SHA-256 e cache purgado. Home, diretório e perfil público responderam HTTP 200. No editor de produção, foi possível marcar Fechado, preencher dois turnos e copiar os dois horários para quinta e sexta. A aba de teste foi fechada sem salvar alterações no perfil. Recibo privado .local/deploy-hours-20261205.json.

## Conferência final de horários (05/12/2026)

No painel do anunciante em largura simulada de 390 px, funcionaram Fechado, adicionar dois turnos e copiar para outros dias, sem salvar o perfil inspecionado. Depois, o perfil fictício 138 foi salvo com segunda Fechado e terça, quinta e sexta das 11h30 às 14h30 e das 19h às 22h30. Na conferência pública, segunda mostrou Fechado e cada turno apareceu na sua linha. O perfil voltou a rascunho com os horários preservados e ficou indisponível para visitantes. Recibo privado .local/qa-hours-production-20261205.json. Pausa solicitada pelo usuário. Retomar pela rotina inicial de AGENTS.md.

## Guia Convida (08/12/2026)

Primeira etapa local: plugin independente para importar fichas privadas via CNPJá (São Carlos, padarias e instalações elétricas), com rodada manual e semanal, deduplicação por CNPJ e dois rascunhos de abordagem. Requer GSC_CNPJA_KEY no wp-config.php do ambiente de teste. Integração com perfis, elegibilidade, descadastro e envio ficam para a próxima etapa. Sem publicação ou envio de e-mail.

Validação local em 08/12/2026: configuração privada da chave Free no wp-config.php, PHP lint aprovado, banco local na porta 3318 iniciado e 1722 arquivos ausentes do núcleo repostos do ZIP da mesma versão. WordPress de teste confirmado em 127.0.0.1:8188. Plugin ativado via WP-CLI. Primeira rodada: 47 novas fichas privadas. Repetição: 0 novas, total privado 47. Sem envio de e-mails ou publicação em produção.

## Guia Convida em produção (08/12/2026)

Ativado somente o painel do plugin Guia Convida. Backup SQL DPAPI validado antes da instalação. Arquivo remoto conferido por hash, agendamento de importação ausente e ativação confirmada. Home HTTP 200, painel visitante redireciona ao login, REST de ficha devolve 401. As rotas /explorar/, /cadastro/ e /entrar/ devolveram 404 antes e depois da ativação na checagem direta. Os oito rascunhos e as fichas ficaram no WordPress de teste. Nenhum e-mail foi enviado. Próximo passo: preparar envio e descadastro e testar com um endereço do usuário. Recibo privado em .local/deploy-convida-20261208.json.

## Painel Guia Convida 0.2.0 (08/12/2026)

Implementado e instalado no WordPress local: Contatos com confirmação e etapa, fila de Convites e Relatórios com acompanhamento manual. Lembrete elegível a partir do sétimo dia quando autorizado, confirmado, sem descadastro, falha, resposta, cadastro iniciado, perfil publicado ou lembrete registrado. PHP lint e WP-CLI validaram regras, 47 fichas, fila inicial vazia e ausência de cron. Sem disparos. Em produção segue o painel anterior com descadastro funcional, já validado em produção com identificador fictício antes do envio HTML interno. A versão 0.2.0 ainda não foi publicada nem enviada ao GitHub.

### Publicação do painel 0.2.0 (08/12/2026)

Publicado somente o arquivo do Guia Convida. Versão ativa, leitura remota por hash, backup DPAPI da versão anterior e ausência do cron conferidos. As três rotas administrativas exigiram login como visitante, a home respondeu 200 e o descadastro rejeitou link inválido. As 47 fichas e os oito rascunhos ficaram no WordPress local. Nenhum e-mail enviado. Recibo privado em .local/deploy-convida-panel-20261208.json.

Migração em 08/12/2026: 47 fichas privadas e 8 rascunhos copiados do WordPress local ao site após backup SQL DPAPI. Os 47 e-mails foram verificados como pendentes e as fichas em revisão. Repetição sem duplicatas. Rota temporária retirada e coleta automática ausente. Sem envio de e-mails.

Prévia HTML 0.2.1 publicada em 08/12/2026. Verificadas as oito prévias nas 47 fichas privadas, todos os e-mails pendentes, agendamento desligado e hash remoto. Botão e rodapé são ilustrativos na prévia. Backup DPAPI da versão anterior e recibo .local/deploy-convida-preview-20261208.json. Sem envio.

Filtro Com prévia HTML 0.2.2 publicado em 08/12/2026. Teste local e verificação administrativa em produção retornaram oito fichas, de 47 privadas e pendentes. Ativação, hash, backup DPAPI, exigência de login e ausência de cron conferidos. Sem envio. Recibo privado .local/deploy-convida-filter-20261208.json.

Editor de assunto e texto com prévia dinâmica 0.2.3 publicado em 08/12/2026. Lint PHP/JS e salvamento seguido de restauração do rascunho conferidos localmente. Produção conferida por hash e consulta autenticada: oito editores, 47 fichas pendentes, cron ausente. Nenhum convite aprovado ou enviado. Backup DPAPI e recibo privado em .local/deploy-convida-editor-20261208.json.

Aprovação editorial 0.2.4 publicada em 08/12/2026. Em teste local, aprovar retirou a ficha do filtro, editar retornou à revisão, e status do e-mail e elegibilidade permaneceram iguais. Em produção, botão e filtro conferidos em modo leitura, oito textos aguardando revisão, 47 e-mails pendentes e cron desligado. Nenhuma aprovação em produção e nenhum envio. Backup DPAPI e recibo .local/deploy-convida-approval-20261208.json.

Link oficial do portal 0.2.5 publicado em 08/12/2026. Nos oito rascunhos de produção, o marcador foi trocado pelo URL oficial e a prévia em HTML validada com link clicável de destino fixo. Oito textos aguardando aprovação e 47 e-mails pendentes. Coleta desligada e nenhum envio. Backups DPAPI de banco e plugin e recibo em .local/convida-portal-link-20261208.json.

Botão de cadastro 0.2.6 publicado em 08/12/2026. Os oito HTMLs apontam para a página 17, que respondeu 200 e apresentou os campos de cadastro. Oito textos em revisão, 47 e-mails pendentes, coleta desligada e nenhum envio. Backup DPAPI e recibo privado .local/convida-cadastro-20261208.json.

Rodapé e assinatura 0.2.7 publicados em 08/12/2026. Oito prévias com política de privacidade real, descadastro de demonstração e imagem de assinatura fornecida pelo usuário. Política HTTP 200. Abertura e confirmação do teste verificadas com contagem de bloqueios preservada. Oito em revisão, 47 pendentes, coleta desligada e nenhum envio. Recibo privado .local/convida-footer-20261208.json.

Assinatura do convite atualizada em 08/12/2026 com a imagem em traço preto enviada pelo usuário. Apenas a imagem compartilhada pelas oito prévias foi trocada, com backup DPAPI e conferência dos bytes na origem pública. Coleta desligada, nenhum rascunho aprovado e nenhum envio. Recibo .local/convida-assinatura-20261208.json.

Envio individual 0.2.8 publicado em 08/12/2026. Botão com confirmação explícita por endereço, condicionado à aprovação do texto, confirmação do contato, elegibilidade, etapa de envio, descadastro e ausência de envio anterior. Usa descadastro real e deduplicação do transporte. Teste local das travas sem transporte; produção conferida em leitura, oito textos em revisão, 47 pendentes, zero elegíveis e zero enviados, coleta desligada. Backup DPAPI e recibo .local/convida-send-20261208.json.

## Fechamento do piloto (08/12/2026)

Fluxo completo do botão validado no WordPress local com o transporte interceptado. A ficha fictícia teve uma única tentativa para seu endereço de teste, HTML com a assinatura e descadastro real, registro de envio e bloqueio de repetição. As tentativas com e-mail pendente, texto sem aprovação, falta de confirmação explícita ou descadastro foram recusadas antes do transporte. Ficha e registro sintéticos removidos do ambiente de teste. Nenhum e-mail real nessa validação.

Produção com Guia Convida 0.2.8, 47 e-mails pendentes, oito rascunhos para revisão individual e coleta automática desligada. A próxima operação editorial é aprovar cada texto e verificar o canal profissional e a elegibilidade antes de usar o botão de envio individual. A versão publicada foi conferida por hash e o histórico de backups e verificações está em .local. Dados reais do CRM, credenciais e recibos privados não entram no Git.

Revisão em lote 0.3.0 publicada em 08/12/2026. Tela Revisar textos reúne até 20 prévias por página para aprovação editorial dos textos selecionados. Em teste local, uma revisão desatualizada foi recusada e aprovar o texto deixou intactos o e-mail e a etapa do contato. Em produção foram conferidas oito prévias e registradas oito notas de verificação de fontes nas fichas privadas. Nenhum e-mail exato foi confirmado em fonte própria durante a pesquisa. As duas confirmações manuais existentes foram preservadas. Oito textos em revisão, cron de coleta ausente e sem envio. Backups DPAPI e recibo privado .local/convida-batch-review-20261208.json.

Confirmação de e-mail em lote 0.3.1 publicada em 08/12/2026. Tela de revisão agora exibe endereço, situação do texto, confirmação e fontes. Ficha com texto aprovado permanece na tela se o e-mail estiver pendente. Teste local confirmou somente o endereço, preservando aprovação e elegibilidade, sem disparar transporte. Produção conferida em leitura, fontes, botão, hash e cron ausente. Nenhuma confirmação aplicada em produção. Backup e recibo privado .local/convida-confirm-email-20261208.json.

Aprovação única 0.3.2 publicada em 08/12/2026. Selecionar todos marca as fichas da página. Aprovar revisão confirma o e-mail e aprova o texto das fichas selecionadas sem alterar elegibilidade ou enviar. Teste local conferiu os controles e bloqueou contatos descadastrados e rascunhos desatualizados. Produção verificada sem aprovar ou enviar, cron ausente. Backup e recibo privado .local/convida-unified-review-20261208.json.

Liberação em lote 0.3.3 publicada em 08/12/2026. Convites recebeu a seção Liberar convites em lote com Selecionar todos. Só aparecem fichas com texto aprovado, e-mail confirmado e sem envio ou bloqueio. A ação marca elegibilidade e coloca na fila individual sem disparo. Teste local validou com ficha fictícia e bloqueio; produção verificada em leitura, nenhum status alterado, agenda de coleta desligada. Recibo privado .local/convida-batch-release-20261208.json.

Envio selecionado 0.3.4 publicado em 08/12/2026. Fila aceita até oito convites com confirmação explícita, revalida cada ficha e registra aceites, falhas e itens sem envio. Teste local com transporte interceptado confirmou mensagens separadas, descadastro individual e deduplicação. Produção conferida em leitura, cron desligado, nenhum disparo nesta etapa. Recibo privado .local/convida-batch-send-20261208.json.

Envio em lote 0.3.5 publicado em 08/12/2026. Até 20 selecionados e uma confirmação. Processamento em segundo plano separado do cron de coleta, com registro de progresso e deduplicação. Teste local com 20 fichas fictícias, transporte e rede interceptados, verificou uma confirmação, 19 aceites simulados e exclusão de descadastrado. Produção conferida em leitura, sem novo lote e sem coleta. Recibo privado .local/convida-batch20-20261208.json.

Histórico por destinatário 0.3.6 publicado em 08/12/2026. Relatórios lista o transporte, destinatário, data, resposta anotada e cadastro posterior associado ao mesmo e-mail ou registrado pela equipe. Resposta anotada impede lembrete e permanece independente da etapa. Em produção, oito registros aceitos pelo SMTP na rodada anterior, sem novo lote ou coleta. Backup e recibo privado .local/convida-history-20261208.json.

Leitura automática de respostas 0.3.7 publicada em 08/12/2026. Usa IMAP TLS em modo somente leitura e lê apenas cabeçalhos da caixa do Guia, sem armazenar corpos. Cruza endereço, assunto e data, ignora autorespostas identificáveis e registra a data da resposta no relatório; respostas registradas impedem lembretes. Teste sintético e primeira consulta real passaram. Verificação de respostas agendada de hora em hora, coleta de contatos desligada e sem lote ou disparo criado. Backup e recibo privado .local/convida-replies-20261208.json.

Validação interna real 0.3.8 publicada em 08/12/2026. O mesmo comparador do relatório identificou na caixa do Guia a resposta do usuário ao teste interno, com data de recebimento 12:15. Só o horário foi gravado na seção Validação interna de respostas. Os oito registros comerciais permaneceram separados. Coleta desligada e sem envio. Backup e recibo privado .local/convida-real-reply-20261208.json.

### Rotina das próximas buscas de contatos

A cada rodada solicitada, concluir a triagem antes de entregar a lista. Cruzar CNPJ, nome e município, verificar se já está no Guia, deduplicar também por destinatário, confirmar o endereço profissional em canal próprio do negócio ou por confirmação direta registrada, e verificar elegibilidade da comunicação. Preparar e revisar o texto dos contatos que cumprirem os critérios e deixar esses casos na fila para envio autorizado. Registrar a fonte nas fichas e avisar ao usuário apenas sobre dúvidas que dependam de decisão dele. Endereço pessoal sem vínculo verificável, contabilidade, endereço compartilhado, domínio suspeito e descadastro ficam fora da fila até esclarecimento. A coleta automática continua desligada. Esta rotina de preparação não autoriza disparar convites.

Busca pontual por canais oficiais (08/12/2026). Cinco fichas privadas novas, com endereços de função publicados pelo negócio, fonte registrada, primeiro convite personalizado e fila pronta para envio manual. Cruzamento por nome, CNPJ, endereço eletrônico e domínio quando disponíveis, incluindo perfis do Guia; candidatos sem fonte própria não foram importados. Coleta desligada, oito registros de encaminhamento anteriores preservados e nenhum novo lote. A versão 0.3.9 distingue Site oficial de CNPJá no painel. Recibo privado .local/convida-official-20261208.json.

Relatório 0.3.10 publicado em 08/12/2026. Rótulo do indicador trocado de E-mails pendentes para E-mails não confirmados, sem alterar a contagem. Lint, leitura remota do arquivo, versão ativa e coleta desligada conferidos. Recibo privado .local/convida-report-label-20261208.json.

Relatório 0.3.11 publicado em 08/12/2026. Etapa de ficha renomeada para Em triagem e resumo esclarece seu vínculo com Revisar textos. Texto e estado interno da ficha permanecem separados. Lint, arquivo remoto e coleta desligada verificados. Recibo .local/convida-triagem-label-20261208.json.

Resumo do relatório 0.3.12 publicado em 08/12/2026. Removida apenas a linha Em triagem do resumo, mantendo E-mails não confirmados e a etapa nas fichas. Lint, hash remoto e coleta desligada conferidos. Recibo privado .local/convida-summary-20261208.json.

Resumo do relatório 0.3.13 publicado em 08/12/2026. O contador histórico passou a se chamar Convites enviados. A linha redundante Enviado foi retirada apenas do resumo. Lint, arquivo remoto e coleta desligada conferidos. Recibo privado .local/convida-summary-sent-20261208.json.

## Visão geral e ofertas de site (08/12/2026)

Guia Convida 0.4.0 em produção. Dashboard privado com indicadores, gráfico diário de convites aceitos e barras de acompanhamento, presença online e ofertas. Tela Ofertas de site e edição na ficha para formato, assunto, texto e andamento da proposta. Prévia local conferida em desktop e largura de celular, e duas telas conferidas no site por consulta autenticada e bloqueio de acesso de visitante.

Foram verificadas as 28 fichas com convite aceito. 21 têm site próprio identificado. Sete ficaram com site não localizado e oferta pronta: cinco catálogos com orçamento e dois sites institucionais. As 39 fichas sem e-mail confirmado ficaram fora dessa pesquisa de segunda oferta. Nenhuma oferta enviada, nenhum lote criado e coleta desligada, com leitura de respostas mantida. Backups DPAPI e recibo privado .local/convida-dashboard-sites-20261208.json.

Envio de ofertas 0.4.1 publicado em 08/12/2026. Ofertas de site aceita seleção de até 20 e uma confirmação, usa a fila em segundo plano, revalida endereço aprovado e descadastro e registra envios separadamente do primeiro convite. Teste local com transporte interceptado cobriu oferta, convite e bloqueios. Produção conferida em leitura, sem novo lote, sem envio de ofertas e coleta desligada. Recibo privado .local/convida-offer-batch-20261208.json.

Guia Convida 0.4.2 em produção. O menu principal abre a Visão geral e Contatos permanece acessível no submenu. Links administrativos antigos são redirecionados. O Relatório de ofertas separa registros de envio e respostas dos convites, com ação manual para registrar pedidos de orçamento. A importação manual informa que a chave do CNPJá não está configurada neste ambiente.

Lint dos dois arquivos e consulta autenticada em produção conferidos. A consulta encontrou sete registros de ofertas e 28 registros de convites, com coleta automática e fila de disparo ausentes no cron e leitura de respostas agendada. Nenhuma mensagem foi disparada durante a atualização. Recibo privado .local/convida-offer-report-20261208.json.

## Importação manual do CNPJá em produção (09/12/2026)

A chave foi validada com uma consulta limitada a um registro à API (HTTP 200) e configurada no `wp-config.php` de produção. O backup anterior foi criptografado com DPAPI e testado. A gravação foi conferida por SHA-256. O arquivo principal do Guia Convida 0.4.2 em produção corresponde ao Git e a chave satisfaz a condição que habilita o botão em Guia Convida → Importação. Conferência no painel autenticado confirmou o botão Importar do CNPJá habilitado. O texto de última importação ainda exibia o aviso da tentativa anterior, feita antes da configuração da chave.

A página inicial retornou HTTP 200. A coleta semanal continua desativada e a leitura de respostas segue agendada. Nenhuma rodada de importação foi executada. Recibo privado em `.local/cnpja-manual-production-20261209.json`.

## Atalhos de datas do banner Premium (09/12/2026)

Destaques Premium 1.0.3 enviado à main e publicado no WordPress na revisão `0443f5ed1451bf696ff46eb3d987aea2563dc5ff`. Foram atualizados somente `assets/admin.js` e `guia-sc-premium.php` do plugin. Sintaxe JavaScript, lint PHP, dois backups DPAPI recuperáveis, hashes remotos, home e endpoint de banners HTTP 200 foram conferidos. Recibo privado em `.local/premium-date-shortcuts-20261209.json`.

No painel autenticado, cada teste partiu dos dois campos vazios. Primeiro dia em 09/12/2026 e últimos dias em 08/01/2027, 08/02/2027 e 08/03/2027 para 1, 2 e 3 meses, respectivamente. A data inicial definida manualmente e os limites de mês e ano bissexto foram conferidos no teste local.

O banner de teste GGX Engenharia, ID 293, foi salvo e conferido como rascunho com negócio vinculado, título, convite, botão, capa já cadastrada e período de 09/12/2026 a 08/01/2027. O banner anterior, ID 292, estava publicado com campos vazios. Próximo passo, se o usuário solicitar colocar o banner no ar, revisar o rascunho e publicar a campanha.


## 28/12/2026 — Qualidade dos convites

Complemento 1.0.0 compartilhado com o outro Guia. Replicar melhorias de captação nos dois projetos. Exige MX explícito com endereço resolvido e bloqueia Oi, BrTurbo e Superig. Falhas de DNS devem ser revistas. BOL permanece sujeito à verificação normal. Priorizar autônomos e pequenos negócios locais. Novos rascunhos padrão do Maps destacam o plano gratuito. Ferramentas → Qualidade dos convites mostra domínios e visitas consentidas ao cadastro. Testes PHP passaram. Sem disparo. Validar na próxima coleta o texto e monitorar visitas após os próximos envios autorizados. Publicado e conferido byte a byte, ativo com Guia Convida 0.4.14. Fila de 80 em 44 domínios sem pendências.

## 28/12/2026 — Nova coleta de convites

100 endereços novos em 75 domínios, conferidos por igualdade exata em Guia Convida → Convites → Prontos. Fila final de 140, incluindo 40 anteriores. Pesquisa em canais públicos dos negócios, revisão de duplicatas e DNS pelo complemento 1.0.0, texto gratuito conferido por amostragem. Nenhum disparo nesta coleta. A validação de domínio não confirma a caixa individual. Usar Prontos para a contagem de elegíveis, pois o painel de DNS considera apenas o estágio registrado. Próximo passo após envio autorizado é acompanhar visitas consentidas, devoluções e cadastros. Sem alteração nos plugins.
