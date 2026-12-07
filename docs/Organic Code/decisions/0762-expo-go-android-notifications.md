# 0762 — expo-notifications só onde existe (Expo Go do Android)

- Status: Aceito
- Data: 05/12/2026
- ERP: 1.9.17

## Contexto

Abrindo os seis apps de celular pelo Expo Go (`bash tools/app-<nome>/celular.sh`), o Djalma viu no **Android**
a tela vermelha `Cannot find native module 'ExpoApplication'`, vinda de `expo-notifications` importado em
`app/_layout.tsx`. No iPhone os mesmos apps abriam normalmente.

CONFIRMADO no repositório: só SAC, Morador e Meu Dia usam `expo-notifications` (~58.0.11), e o
`expo-application` (58.0.4, dependência dele) está certo no `package-lock.json` dos três. Não era pacote
faltando nem `node_modules` velho: o Expo Go do Android não traz o push remoto desde o SDK 53, e o pacote
`expo-notifications` importa `expo-application` logo ao carregar (`getExpoPushTokenAsync`). Como o import era
estático no topo do `_layout.tsx`, o app inteiro caía antes da primeira tela. Leituras, Portaria e Ponto não
usam notificações e não têm o problema.

## Decisão

1. Cada app que usa notificação tem `src/lib/notificationsModule.ts` (igual nos três, referência `apps/sac`), com
   `loadNotifications()`: devolve o módulo, ou `null` na web e no Expo Go do Android
   (`Constants.executionEnvironment === 'storeClient'`); se o `require` falhar por outro motivo, também `null`.
2. `_layout.tsx`, `push.ts` (SAC e Morador) e `notify.ts` (Meu Dia) chamam `loadNotifications()` e não fazem nada
   quando vem `null`. `import type` continua permitido.
3. `tools/apps-notificacoes.php`, no CI (`quality.yml`), falha se algum arquivo dos apps importar
   `expo-notifications` direto ou se o `notificationsModule.ts` de um app divergir do SAC.

## Consequências

- Nos apps pelo Expo Go do Android: abrem normal, sem push, sem lembretes locais do Meu Dia e sem número no
  ícone; os avisos continuam no sininho e nas listas. No iPhone e no app instalado (build EAS) nada muda.
- Para testar push no Android é preciso o app instalado (build de desenvolvimento ou de loja), não o Expo Go.
- Testes: `tsc --noEmit` e `jest` dos três apps passando (SAC 32, Morador 70, Meu Dia 53);
  `php tools/apps-notificacoes.php` acusa os seis imports antigos e passa com a correção.
- Lacuna: não houve teste num Android real a partir da nuvem; a conferência final é o Djalma abrir os apps no
  Android pelo `celular.sh`.
