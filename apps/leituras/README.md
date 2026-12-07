# Connect Leituras (app da equipe)

App iOS/Android das leituras mensais de consumo (água, gás e energia), em React Native com Expo (ADR 0695).
Mesma base dos apps da equipe (`apps/sac`, `apps/meu-dia`): login da equipe por token Bearer (`/api/v1/team/*`, ADR 0660)
e as rotas `/api/v1/meter-readings/app/*`. A leitura cai direto na tela **Leituras** do ERP, com a foto do relógio.

## Como funciona

1. Ao abrir, o app pega a localização e acha o prédio mais perto pelo ponto do condomínio que a vistoria já usa.
   Prédio sem ponto: escolha na lista e toque em **Estou aqui** para guardar a localização.
2. **Fazer leitura** abre a câmera no próximo relógio. Enquadre os números e tire a foto.
3. O celular lê os números na foto (Vision no iPhone, ML Kit no Android, pelo `expo-text-extractor`; a foto não sai
   do aparelho para ser lida). A pessoa confere, corrige se precisar e confirma.
4. A leitura vai na hora para o ERP com a foto. Sem internet, fica guardada e vai depois (aba **Enviar**).
   Consumo fora do normal (acima de 2× a média, abaixo da metade ou zero) pede confirmação e aparece marcado
   na tela Leituras do ERP.

## Rodar no celular (desenvolvimento)

No Mac do laboratório, com o Docker Desktop aberto e o celular no mesmo Wi-Fi:

```bash
bash tools/app-leituras/celular.sh
```

Abre a ponte na porta 8093 (só login e leituras) e o Expo na 8084. Leia o QR code com a câmera (iPhone) ou com o
Expo Go (Android) e entre com a sua conta do ERP.

**No Expo Go a leitura automática dos números não existe** (o módulo é nativo): o app pede para digitar o número,
e todo o resto funciona igual. Para testar a leitura automática é preciso um build do app (`npx expo run:ios --device`
com o Xcode, ou um build de desenvolvimento do EAS), que depende das contas Apple/Google da Connect.

## Comandos

```bash
npm ci
npm run typecheck
npm test
```

## No simulador do Mac (sem Expo Go)

`bash tools/apps/simulador.sh leituras` abre este app no Simulador do iPhone (precisa do Xcode; `--android` usa o emulador do Android Studio). `bash tools/apps/simulador.sh todos` instala os seis apps. Detalhes no ADR 0763.

## Todos os apps no Expo Go de uma vez

`bash tools/apps/expo-go-todos.sh` liga os seis apps (ou só os escolhidos, por exemplo `bash tools/apps/expo-go-todos.sh sac ponto`) e abre uma página com o QR de cada um; no celular, a página tem o botão Abrir no Expo Go para trocar de app. Detalhes no ADR 0789.
