# Importação editorial da Sympla

Agenda do Guia → Importador de eventos → Importar link da Sympla.

1. Use o atalho de busca para encontrar eventos de São Carlos na Sympla.
2. Abra o evento, confira data e local e copie o link oficial.
3. Cole o link e toque em Importar para revisão.
4. Confira a ficha na fila de moderação, complete a classificação e aprove quando estiver correta.

O adaptador aceita eventos presenciais públicos em São Carlos/SP. Recusa eventos privados, não publicados, cancelados, encerrados e com datas/local/organizador ausentes. Links de outros domínios, páginas de busca e redirecionamentos não são aceitos. Não requer chave da Sympla.

A consulta lê somente os metadados públicos presentes no HTML, sem endpoints internos, execução de scripts, cópia de descrição promocional e download opcional da capa pública do CDN da Sympla. O ID da Sympla identifica duplicatas mesmo que o slug ou os parâmetros mudem; também confere links de eventos cadastrados por outras fontes ou manualmente. Reimportar não altera uma ficha existente, nem a republica se estiver na lixeira.

Não é um catálogo automático da cidade. Se a Sympla bloquear a consulta ou mudar o formato, o painel informa a falha e orienta o cadastro manual com link oficial. A consulta usa o mesmo controle de robots.txt do importador existente. Eventos importados nunca são publicados automaticamente, mesmo se outras fontes RSS estiverem marcadas como confiáveis.

## Verificação

PHP 8.3.37 portátil oficial, lint nos três arquivos do plugin e testes isolados em tests/sympla.php. Casos: URLs externas/HTTP/credenciais/porta/caminho inválido, query/fragmento, link legado, outra cidade/UF, privado, invisível, online, cancelado, datas impossíveis/invertidas/encerradas, dados ausentes, visitante, persistência em pending, deduplicação por ID/manual, trava concorrente, robots, redirect e falha de gravação. Leitura compatível com uma página pública real de São Carlos consultada em 04/12/2026.

Testes isolados não escrevem no WordPress. A página real permanece fora do Git; para conferir novamente, passe o arquivo HTML público em GSC_SYMPLA_HTML ao teste. Descrições e imagens da fonte não são adicionadas ao repositório.

## Estado publicado em 04/12/2026

Agenda 1.0.1 publicada na revisão ff38c71. Importação real em produção criou somente a ficha pendente 88 para o evento Sympla 3645503; segunda consulta do mesmo ID não duplicou. Conferidos datas, local, organizador e status revisão pendente.

Busca diária complementar no Codex às 9h, horário de São Paulo, com horizonte de 60 dias e relatório incremental de novidades. É uma automação deste computador/conversa e não um cron de busca Sympla no WordPress. Nenhuma publicação automática.

## Capas (Agenda 1.0.3)

O importador baixa a capa pública disponível em images.sympla.com.br, valida HTTPS/host, bytes JPG/PNG/WebP, limite de 3 MB e dimensões, salva na biblioteca WordPress e vincula como imagem destacada. Não substitui capa já escolhida. Falhas de capa são informadas e não impedem o evento pendente. Imagens não entram no Git.

## Aprovar vários eventos de uma vez

Na tabela Agenda do Guia, marque as caixas dos eventos revisados, escolha Publicar selecionados em Ações em massa e clique em Aplicar. A agenda confere os dados obrigatórios e permissões individualmente e informa quantos foram publicados, ignorados ou falharam. A seleção de todos usa a caixa do cabeçalho da tabela.
