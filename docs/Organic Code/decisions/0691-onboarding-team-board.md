# 0691 — Checklist de chegada em quadro de equipe: anexo, app do morador e Meu Dia

- Status: Aceito
- Data: 28/11/2026
- Pedido: Djalma, 28/11/2026 11:07 a 11:15 (Brasília): "visual eu não achei legal [...] uma barra grande
  [...] verificar, aberto, vencido"; "ficou faltando um anexo [...] CNPJ do condomínio [...] ir lá para a
  parte da documentação do prédio [...] no aplicativo [...] convenção, regimento interno, ata de eleição de
  síndico"; "poderia ser um estilo monday.com e ter a equipe toda trabalhando no check list de chegada";
  "poderia ser agendado automático no meu dia para cada um não esquecer o que tem que fazer". Entre três
  prévias (A lista com painel, B estilo monday, C pastas com cartões), escolheu a **B**.

## Decisão

1. **Tela** `/erp/condominios/{id}/checklist` vira um quadro em tabela por categoria (cor por grupo): item,
   responsável (iniciais), situação colorida na célula inteira com troca por um clique (`details` + botões
   que postam o status, sem JavaScript), prazo/validade com o dia no Meu Dia, linha do tempo, documento e
   "no app". No pé de cada grupo, barra colorida das situações e "x de y com arquivo". A barra grande de
   contadores saiu: anel de progresso + filtros pequenos por URL (`?ver=`). A ficha do item abre ao lado
   (`?item=ID`) com o formulário, os documentos e a conversa. Com a ficha aberta, a tabela esconde a linha
   do tempo e a coluna do app para caber sem rolagem lateral. Celular: ficha em cima da tabela.
2. **Anexo**: o arquivo vai para o Disco Virtual pelo `VirtualDisk::upload` (tipo pelo conteúdo, 20 MB,
   antivírus, pasta privada) e `condominium_onboarding_attachments` faz só o vínculo. Pasta nova
   **Documentos do condomínio** (`documentos`) no enum de `erp_documents.folder`. Pasta padrão por categoria
   (atas em Atas; Manutenção e Seguros em Contratos; Financeiro em Comprovantes; Funcionários em Outros).
   "Mostrar no app do morador" (`shared_with_residents`, ADR 0302) vem ligado em Documentação, Segurança e
   Seguros e desligado no resto (LGPD: contratos, financeiro e funcionários são internos). Nenhum e-mail ao
   morador (ADR 0601). Arquivo igual na mesma pasta é reaproveitado. Tirar o anexo desfaz só o vínculo.
   Exige `erp.condominiums.manage` **e** `erp.documents.manage`.
3. **Conversa da equipe** em `condominium_onboarding_comments`: texto simples até 2000 caracteres, escapado
   na tela, só interno. Pode conversar quem vê o checklist (`erp.condominiums.view`).
4. **Meu Dia**: `work_date` ("Fazer em") e `calendar_event_id` no item. `OnboardingSchedule::sync`, chamado
   em todo `OnboardingChecklist::update`, cria ou move uma tarefa (`studio_calendar_events`, tipo task, 08:00)
   para o responsável. Em aberto com responsável e sem dia, o dia é 3 dias antes do prazo, nunca antes de hoje.
   Em dia/Não se aplica conclui a tarefa; reaberto, ganha tarefa nova; sem responsável ou sem dia, a tarefa
   agendada é cancelada. O Meu Dia (ADR 0630/0658) não muda: a tarefa já aparece no ERP e no app, e atrasada
   vai para hoje em vermelho. Não mexe no esquema de `studio_calendar_events` (outra thread cria tarefas
   recorrentes nessa tabela).
5. **API REST** junto: `POST/PATCH/DELETE /api/v1/condominiums/{id}/onboarding/items/{item}/attachments[/{attachment}]`,
   `GET/POST .../comments`; `PATCH .../items/{item}` aceita `work_date`; o item traz `work_date`, `in_my_day`,
   `attachments` e `comments_count` (OpenAPI atualizado, também o enum de pastas com `comprovantes` e `documentos`).

Migration `20261128_1400_onboarding_board` (só acrescenta; `.down.sql` move os arquivos da pasta nova para
Outros antes de tirar a pasta do enum). Auditoria em anexo, visibilidade, mensagem e tarefa do Meu Dia.

## Fora desta etapa

Abas Quadro (kanban) e Calendário, aviso a quem é chamado com @ na conversa e "fulano está editando".

## Testes

- Integração `OnboardingBoardTest` (anexo no Disco Virtual e no app, duplicado, isolamento, arquivo recusado,
  conversa, Meu Dia automático, mover, concluir, reabrir, cancelar) e `CondominiumChecklistControllerTest`.
- Unitários `OnboardingBoardRulesTest` e `OnboardingChecklistViewTest` (quadro, ficha, filtros, permissões).
- Central de Ajuda: artigo `condominios/checklist-de-chegada` com 3 prints da base de demonstração.
