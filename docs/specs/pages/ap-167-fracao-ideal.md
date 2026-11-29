# AP-167 — Fração Ideal

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/divers`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0085, 0140, 0166 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: preencher a fração ideal e a área privativa das unidades do condomínio numa grade só, sem abrir unidade por
unidade.

## Campos, controles, filtros, colunas e links
FEITO (tela `pages/condominiums/unit-measures`, ADR 0140), no condomínio da barra superior, com link a partir de
Unidades:
- Grade com as unidades ativas: fração (em decimal ou porcentagem, ex.: 1,25%) e área.
- "Dividir igualmente" e "Dividir pela área" só preenchem a grade; "Salvar" grava as unidades que mudaram.

## Modelo de dados e dependências
FEITO: grava nas próprias unidades (AP-003), sem tabela nova.
- `GET /api/v1/unit-measures` lê a grade; `POST /api/v1/unit-measures/distribute`: regra pura em milionésimos com maiores restos, soma exata 1,000000.
- `PUT /api/v1/unit-measures`: grava só o que mudou, em transação com as unidades travadas, cada unidade auditada
  (antes e depois de fração e área).
- Soma: pode salvar com unidades ainda sem fração, mas nunca passa de 100%; com todas preenchidas, precisa dar 100%
  dentro da tolerância `params.fraction_tolerance` (AP-166, padrão 0,0001).
- `POST /api/v1/unit-fractions` (ADR 0085) continua: grava todas de uma vez, tudo ou nada.
- A fração ideal é a base do rateio (AP-062) e da simulação da taxa (AP-163).

## Permissões e segurança
FEITO: ver exige `erp.units.view`; dividir e gravar exigem `erp.units.manage`; condomínio fora do escopo = 404; CSRF
no cabeçalho. A tela some do menu de quem não tem a permissão (ADR 0685).

## UI e estados
FEITO: sem condomínio na barra, a tela pede para escolher um; sem permissão ou sem banco mostra a demonstração.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/UnitBatchRulesTest.php` e `ErpSettingsTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
