# Google no Guia de São Carlos

O Guia usa WordPress 6.6 ou posterior, PHP 8.1 ou posterior, OpenSSL, MySQL ou MariaDB e HTTPS. O login de anunciantes segue OpenID Connect. O Gmail tem autorização própria, administrada no WordPress.

## 1. Projetos no Google Cloud

| Configuração | Login do Guia | Gmail transacional |
| --- | --- | --- |
| Projeto | [Guia Sao Carlos - Login](https://console.cloud.google.com/auth/overview?project=guia-sc-login-2026) | [Guia Sao Carlos - Gmail](https://console.cloud.google.com/auth/overview?project=guia-sao-carlos-gmail) |
| API | OpenID Connect do Google, sem API adicional | Gmail API (`gmail.googleapis.com`) |
| Google Auth Platform → Branding | Guia de São Carlos | Guia de São Carlos - Gmail |
| Público-alvo | Externo. Publique antes de disponibilizar ao público. | Externo para Gmail pessoal. Interno apenas se a conta e o projeto pertencerem a uma organização Google Workspace compatível. |
| Acesso a dados | `openid`, `email`, `profile`. O Console pode exibir os dois últimos como `https://www.googleapis.com/auth/userinfo.email` e `https://www.googleapis.com/auth/userinfo.profile`. | `https://www.googleapis.com/auth/gmail.send` |
| Clientes → Tipo | Aplicativo da Web | Aplicativo da Web |
| Origens JavaScript autorizadas | Deixe em branco | Deixe em branco |
| Redirecionamento autorizado | `https://guiadesaocarlos.com.br/index.php?gsc_oauth=google_return` | `https://guiadesaocarlos.com.br/index.php?gsc_oauth=gmail_return` |

Em **Branding** preencha e-mail de suporte, contato do desenvolvedor e domínio autorizado `guiadesaocarlos.com.br`. Use `https://guiadesaocarlos.com.br/` como página inicial, `https://guiadesaocarlos.com.br/?page_id=27` como política de privacidade e `https://guiadesaocarlos.com.br/?page_id=26` como termos de uso. Verifique o domínio no Search Console se a Central de verificação pedir. Em projetos externos em teste, inclua a conta usada na homologação em **Público-alvo → Usuários de teste** quando aplicável.

O Google classifica `gmail.send` como **sensível**. Ele permite envio de e-mails pela caixa autorizada. Em projeto externo no modo **Teste**, o refresh token desse escopo expira em sete dias. Para operação contínua, publique o app Gmail e siga os requisitos de verificação indicados no Console. Autorize novamente a caixa se o token foi emitido no modo de teste. [Tela de consentimento e escopos](https://developers.google.com/workspace/guides/configure-oauth-consent), [Escopos da Gmail API](https://developers.google.com/workspace/gmail/api/auth/scopes), [Expiração de tokens OAuth](https://developers.google.com/identity/protocols/oauth2#expiration)

## 2. Variáveis privadas do servidor

Use o [modelo `.env.example`](../.env.example). A hospedagem deve carregar esses valores no ambiente do PHP, inclusive nos processos agendados que enviam mensagens. Outra opção são constantes com os mesmos nomes em `wp-config.php`, carregadas de um arquivo privado fora da pasta pública ou do gerenciador de segredos. O WordPress não importa `.env` automaticamente. Se ambos estiverem disponíveis, a constante tem prioridade.

| Variável | Valor |
| --- | --- |
| `GSC_GOOGLE_CLIENT_ID`, `GSC_GOOGLE_CLIENT_SECRET` | Credenciais do cliente de login. |
| `GSC_GMAIL_CLIENT_ID`, `GSC_GMAIL_CLIENT_SECRET` | Credenciais do cliente de Gmail. |
| `GSC_GMAIL_FROM_EMAIL` | Endereço principal da conta Gmail/Workspace a autorizar. |
| `GSC_GMAIL_FROM_NAME` | Nome exibido junto ao endereço do remetente. Opcional. |
| `GSC_GMAIL_REPLY_TO` | Endereço padrão para respostas. Opcional. |
| `GSC_GMAIL_TOKEN_KEY` | Chave AES de 32 bytes em Base64. Gere com `openssl rand -base64 32` no servidor. Guarde a chave no gerenciador de segredos. |
| `GSC_TRANSACTIONAL_TRANSPORT` | `wordpress` para manter o envio atual. `gmail` após autorizar e validar a caixa. |

Mantenha os segredos e o arquivo com valores fora do repositório, da pasta pública e dos logs. Alterar a chave, o cliente ou o endereço da caixa exige nova autorização. Caso o site use proxy/CDN, configure o WordPress para reconhecer HTTPS e exclua do cache as requisições a `/index.php` com o parâmetro `gsc_oauth`. Suprima a query string dos registros de acesso para essas requisições quando a hospedagem permitir, pois nela chegam o código de autorização e o `state`.

## 3. Login, cadastro e vinculação

Os botões existentes em **Entrar** e **Criar conta** iniciam o fluxo no servidor. Ele usa `state` de uso único associado ao navegador, PKCE S256 e `nonce`. O backend confere assinatura RS256 com as chaves públicas do Google, emissor, audiência, expiração, `nonce` e e-mail verificado. A conta do anunciante é identificada pelo `sub` do Google, inclusive se o e-mail do Google mudar.

Para uma conta já existente, entre no Guia com a senha e use **Vincular conta Google** no painel de anunciante. O e-mail verificado deve coincidir para a vinculação explícita. A troca do e-mail no Google não vincula a conta a outro usuário. Administradores e moderadores usam o fluxo de autenticação do WordPress. O ícone do botão vem do pacote oficial para Web. [OpenID Connect do Google](https://developers.google.com/identity/openid-connect/openid-connect?hl=en), [Validação de ID tokens](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token?hl=en), [Arquivos de marca](https://developers.google.com/identity/branding-guidelines?hl=pt-br)

## 4. Autorizar e usar o Gmail

1. No WordPress, acesse **Configurações → Gmail transacional → Autorizar Gmail** com um administrador. Selecione a conta de `GSC_GMAIL_FROM_EMAIL`. O fluxo usa `access_type=offline`, `prompt=consent`, PKCE e `state` vinculado à sessão administrativa.
2. Após consentir, o servidor guarda o refresh token cifrado com AES-256-GCM. O access token é renovado automaticamente e mantido por prazo curto em cache cifrado. O envio usa o endereço principal da caixa configurada como `userId` na API. Autorizar a conta errada pode deixar uma autorização local salva, mas a API rejeitará o envio pela caixa configurada. Nesse caso, autorize novamente com a caixa correta.
3. Valide primeiro com uma mensagem interna autorizada. A função de backend abaixo retorna o ID do Gmail na aceitação, ou um `WP_Error` com código de falha. Depois selecione `GSC_TRANSACTIONAL_TRANSPORT=gmail` e confirme o recebimento pelo fluxo normal de cadastro e recuperação.
4. O histórico do Guia registra aceitação e falhas do transporte. Para desconectar, primeiro volte o transporte a `wordpress`, remova a autorização local em **Gmail transacional** e revogue o app na conta Google se quiser retirar também a permissão no provedor.

```php
$result = gsc_gmail_send(
    $recipient,
    'Seu perfil foi aprovado',
    '<p>Seu negócio já está disponível no Guia de São Carlos.</p>',
    reply_to: $reply_to,
    plain: 'Seu negócio já está disponível no Guia de São Carlos.'
);
```

O PHPMailer do WordPress gera o MIME RFC 2822, incluindo UTF-8, HTML e versão em texto, quando fornecida. O Guia envia esse MIME em `raw` codificado em base64url pela API `users.messages.send`. O Gmail será usado para avisos transacionais do Guia, recuperação pelo formulário do portal e confirmação de inscrição. Campanhas, prévias e mensagens gerais do WordPress continuam usando `wp_mail`. A aceitação da API fica registrada separadamente da confirmação de entrega. [Formato MIME e envio](https://developers.google.com/workspace/gmail/api/guides/sending), [Endpoint `users.messages.send`](https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/send)

## Validação local

Na instalação descartável (`WP_ENVIRONMENT_TYPE=local`) com o plugin ativo, execute `wp --path=/caminho/do/wordpress eval-file tests/google.php` a partir da raiz do repositório. A suíte simula o servidor Google e verifica assinatura e claims, vinculação, armazenamento cifrado, renovação, mensagens MIME e tratamento de falhas. No Laragon, caso o OpenSSL não encontre a configuração padrão, aponte `OPENSSL_CONF` para `extras/ssl/openssl.cnf` da distribuição do PHP.
