# AP-088 — Listagem de presenças em

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 12
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0081, 0087, 0088, 0094, 0095, 0145, 0351 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Listar quem esteve presente numa assembleia, por unidade, com procuração e direito a voto, para a mesa conferir o
quórum e anexar à ata.

## Campos, controles, filtros, colunas e links
- Escolha da assembleia numa lista (em andamento ou encerrada) do condomínio da barra superior.
- Colunas por unidade: unidade, quem compareceu, procuração (com o documento no Disco Virtual), se vota e o motivo ("inadimplente") e o valor vencido (só com `erp.agreements.view`). A API traz também a hora do check-in.
- Totais: unidades presentes, procurações e unidades sem voto.
- "Exportar CSV" pela API e "Imprimir".
- API REST: `GET /api/v1/assemblies/{id}/attendance-report` e `?format=csv`; o check-in é `POST /api/v1/assemblies/{id}/attendance` (tela de gestão, AP-018).

## Modelo de dados e dependências
- Tabela `erp_assembly_attendance` (uma linha por unidade), com a procuração apontando para `erp_documents`.
- A unidade com conta vencida em aberto na abertura fica presente, mas sem voto (Código Civil, art. 1.335, III).
- Até 5000 linhas (ADR 0094). Serviço `Assemblies::attendanceReport`, o mesmo da tela e da API.

## Permissões e segurança
- `erp.assemblies.view`, além de `erp.access`; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Assembleia de condomínio fora do escopo responde 404.
- CSV com célula neutralizada, limite de exportações por hora e auditoria `export` (ADR 0081 e 0087).
- O valor vencido só aparece com `erp.agreements.view`; o direito a voto e o motivo aparecem sempre (ADR 0095).

## UI e estados
- Sem assembleia aberta ou encerrada: "Nenhuma assembleia aberta ou encerrada".
- Assembleia sem check-in: "Nenhuma presença registrada", com o caminho para a Assembleia Virtual (AP-018).

## Critérios de aceite
- [x] Presença, procuração, inadimplente sem voto e totais cobertos por `AssembliesTest`
- [x] Rotas e permissão cobertas por `NewRoutesPermissionMatrixTest`; tela pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Assinatura dos presentes continua no papel; a lista impressa serve de folha de presença.
