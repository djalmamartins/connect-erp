# Connect ERP 1.11.13

11/12/2026 (ADR 0826). Pedido do Djalma na nova conta a pagar.

- **Unidades** (lançamento, conta a pagar e conta a receber novos): o campo mostra as unidades escolhidas e o botão da casinha abre a janela **Selecionar unidades**, com "Selecionar todas", busca por unidade, bloco ou nome, e a lista com unidade, bloco e proprietário/inquilino (nomes só para quem vê moradores). Confirmar grava; Cancelar, Esc ou clique fora desfazem.
- Com duas ou mais unidades aparece **Forma de divisão** (valor para cada unidade ou dividir o total). Sai um lançamento por unidade, como antes (ADR 0313).
- `EntryUnits::create`: sem unidade principal, a primeira de `extra_unit_ids` vira a principal.
- **Conta e comprovante**: documento e comprovante lado a lado, compactos, empilhando em tela estreita; tipo do documento ao lado do rótulo.
- Editar um lançamento continua com o campo Unidade de sempre.

Migration nova: `20261211_2210_versions_erp_1_11_13` (com down). Nenhuma mudança de tabela.
