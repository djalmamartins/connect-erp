# 0763 — Apps de celular no Simulador do iPhone e no emulador do Android, no Mac

- Status: Aceito
- Data: 05/12/2026
- ERP: 1.9.18

## Contexto

Os seis apps Expo (SDK 58: `apps/morador`, `sac`, `meu-dia`, `leituras`, `portaria`, `ponto`) só abriam no
celular pelo Expo Go (`bash tools/app-<nome>/celular.sh`). O Expo Go tem limites (sem push no Android, ADR 0762)
e depende do celular no mesmo Wi-Fi. O Djalma quer ver os apps no próprio Mac mini, sem Expo Go. Ainda não há
conta paga de desenvolvedor da Apple nem do Google, então um build de loja (EAS) está fora.

CONFIRMADO: compilar para o **simulador** não precisa de assinatura nem de conta paga da Apple; precisa do Xcode
(App Store, grátis) e do CocoaPods. O `expo prebuild` gera `ios/`/`android/` (já ignorados no `.gitignore` de cada
app), regrava os scripts do `package.json` e cria o Info.plist com `NSAllowsLocalNetworking` (o app fala com
`http://localhost`); no Android o manifest de debug libera `http` (conferido com `expo prebuild` em 05/12).

## Decisão

1. `tools/apps/simulador.sh <app|todos|pontes> [--android] [--expo-go] [--limpar]`:
   - **um app** (padrão): confere Xcode, licença, simulador do iOS e CocoaPods; liga o iPhone do simulador (o já
     ligado, o de `SIMULADOR=` ou o iPhone Pro do iOS mais novo), cadastra o Face ID e põe o GPS em Belo Horizonte
     (`LOCAL=` troca); sobe o Connect no Docker, confere migrations, abre a ponte do app e roda
     `npx expo run:ios` (build de desenvolvimento, com o Metro: alteração no código aparece na hora).
   - **todos**: instala os seis no simulador em versão fechada (`--configuration Release --no-bundler`, o código vai
     dentro do app) e deixa as seis pontes abertas. **pontes**: só as seis pontes, para usar os apps já instalados.
   - **--android**: Android Studio (SDK em `~/Library/Android/sdk`, Java do próprio Android Studio), liga o primeiro
     celular virtual, `adb reverse` da porta da ponte e `npx expo run:android`. **--expo-go**: Expo Go dentro do
     simulador, sem compilar.
2. Mesmas portas do `celular.sh` (ponte 8090–8095, Metro 8081–8086, ADR 0721) e mesma `ponte.mjs`, com as mesmas
   rotas liberadas por app; no simulador o endereço da API é `http://localhost:<porta da ponte>`.
3. `tools/apps-guardar-arquivos.sh` também guarda e devolve `package.json` e `app.json` (o prebuild regrava os
   scripts), para o `tools/testar-main.sh` não parar com a pasta alterada (ADR 0702).

## Consequências

- Primeira compilação de cada app leva alguns minutos; as seguintes são rápidas.
- O simulador do iPhone não tem câmera: foto do medidor (Leituras), QR code (Ponto) e câmera do avatar não
  funcionam lá; o resto sim. Face ID: menu Features > Face ID > Matching Face do Simulador.
- Push remoto não chega no simulador sem conta da Apple; continua só no celular de verdade.
- Ferramenta de laboratório, sem tela nova no sistema: não entra na Central de Ajuda.
- Mudou `app.json`, ícone ou biblioteca nativa: rodar com `--limpar` para recriar `ios/`/`android/`.

## Ajuste de 05/12/2026 (ERP 1.9.20)

No Mac do Djalma (Xcode 27, iOS 27.2), `open -a Simulator` respondeu "Unable to find application named
'Simulator'". CONFIRMADO: no Xcode 27 o Simulator.app deixou de existir e virou o **Device Hub**
(`Xcode.app/Contents/Applications/DeviceHub.app`, abre um aparelho por `devices://device/open?id=<UDID>`); o
`@expo/cli` 58.1.20 dos apps já sabe disso. O script agora abre o Simulator.app quando existe (Xcode 26 ou
anterior) e, senão, o Device Hub pelo link do aparelho; se nenhum abrir, só avisa, porque o iPhone já foi ligado
pelo `xcrun simctl boot` e o app é instalado nele do mesmo jeito.

## Ajuste de 05/12/2026 (ERP 1.9.21)

Na primeira compilação do Morador no Mac do Djalma (Xcode 27.2, projeto em disco externo), o passo
"[Expo] Configure project" parou com "`ExpoModulesMacros scan-modules` timed out after 5000 ms" e "Scanning for
@ExpoModule classes didn't complete ... expo-modules-core" (xcodebuild 65). CONFIRMADO no
`expo-modules-autolinking` 58.1.0: o limite de 5 s é fixo (`moduleScanner.js`), sem variável para trocar.

1. `tools/apps/aquecer-modulos.mjs` roda a mesma busca (`expo-modules-macros`.`scanModules`) nos pacotes com
   `expo-module.config.json`, com limite de 3 minutos, antes de cada `expo run:ios`: o macOS já conferiu o
   programa e o disco já tem os arquivos em cache quando o Xcode faz a dele.
2. Se a compilação falhar mesmo assim, o script tenta mais uma vez (a mensagem do Expo manda "Build again").
3. No `todos`, um app que não compila não para os outros; o script lista no fim quais falharam.
4. As pontes saem sem as linhas "Terminated: 15".

## Ajuste de 05/12/2026 (ERP 1.9.22)

Só aquecer pode não bastar num disco externo lento (aqui mesmo a primeira busca levou 6,5 s). O
`aquecer-modulos.mjs` passa também a trocar o limite fixo do `moduleScanner.js` do `expo-modules-autolinking` do
app de 5 s para 2 minutos. A troca fica só em `node_modules` (fora do Git); um `npm ci` a desfaz e o script a
refaz antes de cada compilação. Ao subir o Expo, conferir se o limite mudou de lugar ou ficou configurável.

## Ajuste de 05/12/2026 (ERP 1.9.23)

Com o limite de 2 minutos o Morador compilou em Release (BUILD SUCCEEDED) e entrou no simulador, mas o `todos`
não passou para o SAC: nenhum outro app chegou a ser preparado. O `expo run:ios --no-bundler` instala e depois
abre o app pelo servidor do Expo, que nesse modo não existe, e o comando não voltou. No `todos` (Release) o
script não usa mais o `expo run:ios`: faz `expo prebuild` (se falta `ios/`), `pod install` (se o Podfile.lock
mudou), `xcodebuild ... -configuration Release -sdk iphonesimulator -derivedDataPath ios/build`, depois
`xcrun simctl install` e `xcrun simctl launch`. A saída do Xcode vai para `apps/<app>/.expo/xcodebuild-simulador.log`
e na tela aparecem só os erros e o resultado. Um app abrindo com Metro (`simulador.sh <app>`) continua com o
`expo run:ios`.
No Mac a busca aquecida levou 139 s (disco externo), mais que os 2 minutos do 1.9.22: o limite trocado passa a
10 minutos e o aquecimento a 15.

## Ajuste de 05/12/2026 (ERP 1.9.24)

O Djalma pediu para compilar um app de cada vez. `bash tools/apps/simulador.sh <app> --instalar` compila em
Release, instala no simulador e termina, deixando o Terminal livre para o próximo; os apps instalados se usam com
`bash tools/apps/simulador.sh pontes`. O `<app>` sem opção continua sendo o modo com Metro, que fica ligado até o
Ctrl+C (o app continua instalado no simulador, mas sem o Metro não abre).
Também: o Meu Dia parou com "the module `expo` is not installed". O `instalar_app` (`tools/apps-guardar-arquivos.sh`)
pulava a instalação só por existir `node_modules` mais novo que o lock, e marcava como pronta mesmo quando o
`npm ci`/`npm install` falhava. Agora confere `node_modules/expo/package.json`, só marca quando a instalação dá
certo e para com aviso quando não dá.
