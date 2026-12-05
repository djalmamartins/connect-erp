#!/usr/bin/env bash
# Abre os apps de celular da Connect no Simulador do iPhone (Xcode) ou no emulador do Android,
# no próprio Mac, sem Expo Go e sem conta paga da Apple/Google (ADR 0763). Só para o laboratório.
#
# Uso, na pasta do projeto:
#   bash tools/apps/simulador.sh morador            # um app, com o Metro ligado (alteração no código aparece na hora)
#   bash tools/apps/simulador.sh todos              # instala os 6 apps no simulador (versão fechada) e liga as 6 pontes
#   bash tools/apps/simulador.sh sac --instalar     # instala só este app (versão fechada) e termina; um de cada vez
#   bash tools/apps/simulador.sh pontes             # depois de instalados: só liga as 6 pontes para usar os apps
#   bash tools/apps/simulador.sh sac --android      # um app no emulador do Android (Android Studio)
#   bash tools/apps/simulador.sh ponto --expo-go    # um app pelo Expo Go dentro do simulador (sem compilar)
# Apps: morador, sac, meu-dia, leituras, portaria, ponto.
# --limpar recria as pastas ios/android geradas (use depois de mudar app.json, ícone ou biblioteca nativa).
# Opções por variável: SIMULADOR="iPhone 17 Pro" (nome do aparelho), LOCAL="-19.9191,-43.9386" (GPS do simulador).
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"
connect_port="${CONNECT_HTTP_PORT:-8088}"
all_apps=(morador sac meu-dia leituras portaria ponto)

say() { printf '\n== %s\n' "$*"; }
stop() { printf '\nPAROU: %s\n' "$*" >&2; exit 1; }

# Mesmas portas do celular.sh de cada app (ADR 0721): ponte e Metro próprios, então abrem juntos.
bridge_port_of() { case "$1" in morador) echo 8090;; sac) echo 8091;; meu-dia) echo 8092;; leituras) echo 8093;; portaria) echo 8094;; ponto) echo 8095;; esac; }
expo_port_of() { case "$1" in morador) echo 8081;; sac) echo 8082;; meu-dia) echo 8083;; leituras) echo 8084;; portaria) echo 8085;; ponto) echo 8086;; esac; }
# Rotas que a ponte repassa (tools/app-morador/ponte.mjs): o Meu Dia usa as mesmas do SAC.
bridge_app_of() { case "$1" in morador) echo "";; sac|meu-dia) echo sac;; *) echo "$1";; esac; }

usage() {
  sed -n '5,/^set -e/p' "${BASH_SOURCE[0]}" | sed '$d' | sed 's/^# \{0,1\}//'
  exit 1
}

target="${1:-}"
[ -n "$target" ] || usage
shift || true
platform=ios
expo_go=0
clean=0
install_only=0
for arg in "$@"; do
  case "$arg" in
    --android) platform=android ;;
    --ios) platform=ios ;;
    --expo-go) expo_go=1 ;;
    --limpar) clean=1 ;;
    --instalar) install_only=1 ;;
    *) stop "opção desconhecida: $arg" ;;
  esac
done
case "$target" in
  todos|pontes) ;;
  morador|sac|meu-dia|leituras|portaria|ponto) ;;
  *) printf 'App desconhecido: %s\n\n' "$target" >&2; usage ;;
esac
[ "$(uname -s)" = Darwin ] || stop "este script é para o Mac (o Simulador do iPhone só existe no macOS)."
[ "$target" != todos ] || [ "$platform" = ios ] || stop "o modo todos é só para o iPhone. No Android, abra um app de cada vez: bash tools/apps/simulador.sh sac --android"

# ---------------------------------------------------------------- Node e Connect no Docker
check_node() {
  say "Node"
  command -v node >/dev/null || stop "instale o Node 22 (https://nodejs.org) e rode de novo."
  local major
  major="$(node -p 'process.versions.node.split(".")[0]')"
  [ "$major" -ge 20 ] || stop "o Expo precisa do Node 20 ou mais novo (este Mac tem $(node -v))."
  echo "Node $(node -v)"
}

check_connect() {
  say "Connect no Docker"
  if ! curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null 2>&1; then
    docker compose up -d --wait legacy-db app || stop "o Docker não subiu o Connect. Abra o Docker Desktop e rode de novo."
  fi
  curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null || stop "o Connect não respondeu em 127.0.0.1:${connect_port}."
  echo "Connect respondendo em 127.0.0.1:${connect_port}"
  local pending
  if ! pending="$(docker compose exec -T app php service/commands/database-migrate.php status 2>&1)"; then
    printf '%s\n' "$pending" | grep '\[pendente\]' || printf '%s\n' "$pending"
    stop "o banco do lab tem migrations pendentes, e o login dos apps depende delas. Rode antes: bash tools/lab-atualizar.sh"
  fi
  echo "Banco do lab em dia"
}

# ---------------------------------------------------------------- Pontes (uma por app)
bridge_pids=()
# O wait depois do kill evita as linhas "Terminated: 15" das pontes no fim.
stop_bridges() { local p; for p in "${bridge_pids[@]:-}"; do [ -n "$p" ] && { kill "$p" 2>/dev/null; wait "$p" 2>/dev/null; } || true; done; }

start_bridge() {
  local app="$1" port
  port="$(bridge_port_of "$app")"
  if curl -fsS "http://127.0.0.1:${port}/api/v1/health" >/dev/null 2>&1 && lsof -nP -iTCP:"$port" -sTCP:LISTEN 2>/dev/null | grep -q node; then
    echo "Ponte do ${app} já estava aberta na porta ${port} (outro Terminal): usando a mesma."
    return 0
  fi
  PONTE_APP="$(bridge_app_of "$app")" node tools/app-morador/ponte.mjs "$port" "$connect_port" &
  bridge_pids+=("$!")
  sleep 1
  kill -0 "${bridge_pids[${#bridge_pids[@]}-1]}" 2>/dev/null || stop "a ponte do ${app} não abriu na porta ${port} (outro programa usa essa porta)."
  curl -fsS "http://127.0.0.1:${port}/api/v1/health" >/dev/null || stop "a ponte do ${app} não respondeu em 127.0.0.1:${port}."
  echo "Ponte do ${app}: http://localhost:${port}"
}

# ---------------------------------------------------------------- iPhone (Xcode)
check_xcode() {
  say "Xcode"
  local dev
  dev="$(xcode-select -p 2>/dev/null || true)"
  [ -d /Applications/Xcode.app ] || stop "instale o Xcode pela App Store (grátis), abra uma vez e aceite os termos. Depois rode de novo."
  case "$dev" in
    */Xcode*.app/*) ;;
    *) stop "o Mac está usando só as ferramentas de linha de comando. Rode: sudo xcode-select -s /Applications/Xcode.app/Contents/Developer" ;;
  esac
  xcodebuild -license check >/dev/null 2>&1 || stop "falta aceitar a licença do Xcode. Rode: sudo xcodebuild -license accept"
  xcrun simctl list runtimes 2>/dev/null | grep -q '^iOS' || stop "o Xcode ainda não tem o simulador do iOS. Abra o Xcode > Settings > Components e baixe o iOS (ou rode: xcodebuild -downloadPlatform iOS)."
  if [ "$expo_go" = 0 ]; then
    command -v pod >/dev/null || stop "falta o CocoaPods (o Xcode usa para juntar as bibliotecas do app). Rode: brew install cocoapods   (sem Homebrew: sudo gem install cocoapods)"
  fi
  echo "$(xcodebuild -version | head -1) em ${dev}"
}

sim_udid=""
boot_simulator() {
  say "Simulador do iPhone"
  # Usa o iPhone já ligado; se não houver, o escolhido em SIMULADOR ou o iPhone do iOS mais novo.
  sim_udid="$(xcrun simctl list devices available -j | SIMULADOR="${SIMULADOR:-}" node -e '
    const data = JSON.parse(require("fs").readFileSync(0, "utf8")).devices;
    const want = process.env.SIMULADOR;
    const ver = (k) => (k.match(/iOS-(\d+)-(\d+)/) || [0, 0, 0]).slice(1).map(Number);
    const list = Object.keys(data).filter((k) => k.includes("iOS"))
      .sort((a, b) => { const [x1, y1] = ver(a), [x2, y2] = ver(b); return x2 - x1 || y2 - y1; })
      .flatMap((k) => data[k].filter((d) => d.isAvailable !== false));
    const phones = list.filter((d) => d.name.startsWith("iPhone"));
    const pick = (want && list.find((d) => d.name === want))
      || phones.find((d) => d.state === "Booted")
      || phones.find((d) => /Pro$/.test(d.name))
      || phones[0];
    if (pick) console.log(pick.udid);
  ')"
  [ -n "$sim_udid" ] || stop "não achei nenhum iPhone no simulador. Abra o Xcode > Window > Devices and Simulators e crie um."
  xcrun simctl boot "$sim_udid" 2>/dev/null || true
  # Janela do simulador: até o Xcode 26 é o Simulator.app; no Xcode 27 virou o DeviceHub.app
  # (Xcode.app/Contents/Applications/DeviceHub.app), que abre o aparelho pelo link devices://.
  # Mesma ordem do Expo SDK 58. Se a janela não abrir, o iPhone continua ligado e o app é instalado nele.
  local dev_dir
  dev_dir="$(xcode-select -p)"
  if [ -d "$dev_dir/Applications/Simulator.app" ]; then
    open "$dev_dir/Applications/Simulator.app" --args -CurrentDeviceUDID "$sim_udid" || true
  elif [ -d "$dev_dir/../Applications/DeviceHub.app" ]; then
    open "devices://device/open?id=${sim_udid}" 2>/dev/null || open "$dev_dir/../Applications/DeviceHub.app" || true
    echo "Xcode 27: o simulador fica no app Device Hub (Xcode > Open Developer Tool > Device Hub)."
  else
    open -a Simulator --args -CurrentDeviceUDID "$sim_udid" 2>/dev/null || open -a DeviceHub 2>/dev/null \
      || echo "Aviso: não achei a janela do simulador (nem Simulator nem Device Hub). Abra pelo Xcode > Open Developer Tool."
  fi
  xcrun simctl bootstatus "$sim_udid" -b >/dev/null
  # Face ID cadastrado no simulador: o "Entrar com Face ID" aparece. Para confirmar o rosto, no menu
  # do Simulador: Features > Face ID > Matching Face.
  xcrun simctl spawn "$sim_udid" notifyutil -s com.apple.BiometricKit.enrollmentChanged 1 >/dev/null 2>&1 || true
  xcrun simctl spawn "$sim_udid" notifyutil -p com.apple.BiometricKit.enrollmentChanged >/dev/null 2>&1 || true
  # GPS em Belo Horizonte (Ponto, Leituras e Meu Dia pedem localização). Troque com LOCAL="lat,lon".
  xcrun simctl location "$sim_udid" set "${LOCAL:--19.9191,-43.9386}" >/dev/null 2>&1 || true
  xcrun simctl list devices | grep "$sim_udid" | sed 's/^ */Ligado: /'
}

# ---------------------------------------------------------------- Android (Android Studio)
check_android() {
  say "Android Studio"
  export ANDROID_HOME="${ANDROID_HOME:-$HOME/Library/Android/sdk}"
  [ -d "$ANDROID_HOME" ] || stop "instale o Android Studio (https://developer.android.com/studio), abra uma vez e deixe ele baixar o Android SDK."
  export PATH="$ANDROID_HOME/platform-tools:$ANDROID_HOME/emulator:$PATH"
  if [ -z "${JAVA_HOME:-}" ] && [ -d "/Applications/Android Studio.app/Contents/jbr/Contents/Home" ]; then
    export JAVA_HOME="/Applications/Android Studio.app/Contents/jbr/Contents/Home"
  fi
  command -v adb >/dev/null || stop "não achei o adb em $ANDROID_HOME/platform-tools. No Android Studio: Settings > Android SDK > SDK Tools > Android SDK Platform-Tools."
  command -v emulator >/dev/null || stop "não achei o emulador. No Android Studio: Settings > Android SDK > SDK Tools > Android Emulator."
  if ! adb devices | grep -q '^emulator-.*device$'; then
    local avd
    avd="$(emulator -list-avds | head -1)"
    [ -n "$avd" ] || stop "não há celular virtual. No Android Studio: Device Manager > Create Virtual Device (um Pixel) e rode de novo."
    echo "Ligando o emulador ${avd}..."
    nohup emulator -avd "$avd" >/dev/null 2>&1 &
    adb wait-for-device
    until [ "$(adb shell getprop sys.boot_completed 2>/dev/null | tr -d '\r')" = 1 ]; do sleep 2; done
  fi
  echo "Emulador ligado: $(adb devices | grep '^emulator-' | head -1 | cut -f1)"
}

# ---------------------------------------------------------------- Abrir um app
. "$root/tools/apps-guardar-arquivos.sh"

# Compila o app em Release para o simulador e instala no iPhone ligado ($sim_udid).
build_release_ios() {
  local app="$1" ws scheme bundle_id log app_path status
  node "$root/tools/apps/aquecer-modulos.mjs"
  if [ ! -d ios ]; then
    npx expo prebuild --platform ios --no-install
  fi
  if [ ! -f ios/Pods/Manifest.lock ] || ! cmp -s ios/Podfile.lock ios/Pods/Manifest.lock; then
    (cd ios && pod install) || return 1
  fi
  ws="$(ls -d ios/*.xcworkspace 2>/dev/null | head -1)"
  [ -n "$ws" ] || { echo "Não achei o projeto do Xcode em apps/${app}/ios. Rode de novo com --limpar."; return 1; }
  scheme="$(basename "$ws" .xcworkspace)"
  bundle_id="$(node -p 'require("./app.json").expo.ios.bundleIdentifier')"
  mkdir -p .expo
  log=".expo/xcodebuild-simulador.log"
  echo "Compilando ${scheme} (Release). Detalhes em apps/${app}/${log}"
  xcodebuild -workspace "$ws" -scheme "$scheme" -configuration Release -sdk iphonesimulator \
    -destination "id=${sim_udid}" -derivedDataPath ios/build build >"$log" 2>&1
  status=$?
  grep -E "error:|warning: Scanning|\*\* BUILD (SUCCEEDED|FAILED)" "$log" | tail -15 || true
  [ "$status" = 0 ] || return 1
  app_path="$(ls -d ios/build/Build/Products/Release-iphonesimulator/*.app 2>/dev/null | head -1)"
  [ -n "$app_path" ] || { echo "A compilação terminou mas não achei o .app."; return 1; }
  xcrun simctl install "$sim_udid" "$app_path" || return 1
  xcrun simctl launch "$sim_udid" "$bundle_id" >/dev/null 2>&1 || true
  echo "Instalado no simulador: ${bundle_id}"
}

open_app() {
  local app="$1" mode="$2" bport eport
  bport="$(bridge_port_of "$app")"
  eport="$(expo_port_of "$app")"
  cd "$root/apps/$app"
  instalar_app || return 1
  if [ "$clean" = 1 ] && [ "$mode" != expo-go ]; then
    npx expo prebuild --clean --no-install --platform "$platform"
  fi
  # O simulador roda no próprio Mac: o app fala com a ponte em localhost (no Android, pelo adb reverse).
  export EXPO_PUBLIC_API_URL="http://localhost:${bport}"
  case "$mode" in
    expo-go)
      [ "$platform" = android ] && adb reverse "tcp:${bport}" "tcp:${bport}" >/dev/null
      npx expo start --clear --port "$eport" "--${platform}"
      ;;
    dev)
      [ "$platform" = ios ] && node "$root/tools/apps/aquecer-modulos.mjs"
      if [ "$platform" = android ]; then
        adb reverse "tcp:${bport}" "tcp:${bport}" >/dev/null
        npx expo run:android --port "$eport"
      else
        # Xcode 27: a busca dos módulos Expo tem só 5 s e pode estourar na primeira vez; tenta de novo uma vez.
        npx expo run:ios --device "$sim_udid" --port "$eport" || {
          say "A compilação falhou; tentando de novo uma vez (o Xcode já tem parte pronta)"
          node "$root/tools/apps/aquecer-modulos.mjs"
          npx expo run:ios --device "$sim_udid" --port "$eport"
        }
      fi
      ;;
    release)
      # Versão fechada: o código vai dentro do app, então ele abre sozinho, sem Metro ligado.
      # Compila e instala direto pelo Xcode (sem o expo run:ios, que no modo sem Metro ficava parado depois
      # de instalar e o todos não passava do primeiro app). Tenta de novo uma vez se falhar.
      build_release_ios "$app" || {
        say "A compilação do ${app} falhou; tentando de novo uma vez (o Xcode já tem parte pronta)"
        build_release_ios "$app"
      }
      ;;
  esac
  cd "$root"
}

trap 'stop_bridges; devolver_arquivos_app' EXIT

case "$target" in
  pontes)
    check_node
    check_connect
    say "Pontes dos 6 apps"
    for a in "${all_apps[@]}"; do start_bridge "$a"; done
    say "Pronto. Abra os apps no simulador. Deixe este Terminal aberto (Ctrl+C fecha as pontes)."
    wait
    ;;
  todos)
    check_node
    check_xcode
    check_connect
    boot_simulator
    say "Pontes dos 6 apps"
    for a in "${all_apps[@]}"; do start_bridge "$a"; done
    i=0
    failed=()
    for a in "${all_apps[@]}"; do
      i=$((i + 1))
      say "App ${i}/6: ${a} (a primeira vez demora alguns minutos por app)"
      guardar_arquivos_app "$root/apps/$a"
      # Um app que não compila não impede os outros: segue e avisa no fim.
      if ! (open_app "$a" release); then
        failed+=("$a")
      fi
      cd "$root"
      devolver_arquivos_app
    done
    if [ "${#failed[@]}" -gt 0 ]; then
      say "Não compilaram: ${failed[*]}. O log de cada um fica em apps/<nome>/.expo/xcodebuild.log"
    fi
    say "Apps prontos no simulador. Deixe este Terminal aberto enquanto usa (Ctrl+C fecha as pontes)."
    echo "Outro dia, sem compilar de novo: bash tools/apps/simulador.sh pontes"
    wait
    ;;
  *)
    if [ "$install_only" = 1 ]; then
      # Um app de cada vez, em versão fechada: compila, instala no simulador e termina (o Terminal fica
      # livre para o próximo). Para usar os apps instalados: bash tools/apps/simulador.sh pontes
      [ "$platform" = ios ] || stop "o --instalar é só para o iPhone."
      check_node
      check_xcode
      boot_simulator
      guardar_arquivos_app "$root/apps/$target"
      say "Instalando o ${target} no simulador (a primeira vez demora alguns minutos)"
      if (open_app "$target" release); then
        say "Pronto: ${target} instalado. Próximo app: bash tools/apps/simulador.sh <app> --instalar"
        echo "Para usar os apps: bash tools/apps/simulador.sh pontes   (deixe esse Terminal aberto)"
      else
        stop "o ${target} não compilou. O log fica em apps/${target}/.expo/xcodebuild-simulador.log"
      fi
      exit 0
    fi
    check_node
    if [ "$platform" = ios ]; then check_xcode; else check_android; fi
    check_connect
    [ "$platform" = ios ] && boot_simulator
    say "Ponte do ${target}"
    start_bridge "$target"
    guardar_arquivos_app "$root/apps/$target"
    say "Abrindo o ${target} (a primeira vez compila o app, leva alguns minutos)"
    if [ "$expo_go" = 1 ]; then open_app "$target" expo-go; else open_app "$target" dev; fi
    ;;
esac
