# 0765 — Ícones dos botões de ação sempre visíveis e coluna de ações fixa

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.26
- Relacionadas: 0629 (campo padrão e espaçamento), 0742 (telas de notebook), 0745 (correções do teste do manual)

## Contexto

Em 06/12 o Djalma mandou dois prints da tela do notebook (Mac): em **Unidades** o botão de editar aparecia só como
o quadrado verde do passar o mouse, sem o lápis; em **Boletos** os quatro botões de ação viraram pontinhos. Pediu
para conferir o sistema inteiro, porque quem nunca usou o sistema não sabe o que pode fazer.

CONFIRMADO (código):
- `erp.css` tem `img, svg { display: block; max-width: 100% }`. Os ícones do ERP são SVG (`$icon()`), então
  herdam o `max-width: 100%`. Numa tabela mais larga que a tela, o navegador calcula a largura mínima da coluna
  tratando a imagem com largura em porcentagem como comprimível (largura mínima zero); o Safari (WebKit) aplica isso
  ao SVG e encolhe o ícone até sumir. O Chromium não reproduz, por isso passou nos testes automáticos.
- 59 botões do ERP têm só ícone; 52 tinham `aria-label` (leitor de tela) mas nenhuma dica visível (`title`).
- O Studio usa `ion-icon` com largura fixa (`.studio-icon-action`, 19 px) e `white-space: nowrap`: os ícones não
  encolhem, mas a coluna de ações não ficava presa à direita.

## Decisão

1. `.erp-icon { max-width: none; min-width: 0 }` e `flex-shrink: 0`: o ícone tem sempre o próprio tamanho, em
   qualquer navegador. Corrige a causa de uma vez para todas as telas, sem mexer tela a tela.
2. Coluna de ações (`td.is-actions` e a última coluna com `.erp-table__actions`): `white-space: nowrap`,
   `width: 1%`, botões sem quebrar nem encolher, e o título da coluna também preso à direita. A tabela rola para o
   lado dentro do `.erp-table-wrap`; os botões ficam por cima, à vista.
3. `erp.js`: todo `a`, `button` ou `summary` que só tem ícone e tem `aria-label` ganha `title` igual, também nos que
   aparecem depois (modais e listas montadas pelo JavaScript, via `MutationObserver`). Assim a dica aparece ao parar
   o mouse sem editar as 52 telas, e quem criar botão novo só precisa do `aria-label` (que já é obrigatório).
4. Studio: a coluna `.studio-table-action` fica presa à direita do mesmo jeito.
5. Central de Ajuda: seção "Os botões de ação das listas" no guia de primeiros passos.

## Consequências

- Os bundles `erp.min.css`, `erp.min.js` e `studio.min.css` foram regenerados.
- A dica vem do `aria-label`; botão só com ícone sem `aria-label` continua sem dica (e já falharia na
  acessibilidade). Hoje não há nenhum no ERP.
- PENDENTE: conferência visual no Safari do Mac do Djalma (o ambiente de CI só tem Chromium).
