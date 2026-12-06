# ADR 0784 — App Leituras: vírgula automática, leitura ao mirar e foto quadrada pequena

- Status: Aceito
- Data: 06/12/2026
- Versões: app Leituras 1.2.0 (ERP continua 1.9.49; só o app mudou)
- Migration: 20261206_2215 (Studio > Versões, junto com o ADR 0783)

## Contexto

Djalma testou o app Leituras no Expo Go e pediu três coisas (06/12):

1. ao digitar, a vírgula entrar sozinha antes dos 3 últimos dígitos;
2. a leitura dos números acontecer ao mirar a câmera, preenchendo sozinha;
3. a foto guardada ser só o quadrado do relógio, menor, para economizar espaço.

- CONFIRMADO: a leitura dos números usa o `expo-text-extractor` (Vision no iPhone, ML Kit no Android). O módulo
  nativo não existe no Expo Go: lá o app não lê nada e a pessoa digita (ADR 0695).
- CONFIRMADO: a foto ia inteira (até 1600 px no lado maior) e o servidor (`PhotoStorage`) regrava em até 1600 px.

## Decisão

- **Vírgula automática** (`maskReading`, `AUTO_DECIMALS`): água e gás (m³, 3 dígitos vermelhos de litros) aceitam
  só algarismos e a vírgula entra antes dos 3 últimos, como valor em dinheiro ("1234567" → "1234,567"; zeros à
  esquerda saem; apagar tudo deixa vazio). Teclado só numérico. Energia (kWh) fica sem vírgula automática, com a
  vírgula digitada quando o medidor tiver decimal. Número salvo, da fila ou lido na foto entra já na máscara.
- **Leitura ao mirar**: onde a leitura existe (app compilado), a câmera tira fotos sem som a cada 0,9 s, lê só a
  faixa dos números e, quando o mesmo número sai 2 vezes seguidas e passa no filtro de plausibilidade
  (`guessReading`, consumo perto da média), abre a conferência com o número preenchido. A pessoa sempre confere
  antes de enviar. O botão continua para tirar a foto na hora. Sem câmera de vídeo/frame processor: usa o que já
  está instalado (expo-camera + expo-text-extractor), sem biblioteca nativa nova.
- **Foto quadrada**: a câmera mostra um quadrado verde (o que fica na foto) com a faixa tracejada dos números
  dentro. Depois da leitura, a foto é recortada no quadrado e reduzida para 900×900 em JPEG (~100 KB em vez de
  1 a 3 MB) antes de ir para a fila e para o ERP. A leitura dos números usa a foto inteira, antes do recorte.
- **App compilado no celular** para testar a leitura ao mirar: `tools/app-leituras/aparelho.sh --android|--iphone`
  (expo run no aparelho do cabo, ponte do lab; no iPhone fala com `<Mac>.local`, permitido pelo
  `NSAllowsLocalNetworking`).

## Consequências

- No Expo Go nada muda na leitura: a vírgula automática e a foto quadrada funcionam; a leitura ao mirar não.
- Fotos antigas continuam como estão; só as novas saem quadradas.
- Risco: a leitura ao mirar tira várias fotos por segundo e gasta bateria enquanto a câmera está aberta; para
  quando preenche ou quando a tela fecha.
- Testes: máscara (água/gás/energia, apagar, limite) e quadrado da câmera em Jest; tipos com `tsc`. Não testado em
  aparelho real nesta entrega.
