# 0825 — Enquetes dos grupos do WhatsApp guardadas como prova da assembleia (ERP 1.12.0)

Data: 11/12/2026 · Situação: Aceito

## Contexto
O Connect Talk 1.12.0 ganhou o menu Grupos: mensagens de grupo não abrem atendimento, e a equipe pode criar enquete
(só em grupo). Djalma pediu, em 11/12/2026, que a enquete tenha a opção de "linkar com votação no ERP [...] para a gente
poder registrar as votações e guardar, se em caso de necessidade". No cartão de decisão ele escolheu **registro de prova
no ERP** (a outra opção era contar como voto oficial da pauta).

## Decisão
1. Tabelas `erp_talk_polls` (enquete, condomínio, assembleia obrigatória, item da pauta opcional, idempotente por
   `talk_poll_id`) e `erp_talk_poll_votes` (cada voto e cada troca de voto, idempotente por `talk_vote_id`, com
   `evidence_sha256` do voto como chegou). Migration `20261211_2130_talk_group_polls` (com down).
2. API do Talk, escopo novo **`polls.write`** (marcar no token do Talk em Configurações › Integrações):
   `GET /api/v1/talk/condominiums/{id}/assemblies` (rascunho, convocada ou aberta, com a pauta),
   `POST /api/v1/talk/polls` e `POST /api/v1/talk/polls/{id}/votes` ({id} = id da enquete no Talk).
3. **Fora da apuração**: nada vai para `erp_assembly_votes`. O WhatsApp não confirma a unidade, presença, procuração
   nem inadimplência (art. 1.335, III); por isso o voto do grupo é só prova.
4. O telefone de quem votou liga o voto à pessoa e à unidade do condomínio da enquete (`erp_residents`), quando acha.
5. Tela: card **Enquetes do WhatsApp** na Assembleia Virtual e no Parecer, com placar (último voto de cada pessoa,
   quem tirou o voto não conta) e histórico com o código de conferência. Sem editar nem apagar pelo ERP.
6. Central de Ajuda: seção "Enquetes do WhatsApp (prova)" no artigo Assembleia Virtual.

## Consequências
- Ler os votos exige o motor do WhatsApp do Talk (Evolution) 2.3.7 ou mais novo, guardando as mensagens no banco dele.
- Telefone de quem votou fica guardado (LGPD: finalidade de prova da assembleia; acesso de quem vê a assembleia).
- Enquete criada antes de ligar ao ERP não é registrada depois.
