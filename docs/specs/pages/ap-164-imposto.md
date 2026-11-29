# AP-164 — Imposto

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/financ`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0085, 0086, 0262, 0293 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: guardar as alíquotas de retenção (ISS, IRRF, INSS, PIS/COFINS/CSLL) para conferir as notas de serviço, com o
padrão da Connect e as próprias de cada condomínio. É referência: não calcula nem lança retenção sozinho.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (vazio = padrão da Connect), Imposto (ISS, IRRF, INSS, PIS/COFINS/CSLL ou Outro), Nome (obrigatório, até
  80), Alíquota (%), Aplica-se a (Serviços, Materiais ou Serviços e materiais) e Observações.
- O mesmo imposto com o mesmo nome não repete no condomínio (nem no padrão). Lista: Condomínio, Imposto (com filtro),
  Nome, Alíquota e Aplica-se a; a busca procura o nome.

## Modelo de dados e dependências
FEITO: tabela `erp_taxes` (migration `20261108_0540_settings.sql`, ADR 0085), com API REST gerada pelo motor:
`GET/POST /api/v1/taxes` e `GET/PUT/PATCH/DELETE /api/v1/taxes/{id}`.
- Cobertura (ADR 0262): `GET /api/v1/reports/tax-coverage` mostra, por imposto, se vale a alíquota do condomínio ou o
  padrão.
- Limpeza em lote (ADR 0293): `POST /api/v1/taxes/deactivate-redundant` inativa as próprias que só repetem o padrão,
  para o condomínio voltar a seguir a Connect.
- A importação de NF-e (AP-141, ADR 0086) não lança as retenções da nota; a alíquota daqui é a referência.

## Permissões e segurança
FEITO: `erp.settings.view` para ver e `erp.settings.manage` para gravar; mudar o padrão da Connect exige acesso a
todos os condomínios; gravações auditadas, com CSRF. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), com lista, busca, paginação e formulário. Sem permissão ou
sem banco a tela mostra a demonstração; modais do sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/ErpSettingsScreensTest.php`, `TaxCoverageTest.php` e `TaxOverrideCleanupTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Cálculo e lançamento automático da retenção ficam fora (ADR 0085); a NFS-e da Connect é outra frente (ADR 0402).
- A cobertura e a limpeza em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
