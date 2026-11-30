# 0733 — Fontes do site, da Central de Ajuda e dos e-mails servidas do próprio site

- Status: Aceito
- Data: 30/11/2026
- Origem: lista de melhorias do lançamento (29/11/2026) e item "Google Fonts servidas do próprio site" da LGPD
  (ADR 0604). O Djalma pediu em 29/11 para fazer na versão 1.3 o que der da lista.

## Contexto

O site (`theme.php`, `sales.php`, `error.php` e o `@import` do `style.css`) e a Central de Ajuda carregavam DM Sans,
Montserrat, Inter e os ícones Material Symbols de `fonts.googleapis.com`. O navegador do visitante falava com o
Google ao abrir a página, antes do aceite dos cookies. O layout dos e-mails também pedia a Inter ao Google.

## Decisão

1. `container/shared/assets/fonts/` guarda os arquivos `.woff2` (subconjuntos latin e latin-ext, fontes variáveis)
   e as licenças: DM Sans, Inter e Montserrat na SIL OFL 1.1, Material Symbols na Apache 2.0.
2. `fonts.css` declara as famílias e a classe `.material-symbols-outlined`; os quatro layouts carregam só esse
   arquivo, com `?v=` pela data do arquivo, como o Organic.
3. O `@import` do Google saiu do `style.css` e do `site.min.css` (regerado).
4. O e-mail não carrega fonte de fora: usa a Inter se o aparelho tiver, senão Segoe UI, Roboto ou Arial.

## Testes

`tests/legacy/Unit/NoGoogleFontsTest.php`: nenhum arquivo de `container/` chama o Google Fonts, todo arquivo citado
em `fonts.css` existe, as licenças estão na pasta e os quatro layouts carregam `fonts.css`.
