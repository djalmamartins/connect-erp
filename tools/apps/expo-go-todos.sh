#!/usr/bin/env bash
# Liga de uma vez os apps de celular da Connect para o Expo Go no celular (ADR 0789). Só para o laboratório.
# Cada app sobe o seu Metro e a sua ponte, nas mesmas portas do tools/app-<nome>/celular.sh, e uma página
# local mostra o QR de cada um. Abra a página no celular para trocar de app no Expo Go sem voltar ao Mac.
#
# Uso, na pasta do projeto:
#   bash tools/apps/expo-go-todos.sh                  # os 6 apps
#   bash tools/apps/expo-go-todos.sh sac ponto        # só os apps escolhidos
#   bash tools/apps/expo-go-todos.sh --android        # prepara os apps para o Expo Go do Android
#   bash tools/apps/expo-go-todos.sh --sem-preparar   # não prepara os apps antes (liga mais rápido)
#   bash tools/apps/expo-go-todos.sh --limpar         # apaga o cache do Metro de todos (como o celular.sh)
#   bash tools/apps/expo-go-todos.sh morador=9081     # escolhe a porta do Metro de um app (ponte: ponte-morador=9090)
# Apps: morador, sac, meu-dia, leituras, portaria, ponto. Ctrl+C encerra tudo junto.
# O celular precisa estar no mesmo Wi-Fi do Mac. Opções por variável: MAC_IP=192.168.x.x, PAGINA_PORTA=8089.
# Porta de um app ocupada (outro Terminal, Metro esquecido): usa a próxima livre e avisa; a página e o QR já saem com ela.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"
connect_port="${CONNECT_HTTP_PORT:-8088}"
page_port="${PAGINA_PORTA:-8089}"
all_apps=(morador sac meu-dia leituras portaria ponto)

say() { printf '\n== %s\n' "$*"; }
stop() { printf '\nPAROU: %s\n' "$*" >&2; exit 1; }

# Mesmas portas do celular.sh de cada app (ADR 0721): ponte e Metro próprios, então abrem juntos.
bridge_port_of() { case "$1" in morador) echo 8090;; sac) echo 8091;; meu-dia) echo 8092;; leituras) echo 8093;; portaria) echo 8094;; ponto) echo 8095;; esac; }
expo_port_of() { case "$1" in morador) echo 8081;; sac) echo 8082;; meu-dia) echo 8083;; leituras) echo 8084;; portaria) echo 8085;; ponto) echo 8086;; esac; }
# Rotas que a ponte repassa (tools/app-morador/ponte.mjs): o Meu Dia usa as mesmas do SAC.
bridge_app_of() { case "$1" in morador) echo "";; sac|meu-dia) echo sac;; *) echo "$1";; esac; }
name_of() { case "$1" in morador) echo "Connect Morador";; sac) echo "Connect SAC";; meu-dia) echo "Meu Dia Connect";; leituras) echo "Connect Leituras";; portaria) echo "Connect Portaria";; ponto) echo "Connect Ponto";; esac; }

usage() {
  sed -n '5,/^set -e/p' "${BASH_SOURCE[0]}" | sed '$d' | sed 's/^# \{0,1\}//'
  exit 1
}

apps=()
warm=ios
clear_all=0
# Portas escolhidas à mão: "morador=9081" (Metro) e "ponte-morador=9090" (ponte).
manual_ports=" "
manual_port_of() { local hit="${manual_ports##* $1=}"; [ "$hit" != "$manual_ports" ] && echo "${hit%% *}"; return 0; }
for arg in "$@"; do
  case "$arg" in
    *=*)
      key="${arg%%=*}"; val="${arg#*=}"
      case "${key#ponte-}" in morador|sac|meu-dia|leituras|portaria|ponto) ;; *) printf 'Não conheço: %s\n\n' "$arg" >&2; usage ;; esac
      [[ "$val" =~ ^[0-9]+$ ]] && [ "$val" -ge 1024 ] && [ "$val" -le 65535 ] || { printf 'Porta inválida: %s (use um número de 1024 a 65535)\n' "$arg" >&2; exit 1; }
      manual_ports+="${key}=${val} "
      ;;
    morador|sac|meu-dia|leituras|portaria|ponto) apps+=("$arg") ;;
    todos) apps=("${all_apps[@]}") ;;
    --android) warm=android ;;
    --ios) warm=ios ;;
    --sem-preparar) warm=nao ;;
    --limpar) clear_all=1 ;;
    -h|--help|ajuda) usage ;;
    *) printf 'Não conheço: %s\n\n' "$arg" >&2; usage ;;
  esac
done
[ "${#apps[@]}" -gt 0 ] || apps=("${all_apps[@]}")

# Tudo que este comando abre em segundo plano (pontes, Metros e a página) fecha junto no Ctrl+C.
child_pids=()
kill_tree() {
  local pid="$1" child
  for child in $(pgrep -P "$pid" 2>/dev/null || true); do kill_tree "$child"; done
  kill "$pid" 2>/dev/null || true
}
stop_all() {
  trap - EXIT INT TERM
  local p
  if [ "${#child_pids[@]}" -gt 0 ]; then
    printf '\nEncerrando os apps, as pontes e a página...\n'
    for p in "${child_pids[@]}"; do kill_tree "$p"; done
    for p in "${child_pids[@]}"; do wait "$p" 2>/dev/null || true; done
  fi
  devolver_arquivos_apps
}
. "$root/tools/apps-guardar-arquivos.sh"
trap stop_all EXIT
trap 'exit 130' INT TERM

port_busy() { lsof -nP -iTCP:"$1" -sTCP:LISTEN >/dev/null 2>&1; }

# ---------------------------------------------------------------- 1. Node
say "1/6 Node"
command -v node >/dev/null || stop "instale o Node 22 (https://nodejs.org) e rode de novo."
major="$(node -p 'process.versions.node.split(".")[0]')"
[ "$major" -ge 20 ] || stop "o Expo precisa do Node 20 ou mais novo (este Mac tem $(node -v))."
echo "Node $(node -v)"

# ---------------------------------------------------------------- 2. Connect no Docker
say "2/6 Connect no Docker"
if ! curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null 2>&1; then
  docker compose up -d --wait legacy-db app || stop "o Docker não subiu o Connect. Abra o Docker Desktop e rode de novo."
fi
curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null || stop "o Connect não respondeu em 127.0.0.1:${connect_port}."
echo "Connect respondendo em 127.0.0.1:${connect_port}"
# O login dos apps depende das migrations (sessão do aparelho, ponto, portaria, leituras): confere antes.
if ! pending="$(docker compose exec -T app php service/commands/database-migrate.php status 2>&1)"; then
  printf '%s\n' "$pending" | grep '\[pendente\]' || printf '%s\n' "$pending"
  stop "o banco do lab tem migrations pendentes, e o login dos apps depende delas. Rode antes: bash tools/lab-atualizar.sh"
fi
echo "Banco do lab em dia (sem migrations pendentes)"

# ---------------------------------------------------------------- 3. IP do Mac e portas
say "3/6 Endereço do Mac na rede e portas livres"
ip="${MAC_IP:-}"
if [ -z "$ip" ]; then
  for nic in en0 en1 en2; do
    ip="$(ipconfig getifaddr "$nic" 2>/dev/null || true)"
    [ -n "$ip" ] && break
  done
fi
[ -n "$ip" ] || stop "não achei o IP do Mac. Rode de novo com MAC_IP=192.168.x.x bash tools/apps/expo-go-todos.sh"
echo "Mac em ${ip}"
# Porta padrão ocupada: procura a próxima livre que não seja de outro app, do Connect ou já escolhida.
reserved=" ${connect_port} "
for a in "${all_apps[@]}"; do reserved+="$(expo_port_of "$a") $(bridge_port_of "$a") "; done
for kv in $manual_ports; do reserved+="${kv#*=} "; done
# Grava em $free_port (sem subshell, para a reserva valer para a próxima busca).
free_port=""
next_free_port() {
  local p=$(( $1 + 1 ))
  while port_busy "$p" || [[ "$reserved" == *" $p "* ]]; do p=$((p + 1)); done
  reserved+="$p "
  free_port="$p"
}
# Ponte do mesmo app já aberta por outro Terminal (simulador.sh pontes): pode usar a mesma.
bridge_reusable() {
  curl -fsS "http://${ip}:$1/api/v1/health" >/dev/null 2>&1 && lsof -nP -iTCP:"$1" -sTCP:LISTEN 2>/dev/null | grep -q node
}
metro_ports=()
bridge_ports=()
reuse_bridge=()
for a in "${apps[@]}"; do
  eport="$(manual_port_of "$a")"
  if [ -n "$eport" ]; then
    port_busy "$eport" && stop "a porta ${eport} que você escolheu para o ${a} está em uso. Escolha outra (por exemplo ${a}=$((eport + 100)))."
    echo "O ${a} vai usar a porta ${eport} (escolhida por você)."
  elif eport="$(expo_port_of "$a")"; port_busy "$eport"; then
    next_free_port "$eport"; eport="$free_port"
    echo "A porta $(expo_port_of "$a") do ${a} está em uso (outro Terminal ou Metro esquecido): o ${a} vai usar a ${eport}."
  fi
  bport="$(manual_port_of "ponte-$a")"
  reuse=0
  if [ -n "$bport" ]; then
    port_busy "$bport" && stop "a porta ${bport} que você escolheu para a ponte do ${a} está em uso. Escolha outra."
  elif bport="$(bridge_port_of "$a")"; port_busy "$bport"; then
    if bridge_reusable "$bport"; then
      reuse=1
    else
      next_free_port "$bport"; bport="$free_port"
      echo "A porta $(bridge_port_of "$a") da ponte do ${a} está em uso: a ponte vai usar a ${bport}."
    fi
  fi
  metro_ports+=("$eport")
  bridge_ports+=("$bport")
  reuse_bridge+=("$reuse")
done
if port_busy "$page_port"; then
  old_page="$page_port"
  next_free_port "$page_port"; page_port="$free_port"
  echo "A porta ${old_page} da página está em uso: a página vai usar a ${page_port}."
fi
echo "Portas (Metro/ponte): $(i=0; for a in "${apps[@]}"; do printf '%s %s/%s  ' "$a" "${metro_ports[$i]}" "${bridge_ports[$i]}"; i=$((i + 1)); done)"

# ---------------------------------------------------------------- 4. Pontes
say "4/6 Pontes para o celular"
i=0
for a in "${apps[@]}"; do
  bport="${bridge_ports[$i]}"
  i=$((i + 1))
  if [ "${reuse_bridge[$((i - 1))]}" = 1 ]; then
    echo "Ponte do ${a} já estava aberta na porta ${bport} (outro Terminal): usando a mesma."
    continue
  fi
  PONTE_APP="$(bridge_app_of "$a")" node tools/app-morador/ponte.mjs "$bport" "$connect_port" >/dev/null 2>&1 &
  child_pids+=("$!")
  sleep 1
  kill -0 "$!" 2>/dev/null || stop "a ponte do ${a} não abriu na porta ${bport}."
  curl -fsS "http://${ip}:${bport}/api/v1/health" >/dev/null || stop "a ponte do ${a} não respondeu em ${ip}:${bport}. Se o macOS perguntar sobre conexões de entrada para o node, clique em Permitir."
  echo "Ponte do ${a}: http://${ip}:${bport}"
done

# ---------------------------------------------------------------- 5. Dependências
say "5/6 Dependências dos apps (um por vez; só instala o que falta)"
dirs=()
for a in "${apps[@]}"; do dirs+=("$root/apps/$a"); done
# O Expo e o npm regravam tsconfig.json e package-lock.json; voltam ao original no fim (ADR 0702).
guardar_arquivos_apps "${dirs[@]}"
for a in "${apps[@]}"; do
  (cd "$root/apps/$a" && instalar_app) || stop "as dependências do ${a} não instalaram."
done
echo "Dependências em dia: ${apps[*]}"

# ---------------------------------------------------------------- 6. Página e Metros
say "6/6 Página com os QR e o Metro de cada app"
list=""
i=0
for a in "${apps[@]}"; do list+="${a}|$(name_of "$a")|${metro_ports[$i]}|${bridge_ports[$i]};"; i=$((i + 1)); done
EXPO_GO_APPS="$list" node tools/apps/expo-go-pagina.mjs "$page_port" "$ip" "$warm" &
child_pids+=("$!")
sleep 1
kill -0 "$!" 2>/dev/null || stop "a página não abriu na porta ${page_port}."

# Um Metro por vez: o disco do Mac é lento e seis ligando juntos disputam o disco. O próximo começa quando
# o anterior responde. O log de cada um fica em apps/<app>/.expo/expo-go.log.
i=0
for a in "${apps[@]}"; do
  eport="${metro_ports[$i]}"
  bport="${bridge_ports[$i]}"
  i=$((i + 1))
  dir="$root/apps/$a"
  mkdir -p "$dir/.expo"
  log="$dir/.expo/expo-go.log"
  # O endereço da API (IP do Mac e porta da ponte) vai dentro do app pelo Metro: se mudou desde a última vez,
  # limpa o cache deste app para não abrir falando com o endereço antigo ("Sem conexão").
  clear_flag=()
  if [ "$clear_all" = 1 ] || [ "$(cat "$dir/.expo/expo-go-ip" 2>/dev/null || true)" != "${ip}:${bport}" ]; then
    clear_flag=(--clear)
  fi
  printf '%s/%s %s: ligando o Metro na porta %s%s...\n' "$i" "${#apps[@]}" "$(name_of "$a")" "$eport" "${clear_flag[*]:+ (cache limpo)}"
  (
    cd "$dir"
    export EXPO_PUBLIC_API_URL="http://${ip}:${bport}" REACT_NATIVE_PACKAGER_HOSTNAME="$ip"
    exec npx expo start --lan --port "$eport" ${clear_flag[@]+"${clear_flag[@]}"} </dev/null >"$log" 2>&1
  ) &
  pid=$!
  child_pids+=("$pid")
  waited=0
  until curl -fsS "http://127.0.0.1:${eport}/status" 2>/dev/null | grep -q 'packager-status:running'; do
    if ! kill -0 "$pid" 2>/dev/null; then
      tail -n 20 "$log" >&2 || true
      stop "o Metro do ${a} parou ao ligar. O log completo fica em apps/${a}/.expo/expo-go.log"
    fi
    if [ "$waited" -ge 600 ]; then
      stop "o Metro do ${a} não respondeu em 10 minutos. Veja apps/${a}/.expo/expo-go.log"
    fi
    sleep 2
    waited=$((waited + 2))
  done
  echo "${ip}:${bport}" >"$dir/.expo/expo-go-ip"
  echo "   pronto em ${waited} s: exp://${ip}:${eport}"
done

say "Tudo ligado. Abra a página: http://${ip}:${page_port}"
echo "No celular: leia o QR da página acima com a câmera, ou abra o endereço no Safari/Chrome, e toque em Abrir no Expo Go."
echo "Para trocar de app: volte à página no navegador do celular, ou use os Recentes da tela inicial do Expo Go."
if [ "$warm" != nao ]; then
  echo "A página prepara os apps um por vez (${warm}); quando aparecer Pronto, o app abre rápido no Expo Go."
fi
echo "Deixe este Terminal aberto. Ctrl+C encerra todos os apps, as pontes e a página."
wait
