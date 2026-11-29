# 0705 — Abertura animada padrão nos apps de celular

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 07:48 (Brasília): "Cria uma animação de abertura para todos os app".

## Contexto

Os apps Morador, Meu Dia e SAC já abriam com animação própria (ADR 0692, PR #777, escolhidas pelo Djalma):
Morador com o símbolo e o nome CONNECT, Meu Dia com a logo que vira o check do aviso de sucesso do ERP e SAC
com a marca dourada que gira e dá lugar ao fone. Os apps Ponto (ADR 0697), Portaria (ADR 0696) e Leituras
(ADR 0695) abriam direto, só com a tela nativa (ícone no fundo de cor), sem animação.

## Decisão

1. **Um componente só**, `src/ui/IntroSplash.tsx`, igual byte a byte nos apps SAC, Ponto, Portaria e Leituras.
   A coreografia é a do SAC, já aprovada: no fundo do ícone do app com o floral da Connect, a marca da Connect
   gira e some, o símbolo do app entra com um pulinho (spring), aparece o nome e a tela some revelando o app.
   Cerca de 2,5 s. Com "Reduzir movimento" ligado no aparelho mostra só o símbolo e esmaece.
2. O que muda por app fica em `src/ui/introConfig.ts` (imagens, cor do fundo, tamanhos, nome, cor do nome e da
   barra de status):

   | App | Fundo | Marca Connect | Símbolo | Nome |
   |---|---|---|---|---|
   | SAC | cinza #eceeed (inalterado) | dourada | fone | dourado #9a7614, a cor do fone (pedido do Djalma, 29/11) |
   | Ponto | dourado #ecd27a → #b8901f | branca | digital branca (ícone D) | branco com sombra leve (pedido do Djalma, 29/11) |
   | Portaria | vinho #9a2645 → #5c1326 | dourada #e2c25e | escudo dourado (ícone A) | dourado #f1d77d |
   | Leituras | verde-claro #dcf3e5 → #b9e4ca | verde #078b4c | medidor (ícone A) | verde #0b5e36 |

   As cores são as do `icon.svg` de cada ícone escolhido. As imagens novas (`intro-background.jpg` 1290 × 2796,
   `intro-mark.png` e `intro-glyph.png` 256 × 256) saem de `/mnt/project-files/aberturas/fonte/gerar.js`, que
   recorta o símbolo do `android-icon-foreground.png` do próprio app.
3. A tela nativa do `expo-splash-screen` (app.json) passa a ser a marca da Connect (`intro-mark.png`, 64 px) na cor
   do centro do fundo, a mesma do primeiro quadro da animação, para a troca não pular. O `_layout.tsx` segura a
   tela nativa (`preventAutoHideAsync`) até a abertura desenhar, como no SAC.
4. Morador e Meu Dia continuam com as aberturas próprias (escolhas do Djalma na ADR 0692); não foram trocadas.
5. `php tools/apps-abertura.php` (no job `php` do `quality.yml`) reprova se o `IntroSplash.tsx` de algum dos quatro
   apps ficar diferente do SAC, se faltar o `introConfig.ts` ou a abertura no `_layout.tsx`, ou se o app.json não
   bater com o `introConfig.ts` (imagem, `backgroundColor`, `imageWidth`).

## Consequências

- Os quatro apps têm a mesma abertura; mudar o movimento é mudar o arquivo nos quatro de uma vez (o CI cobra).
- Funciona no Expo Go: só `Animated` do React Native e `expo-splash-screen`, que os apps já tinham; nenhuma
  dependência nova. No Expo Go a tela nativa pode ser a do próprio Expo Go; a animação aparece do mesmo jeito.
- `splash-icon.png` ficou sem uso no Ponto, Portaria e Leituras e não foi apagado.
- Prévias: `/mnt/project-files/aberturas/` (mp4 de cada app, um com os quatro lado a lado e um gif).
