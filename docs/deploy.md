# Deploy e rollback

## Preparação

- Confirme o repositório craudiomoreira/guiadesaocarlos e o domínio guiadesaocarlos.com.br. O conector deve responder pela rota de identificação sem expor credenciais. Mantenha o PHP remoto desativado.
- Execute lint de PHP com php -l, validação JS com node --check e a suíte tests/portal.py no WordPress local. O ambiente de testes deve interceptar e-mails e manter as integrações de produção desativadas.
- Rode python scripts/release.py. Revise os três pacotes, o manifesto SHA-256 e o diff. Inclua no Git apenas código próprio, mídias licenciadas do tema e documentação. Confirme o SHA no remoto.
- Rode python scripts/deploy.py para conferir tema, opções e componentes instalados. O comando usa a entrada MCP do WordPress do perfil Windows em memória. Mantenha esse perfil fora do Git.

## Primeira implantação

O comando python scripts/deploy.py --apply prepara um backup atual, instala somente os três pacotes inventariados, lê os arquivos remotos pelo conector e compara os SHA-256 antes de ativá-los. Mantém o tema e as opções anteriores para reversão. Conteúdo padrão reconhecível do instalador WordPress pode voltar a rascunho. O backup SQL fica em .local/backups, protegido por DPAPI e legível somente pela conta Windows que o criou. O conector fornece um dump lógico. Para uma instalação com tráfego ou dados existentes, mantenha também um snapshot completo do host e confirme a estratégia de restauração.

Após a ativação, o script pede a renovação das regras e a limpeza do cache WordPress. Em Apache ou LiteSpeed, se o bloco gerenciado do WordPress ainda estiver vazio, instala as regras oficiais para encaminhar URLs legíveis. O .htaccess original também fica criptografado para reversão. Confere URLs públicas, registro, redirecionamento do painel, mapa, agenda, categorias, REST, sitemap e quatro assets públicos. Se houver CDN externa, use o controle de purge autorizado da hospedagem e compare a origem com as URLs públicas. A evidência do script fica em .local/deploy.json.

## Reversão

O script tenta reativar o tema anterior, desativar os plugins próprios, restaurar as opções afetadas, voltar novas páginas da release para rascunho e renovar regras e cache se a validação falhar. Os componentes instalados e os dados são preservados para diagnóstico. Confira o registro local para saber se a reversão terminou.

Após identificar e corrigir a causa da falha, use python scripts/deploy.py --apply --resume se os três componentes estiverem instalados e inativos. A retomada confere novamente os hashes e exige que o tema e as opções anteriores correspondam ao recibo.

Se a hospedagem continuar retornando 404 para as URLs amigáveis, use --plain-links na implantação. Esse modo preserva o .htaccess, valida as páginas por ID, a REST por rest_route e o sitemap por sitemap=index. Os slugs seguem cadastrados para uso quando o encaminhamento do servidor for corrigido.

Para uma reversão manual, confirme a revisão a desfazer, reative o tema e as opções registradas no recibo e confira as rotas. Revise se houve novos cadastros ou conteúdo após o deploy. Restauração integral de banco exige uma janela própria e autorização para substituir dados. Use o snapshot da hospedagem ou abra o backup DPAPI com a mesma conta Windows, em local protegido, para importar com o mecanismo oficial do host. Teste o backup primeiro em uma instância isolada. Limpe o cache da aplicação, invalide o cache da CDN se houver e verifique o domínio novamente.

## Atualizações

O runner acima é específico da primeira implantação. Em atualizações, registre os hashes atuais, o backup de banco e de arquivos e a versão ativa. Aplique apenas os arquivos da revisão, com cópia de rollback e conferência por hash. Preserve as opções, as páginas e as tabelas existentes. Reexecute a verificação pública após a purga.
