# Verificação do portal

Suíte reproduzível em tests/portal.py e tests/fixtures.php. Executa no WordPress local e intercepta e-mails para manter todas as mensagens no ambiente de teste.

- Interface em 320, 390, 430 e 1440 px. Valida home, menu por teclado, cadastro, diretório, mapa, agenda, curadoria e painel, sem rolagem horizontal indevida.
- Criação de conta, perfil pendente, devolução com motivo, reenvio e aprovação. Confere o papel de moderador separado da administração e bloqueia edição, checkout e painel administrativo para anunciante sem permissão.
- Busca por atividade, categoria e bairro. Confere WhatsApp autorizado e ausência de endereço privado e CNPJ no HTML e na REST pública.
- Ausência de autoria pessoal no perfil comercial da REST e na listagem de usuários. Navegação, filtros, sessão, 404, REST e sitemap também são verificados com os links nativos por ID.
- Autorização e retirada de uma posição exata. Confere que uma coordenada já armazenada não aparece no mapa sem consentimento.
- Recuperação de senha em português, com chave de uso único, e redirecionamento para destinos internos.
- Evento futuro, evento cancelado e 404. O teste de fonte usa resposta simulada para consulta incremental e fila editorial.
- Pix pendente, confirmação manual, reenvio e vencimento. Mercado Pago com transporte simulado para assinatura ausente, valor divergente, confirmação, repetição e isolamento do modo de teste.

A suíte valida regras e fluxos locais. O funcionamento dos serviços externos depende das credenciais e da validação de cada ambiente. O estado público da release e a conferência de hashes são produzidos separadamente pelo runner de deploy.
