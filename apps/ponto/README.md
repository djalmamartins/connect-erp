# Connect Ponto (app de ponto dos funcionários)

App iOS/Android de ponto, em React Native com Expo (ADR 0697). Servem os funcionários dos condomínios (porteiro,
zelador, faxineiro: o empregador é o condomínio) e a equipe da Connect (o empregador é a Connect). É **controle
interno** (decisão do Djalma, 28/11/2026): o registro no INPI e a assinatura ICP-Brasil do REP-P ficam para depois.

## Como funciona

1. O gestor gera um código de 6 números em **SAC > Equipe > Ponto dos funcionários** no ERP (vale 24 horas, uma vez).
2. No app, a pessoa digita o CPF e o código. O celular recebe um token (o banco guarda só o sha256). Um celular por
   pessoa: ativar outro desliga o anterior.
3. **Bater o ponto**: o celular pede Face ID, digital ou a senha do aparelho (a biometria não sai do celular), lê o
   GPS e manda. O servidor aceita só no local de trabalho (30 m do prédio ou do escritório + folga de até 30 m pela precisão do GPS, ADR 0798) e recusa local falso
   (`mocked` do Android), GPS com precisão pior que 100 m e marcação longe. Recusa vira tentativa (90 dias).
4. **QR code da portaria**: quando o GPS falha dentro do prédio. Só vale a até 300 m do prédio.
5. **Sem internet**: a marcação fica no celular com a hora do aparelho e vai sozinha depois (até 7 dias). O
   `client_id` evita duplicar.
6. **Mês**, **Comprovantes** (NSR e código da corrente sha256) e **Pedir ajuste** (incluir ou desconsiderar; o gestor
   aprova no ERP e o original nunca é apagado).

Rotas: `/api/v1/time-clock/app/*` (token do celular, fora da sessão do ERP). Regras puras em
`source/Services/Erp/TimeClockRules.php` e, no app, só o aviso antes de bater em `src/lib/clock.ts`.

## Rodar no celular (desenvolvimento)

No Mac do laboratório, com o Docker Desktop aberto e o celular no mesmo Wi-Fi:

```bash
bash tools/app-ponto/celular.sh
```

Abre a ponte na porta 8094 (só as rotas do ponto) e o Expo na 8085. Gere o código no ERP e ative com o CPF da pessoa.
O prédio precisa ter o ponto no mapa (o mesmo da vistoria) para aceitar marcações.

## Testes

```bash
npm test        # regras do local, da fila sem internet e das horas
npm run typecheck
```

## No simulador do Mac (sem Expo Go)

`bash tools/apps/simulador.sh ponto` abre este app no Simulador do iPhone (precisa do Xcode; `--android` usa o emulador do Android Studio). `bash tools/apps/simulador.sh todos` instala os seis apps. Detalhes no ADR 0763.

## Todos os apps no Expo Go de uma vez

`bash tools/apps/expo-go-todos.sh` liga os seis apps (ou só os escolhidos, por exemplo `bash tools/apps/expo-go-todos.sh sac ponto`) e abre uma página com o QR de cada um; no celular, a página tem o botão Abrir no Expo Go para trocar de app. Detalhes no ADR 0789.
