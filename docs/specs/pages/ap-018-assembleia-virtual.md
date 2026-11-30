# AP-018 — Assembleia Virtual

- **Domínio:** cadastros
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/cadastro/assembleia-`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 9
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0047, 0059, 0088, 0145, 0211, 0264, 0291, 0302 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Criar e conduzir a assembleia do condomínio: pauta, edital, abertura, presença com procuração, encerramento com
a ata e cancelamento. A votação de cada item fica na AP-017.

## Campos, controles, filtros, colunas e links
- Lista das assembleias do escopo com primeira convocação, título, condomínio (sem condomínio na barra), tipo e situação.
- "Nova assembleia": tipo (ordinária ou extraordinária), formato (presencial, virtual ou híbrida), título, local, primeira e segunda convocação e a pauta repetível (até 20 itens), cada item com a base do voto (fração ideal ou uma unidade, um voto) e o quórum (simples, absoluto, dois terços ou unanimidade).
- Detalhe em `?assembleia=ID` com os botões da situação: convocar, abrir, encerrar e cancelar com motivo.
- Registro de presença: só unidades ativas ainda sem presença, nome de quem compareceu e procuração escolhida entre os arquivos do Disco Virtual do condomínio.
- API REST:
  - `GET/POST /api/v1/assemblies`, `GET /api/v1/assemblies/{id}`;
  - `POST /api/v1/assemblies/{id}/convene`, `/open`, `/attendance`, `/close` e `/cancel`;
  - conferência antes da assembleia `GET /api/v1/assemblies/{id}/readiness` (ADR 0211), histórico `GET /api/v1/reports/assembly-history` (ADR 0264) e `POST /api/v1/assemblies/cancel-stale-drafts` (ADR 0291).

## Modelo de dados e dependências
- Tabelas `erp_assemblies`, `erp_assembly_items`, `erp_assembly_attendance` e `erp_assembly_votes` (migration `20261108_0543`).
- Ciclo: rascunho → convocada → aberta → encerrada; rascunho e convocada podem ser canceladas. Cada passagem é um UPDATE condicionado à situação anterior.
- Edital como comunicado pela outbox (ADR 0059), com pelo menos 8 dias até a primeira convocação; a segunda, quando houver, pelo menos 30 minutos depois. Se o edital falhar, a assembleia volta a rascunho.
- Presença: a unidade com receita vencida e não paga na entrada fica presente, mas sem voto (Código Civil, art. 1.335, III).
- Encerrar exige todos os itens apurados e gera a ata com `minutes_sha256`; depois disso nada muda.
- O morador vê as assembleias no aplicativo quando a função está ligada no portal (AP-153), só para leitura.

## Permissões e segurança
- `erp.assemblies.view` para ver e `erp.assemblies.manage` para mudar; convocar exige também `erp.announcements.manage`. O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Escopo por condomínio no servidor; fora dele, 404.
- Toda criação, convocação, abertura, presença, encerramento e cancelamento vai para a auditoria; na presença, sem o nome.

## UI e estados
- Sem assembleias: "Nenhuma assembleia ainda", com o convite para criar a primeira e convocar pelo edital.
- A tela só mostra os botões que a situação e a permissão permitem; a API confere de novo.

## Critérios de aceite
- [x] Ciclo, edital, presença, encerramento e cancelamento cobertos por `AssembliesTest` e `AssembliesIntegrationTest`
- [x] Tela coberta por `AssemblyScreensIntegrationTest`; conferência, histórico e rascunhos vencidos por `AssemblyReadinessTest`, `AssemblyHistoryTest` e `AssemblyDraftCancellationTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- FEITO (ADR 0735): edital no editor antes de convocar, PDF do edital e da ata com observações e linhas de assinatura.
- A assembleia virtual não tem vídeo nem voto do morador pelo aplicativo: o voto é registrado pela equipe na AP-017.
- O prazo de 8 dias é o usual; conferir a convenção de cada condomínio.
