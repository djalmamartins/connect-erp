# AP-152 — Criação de Usuários p

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `//configuracoes/usuari`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0090, 0092, 0093, 0111, 0112, 0147, 0206, 0268, 0302, 0601, 0685 e 0710.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Convidar os moradores de um condomínio para criarem a conta do aplicativo do morador. O morador nunca se cadastra
sozinho: só entra com convite, e a conta nasce ligada ao cadastro dele.

## Campos, controles, filtros, colunas e links
- Pede um condomínio na barra superior.
- Lista dos convites do condomínio com morador, e-mail, enviado em, vale até e situação, e a ação de revogar o pendente (com confirmação).
- Convite em lote dos moradores ativos em lista (unidade, morador, vínculo, e-mail, situação), com "Marcar todos", "Desmarcar todos" e a caixa do cabeçalho; quem não tem e-mail aparece desabilitado e fica fora do marcar todos (ADR 0769).
- Botão "Novo morador" (quem tem `erp.residents.manage`): modal com unidade, vínculo, nome, CPF/CNPJ, e-mail e telefone, gravada por `POST /api/v1/residents` (o mesmo cadastro de Proprietários e inquilinos); a pessoa volta marcada na lista (ADR 0769).
- O convite de uma pessoa só também sai da ficha e da lista de pessoas, por e-mail ou pelo WhatsApp, com a coluna "Acesso ao app" (Sem acesso, Convite enviado, Convite vencido ou Já entrou) (ADR 0710).
- API REST:
  - `GET/POST /api/v1/resident-invitations` e `POST /api/v1/resident-invitations/{id}/revoke`;
  - `GET/POST /api/v1/resident-welcome/{id}` com `{channel: email|whatsapp}`.
- Aceite na página pública `/convite`: nome e e-mail mascarado, CPF ou CNPJ do cadastro e senha.

## Modelo de dados e dependências
- Tabela `erp_resident_invitations` (migration `20261108_0544`, com down): condomínio, morador, `token_hash` (só o sha256), situação, validade e datas.
- Morador ligado à conta em `erp_residents.user_id` (migration `0545`, único).
- E-mail do convite pela outbox (`resident.invitation`), um dos cinco e-mails que o morador recebe (ADR 0601); fora de produção vai só para o log ou a caixa de teste.
- Pelo WhatsApp, o servidor não manda nada: a API devolve o endereço wa.me com o texto pronto e a pessoa da equipe aperta enviar.
- A saída do morador da unidade revoga os convites pendentes (ADR 0206); a adesão ao portal é acompanhada no relatório da ADR 0268.

## Permissões e segurança
- Tela em lote (ADR 0769, antes `erp.access_admin.*`): `erp.residents.view` e `erp.residents.manage` para ver, convidar e revogar, como o convite individual. Operador, Gerente e Administrador global usam; Financeiro não vê. O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Convite individual pela ficha: `erp.residents.view` e `erp.residents.manage`.
- Só morador ativo, com e-mail e CPF ou CNPJ válido (422 "Cadastre o documento do morador antes de convidar.").
- Token de 32 bytes aleatórios, criado na entrega, válido por 7 dias e de uso único; um convite pendente por morador (o novo revoga o anterior); teto de 200 convites por condomínio em 24 horas.
- No link, o token vai depois do `#` e é levado por POST com CSRF, para não chegar a log, proxy nem Referer (ADR 0112).
- Aceite com limite de 20 tentativas por IP e 5 por token em 15 minutos, que falha fechado; mensagem genérica para token inválido, vencido, usado ou revogado; o documento precisa bater com o do cadastro.
- O aceite é atômico e cria uma conta comum só com `app.access`, que não abre o ERP nem a API; se já houver conta com o mesmo e-mail ou documento, a página manda usar o login.
- Convite, aceite e revogação vão para a auditoria, sem token e sem e-mail.

## UI e estados
- Sem condomínio, a tela pede para escolher um; sem convites, mostra "Nenhum convite ainda".
- Erro da API (sem documento, teto do dia) mostrado com a mensagem do serviço e os moradores afetados.

## Critérios de aceite
- [x] Convite, teto, revogação e tela cobertos por `AccessAdminTest`, `AccessAdminIntegrationTest` e `AccessScreensIntegrationTest`
- [x] Aceite, limite de tentativas e documento cobertos por `ResidentInvitationAcceptanceIntegrationTest`, `InviteHardeningTest` e `InviteHardeningIntegrationTest`
- [x] Boas-vindas por e-mail e WhatsApp cobertas por `ResidentWelcomeIntegrationTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Na produção, o e-mail do convite depende do SMTP configurado na instalação (Studio › Configurações).
