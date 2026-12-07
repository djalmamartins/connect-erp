# Connect Portaria (app da portaria dos prédios)

App iOS/Android, para **tablet no balcão** (deitado ou em pé) e celular de reserva, em React Native com Expo (ADR 0696).
Mesma base dos apps da equipe (`apps/sac`, `apps/meu-dia`, `apps/leituras`), na cor vinho do ícone aprovado (escudo, opção A).
Fala só com as rotas `/api/v1/gatehouse-app/*`; nada do ERP aparece aqui.

## Como funciona

1. **Ativar o tablet (uma vez):** no ERP, em **Portaria › App da portaria**, a Connect gera um código de 8 letras
   (vale 24 h, uma vez só). Digite no app. O tablet fica ligado ao condomínio até alguém desligá-lo no ERP.
2. **Entrar no turno:** "Quem está no turno?" mostra os porteiros cadastrados no ERP. Toque no nome e digite o PIN de
   4 números. Cinco erros travam o porteiro por 15 minutos. O turno fecha sozinho em 14 horas, ou em **Turno › Passar o turno**.
3. **No dia a dia:**
   - **Chegou visitante:** procure a unidade, veja o primeiro nome de quem mora, quem foi avisado para hoje, autorizados e
     bloqueados, e registre a entrada. Em **Visitas**, toque em **Saiu** na saída.
   - **Chegou encomenda:** procure a unidade e registre. Em **Encomendas**, registre quem retirou. Paradas há 5 dias ou mais
     ficam em destaque.
   - **Ocorrência:** vira chamado OCO do Help Desk na hora.
   - **Livro da portaria** (aba Turno) e **Achados e perdidos**.

Tudo cai nas telas do ERP (Acessos, Encomendas, Ocorrências, Achados e perdidos) com o nome do porteiro na auditoria.
LGPD: o app não mostra telefone, e-mail nem documento inteiro; os registros de acesso são anonimizados depois de 1 ano
(`tools/gatehouse-retention.php`, no cron diário).

## Rodar no tablet ou celular (desenvolvimento)

No Mac do laboratório, com o Docker Desktop aberto e o aparelho no mesmo Wi-Fi:

```bash
bash tools/app-portaria/celular.sh
```

Abre a ponte na porta 8094 (só as rotas da portaria) e o Expo na 8085. Leia o QR code com a câmera (iPhone/iPad) ou
com o Expo Go (Android) e ative com um código gerado no ERP do lab.

## Comandos

```bash
npm ci
npm run typecheck
npm test
```

## No simulador do Mac (sem Expo Go)

`bash tools/apps/simulador.sh portaria` abre este app no Simulador do iPhone (precisa do Xcode; `--android` usa o emulador do Android Studio). `bash tools/apps/simulador.sh todos` instala os seis apps. Detalhes no ADR 0763.

## Todos os apps no Expo Go de uma vez

`bash tools/apps/expo-go-todos.sh` liga os seis apps (ou só os escolhidos, por exemplo `bash tools/apps/expo-go-todos.sh sac ponto`) e abre uma página com o QR de cada um; no celular, a página tem o botão Abrir no Expo Go para trocar de app. Detalhes no ADR 0789.
