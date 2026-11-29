# AP-139 — Endereços

- **Domínio:** comunicacao
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/malaDireta/automatiz`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0056, 0059, 0075, 0601 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: conferir, por unidade, quem recebe o comunicado e a cobrança por e-mail, para corrigir no cadastro de pessoas.

## Campos, controles, filtros, colunas e links
FEITO:
- Resumo: unidades, sem ninguém para comunicado e sem ninguém para cobrança; filtro `?sem=comunicado|cobranca`.
- Por unidade: as pessoas com vínculo, o e-mail mascarado e o que recebem ("Recusou" comunicado, "Não autorizou"
  cobrança, "Sem e-mail válido"). O nome leva ao cadastro da pessoa, onde a correção é feita.

## Modelo de dados e dependências
FEITO: lê as pessoas ativas das unidades ativas: `notices_opt_out` (não quer comunicado) e `billing_by_email`
(autorizou cobrança por e-mail, ADR 0056). Desde a ADR 0601, a cobrança por e-mail é o boleto no vencimento e o aviso
de atraso automático.
- API: `GET /api/v1/communication-addresses`.

## Permissões e segurança
FEITO: exige `erp.announcements.view` e `erp.residents.view`; escopo por condomínio; somente leitura. O e-mail sai
sempre mascarado. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela própria (`container/erp/connect/v1/pages/communication/addresses.php`, ADR 0075), somente leitura, no
condomínio da barra superior. Sem permissão ou sem banco a tela mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpCommunicationScreensTest.php`,
  `AnnouncementsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
