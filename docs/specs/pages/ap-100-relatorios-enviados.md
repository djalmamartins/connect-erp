# AP-100 — Relatórios Enviados

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0150, 0168 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Listar os relatórios exportados do ERP (CSV) no período, com quem exportou, quando e qual relatório, para a
administradora acompanhar a saída de dados (LGPD).

## Campos, controles, filtros, colunas e links
- Filtros: De, Até e Relatório, por GET; sem filtro, abre no ano corrente até hoje.
- Colunas: data e hora, quem exportou (nome mascarado), relatório, condomínio e IP mascarado.
- Aviso de lista cortada quando passa de 5000 linhas.
- Somente leitura.
- API REST: `GET /api/v1/reports/sent?from=&to=&report=`.

## Modelo de dados e dependências
- Lê a auditoria (`system_audit_logs`) com a ação `export` em entidades `erp_*`, as mesmas que contam o limite de 30 CSV por hora.
- O período segue `CollectionReports::period`; lê até 20000 registros antes do filtro de escopo e devolve até 5000, com `truncated`.
- Serviço `AdminReports::sent`, o mesmo da tela e da API.

## Permissões e segurança
- `erp.audit.view`, além de `erp.access`; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Quem acessa todos os condomínios vê tudo; os demais veem só as exportações de condomínios do seu escopo e as próprias exportações sem condomínio.
- Nome passa pelo `AuditMask` e o IP vem mascarado.

## UI e estados
- Sem exportações no período, a tela mostra "Nada neste período".
- Com mais de 5000 linhas, aparece o aviso de lista cortada.

## Critérios de aceite
- [x] Filtro de escopo, máscara e corte cobertos por `ErpAccessAdminTest`
- [x] Tela e filtros cobertos por `ErpAdminScreensTest` e pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Nenhuma conhecida.
