# 0742 — Quem abre a vistoria fica responsável por todos os itens

- Status: Aceito
- Data: 01/12/2026
- Origem: pedido do Djalma (01/12/2026): "quem fica responsável por todos os itens é quem abre a vistoria. Então já
  poderia marcar direto esse responsável até para facilitar."
- Relacionadas: ADR 0723 (vistoria em quadro), ADR 0698 (equipe por item no checklist de chegada).

## Decisão

1. `InspectionService::start()` grava `inspection_answers.responsible_user_id` = quem fez o check-in em todos os itens
   copiados do modelo, na mesma transação.
2. Só vale para quem pode ser escolhido na ficha do item (`InspectionBoard::staffOptions`: usuário confirmado, nível
   5 ou mais). Fora disso o item continua sem responsável, para a ficha não salvar um nome que a lista não mostra.
3. Na ficha de cada item o responsável continua editável (trocar por outra pessoa ou deixar em branco); a equipe do
   item não muda.
4. O Meu Dia não enche: item *A verificar* só entra com o dia escolhido à mão (regra da ADR 0723). Item marcado *Com
   problema* já entra no Meu Dia de quem abriu, como se o responsável tivesse sido escolhido na ficha.
5. Vistorias já abertas antes desta versão não mudam.
6. A auditoria da criação passa a registrar `responsible_user_id`.

## Testes

`InspectionBoardTest::testWhoOpensIsResponsibleForEveryItemAndCanChangeIt`, ajuste em
`testTeamChangesReleaseTasksAndConversation` (tira o responsável para testar só a equipe) e
`InspectionServiceTest::testFullFlowFromCheckinToReport` (quem não é da equipe não vira responsável).
