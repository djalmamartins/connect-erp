# AP-169 — Assinatura

> **FORA DO ESCOPO (ADR-002):** Assinatura do plano no portal do fornecedor APControle (`/central-cliente`). Funcionalidade exclusiva de SaaS; mantida só como registro da auditoria.

- **Domínio:** plataforma
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/central-cliente/assi`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** fechada em 29/11/2026 como fora do escopo (ADR-002).

## Objetivo funcional
FORA DO ESCOPO: a assinatura do plano no portal do fornecedor não se aplica. O Connect ERP não é SaaS (ADR-002): há uma administradora só, sem planos, assinaturas nem
portal de cliente do fornecedor. Esta ficha fica só como registro da auditoria.

## O que existe no Connect ERP no lugar
- Nada: não há cobrança pelo uso do sistema. Os honorários que a Connect cobra dos condomínios ficam em Honorários e o financeiro da própria Connect em Minha empresa (ADR 0703).

## Critérios de aceite
- [x] Nenhuma tela, rota ou tabela criada para esta página (conferido em 29/11/2026)
