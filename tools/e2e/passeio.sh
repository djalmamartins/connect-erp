#!/usr/bin/env bash
# Passeio de ponta a ponta (ADR 0717): entra com cada papel (Administrador global, Gerente, Financeiro, Operador,
# Atendente, Morador e Imobiliária) no ERP, Studio, Help Desk, app do morador, API e site, abre todas as páginas,
# filtra, imprime, clica e grava, e escreve o relatório em .local/e2e/<data>-<nome>/relatorio.md.
#
#   cd "/Volumes/MAC HD/Docker/xampp/www/connect"
#   bash tools/e2e/passeio.sh                          # todos os papéis e sistemas (cerca de 1 hora)
#   E2E_PAPEIS=morador bash tools/e2e/passeio.sh       # só um papel
#   E2E_SISTEMAS=erp E2E_PAPEIS=gerente bash tools/e2e/passeio.sh
#
# Usa só dados fictícios de Minas Gerais: monta o banco connect_e2e_test (precisa terminar em _test) com o
# tools/e2e/seed.php. O connect_legacy não é lido nem alterado. Contas: <papel>@connect.demo, senha Ajuda@<ano>.
set -euo pipefail

project=$(cd "$(dirname "$0")/../.." && pwd)
cd "$project"

[ -f .env ] || { echo "Falta o .env (LEGACY_DB_ROOT_PASSWORD)." >&2; exit 1; }
root_pass=$(grep -E '^LEGACY_DB_ROOT_PASSWORD=' .env | tail -1 | cut -d= -f2- | sed -E "s/^[\"']//; s/[\"']\$//")
[ -n "$root_pass" ] || { echo "LEGACY_DB_ROOT_PASSWORD vazio no .env." >&2; exit 1; }

db=connect_e2e_test
password="Ajuda@$(date +%Y)"
port=8091
playwright_version=$(sed -nE 's/.*"playwright": "([0-9.]+)".*/\1/p' tools/e2e/package.json)

echo "== 1/4 subindo o banco e o app"
docker compose up -d --wait legacy-db app

echo "== 2/4 base do passeio $db (dados fictícios de MG)"
docker compose exec -T -e MOVESOS_ENV=testing -e MOVESOS_TEST_DB="$db" -e MOVESOS_TEST_DB_HOST=legacy-db \
  -e MOVESOS_TEST_DB_PORT=3306 -e MOVESOS_TEST_DB_USER=root -e MOVESOS_TEST_DB_PASS="$root_pass" \
  -e HELP_DEMO_PASSWORD="$password" app php tools/e2e/seed.php

echo "== 3/4 servidor do passeio (porta $port dentro da rede do compose)"
# O padrão com [ ] não casa com a própria linha do sh -c; sem isso o pkill matava o shell e o passo parava.
stop_server() { docker compose exec -T app sh -c "pkill -f 'php -S 0.0.0.0:[${port:0:1}]${port:1}' 2>/dev/null; true" || true; }
stop_server
docker compose exec -d -e MOVESOS_ENV=local -e APP_URL="http://app:$port" \
  -e MOVESOS_DB_HOST=legacy-db -e MOVESOS_DB_PORT=3306 -e MOVESOS_DB_NAME="$db" -e MOVESOS_DB_USER=root -e MOVESOS_DB_PASS="$root_pass" \
  -e DB_HOST=legacy-db -e DB_PORT=3306 -e DB_NAME="$db" -e DB_USER=root -e DB_PASS="$root_pass" \
  app php -S "0.0.0.0:$port" -t . tools/help/router.php
trap stop_server EXIT
sleep 2

echo "== 4/4 passeio com Playwright $playwright_version"
network=$(docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' "$(docker compose ps -q app)" | awk '{print $1}')
docker run --rm --network "$network" -v "$project":/work -w /work/tools/e2e --ipc=host \
  -e E2E_BASE_URL="http://app:$port" -e E2E_PASSWORD="$password" \
  -e E2E_PAPEIS="${E2E_PAPEIS:-}" -e E2E_SISTEMAS="${E2E_SISTEMAS:-}" -e E2E_ACOES="${E2E_ACOES:-}" \
  -e E2E_LIMITE="${E2E_LIMITE:-}" -e E2E_PAGINAS="${E2E_PAGINAS:-}" -e E2E_NOME="${E2E_NOME:-mac}" \
  "mcr.microsoft.com/playwright:v${playwright_version}-noble" \
  sh -c "npm install --no-audit --no-fund --silent && node passeio.mjs"
echo "Relatório: $(ls -td .local/e2e/*/ | head -1)relatorio.md"
