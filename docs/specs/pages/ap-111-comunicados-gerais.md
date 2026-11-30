# AP-111 — Comunicados Gerais

- **Domínio:** operacional
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/agenda/comunicado/li`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0054, 0055, 0059, 0075, 0278, 0279, 0601 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: publicar um comunicado para todas as unidades ativas do condomínio ou só para as escolhidas. O comunicado aparece no app e no portal do morador e NÃO vai por e-mail.
REGRA (ADR 0601, pedido do Djalma em 20/11): o morador só recebe cinco e-mails: o boleto no dia do vencimento, o
aviso de atraso com 10, 15, 30, 45 e 60 dias, a prestação de contas entre os dias 5 e 10, o convite e a recuperação de
senha. Qualquer outro aviso fica gravado na fila já cancelado e não vira e-mail.

## Campos, controles, filtros, colunas e links
FEITO:
- Novo comunicado: Assunto (5 a 120 caracteres) e Texto (10 a 5.000) com contador, público (todas as unidades
  ativas ou as escolhidas, até 2.000) e enviar agora ou agendar (até 60 dias à frente); confirmação antes de enviar.
- Lista: envio, unidades, quantos avisos saíram e a situação (Agendado, Enviando, Com falha, Enviado ou Cancelado).
  `?comunicado=ID` abre o detalhe com a entrega, o texto e o motivo do cancelamento.

## Modelo de dados e dependências
FEITO: tabela `erp_announcements` (migration `20261108_0537`, tipo `general`). Cada unidade vira um evento na outbox
(ADR 0054), que fica cancelado para o e-mail do morador (`ResidentEmailPolicy`); o comunicado chega pelo app e pelo
portal (`GET /api/v1/resident/announcements`).
- API: `GET/POST /api/v1/announcements`, `GET /api/v1/announcements/{id}` e `POST /api/v1/announcements/{id}/cancel`.
- Situação dos comunicados (ADR 0278): `GET /api/v1/reports/notice-board`, com publicados, agendados, cancelados, idade
  e envios com falha.
- Reenvio em lote dos envios com falha (ADR 0279): `POST /api/v1/announcements/retry-failed`.

## Permissões e segurança
FEITO: `erp.announcements.view` para ver e `erp.announcements.manage` para gravar e cancelar; escopo por
condomínio; tudo auditado, com CSRF no cabeçalho. O texto é limpo de caracteres de controle e escapado. A tela some do
menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela própria (`container/erp/connect/v1/pages/communication/announcements.php`, ADR 0075) no condomínio da barra
superior, com o quadro que explica os cinco e-mails do morador; gravar e cancelar pela API REST. Sem permissão ou sem
banco a tela mostra a demonstração; cancelar pede o motivo no modal do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpCommunicationScreensTest.php`,
  `AnnouncementsTest.php`, `AnnouncementBoardTest.php`, `AnnouncementRetryTest.php` e `ResidentEmailPolicyTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- FEITO (ADR 0735): anexos de até 10 MB no Disco Virtual, grupos, "fica no app até", vários condomínios, edição sem
  aviso novo e PDF em papel timbrado com os anexos (`AnnouncementLetterheadTest`, `AnnouncementLetterheadIntegrationTest`).
- FEITO (ADR 0736): "Também enviar por e-mail" com o link de descadastro. PENDENTE: WhatsApp pelo Talk.
- Verificação manual no Mac.
