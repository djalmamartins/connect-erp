# 0741 — Telas de notebook: colunas pela largura do conteúdo e Painel da visita em largura total

- Status: Aceito
- Data: 01/12/2026
- Origem: o Djalma, testando a versão de produção com o manual de teste, mandou o print do Meu Dia num notebook de
  1366 px: Agenda, Para agendar e Painel da visita em três colunas, com "Concluir" e "Atrasada desde 30/11 (1 dia)"
  espremidos. Pediu para dividir a tela em duas, levar o Painel da visita para cima ou para baixo e vistoriar o
  sistema inteiro.

## Causa

As regras de coluna usavam `@media` pela largura da janela. Com o menu lateral de 270 px (ADR 0718) e o
espaçamento da página, 1366 px de janela deixam cerca de 1000 px para o conteúdo; o Meu Dia só deixava as três
colunas abaixo de 1180 px de janela.

## Decisão

1. **Meu Dia**: o quadro (`.md-board`) vira container e mede a própria largura.
   - A partir de 1240 px de conteúdo (monitor grande): três colunas, como antes.
   - Entre 720 e 1240 px (notebook): Agenda e Para agendar dividem a tela; o Painel da visita fica em largura total,
     **em cima** quando há uma visita escolhida e **embaixo** enquanto é só o aviso de como escolher. Em largura
     total, os itens "O que acompanhar" e os botões da visita ficam lado a lado.
   - Até 720 px: uma coluna.
2. **Topo do ERP**: o caminho (Início / Cadastros / ...) fica numa linha só, com reticências nos níveis do meio se
   faltar espaço. Abaixo de 1440 px de tela, o rótulo "Selecione o condomínio" sai da vista (continua para o leitor de
   tela); o ícone e a lista ficam. Antes o caminho quebrava em três linhas a 1280 px.
3. **Formulário ao lado de coluna mais alta** (ficha de proprietário, síndico, funcionário...): `.erp-form` com
   `align-content: start`. As linhas esticavam até a altura da coluna lateral e os botões Cancelar/Salvar ficavam com
   120 px de altura.
4. **Formulário na coluna lateral** (cerca de 300 px no notebook): grade de até 360 px põe um campo por linha
   (a data "Início do vínculo" ficava cortada em meia linha).
5. **Filtro de um campo e botão** (ADR 0716): o botão desce para a linha de baixo quando não cabe (passava 23 px da
   caixa no App da portaria).
6. **Escolher a pessoa** (síndico e conselho): as abas quebram linha em vez de cortar "Síndicos profissionais".
7. **Help Desk, fila de chamados**: busca, filtros e ações em lote passam para duas linhas até 1600 px de tela (a
   1366 px os filtros mostravam "Toda", "Qual" e "C"). A regra fica no `connect-shell.css`, que não passa pelo
   `studio.min.css`.

## Conferência

Varredura com Playwright na base do passeio (`tools/e2e/seed.php`) em todas as páginas que o Administrador global
alcança no ERP, Studio e Help Desk e o morador no app web, a 1366 × 768 e 1280 × 800: página que rola de lado,
elemento que passa da caixa, botão quebrando linha, campo estreito e texto espremido. Os achados reais estão acima;
os demais eram falsos (campos nativos escondidos dos componentes de data e envio, ícones de CDN bloqueados na
nuvem, tabelas largas que rolam de propósito, como Permissões de usuários). Teste: `NotebookLayoutTest`.

## Fora desta decisão

`erp-grid--main`, `--3` e `--kpi` continuam por `@media`; a 1366 e 1280 px não apertaram. A versão no canto
(ADR 0715) continua por cima do conteúdo ao rolar, de propósito, sem receber cliques.
