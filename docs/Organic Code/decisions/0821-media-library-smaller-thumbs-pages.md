# ADR 0821 — Biblioteca de mídia com miniaturas menores e páginas (ERP 1.11.8)

- Status: Aceito
- Data: 11/12/2026
- Relacionados: ADR 0816 (selo DP), regra de 20/11 (paginação com URL amigável /p/N)

## Contexto

Com as ~300 imagens do site antigo, o Djalma pediu paginação na biblioteca de mídia e as miniaturas pela metade do
tamanho. A página Studio › Mídia já paginava (25 por página, `/studio/media/p/N`) com 5 miniaturas por linha. A janela
"Escolha uma imagem" (`/studio/media/library`) mandava só as 120 mais novas, sem páginas: o resto não aparecia.

## Decisão

- Studio › Mídia: 10 miniaturas por linha (8 até 1180 px, 4 no celular), textos e selos menores, 50 por página no mesmo
  endereço `/studio/media/p/N`.
- `mediaLibrary` devolve todas as imagens; a janela mostra 60 por vez com Anterior/Próxima, e a busca filtra todas.
- CSS e JS no `admin.css`/`scripts.js`, com `studio.min.*` gerados por `service/commands/build-studio-assets.php`.

## Consequências

- Sem mudança de banco além da linha de versão; `VERSION_ERP = "1.11.8"`, migration `20261211_0040`.
