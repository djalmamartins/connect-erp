#!/usr/bin/env bash
# Central de Ajuda (ADR 0714): regera os prints dos apps de celular, no Mac, sem servidor e sem dado real.
#
#   cd "/Volumes/MAC HD/Docker/xampp/www/connect"
#   bash tools/help/apps.sh                 # todos os apps
#   bash tools/help/apps.sh --only ponto    # só um app (ou artigo, ou id de print)
#
# O que faz:
#   1. exporta cada app (apps/<app>) para a web com o Expo, em .local/help/apps/<app>. O react-native-web entra
#      só para o export (--no-save): o package.json e o package-lock.json do app não mudam;
#   2. roda tools/help/apps.mjs, que abre cada export no Chromium em tamanho de celular e responde toda chamada
#      da API com os dados fictícios de tools/help/apps/<app>.mjs (prédios e pessoas de Minas Gerais, inventados);
#   3. roda `php tools/help.php check` dentro do container app (o banco só responde na rede do compose).
# Depois: confira os prints em container/web/support/v1/assets/kb/app-*.jpg, faça commit e rode
# `docker compose exec -T app php tools/help.php sync` para publicar.
set -euo pipefail

project=$(cd "$(dirname "$0")/../.." && pwd)
cd "$project"
source tools/apps-guardar-arquivos.sh

apps=(morador portaria ponto leituras meu-dia sac)
only=""
for ((i = 1; i <= $#; i++)); do
  if [ "${!i}" = "--only" ]; then j=$((i + 1)); only="${!j:-}"; fi
done
case " ${apps[*]} " in *" $only "*) apps=("$only") ;; esac

[ -d tools/help/node_modules/playwright ] || npm --prefix tools/help install --no-audit --no-fund --silent

for app in "${apps[@]}"; do
  echo "== export do app $app"
  guardar_arquivos_app "$project/apps/$app"
  trap 'devolver_arquivos_app' EXIT
  (
    cd "apps/$app"
    [ -d node_modules ] || npm ci --no-audit --no-fund --silent
    [ -d node_modules/react-native-web ] || npm install --no-save --legacy-peer-deps --no-audit --no-fund --silent react-native-web@~0.21.4
    rm -rf "$project/.local/help/apps/$app"
    npx expo export --platform web --output-dir "$project/.local/help/apps/$app" >/dev/null
  )
  devolver_arquivos_app
  trap - EXIT
done

echo "== prints dos apps"
node tools/help/apps.mjs "$@"

echo "== conferência"
docker compose exec -T app php tools/help.php check
