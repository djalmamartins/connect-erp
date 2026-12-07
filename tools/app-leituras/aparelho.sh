#!/usr/bin/env bash
# Instala o app Leituras compilado (versão de desenvolvimento) no celular de verdade, ligado no cabo USB, com a
# leitura dos números pela câmera ligada (ADR 0784). No Expo Go essa leitura não existe: ela precisa do módulo
# nativo expo-text-extractor (Vision no iPhone, ML Kit no Android), que só entra num app compilado.
#
# Uso, na pasta do projeto:
#   bash tools/app-leituras/aparelho.sh --android    # celular Android no cabo, com Depuração USB ligada
#   bash tools/app-leituras/aparelho.sh --iphone     # iPhone no cabo, com o Modo de desenvolvedor ligado
#   --limpar  recria as pastas ios/android geradas (use depois de mudar app.json, ícone ou biblioteca nativa)
#
# Precisa: Android Studio (Android) ou Xcode com seu Apple ID em Xcode > Settings > Accounts (iPhone; a conta
# grátis serve, mas o app para de abrir depois de 7 dias e é só rodar de novo). O celular e o Mac na mesma Wi-Fi.
# Só para o laboratório: nada aqui vale para produção nem para as lojas.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"
bridge_port="${PONTE_PORTA:-8093}"
expo_port="${EXPO_PORTA:-8084}"
connect_port="${CONNECT_HTTP_PORT:-8088}"

say() { printf '\n== %s\n' "$*"; }
stop() { printf '\nPAROU: %s\n' "$*" >&2; exit 1; }

platform=""
clean=0
for arg in "$@"; do
  case "$arg" in
    --android) platform=android ;;
    --iphone|--ios) platform=ios ;;
    --limpar) clean=1 ;;
    *) stop "opção desconhecida: $arg (use --android ou --iphone)" ;;
  esac
done
[ -n "$platform" ] || stop "diga qual celular: bash tools/app-leituras/aparelho.sh --android   ou   --iphone"

say "1/6 Node"
command -v node >/dev/null || stop "instale o Node 22 (https://nodejs.org) e rode de novo."
major="$(node -p 'process.versions.node.split(".")[0]')"
[ "$major" -ge 20 ] || stop "o Expo precisa do Node 20 ou mais novo (este Mac tem $(node -v))."
echo "Node $(node -v)"

say "2/6 Ferramentas do celular"
if [ "$platform" = android ]; then
  export ANDROID_HOME="${ANDROID_HOME:-$HOME/Library/Android/sdk}"
  export PATH="$ANDROID_HOME/platform-tools:$PATH"
  command -v adb >/dev/null || stop "instale o Android Studio (https://developer.android.com/studio), abra uma vez e deixe ele baixar o SDK. Depois rode de novo."
  phone="$(adb devices | awk 'NR>1 && $2=="device" && $1 !~ /^emulator-/ {print $1; exit}')"
  if [ -z "$phone" ]; then
    adb devices
    stop "nenhum Android no cabo. No celular: Configurações > Sobre o telefone > toque 7 vezes em Número da versão; depois Opções do desenvolvedor > Depuração USB ligada. Ligue o cabo e aceite \"Permitir depuração USB\"."
  fi
  echo "Android no cabo: ${phone}"
else
  [ -d /Applications/Xcode.app ] || stop "instale o Xcode pela App Store (grátis), abra uma vez e aceite os termos. Depois rode de novo."
  case "$(xcode-select -p 2>/dev/null || true)" in
    */Xcode*.app/*) ;;
    *) stop "o Mac está usando só as ferramentas de linha de comando. Rode: sudo xcode-select -s /Applications/Xcode.app/Contents/Developer" ;;
  esac
  xcodebuild -license check >/dev/null 2>&1 || stop "falta aceitar a licença do Xcode. Rode: sudo xcodebuild -license accept"
  xcrun devicectl list devices 2>/dev/null | grep -qiE 'iphone.*(connected|available)' \
    || echo "Aviso: não vi iPhone ligado. Ligue no cabo, desbloqueie e toque em Confiar. O Expo vai perguntar qual aparelho usar."
fi

say "3/6 Connect no Docker"
if ! curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null 2>&1; then
  docker compose up -d --wait legacy-db app || stop "o Docker não subiu o Connect. Abra o Docker Desktop e rode de novo."
fi
curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null || stop "o Connect não respondeu em 127.0.0.1:${connect_port}."
echo "Connect respondendo em 127.0.0.1:${connect_port}"

say "4/6 Endereço do Mac na rede"
ip="${MAC_IP:-}"
if [ -z "$ip" ]; then
  for nic in en0 en1 en2; do
    ip="$(ipconfig getifaddr "$nic" 2>/dev/null || true)"
    [ -n "$ip" ] && break
  done
fi
[ -n "$ip" ] || stop "não achei o IP do Mac. Rode de novo com MAC_IP=192.168.x.x bash tools/app-leituras/aparelho.sh --${platform/ios/iphone}"
if [ "$platform" = ios ]; then
  # O iPhone só deixa o app compilado falar http com nome .local (rede local); por IP o iOS recusa.
  host="$(scutil --get LocalHostName 2>/dev/null || true)"
  api_host="${host:+${host}.local}"
  api_host="${api_host:-$ip}"
else
  api_host="$ip"
fi
echo "O app vai falar com http://${api_host}:${bridge_port}"

say "5/6 Ponte para o celular (porta ${bridge_port})"
PONTE_APP=leituras node tools/app-morador/ponte.mjs "$bridge_port" "$connect_port" &
bridge_pid=$!
. "$root/tools/apps-guardar-arquivos.sh"
guardar_arquivos_app "$root/apps/leituras"
trap 'kill "$bridge_pid" 2>/dev/null || true; devolver_arquivos_app' EXIT
sleep 1
kill -0 "$bridge_pid" 2>/dev/null || stop "a ponte não abriu na porta ${bridge_port} (outro programa já usa essa porta). Feche o outro app ou escolha outra com PONTE_PORTA=."
curl -fsS "http://${ip}:${bridge_port}/api/v1/health" >/dev/null || stop "a ponte não respondeu em ${ip}:${bridge_port}. Se o macOS perguntar sobre conexões de entrada para o node, clique em Permitir."
echo "Ponte ok"

say "6/6 Compilar e instalar no celular (a primeira vez leva de 5 a 15 minutos)"
cd apps/leituras
instalar_app
if [ "$clean" = 1 ]; then
  npx expo prebuild --clean --no-install --platform "$platform"
fi
export EXPO_PUBLIC_API_URL="http://${api_host}:${bridge_port}"
if [ "$platform" = android ]; then
  # Sem --device o Expo usa o aparelho ligado (desligue o emulador, se estiver aberto).
  npx expo run:android --port "$expo_port"
else
  [ -d ios ] || npx expo prebuild --platform ios --no-install
  [ -f "$root/tools/apps/aquecer-modulos.mjs" ] && node "$root/tools/apps/aquecer-modulos.mjs" || true
  echo "Se o Xcode pedir uma equipe (Signing), escolha o seu Apple ID. No iPhone, na primeira vez: Ajustes > Geral >"
  echo "VPN e Gerenciamento de Dispositivos > confiar no seu Apple ID, e Ajustes > Privacidade > Modo de desenvolvedor."
  npx expo run:ios --device --port "$expo_port"
fi
