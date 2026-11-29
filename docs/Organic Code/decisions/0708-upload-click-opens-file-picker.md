# 0708 — Clicar na área de envio abre o Finder/Explorer

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma (29/11/2026): "em todo o sistema web, quando você clica para enviar uma imagem ou um documento, ele
  pede para arrastar. [...] O melhor era abrir o Finder ou o Explorer para procurar a imagem e enviar em vez de arrastar."
- Corrige: ADR 0628 (envio de arquivos padrão, `container/shared/assets/connect-fields/connect-upload.js`).

## Contexto

O componente único de envio (ADR 0628) já tinha o botão "Escolher arquivo" e a área clicável, mas nenhum dos dois abria
a janela de arquivos do sistema. Causa (CONFIRMADO com Playwright, evento `filechooser` nunca disparava): o botão chama
`input.click()`; o input fica dentro da área, o clique sobe até ela e o ouvinte da área fazia `event.preventDefault()`
em todo clique que não viesse de um `<button>`, inclusive o do próprio input. Cancelar o clique do `<input type=file>`
cancela a abertura da janela. Sobrava só arrastar, o que é ruim com um monitor só (precisa diminuir a janela).

## Decisão

1. **O clique do input passa.** O ouvinte da área ignora o clique cujo alvo é o próprio input e o de qualquer botão;
   nos demais pontos (texto, ícone, dica, fundo) cancela o padrão e abre a janela uma vez só. Vale para todos os campos
   de arquivo do ERP, Studio, Help Desk, Central de Suporte e app web do morador, porque todos usam o mesmo componente.
2. **Texto começa pelo clique.** "Clique para procurar o arquivo no computador" (ou "os arquivos"), botão "Escolher
   arquivo(s)" e, na dica, "ou arraste e solte aqui · Tamanho máximo…". Os textos próprios (`data-cx-upload-label`) do
   Studio/Help Desk mudaram igual; o teste proíbe `data-cx-upload-label="Arraste…"` novo.
3. **Teclado.** Tab chega no botão; Enter ou Espaço abrem a janela (botão nativo). A foto do usuário no Studio, que
   tinha o input com `display:none` (sem Tab), passa a esconder o campo só da vista e mostra o contorno de foco.
4. Arrastar e soltar continua igual. O site não tem campo de arquivo.

## Consequências

- Testes: `ConnectFieldsEverywhereTest::testUploadClickOpensSystemFilePicker` (contrato) e verificação no Chromium:
  botão, fundo, texto, dica, ícone, rótulo, Enter e Espaço abrem a janela exatamente uma vez; o arquivo escolhido entra
  no input original.
- Central de Ajuda: artigos "Enviar arquivos e escolher datas", "Foto do perfil" e "Disco virtual" falam do clique
  (Finder/Explorador de Arquivos) antes do arrastar.
- Lacuna: os prints marcados do Disco virtual ainda mostram o texto antigo da área até a próxima geração por
  `tools/help/prints.sh`.
