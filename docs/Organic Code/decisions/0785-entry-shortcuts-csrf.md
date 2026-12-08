# 0785 — Token CSRF na barra de atalhos dos lançamentos (copiar e excluir em lote)

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.50
- Relacionadas: 0313 (atalhos da lista de lançamentos), 0203 (cancelar lançamento com motivo)

## Contexto

O Djalma (06/12/2026) marcou 2 lançamentos em Financeiro › Lançamentos, abriu **Excluir lançamentos**, escreveu o
motivo e recebeu "Token CSRF ausente ou inválido.". O `erp.js` (bloco `data-entry-shortcuts`) cria o cliente da API
com `apiClient(bar)`, que lê o token do campo `name="csrf"` **dentro da barra**. O componente
`components/finance/entry-shortcuts.php` nunca teve esse campo, então o cabeçalho `X-CSRF-Token` ia vazio e a API
recusava. O mesmo acontecia com **Copiar lançamento(s)** (`POST /api/v1/entries/copy`).

## Decisão

- A barra de atalhos inclui `csrf_input()` quando há condomínio escolhido (é quando copiar e excluir aparecem).
  Nada muda no JS nem na API: a validação do servidor continua igual.
- Teste de render (`tests/erp/render-smoke.php`) confere que o campo está na barra.
- Varredura dos 38 `apiClient(...)` do `erp.js`: só esta barra lia o token de um lugar sem o campo; os demais
  têm `csrf_input()` no próprio bloco ou usam o formulário em volta.

## Consequências

- Excluir (cancelar com motivo) e copiar lançamentos marcados voltam a funcionar.
- Migration `20261206_2250_versions_entries_csrf` registra a 1.9.50 em Studio › Versões (1.9.49 fica com o branch do app Leituras).
