# 0702 — Arquivos dos apps regravados pelo Expo e pelo npm não param o teste da main

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 07:54 (Brasília): `bash tools/testar-main.sh` parou com
  `apps/ponto/package-lock.json`, `apps/ponto/tsconfig.json`, `apps/portaria/package-lock.json` e
  `apps/portaria/tsconfig.json` alterados, logo depois de ele descartar os mesmos arquivos do Meu Dia e do SAC.

## Contexto

O `tools/testar-main.sh` (PR #517) já devolvia à versão do repositório os arquivos que o próprio sistema
regrava, mas a lista era fixa (morador, meu-dia e sac). Os apps Leituras, Portaria e Ponto vieram depois e
ficaram de fora. Quem regrava: o `npx expo start` reescreve o `tsconfig.json` (entradas do `include`
conforme a versão do Expo no Mac) e o `npm install` dos `tools/app-*/celular.sh` reescreve o
`package-lock.json` (versão do npm do Mac diferente da que gerou o lock).

## Decisão

1. `tools/testar-main.sh` trata como regravado **todo** `apps/*/tsconfig.json` e `apps/*/package-lock.json`
   (app novo entra sozinho). Como antes: só se o arquivo não estiver no stage, guarda a cópia em
   `.local/logs/testar-main-*/regravados/` e faz `git checkout --` dele.
2. `tools/apps-guardar-arquivos.sh`, usado pelos 6 `tools/app-*/celular.sh`:
   - guarda o `tsconfig.json` e o `package-lock.json` do app antes de abrir o Expo e devolve os dois ao sair
     (fim normal, erro ou Ctrl+C), com a data original do arquivo (`cp -p`), para não forçar outra instalação;
   - instala com `npm ci` (não reescreve o lock) e só cai no `npm install` se o lock não bater com o
     `package.json`.
3. Os arquivos versionados não mudam: o que o Expo grava no Mac depende da versão instalada lá e o CI
   (`npm run typecheck`) continua usando o `tsconfig.json` do repositório.

## Consequências

- Abrir qualquer app no celular deixa a pasta limpa ao fechar; se o Expo ainda estiver aberto em outro
  Terminal, o `testar-main.sh` devolve os arquivos sozinho e segue.
- `npm ci` apaga e recria o `node_modules`; só roda quando falta o `node_modules` ou o `package-lock.json`
  mudou (por exemplo, depois de um `git pull`), como antes.
- Outro arquivo versionado alterado continua parando o teste (o script não mexe nele).
