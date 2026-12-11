# 0826 — Janela "Selecionar unidades" e "Conta e comprovante" lado a lado na conta nova (ERP 1.11.13)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Pedido do Djalma (11/12/2026), na nova conta a pagar em produção:
1. Para dividir uma conta entre unidades, o bloco "Lançar também para outras unidades" (ADR 0313) mostrava todas as unidades como caixinhas soltas no formulário, além do campo "Unidade" separado. Ele mandou como referência uma tela de outro sistema: campo "Unidades" com um botão de casinha que abre a janela "Selecionar unidades", com "Utilizar todas as unidades" e a lista (unidade, bloco, proprietário/inquilino). Usado só como referência do fluxo; o desenho é o do ERP.
2. "Conta e comprovante" (ADR 0749) ficou "feio": tipo, documento e comprovante empilhados, com duas áreas de envio grandes.

## Decisão
1. No lançamento novo (lançamentos, contas a pagar e a receber), o campo "Unidade" vira **Unidades**: um campo que mostra o resumo ("Casa 1, Casa 3, Casa 5", até 3 nomes e "e mais N") com a contagem, e o botão da casinha. Os dois abrem a janela **Selecionar unidades** (`<dialog class="erp-modal">`), com "Selecionar todas (N)", busca por unidade, bloco ou nome (com busca, "Selecionar todas" vale para as encontradas) e a tabela Unidade, Bloco e Proprietário / inquilino. Clicar na linha marca. Confirmar grava; Cancelar, Esc ou clique fora desfazem as marcações.
2. As caixinhas da janela não têm `name`. Ao confirmar, o `erp.js` escreve os campos escondidos: a primeira marcada em `unit_id` e as outras em `extra_unit_ids[]` (o contrato do ADR 0313 não muda, nem a API). Com duas ou mais aparece **Forma de divisão** (Valor para cada unidade / Dividir o valor entre as unidades).
3. `EntryUnits::create`: sem `unit_id` e com `extra_unit_ids`, a primeira vira a principal (antes era erro "Escolha a primeira unidade").
4. `EntryUnits::pickerRows`: bloco de `erp_units` e proprietário/inquilino ativos de `erp_residents` (com `ends_on` vencido de fora). Nomes só para quem tem `erp.residents.view`; sem a permissão a coluna some.
5. "Conta e comprovante": os dois campos lado a lado (`repeat(auto-fit, minmax(240px, 1fr))`, empilham em tela estreita), o tipo do documento num seletor pequeno ao lado do rótulo "Documento", áreas de envio compactas (ícone, "Escolher arquivo" e "ou arraste aqui") e uma linha de ajuda só. O clique continua abrindo o Finder/Explorer (ADR 0708).
6. Editar um lançamento continua com o campo "Unidade" de sempre.

## Consequências
- Testes: `EntryUnitsTest::testPickerWindowPromotesFirstAndListsOccupants` (integração), `EntryUnitsPickerScreenTest` (unidade) e o render-smoke do AP-023.
- Central de Ajuda: Contas a pagar, Contas a receber e Lançamentos com o passo a passo novo; print novo `contas-a-pagar-selecionar-unidades`.
- Limite de 100 unidades por cadastro continua (`EntryUnits::MAX_UNITS`); a janela avisa antes de confirmar.
- O filtro por coluna da referência virou uma busca só.
