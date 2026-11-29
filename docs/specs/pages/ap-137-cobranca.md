# AP-137 — Cobrança

- **Domínio:** comunicacao
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/mala-direta/cobranca`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0056, 0059, 0075, 0601 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: mostrar as unidades com conta vencida e quem recebe a cobrança por e-mail. O aviso de cobrança manual por e-mail foi DESLIGADO: a tela e a API recusam com mensagem, porque o aviso de atraso agora sai sozinho com 10, 15, 30, 45 e 60 dias.
REGRA (ADR 0601, pedido do Djalma em 20/11): o morador só recebe cinco e-mails: o boleto no dia do vencimento, o
aviso de atraso com 10, 15, 30, 45 e 60 dias, a prestação de contas entre os dias 5 e 10, o convite e a recuperação de
senha. Qualquer outro aviso fica gravado na fila já cancelado e não vira e-mail.

## Campos, controles, filtros, colunas e links
FEITO:
- Lista das unidades com conta vencida na data de referência (`?referencia=`, padrão hoje): contas, valor sem
  encargos, vencimento mais antigo e atraso; quantas pessoas recebem a cobrança por e-mail, com "ninguém" em destaque e
  link para Endereços (AP-139).
- Para falar com a unidade, a tela leva ao Atendimento de cobrança (AP-117).

## Modelo de dados e dependências
FEITO: a inadimplência vem de `Agreements::delinquency`. O aviso automático é o `ResidentChargeNotices` (cron diário
`tools/resident-charge-emails.php`, ADR 0601), só para quem autorizou cobrança por e-mail (`billing_by_email`, ADR 0056),
sem repetir (tabela `erp_resident_charge_notices`, migration `20261120_2000_resident_charge_notices`).
- API: `POST /api/v1/announcements/collection` recusa o envio manual com a mensagem `Announcements::COLLECTION_DISABLED`.

## Permissões e segurança
FEITO: `erp.announcements.view` para ver e `erp.announcements.manage` para gravar e cancelar (exige também `erp.agreements.view`); escopo por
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
  `AnnouncementsTest.php` e `ResidentEmailPolicyTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
