# 0700 — Arquivo de abertura do app Ponto e conferência dos arquivos dos apps no CI

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 07:37 (Brasília), com print do Expo Go: "App ponto" — tela vermelha
  `Unable to resolve module ../../assets/intro-symbol.png from apps/ponto/src/ui/kit.tsx`.

## Contexto

O app Connect Ponto (ADR 0697, PR #781) copiou o `kit.tsx` dos outros apps, que usa
`assets/intro-symbol.png` no "puxar para atualizar" (o símbolo dourado da Connect que aparece, estica e
pulsa enquanto carrega). A imagem não foi copiada para `apps/ponto/assets/`. O `tsc` e o Jest do CI não
resolvem `require()` de imagem, então o erro só apareceu ao abrir o app no celular.

## Decisão

1. `apps/ponto/assets/intro-symbol.png` é o mesmo símbolo dourado da Connect (360 × 467) usado nos apps
   Morador, Meu Dia, SAC, Leituras e Portaria — o "puxar para atualizar" é igual em todos. O ícone do app
   (digital branca no dourado, ADR 0697) continua em `icon.png` e não muda.
2. `php tools/apps-arquivos.php` confere todo `require('./…')`/`import … from './…'` de imagem, fonte,
   vídeo ou JSON em `apps/*` (fora `node_modules`) e os `./assets/…` do `app.json` de cada app. Sai com 1 e
   lista o que falta. Roda no job `php` do `quality.yml`, em todo push e PR.
3. Conferência de 29/11: 64 referências nos 6 apps; a única que faltava era a do Ponto.

## Consequências

- Arquivo faltando em qualquer app passa a reprovar o CI antes de chegar ao celular.
- Caminho montado em tempo de execução (`require(variavel)`) não é conferido; o Metro também não aceita esse
  formato, então não há caso hoje.
