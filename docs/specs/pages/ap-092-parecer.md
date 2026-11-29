# AP-092 — Parecer

- **Domínio:** relatorios
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/relatorios/relatorio`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 13
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0081, 0087, 0088, 0107, 0145 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Mostrar o resultado de cada item votado numa assembleia e a ata gerada no encerramento, com o código SHA-256 que
garante que ela não mudou.

## Campos, controles, filtros, colunas e links
- Escolha da assembleia numa lista (em andamento ou encerrada) do condomínio da barra superior.
- Por item da pauta: posição, título, base do voto (fração ideal ou uma unidade, um voto), quórum (simples, absoluto, dois terços ou unanimidade), situação, sim, não, abstenção, total, número de votos e se foi aprovado.
- A ata em texto e o SHA-256 dela, quando a assembleia está encerrada.
- "Exportar CSV" pela API e "Imprimir".
- API REST: `GET /api/v1/assemblies/{id}/results` e `?format=csv`.

## Modelo de dados e dependências
- Resultado gravado ao apurar cada item (`closeItem`), sobre o total do condomínio (`decide`), com o item travado antes de somar (ADR 0107).
- Pesos em milionésimos: a fração ideal tem 6 casas e "uma unidade" vale 1,000000.
- A ata (`minutesText`) nasce no encerramento, só com todos os itens apurados, e guarda o sha256; depois disso a assembleia não muda mais.
- Serviço `Assemblies::results`, o mesmo da tela e da API.

## Permissões e segurança
- `erp.assemblies.view`, além de `erp.access`; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Assembleia de condomínio fora do escopo responde 404.
- CSV com célula neutralizada, limite de exportações por hora e auditoria `export` (ADR 0081 e 0087).

## UI e estados
- Item ainda não apurado aparece sem números, com a situação.
- Sem assembleia aberta ou encerrada: "Nenhuma assembleia aberta ou encerrada".

## Critérios de aceite
- [x] Apuração por fração e por unidade, quóruns e ata com sha256 cobertos por `AssembliesTest`
- [x] Rotas e permissão cobertas por `NewRoutesPermissionMatrixTest`; tela pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- A ata sai em texto; a versão assinada pelo presidente e pelo secretário continua fora do sistema.
