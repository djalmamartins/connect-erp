# ADR 0814 — Matérias e depoimentos do site antigo no banco novo

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0604 (CDC, sem avaliação inventada), ADR 0813 (1.11.3)

## Contexto

A produção subiu com o banco do zero (10/12). O Djalma pediu para manter as matérias do blog que estavam publicadas no
site antigo (banco `u807812373_db`: 17 matérias, 8 categorias, 94 MB de imagens) e preparar os depoimentos.

## Decisão

- `tools/hosting/importar-blog-antigo.php --antigo=<pasta do site antigo>`: sem `--aplicar` só mostra; com `--aplicar`
  importa. Lê o banco antigo pelo `.env` da pasta antiga (só leitura).
- Categorias pelo endereço (uri), criando as que faltam. Matérias publicadas que ainda não existem pelo endereço, com o
  primeiro administrador como autor; título e resumo sem entidade HTML; texto igual. Pode rodar de novo sem duplicar.
- Depoimentos (tabela `brief`) entram **sempre como rascunho**: o Djalma confere e publica em Studio › Depoimentos só os
  reais (ADR 0604).
- Imagens: `storage/images` da pasta antiga para a nova, sem sobrescrever.
