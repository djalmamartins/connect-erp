#!/usr/bin/env bash
# Abre o app Connect Ponto (apps/ponto, ADR 0697) no celular pelo Expo Go, falando com o Connect do Docker do Mac.
# Uso, na pasta do projeto:   bash tools/app-ponto/celular.sh
# O celular precisa estar no mesmo Wi-Fi do Mac. Só para o laboratório: nada aqui vale para produção.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$root"
# Portas próprias: Morador 8090/8081, SAC 8091/8082, Meu Dia 8092/8083, Leituras 8093/8084, Portaria 8094/8085
# e Ponto 8095/8086 (ADR 0719: antes o Ponto usava as da Portaria e falava com a ponte errada), então todos abrem juntos.
bridge_port="${PONTE_PORTA:-8095}"
expo_port="${EXPO_PORTA:-8086}"
connect_port="${CONNECT_HTTP_PORT:-8088}"

say() { printf '\n== %s\n' "$*"; }
stop() { printf '\nPAROU: %s\n' "$*" >&2; exit 1; }

say "1/5 Node"
command -v node >/dev/null || stop "instale o Node 22 (https://nodejs.org) e rode de novo."
major="$(node -p 'process.versions.node.split(".")[0]')"
[ "$major" -ge 20 ] || stop "o Expo precisa do Node 20 ou mais novo (este Mac tem $(node -v))."
echo "Node $(node -v)"

say "2/5 Connect no Docker"
if ! curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null 2>&1; then
  docker compose up -d --wait legacy-db app || stop "o Docker não subiu o Connect. Abra o Docker Desktop e rode de novo."
fi
curl -fsS "http://127.0.0.1:${connect_port}/api/v1/health" >/dev/null || stop "o Connect não respondeu em 127.0.0.1:${connect_port}."
echo "Connect respondendo em 127.0.0.1:${connect_port}"
# O app usa as tabelas do ponto (migration 20261128_1800). Sem elas, a ativação
# não funciona: por isso confere aqui antes de abrir o Expo.
if ! pending="$(docker compose exec -T app php service/commands/database-migrate.php status 2>&1)"; then
  printf '%s\n' "$pending" | grep '\[pendente\]' || printf '%s\n' "$pending"
  stop "o banco do lab tem migrations pendentes, e o app do ponto depende delas. Rode antes: bash tools/lab-atualizar.sh"
fi
echo "Banco do lab em dia (sem migrations pendentes)"

say "3/5 Endereço do Mac na rede"
ip="${MAC_IP:-}"
if [ -z "$ip" ]; then
  for nic in en0 en1 en2; do
    ip="$(ipconfig getifaddr "$nic" 2>/dev/null || true)"
    [ -n "$ip" ] && break
  done
fi
[ -n "$ip" ] || stop "não achei o IP do Mac. Rode de novo com MAC_IP=192.168.x.x bash tools/app-ponto/celular.sh"
echo "Mac em ${ip}"

say "4/5 Ponte para o celular (porta ${bridge_port})"
PONTE_APP=ponto node tools/app-morador/ponte.mjs "$bridge_port" "$connect_port" &
bridge_pid=$!
# O Expo e o npm regravam o tsconfig.json e o package-lock.json; voltam ao original ao sair (ADR 0702).
. "$root/tools/apps-guardar-arquivos.sh"
guardar_arquivos_app "$root/apps/ponto"
trap 'kill "$bridge_pid" 2>/dev/null || true; devolver_arquivos_app' EXIT
sleep 1
# Se a porta já estiver ocupada (outro app aberto), a ponte sai na hora: para aqui, em vez de o app dar "Sem conexão".
kill -0 "$bridge_pid" 2>/dev/null || stop "a ponte do Ponto não abriu na porta ${bridge_port} (outro programa já usa essa porta). Feche o outro app ou rode com PONTE_PORTA=8096 bash tools/app-ponto/celular.sh"
curl -fsS "http://${ip}:${bridge_port}/api/v1/health" >/dev/null || stop "a ponte não respondeu em ${ip}:${bridge_port}. Se o macOS perguntar sobre conexões de entrada para o node, clique em Permitir."
echo "Ponte ok: http://${ip}:${bridge_port}"

say "5/5 Expo (leia o QR code com o celular)"
cd apps/ponto
instalar_app
EXPO_PUBLIC_API_URL="http://${ip}:${bridge_port}" npx expo start --lan --clear --port "$expo_port"
