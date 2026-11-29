# 0724 — Contas fixas do condomínio no checklist de chegada

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 (Brasília): "Talvez essa ideia poderia entrar até no checklist de entrada para a gente
  poder já marcar essas datas." Etapa 2 da proposta aprovada ("ok", 08:12) das contas da semana no Meu Dia (ADR 0706).
- Usa: ADR 0013 e 0694 (checklist de chegada), 0027 (lançamentos fixos), 0706 (contas da semana no Meu Dia),
  regra de exemplos de Minas Gerais (Copasa, Cemig, Gasmig).

## Contexto

As contas fixas do prédio (água, energia, gás, telefone, salários, guias) só chegam ao Meu Dia do Financeiro
depois de cadastradas como lançamentos fixos (ADR 0706). Na chegada de um condomínio a equipe já passa item a item
pelo checklist, então é ali que fica mais fácil lembrar de cadastrar todas.

## Decisão

1. **Item novo no catálogo**: `contas_fixas`, "Contas fixas do condomínio", categoria Financeiro e fiscal,
   prazo padrão de 15 dias, sem renovação (migration `20261129_2200_onboarding_fixed_bills`). Os condomínios que já
   começaram o checklist ganham o item na migration, como faria o "Sincronizar".
2. **Ficha do item** (`/condominios/{id}/checklist?item=ID`): lista os lançamentos fixos de despesa ativos do prédio
   (dia ou dia útil, como paga, valor, "previsto" quando muda todo mês, total por mês) e diz de quem é o Meu Dia
   (responsável financeiro ou todos do papel Financeiro). Só aparece para quem tem `erp.recurring_entries.view`.
3. **Atalhos para o que falta** (`FixedBills::SUGGESTIONS`): Copasa (dia 10, débito automático, conta 2.02), Cemig
   (dia 10, débito automático, 2.03), Gasmig (dia 15, boleto), telefone e internet (dia 10, boleto), salários
   (5º dia útil, transferência, 2.01), FGTS (dia 20, guia) e INSS/DCTFWeb (dia 20, guia). Cada atalho abre
   `/financeiro/lancamentos-fixos/novo?condominio=ID&conta=CHAVE&checklist=ITEM` já preenchido; a conta do plano
   vem do plano do condomínio, senão do padrão. O valor fica para quem cadastra. Uma sugestão some quando uma
   descrição já cadastrada contém a palavra dela (ex.: "Copasa", "água").
4. **Nada é gravado fora do cadastro de Lançamentos fixos**: o atalho só preenche o formulário; a gravação passa pelo
   RegistryService com as mesmas validações, permissões (`erp.recurring_entries.manage`) e auditoria. O campo
   escondido `_return` volta para a ficha do item depois de salvar, e só aceita
   `/condominios/{id}/checklist?item={id}#ficha` do mesmo condomínio do lançamento (sem redirecionamento aberto).
5. **API**: `GET /api/v1/condominiums/{id}/onboarding/fixed-bills` (view do condomínio e dos lançamentos fixos)
   devolve as contas, o responsável, o total e o que falta com `prefill` para `POST /api/v1/recurring-entries`.
6. A situação do item continua manual: quando todas as contas estiverem cadastradas, a equipe marca **Em dia**.

## Consequências

- Sem tabela nova; a migration só insere o modelo e os itens. O `.down` tira o item ainda não trabalhado
  (A verificar, sem protocolo) e desliga o modelo; os lançamentos fixos cadastrados continuam.
- Testes: `FixedBillsRulesTest` (o que falta, rótulo do dia, volta só para o checklist) e `FixedBillsChecklistTest`
  (item no checklist, lista do prédio, cadastro preenchido gravado pelas regras de Lançamentos fixos).
- Central de Ajuda: Checklist de chegada (seção Contas fixas do condomínio) e Lançamentos fixos.
- Próximo passo possível: marcar o item sozinho como Em dia quando todas as sugestões forem cadastradas (não feito,
  porque nem todo prédio tem gás ou funcionários).
