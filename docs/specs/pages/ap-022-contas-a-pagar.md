# AP-022 — Contas a Pagar

- **Domínio:** financeiro
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/financeiro/conta-pag`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 9
- **Natureza desta ficha:** scaffold gerado automaticamente; detalhes ainda NÃO confirmados

## Objetivo funcional
PENDENTE: detalhar com base na auditoria e decisões próprias do Connect ERP.

## Campos, controles, filtros, colunas e links
PENDENTE: levantar evidências específicas; não inferir a partir da quantidade de controles.

## Modelo de dados e dependências
PROPOSTO: mapear entidades canônicas e relacionamentos após inspeção do Organic Code.

## Permissões e segurança
PROPOSTO: autorização server-side por ação e condomínio (administradora única — ADR-002); testes negativos obrigatórios.

## Recibo do prestador (ADR 0827)
FEITO: na ficha da despesa (Contas a pagar, Lançamentos), cartão "Recibo do prestador" para quem presta serviço sem nota
fiscal: nome e CPF/CNPJ (sugeridos do fornecedor), serviço, data e forma de pagamento, cidade; valor = o da despesa.
PDF em papel timbrado com valor por extenso, linha de assinatura e código de verificação (conferido em
/verificar-certidao-debitos). Um recibo válido por despesa; cancelar com motivo. A cópia assinada entra como anexo
"Recibo". Permissões erp.entries.view (PDF) e erp.entries.manage (emitir, cancelar). API /api/v1/entries/{id}/service-receipts.

## UI e estados
PROPOSTO: aplicar componentes do design system, incluindo vazio, erro, carregamento e acesso negado.

## Critérios de aceite
- [ ] Campos e regras confirmados ou decisões documentadas
- [ ] Fluxo implementado ponta a ponta, com dados sintéticos
- [ ] Isolamento, validações, auditoria e testes revisados
- [ ] Navegação e acessibilidade verificadas

## Pendências / perguntas
- Quais regras não foram exercitadas pela auditoria somente leitura?
- Quais links e estados condicionais exigem especificação adicional?
- Qual dependência deve ser entregue antes desta página?
