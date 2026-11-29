# Checklist de chegada do condomínio

Origem: pedido do Djalma em 08/11/2026 ("quando ele chega, tudo que precisa, tudo que falta
para fazer… gerar protocolos para a gente poder consertar e manter tudo em dia"). Não é uma
rota do APControle: é funcionalidade própria do Connect ERP. Decisão técnica: ADR 0013.

## Objetivo

Quando a Connect assume um condomínio, verificar item a item o que existe, o que falta e o
que vence. O que falta vira **protocolo** com prazo e responsável; o que está em dia guarda a
**validade** e volta a pedir atenção antes de vencer.

## Situações de um item

| Status gravado | Rótulo | Efeito |
|---|---|---|
| `pending` | A verificar | Estado inicial. |
| `regular` | Em dia | Fecha o item. Sem validade informada, usa a periodicidade do catálogo. |
| `action_required` | Falta providenciar | Gera protocolo `CHK-AAAA-NNNNNN` (uma vez) e prazo padrão do item. |
| `in_progress` | Em andamento | Mantém o protocolo; também gera se ainda não houver. |
| `not_applicable` | Não se aplica | Fecha o item (ex.: prédio sem elevador). |

Situações calculadas na leitura (não gravadas): `expiring` (em dia, vence em até 30 dias),
`expired` (validade passou), `overdue` (protocolo aberto com prazo vencido).

## Catálogo inicial (configurável)

Tabela `onboarding_item_templates`. Prazo = dias para regularizar; Renovação = meses até vencer.

| Categoria | Item | Prazo | Renovação |
|---|---|---|---|
| Documentação | CNPJ do condomínio (tem ou precisa abrir) | 30 | — |
| Documentação | Convenção registrada em cartório | 60 | — |
| Documentação | Regimento interno | 60 | — |
| Documentação | Ata de eleição do síndico vigente | 30 | — |
| Documentação | Certificado digital e-CNPJ | 15 | 12 |
| Documentação | Contrato de administração com a Connect | 15 | — |
| Segurança e Bombeiros | AVCB / CLCB do Corpo de Bombeiros | 90 | informar validade |
| Segurança e Bombeiros | Extintores: recarga e inspeção | 30 | 12 |
| Segurança e Bombeiros | Mangueiras e hidrantes: inspeção | 30 | 12 |
| Segurança e Bombeiros | SPDA (para-raios): laudo | 60 | 12 |
| Segurança e Bombeiros | Brigada de incêndio | 60 | 12 |
| Manutenção | Elevadores: contrato de manutenção | 30 | 12 |
| Manutenção | Limpeza da caixa d'água | 30 | 6 |
| Manutenção | Dedetização e desratização | 30 | 6 |
| Seguros | Seguro obrigatório da edificação (CC art. 1.346) | 15 | 12 |
| Financeiro e fiscal | Conta bancária em nome do condomínio | 30 | — |
| Financeiro e fiscal | Contas fixas do condomínio (ADR 0724: lista dos lançamentos fixos e atalhos para Copasa, Cemig, Gasmig, salários e guias) | 15 | — |
| Financeiro e fiscal | Prestação de contas da gestão anterior | 30 | — |
| Financeiro e fiscal | Levantamento de inadimplência | 30 | — |
| Financeiro e fiscal | Certidões negativas (Receita e FGTS) | 30 | 6 |
| Funcionários | Funcionários registrados e eSocial em dia | 30 | — |
| Funcionários | PGR e PCMSO | 60 | 12 |

**INFERIDO:** prazos e periodicidades são valores de mercado para começar; a validade do AVCB
varia por estado e por porte da edificação, por isso o item não tem renovação automática e a
data deve ser informada. A Connect deve revisar a lista. "RCB" no pedido foi interpretado
como AVCB/CLCB.

## Telas e API

- `GET /erp/condominios/{id}/checklist` — resumo (percentual em ordem, a verificar, protocolos
  abertos, vencidos ou vencendo) e itens agrupados por categoria. Link a partir da ficha do condomínio.
- `POST /erp/condominios/{id}/checklist/iniciar` — cria os itens ativos do catálogo (idempotente;
  serve também para puxar itens novos do catálogo).
- `POST /erp/condominios/{id}/checklist/itens/{item}` — atualiza situação, prazo, validade,
  observações e responsável.
- `POST /erp/condominios/{id}/checklist/itens` — pendência avulsa, já com protocolo.
- API REST equivalente em `/api/v1/condominiums/{id}/onboarding` (ver `docs/api/openapi.yaml`).

### Quadro da equipe (ADR 0694, 28/11/2026)

Proposta B escolhida pelo Djalma (prévias em `/mnt/project-files/checklist-chegada/propostas/`):

- Tabela por categoria com a situação colorida na célula (troca com um clique, sem JavaScript), responsável,
  prazo e dia no Meu Dia, linha do tempo, documento e "no app"; barra colorida e "x de y com arquivo" no pé.
- Filtros pequenos (`?ver=pendentes|vencendo|em-dia|sem-anexo|comigo`) no lugar da barra grande de contadores.
- Ficha do item ao lado (`?item=ID`): situação, prazo, validade, responsável, **Fazer em (Meu Dia)**,
  observação, documentos e conversa da equipe.
- `POST .../itens/{item}/anexos` (multipart), `.../anexos/{attachment}/app`, `.../anexos/{attachment}/remover`
  e `.../itens/{item}/conversa`. API: `attachments` e `comments` sob `/onboarding/items/{item}`.
- Anexo: arquivo no Disco Virtual (pasta nova **Documentos do condomínio**, `documentos`), vínculo em
  `condominium_onboarding_attachments`; `shared_with_residents` põe o arquivo em Documentos do prédio no app.
- Meu Dia: `work_date` + `calendar_event_id` (tarefa em `studio_calendar_events`, 08:00). Em aberto com
  responsável e sem dia: 3 dias antes do prazo, nunca antes de hoje.
- Equipe do item (ADR 0698): além do responsável, até 10 pessoas em `condominium_onboarding_item_members`,
  cada uma com a própria tarefa no Meu Dia; `team_user_ids` no PATCH e `team` no item. Menu da situação em
  `position: fixed` (`details[data-erp-float]`), sem criar rolagem na tabela.
- Quadro (kanban) e Calendário como abas: PENDENTE (etapa 2).

## Regras

- Leitura: `erp.access` + `erp.condominiums.view`. Alteração: `erp.condominiums.manage` + CSRF.
- Escopo por condomínio no servidor (`CondominiumScope`); fora do escopo responde 404.
- Toda alteração gera `system_audit_logs` (entidade `condominium_onboarding_items`).
- Catálogo: tela `/erp/checklist/catalogo` e API `/api/v1/onboarding/templates`, com
  `erp.access` + `erp.onboarding.catalog`. Incluir, editar e desativar (não há exclusão). O código
  não muda depois de criado. Itens já copiados para condomínios mantêm o nome antigo.

## Avisos de vencimento

`service/jobs/onboarding-alerts.php`, uma vez por dia (ex.: `0 7 * * *`). Avisa itens que vencem
em até 30 dias, vencidos e protocolos com prazo vencido. Vai para o responsável do item; sem
responsável, para quem tem `erp.condominiums.manage` e acesso ao condomínio. Cria notificação no
sistema e e-mail na `mail_queue` (template `container/send/default/v1/pages/checklist-alert.php`,
enviado pelo worker de e-mail existente). Cada item é avisado uma vez por situação
(`alerted_situation`, migration `20261108_0011_onboarding_alerts`); qualquer atualização do item
zera esse controle.

Agendamento: serviço `scheduler` do `compose.yaml` (`service/jobs/scheduler.sh`) roda o job ao
subir e todo dia às 07:00 (America/Sao_Paulo). `CONNECT_JOB_HOST` (padrão `erp.connect.lab`) define
o domínio dos links. Para ativar no lab: `docker compose up -d --build scheduler`. Em produção sem
Docker, usar cron: `0 7 * * * CONNECT_JOB_HOST=<domínio do ERP> php service/jobs/onboarding-alerts.php`.

## PENDENTE

- FEITO: o cadastro (AP-004, CondominiumRegistry::create) já chama
  `OnboardingChecklist::start()` na mesma transação e redireciona para o checklist.
- FEITO (ADR 0694): anexar documentos ao item, com ida opcional ao app do morador.
- Etapa 2 do quadro: abas Quadro e Calendário, aviso a quem for chamado com @ na conversa e
  "fulano está editando".
- Ligação com a vistoria presencial (thread própria): achados da vistoria devem abrir itens
  avulsos aqui em vez de outra tabela de protocolos.
