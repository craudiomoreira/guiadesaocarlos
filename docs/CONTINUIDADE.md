# Continuidade do Guia de São Carlos

Atualizado em 04/12/2026. Leia junto com AGENTS.md e confirme o estado atual no Git antes de agir.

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

Autorizada pelo usuário em 04/12/2026, mas bloqueada: o AI Connector retornou HTTP 401 dtai_no_auth na leitura de /info. Nenhum arquivo remoto foi escrito nesta tentativa. Restabelecer o acesso local, conferir identidade e hashes, fazer backup e publicar somente os cinco arquivos alterados em wp-content. Não executar o deploy integral de primeira instalação.

## Sincronização entre computadores

O usuário trabalha em casa e no trabalho, um por vez, e quer iniciar sempre conferindo GitHub, histórico e pendências. As regras estão em AGENTS.md e devem viajar com o repositório.

A base local do claude-mem recebeu 52 observações do JSON de 04/12/2026, 0 duplicadas e 0 rejeitadas. Memória é local, sem Cloud Sync. O JSON privado está em Documentos/Guia de São Carlos.

Arquivos desktop.ini copiados para .git/refs bloquearam fetch. Foram preservados em .local/git-metadata-quarantine (11 nas referências e outros 267 arquivos no restante do .git). Fetch e git fsck --no-reflogs --no-dangling passaram depois da correção. Não copiar pastas .git entre PCs nem usar Google Drive como pasta de trabalho.

## Próximos passos

1. Confirmar main no GitHub e estado local antes de editar.
2. Restabelecer AI Connector, validar PHP/fluxo WordPress e publicar a entrega com backup e verificação.
3. Atualizar este registro com o resultado real. Testar o gesto em aparelho físico.
