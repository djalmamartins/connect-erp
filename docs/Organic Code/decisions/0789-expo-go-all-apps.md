# 0789 — Os seis apps ligados de uma vez para o Expo Go, com uma página de QR

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.53

## Contexto

Os seis apps Expo (`apps/morador`, `sac`, `meu-dia`, `leituras`, `portaria`, `ponto`) abriam no Expo Go do
celular um por vez, cada um pelo seu `tools/app-<nome>/celular.sh`, num Terminal próprio. O Djalma pediu um
comando só que ligue todos e deixe trocar de app no Expo Go sem voltar ao Mac.

CONFIRMADO: o Expo Go roda um app por vez, mas cada app pode ter o seu Metro ligado ao mesmo tempo, em portas
diferentes (as portas próprias por app vêm do ADR 0721). O Expo Go abre um app pelo endereço `exp://<ip>:<porta>`
(QR code ou link) e guarda os abertos nos Recentes da tela inicial. CONFIRMADO no `@expo/cli` 58: o Metro responde
`/status` com `packager-status:running`, e o manifesto pedido com `expo-platform` traz o endereço do pacote
JavaScript em `launchAsset.url` (conferido em 06/12 com o SAC e o Ponto).

## Decisão

1. `tools/apps/expo-go-todos.sh [apps...] [--android|--sem-preparar] [--limpar]`:
   - confere o Node, o Connect no Docker e as migrations (como os `celular.sh`), acha o IP do Mac e confere se as
     portas estão livres antes de abrir qualquer coisa;
   - abre a ponte de cada app (`tools/app-morador/ponte.mjs`, mesmas portas 8090–8095 e mesmas rotas por app);
     se a ponte do mesmo app já estiver aberta por outro Terminal (`simulador.sh pontes`), usa a mesma;
   - instala as dependências que faltam, **um app por vez**;
   - liga o Metro de cada app na sua porta (8081–8086), **um por vez**: o próximo só começa quando o anterior
     responde, porque o disco do Mac (`/Volumes/MAC HD`) é lento e seis ligando juntos disputam o disco. O log de
     cada um fica em `apps/<app>/.expo/expo-go.log`. `REACT_NATIVE_PACKAGER_HOSTNAME` fixa o IP no endereço do app;
   - o cache do Metro só é limpo quando o IP do Mac mudou desde a última vez (o endereço da API vai dentro do
     app) ou com `--limpar`; sem isso, a segunda vez liga bem mais rápido no disco lento;
   - Ctrl+C encerra tudo junto (pontes, Metros e a página) e devolve os arquivos que o Expo/npm regravaram
     (`guardar_arquivos_apps`/`devolver_arquivos_apps`, a versão de vários apps do ADR 0702).
2. `tools/apps/expo-go-pagina.mjs`: página local na porta 8089 (`PAGINA_PORTA=` troca), aberta na rede, com o QR de
   cada app e o botão **Abrir no Expo Go** (`exp://`). No Mac, lê-se o QR com o celular; no celular, abre-se a
   página no navegador (o Terminal mostra um QR dela) e toca-se no app: para trocar, volta-se à página. O QR usa
   o `toqr` que já vem com o `@expo/cli`, sem dependência nova. A página mostra se cada app está ligando,
   preparando, pronto ou parado.
3. A página **prepara** os apps um por vez: pede o manifesto como o Expo Go (iOS por padrão, `--android` para o
   Android) e baixa o pacote JavaScript uma vez, para a primeira abertura no celular não esperar o disco.
   `--sem-preparar` pula esse passo. Se o preparo falhar, o app abre do mesmo jeito, só mais devagar.

## Consequências

- Seis Metros ligados ocupam bastante memória no Mac; dá para ligar só alguns: `expo-go-todos.sh sac ponto`.
- Não funciona junto com um `celular.sh` ou `simulador.sh <app>` aberto no mesmo app (mesma porta): o script para
  e diz qual porta está em uso.
- Os limites do Expo Go continuam (sem push no Android, ADR 0762).
- `aquecer-modulos.mjs` (ADR 0763) não entra: ele é para a compilação no Xcode, e o Expo Go não compila.
- Ferramenta de laboratório, sem tela nova no sistema: não entra na Central de Ajuda.
- Testado num Linux com o SAC e o Ponto (Connect simulado): pontes, Metros, preparo (6,1 MB em 9 s), QR lido de
  volta e encerramento com os arquivos devolvidos. No Mac e no celular de verdade, só o Djalma testa.

## Ajuste de 07/12/2026 (ERP 1.9.55)

No Mac do Djalma o comando parou com "a porta 8081 do morador já está em uso" (um Metro de outro Terminal ou
esquecido ficou com a porta). Pedido dele: rodar em outra porta. Agora, quando a porta padrão do Metro, da ponte
ou da página está ocupada, o script escolhe a próxima livre que não seja de outro app, do Connect ou já escolhida,
avisa qual usou e segue; a página, o QR e o `EXPO_PUBLIC_API_URL` já saem com a porta nova. A ponte do mesmo app
aberta por outro Terminal continua sendo reaproveitada. O cache do Metro é limpo quando muda o IP do Mac **ou a
porta da ponte** (os dois vão dentro do app). Testado num Linux com 8082, 8091 e 8089 ocupadas: SAC na 8087,
ponte na 8096, página na 8097, e tudo encerrado no fim.
