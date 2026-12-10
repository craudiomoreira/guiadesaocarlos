# Operação do Guia de São Carlos

## Diretório e revisão

- O anunciante entra no painel, seleciona uma categoria e envia o negócio para revisão. Acrescente bairro, serviços, horários, endereço ou área de atendimento conforme o perfil.
- Em **Negócios** no painel WordPress, abra os itens pendentes. Salve as alterações antes de usar **Aprovar e publicar**, **Devolver** ou **Suspender**. Registre o motivo quando devolver ou suspender.
- Use **Validar e transferir** com conta de administrador e registre a evidência da autorização. O novo responsável precisa ter conta de anunciante. Um pagamento anterior não transfere benefícios para a conta nova.
- Endereço e ponto exato são permissões separadas. Canais de contato só aparecem quando selecionados. O CNPJ fornecido manualmente fica no perfil privado. Revise também a descrição, o nome das imagens e o texto público para evitar dados pessoais em campos livres.
- A seção Localização começa pelo CEP. Quem atende on-line ou no local do cliente pode deixar os campos de endereço em branco e informar a região atendida. O ViaCEP recebe somente o CEP consultado e preenche rua e bairro quando há dados. Cidade e UF são São Carlos, SP. Informe o número (ou s/n) e, se quiser, o complemento. Para CEP genérico ou consulta indisponível, complete os campos manualmente. A consulta descarta indicações de faixa de numeração do ViaCEP, que não são complementos do imóvel.
- A lista inicial da busca e do formulário reúne nomes de localidades da base municipal 3548906 do CNEFE 2022 e dos mapas de loteamentos da Prefeitura. As sugestões excluem entradas genéricas e nomes avulsos de vias, fazendas e equipamentos. Um bairro informado pelo ViaCEP pode ser incluído no diretório ao salvar o anúncio. Para um nome digitado fora das fontes, confira a localização antes de salvar no painel administrativo.
  [IBGE – CNEFE](https://www.ibge.gov.br/estatisticas/sociais/populacao/38734-cadastro-nacional-de-enderecos-para-finsestatisticos.html) · [Prefeitura – mapas de loteamentos](https://www.saocarlos.sp.gov.br/index.php/habitacao-morar/154835-mapas-loteamentos-cidade-distritos.html) · [ViaCEP](https://viacep.com.br/)

## Destaques Premium na página inicial

- Em **Destaques Premium → Novo banner**, selecione um negócio publicado e preencha título, convite, datas e foto. Escolha **1 mês**, **2 meses** ou **3 meses** para calcular o último dia. Se o primeiro dia estiver em branco, o atalho preenche a data de hoje em São Carlos. Você também pode informar as datas diretamente.
- Publique o banner para ativar o agendamento. A exibição encerra à meia-noite após o último dia, no horário de São Carlos. Para interromper antes, volte o banner para rascunho.
- Em **Destaques Premium → Ordenar banners**, arraste pelas alças ou use as setas e clique em **Salvar ordem**. A página inicial mostra apenas os banners no período marcado. Os períodos da vitrine são programados no painel.
- A cada nova abertura da página inicial, o próximo banner ativo começa o rodízio. A sequência dos demais segue a ordem definida no painel. A atualização das datas com a página aberta mantém o banner atual enquanto ele estiver ativo.

## Prioridade na busca

- Em **Negócios → Editar negócio → Prioridade na busca**, administradores podem informar o último dia de validade do Básico ou do Premium. A regra vale na busca e nas listas por categoria e bairro.
- Entre os perfis que atendem aos termos e filtros, aparecem primeiro os Premium vigentes, depois os Básicos vigentes e por fim os Free. O Premium concedido por pagamento confirmado também tem prioridade enquanto estiver vigente.
- A geocodificação do Nominatim é operada pela equipe após o consentimento explícito de endereço e mapa. Informe o e-mail público no painel e habilite essa integração. Confirme a posição antes de publicar e corrija latitude e longitude quando necessário. Para volume acima da política do serviço público, provisionar um provedor autorizado antes de automatizar.

## Agenda e fim de semana

1. Consulte a programação do organizador, por exemplo o [Centro Cultural USP São Carlos](https://cultura.sc.usp.br/events/categoria/programacao-geral/), o [Sesc São Carlos](https://www.sescsp.org.br/unidades/sao-carlos/) e a [Prefeitura de São Carlos](https://www.saocarlos.sp.gov.br/).
2. Cadastre em **Agenda do Guia** e indique categoria, data, horário de São Carlos, local, organizador, fonte e link oficial. Anexe uma imagem autorizada. Revise o rascunho antes de publicar.
3. Marque **Incluir na curadoria de fim de semana** nos eventos selecionados. A página **Fim de semana** usa o período de sexta a domingo. Quando os links amigáveis estão habilitados, o slug é /fim-de-semana/. Verifique eventos remarcados ou cancelados no organizador e atualize a situação.
4. Copie, se necessário, o texto com UTM para parceiros, WhatsApp ou redes. A publicação externa e qualquer agenda recorrente têm operação própria.
5. No campo de configuração GSC_EDITORIAL_EMAIL, indique uma caixa da equipe para receber avisos de eventos em revisão.

Para uma fonte parceira com API autorizada, configure GSC_AGENDA_FEED_URL e, se necessário, GSC_AGENDA_FEED_TOKEN. O endpoint deve responder em HTTPS com um objeto JSON contendo a lista events. Cada item usa id estável, title, city, start, end opcional, place, organizer, source, url, status e note opcional. Use o formato YYYY-MM-DDTHH:mm no horário de São Carlos. Em **Agenda do Guia → Fontes de eventos**, a consulta manual usa ETag e Last-Modified quando a fonte oferece esses cabeçalhos. Entradas novas ficam pendentes e alterações de fichas existentes aparecem para conferência editorial.

A API da Sympla é destinada a produtores autenticados. A conexão direta depende de uma conta de parceiro autorizada e de adaptação do contrato para o feed acima. As páginas públicas dos organizadores continuam disponíveis para conferência manual. [Documentação da Sympla](https://developers.sympla.com.br/docs)

## Integrações e segredos

O cadastro grátis continua disponível em **Planos**. Com a integração de assinaturas habilitada, o responsável entra no Guia, escolhe o perfil publicado e conclui o pagamento mensal no Mercado Pago. O Guia ativa e renova a prioridade conforme os pagamentos aprovados. O banner Premium usa a foto pública do perfil ou a imagem padrão durante o período pago. Banners editoriais ativos do mesmo perfil têm preferência. Para assinaturas contratadas pelo link genérico do Mercado Pago, confirme o pagamento e vincule o benefício em **Negócios → Prioridade na busca**.

Forneça valores no gerenciador de segredos da hospedagem ou pelas constantes correspondentes no wp-config.php, fora da versão. O arquivo sob controle de versão contém apenas nomes de variáveis.

| Integração | Configuração |
| --- | --- |
| Google e Gmail | [Projetos OAuth, variáveis do servidor e autorização da conta remetente](google.md). |
| SMTP | GSC_SMTP_HOST, GSC_SMTP_PORT, GSC_SMTP_USER, GSC_SMTP_PASSWORD, GSC_SMTP_FROM. Valide a configuração de envio e o remetente para o domínio do Guia. |
| Pix | Habilite a chave pública de cobrança e o preço no painel. Confira o valor e o crédito real antes de aprovar o pedido. O comprovante é baixado exclusivamente pelo administrador. |
| Mercado Pago, assinaturas | GSC_MP_SUBSCRIPTIONS_TOKEN ou GSC_MP_TOKEN. Após confirmar conta vendedora, preços, recorrência e consulta de faturas, habilite gsc_subscriptions_enabled. O WordPress agenda a consulta a cada minuto. As renovações aprovadas estendem somente a validade do perfil vinculado. |
| Mercado Pago, Checkout Pro avulso | GSC_MP_TOKEN, GSC_MP_WEBHOOK_SECRET, GSC_MP_COLLECTOR_ID. Configure um webhook de pagamentos do Checkout Pro em /wp-json/gsc/v1/mercadopago ou /?rest_route=/gsc/v1/mercadopago com links por ID. Valide em teste com valores e identidade do recebedor e só então selecione o ambiente de produção. O código trata compras por período, com nova compra para renovar. |
| GA4 e Meta Pixel | IDs em Configurações → Guia de São Carlos. Os scripts só carregam após consentimento, e o cadastro externo é registrado na primeira ativação consentida em até 24 horas. |
| Search Console | Código de verificação específico do domínio no painel. Confirme a propriedade e envie /wp-sitemap.xml com links amigáveis ou /?sitemap=index com links por ID. |

A aquisição de contatos usa inscrição com confirmação. Em **Campanhas do Guia**, salve o texto, envie a prévia administrativa, aprove a versão salva e acione o lote expressamente. Uma alteração no texto exige nova aprovação. O histórico registra aceitação pelo transporte, falha e entrega confirmada com evidência em estados distintos.

## Cache e privacidade

Exclua do cache da hospedagem e da CDN as rotas de cadastro, login, recuperação, painel, checkout, contato, retorno OAuth, mapa, perfis de negócio e o tráfego autenticado. A exclusão do mapa e dos perfis faz a retirada de uma autorização de localização valer na próxima visita. Configure retenção para contatos, comprovantes, logs e backups conforme a operação. A retirada do consentimento de métricas fica disponível no rodapé.

Os formulários de conta, painel do anunciante, checkout e inscrições enviam dados por POST em `/index.php?gsc_account=…`, com validação do WordPress. Mantenha essa rota disponível fora da proteção de `/wp-admin` na hospedagem.
