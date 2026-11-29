# AP-138 — Agendada

- **Domínio:** comunicacao
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/mala-direta/agendada`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0059, 0075, 0601 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: listar os comunicados que ainda vão sair, com a opção de cancelar.
REGRA (ADR 0601, pedido do Djalma em 20/11): o morador só recebe cinco e-mails: o boleto no dia do vencimento, o
aviso de atraso com 10, 15, 30, 45 e 60 dias, a prestação de contas entre os dias 5 e 10, o convite e a recuperação de
senha. Qualquer outro aviso fica gravado na fila já cancelado e não vira e-mail.

## Campos, controles, filtros, colunas e links
FEITO:
- Lista dos agendados (`GET /api/v1/announcements?scheduled=1`) com o envio, as unidades e a situação.
- Cancelar só aparece com aviso ainda pendente e permissão de gravar; pede o motivo e informa quantos avisos pararam na
  fila. Os já enviados ficam como estão.

## Modelo de dados e dependências
FEITO: o agendamento grava `send_at` (até 60 dias à frente), que vira o `available_at` dos eventos da outbox; a fila
só pega o evento quando chega a hora (ADR 0055). Cancelar: `POST /api/v1/announcements/{id}/cancel`, com motivo.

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
  `AnnouncementsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Editar um comunicado agendado: hoje é cancelar e criar de novo.
- Verificação manual no Mac.
