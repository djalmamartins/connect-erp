# 0704 — Fotos nos apps de celular: envio pelo fetch do Expo SDK 58 e foto do perfil no laboratório

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 08:19 (Brasília): "nos aplicativos ainda não está aparecendo a imagem de perfil. E quando
  eu tentar abrir um chamado com imagem ou qualquer coisa pelo aplicativo, tudo que eu preciso usar a imagem não
  funciona. É porque está dentro do Expo Go ou é um problema que a gente precisa corrigir?"
- Número: 0702 e 0703 já estavam em uso (arquivos regravados pelo Expo; abertura padrão dos apps, branch aberto).

## Contexto

Não era limitação do Expo Go. Foram três defeitos nossos:

1. **Nenhuma foto saía do celular.** No Expo SDK 58 o `fetch` global dos apps é o do Expo (`expo/fetch`, instalado em
   `expo/src/winter/runtime.native.ts`). Ele monta o multipart sozinho e só aceita texto, `Blob` ou objeto com
   `bytes()`. O objeto `{uri, name, type}` do React Native, que todos os `client.ts` usavam, cai em
   `Unsupported FormDataPart implementation` antes de sair do aparelho; o cliente transforma o erro em "Sem conexão com
   o servidor". Valia no Expo Go e valeria no app instalado. Afetava: foto do perfil e foto da ocorrência no app do
   morador, fotos do chamado no SAC, fotos da vistoria no Meu Dia e foto da leitura no Leituras.
2. **Foto do perfil da equipe (ADR 0699) não abria no laboratório.** A API manda a miniatura com o servidor que ela vê.
   A ponte do celular chega ao Docker como `localhost`, então o endereço era `http://localhost/storage/images/cache/...`,
   que o iPhone não alcança; a ponte também não repassava `/storage`. Ficavam as iniciais (SAC e Meu Dia).
3. **Vistoria do Meu Dia bloqueada na ponte.** `PONTE_APP=sac` (usada pelo Meu Dia) não repassava `/api/v1/inspections`,
   então abrir, enviar e ver fotos da vistoria dava 404 no celular do laboratório.

A foto do perfil do morador não aparecia porque o envio (item 1) nunca chegava ao servidor.

## Decisão

1. `src/api/formFile.ts`, igual nos apps que enviam arquivo (Morador, SAC, Meu Dia, Leituras, Ponto): `appendFile`
   coloca a foto como `{name, type, bytes()}`; os bytes saem do arquivo local por `expo-file-system` só na hora do
   envio. No navegador (prévia web) vai como `Blob`. O `upload()` de cada `client.ts` usa `appendFile`. A Portaria não
   envia arquivos; o `upload()` sem uso saiu do cliente dela.
2. `src/lib/photoUrl.ts` no SAC e no Meu Dia: endereço de laboratório (`localhost`, `127.0.0.1`, `*.lab`) vira o
   mesmo caminho no servidor da API do app; endereço público de produção fica como está. `PersonAvatar` usa essa função.
3. `tools/app-morador/ponte.mjs`: nos apps da equipe repassa também `/api/v1/inspections` e, só para ler (GET/HEAD),
   as miniaturas `/storage/images/cache/<arquivo>.(jpg|png|webp)`. Nada mais de `/storage` passa.
4. Não usamos `EXPO_PUBLIC_USE_RN_FETCH=1` (volta ao fetch antigo) porque mudaria todos os pedidos dos apps e
   dependeria de variável em cada build.

## Consequências

- Fotos voltam a sair dos seis apps no Expo Go e nos apps instalados. Testes: `__tests__/formFile.test.ts` (parte com
  `bytes()` e sem `{uri}`) nos cinco apps e `__tests__/photoUrl.test.ts` no SAC e no Meu Dia.
- Risco: o teste automático não roda o `expo/fetch` nativo; a prova final é o envio pelo iPhone no laboratório.
- App novo que enviar arquivo deve copiar `src/api/formFile.ts`, nunca anexar `{uri, name, type}` direto no FormData.
