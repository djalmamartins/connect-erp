#!/usr/bin/env bash
# Central de Ajuda (ADR 0141): regera os prints marcados dos tutoriais, no Mac, sem dado real.
#
#   cd "/Volumes/MAC HD/Docker/xampp/www/connect"
#   bash tools/help/prints.sh                 # todos os prints
#   bash tools/help/prints.sh --only unidades # só os de um artigo (ou ids de print, separados por vírgula)
#
# O que faz:
#   1. sobe legacy-db e app pelo compose;
#   2. monta o banco connect_ajuda_test (precisa terminar em _test) com o esquema completo e dados
#      fictícios (tools/help/demo-seed.php). O connect_legacy não é lido nem alterado;
#   3. sobe um servidor PHP dentro do container app, na porta 8089, apontando para esse banco;
#   4. roda o Playwright num container próprio (mcr.microsoft.com/playwright), na rede do próprio app
#      (abre http://localhost:8089), e grava
#      os JPEGs em container/web/support/v1/assets/kb/ (só os que mudaram);
#   5. roda `php tools/help.php check` e para o servidor.
# Depois: confira os prints, faça commit e rode `php tools/help.php sync` para publicar.
set -euo pipefail

project=$(cd "$(dirname "$0")/../.." && pwd)
cd "$project"

# Um script de cada vez (06/12/2026): o prints.sh rodou junto com o testar-main.sh, o `docker compose up` daqui mexeu
# no container app no meio da integração do outro ("container ... is not running" no teste 636) e o servidor dos
# prints caiu depois. A trava é a mesma do testar-main.sh e do lab-atualizar.sh.
# shellcheck source=tools/trava-testes.sh
source "$project/tools/trava-testes.sh"
trava_pegar "prints.sh" || exit 1

[ -f .env ] || { echo "Falta o .env (LEGACY_DB_ROOT_PASSWORD)." >&2; exit 1; }
root_pass=$(grep -E '^LEGACY_DB_ROOT_PASSWORD=' .env | tail -1 | cut -d= -f2- | sed -E "s/^[\"']//; s/[\"']\$//")
[ -n "$root_pass" ] || { echo "LEGACY_DB_ROOT_PASSWORD vazio no .env." >&2; exit 1; }

db=connect_ajuda_test
password="Ajuda@$(date +%Y)"
playwright_version=$(sed -nE 's/.*"playwright": "([0-9.]+)".*/\1/p' tools/help/package.json)

echo "== 1/5 subindo o banco e o app"
docker compose up -d --wait legacy-db app

echo "== 2/5 banco de demonstração $db (dados fictícios)"
# MOVESOS_TEST_DB_FRESH=1: a base de demonstração é recriada do zero (só dados fictícios, banco *_test).
docker compose exec -T -e MOVESOS_ENV=testing -e MOVESOS_TEST_DB="$db" -e MOVESOS_TEST_DB_FRESH=1 -e MOVESOS_TEST_DB_HOST=legacy-db \
  -e MOVESOS_TEST_DB_PORT=3306 -e MOVESOS_TEST_DB_USER=root -e MOVESOS_TEST_DB_PASS="$root_pass" \
  -e HELP_DEMO_PASSWORD="$password" app php tools/help/demo-seed.php

echo "== 3/5 servidor dos prints (porta 8089 dentro do app)"
# O padrão com [ ] não casa com a própria linha do sh -c (o pkill matava o shell e o passo parava).
stop_server() { docker compose exec -T app sh -c 'pkill -f "php -S 0.0.0.0:[8]089" 2>/dev/null; true' || true; }
finish() { stop_server; trava_soltar; }
stop_server
# O log do servidor fica em .local/help/servidor-prints.log (na pasta do projeto, para sobrar mesmo se o container app
# reiniciar; aparece aqui se ele não subir ou cair no meio).
# CONNECT_2FA_ENFORCE_FROM vazio: o servidor dos prints (só a base fictícia, só dentro do app) não cobra o 2FA da conta
# de demonstração. O .env do lab liga o 2FA (testar-main.sh, passo 6b) e os prints paravam em "defina HELP_TOTP_SECRET".
# Variável presente e vazia vence o .env (Config.php só lê do .env o que o ambiente não trouxe).
start_server() {
  docker compose exec -d -e MOVESOS_ENV=local -e APP_URL=http://localhost:8089 -e CONNECT_2FA_ENFORCE_FROM= \
    -e MOVESOS_DB_HOST=legacy-db -e MOVESOS_DB_PORT=3306 -e MOVESOS_DB_NAME="$db" -e MOVESOS_DB_USER=root -e MOVESOS_DB_PASS="$root_pass" \
    -e DB_HOST=legacy-db -e DB_PORT=3306 -e DB_NAME="$db" -e DB_USER=root -e DB_PASS="$root_pass" \
    app sh -c 'exec php -S 0.0.0.0:8089 tools/help/router.php >/var/www/html/.local/help/servidor-prints.log 2>&1'
  # Espera o servidor responder (até 60 s) antes dos prints: com 2 s fixos, num Mac ocupado o Playwright
  # chegava antes e todos os prints davam ERR_CONNECTION_REFUSED.
  ready=0
  for _ in $(seq 1 60); do
    if docker compose exec -T app php -r '$c = @fsockopen("127.0.0.1", 8089, $e, $m, 1); exit($c ? 0 : 1);' >/dev/null 2>&1; then
      ready=1
      break
    fi
    sleep 1
  done
  if [ "$ready" != 1 ]; then
    echo "PAROU: o servidor dos prints não respondeu na porta 8089 em 60 s. Log do servidor:"
    docker compose exec -T app sh -c 'tail -n 40 /var/www/html/.local/help/servidor-prints.log 2>/dev/null || true'
    return 1
  fi
}
trap finish EXIT
mkdir -p .local/help
start_server
echo "servidor respondendo"

echo "== 4/5 prints com Playwright $playwright_version"
mkdir -p .local/help
docker compose exec -T app php tools/help.php screens >.local/help/telas.json
docker compose exec -T app php -r 'echo json_encode((require "container/erp/connect/v1/components/layout/catalog.php")["pages"]);' >.local/help/catalogo.json
# O Playwright entra na rede do próprio container app e abre http://localhost:8089. Não usar http://app:8089:
# "app" é um domínio de topo do Google que o Chrome sempre troca por https, e aí nenhuma tela abre
# (ERR_CONNECTION_REFUSED/CLOSED, conferido em 29/11/2026).
# HELP_RETRY_FILE: o shots.mjs anota os prints que deram ERR_CONNECTION_REFUSED (servidor fora do ar).
shots() {
  rm -f .local/help/sem-servidor.txt
  docker run --rm --network "container:$(docker compose ps -q app)" -v "$project":/work -w /work/tools/help --ipc=host \
    -e HELP_BASE_URL=http://localhost:8089/erp -e HELP_USER=ajuda@connect.demo -e HELP_PASSWORD="$password" \
    -e HELP_SCREENS_FILE=/work/.local/help/telas.json -e HELP_CATALOG_FILE=/work/.local/help/catalogo.json \
    -e HELP_RETRY_FILE=/work/.local/help/sem-servidor.txt \
    "mcr.microsoft.com/playwright:v${playwright_version}-noble" \
    sh -c "npm install --no-audit --no-fund --silent && node shots.mjs $*"
}
shots "$@"
# 06/12/2026: o servidor caiu no meio e os 80 prints seguintes deram "conexão recusada". Agora ele é religado e só os
# prints que faltaram são tirados de novo (uma vez). O fim do log mostra por que ele caiu.
if [ -s .local/help/sem-servidor.txt ]; then
  echo "O servidor dos prints caiu no meio ($(wc -l <.local/help/sem-servidor.txt | tr -d ' ') prints sem resposta). Fim do log dele:"
  tail -n 15 .local/help/servidor-prints.log 2>/dev/null || true
  docker compose ps app
  echo "Religando o servidor e tirando de novo só esses prints."
  docker compose up -d --wait app
  stop_server
  start_server
  shots --only "$(paste -sd, .local/help/sem-servidor.txt)"
fi

echo "== 5/5 conferência"
docker compose exec -T app php tools/help.php check
