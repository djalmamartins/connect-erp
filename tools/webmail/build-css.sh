#!/usr/bin/env bash
# Compila o tema Connect do webmail (ADR 0720): skin/connect/styles/styles.less -> styles.min.css.
# Uso: bash tools/webmail/build-css.sh /caminho/do/roundcubemail-1.7.7
# Precisa de um Roundcube descompactado (o Elastic vem dele) e do Node (baixa o less 4.2.0 numa pasta temporária).
set -euo pipefail
RC="${1:?Informe a pasta do Roundcube descompactado}"
HERE="$(cd "$(dirname "$0")" && pwd)"
[ -f "$RC/skins/elastic/styles/styles.less" ] || { echo "Não achei o Elastic em $RC/skins/elastic" >&2; exit 1; }
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
( cd "$WORK" && npm init -y >/dev/null && npm i --silent less@4.2.0 less-plugin-clean-css@1.6.0 >/dev/null )
rm -rf "$RC/skins/connect"
cp -R "$HERE/skin/connect" "$RC/skins/connect"
"$WORK/node_modules/.bin/lessc" --rewrite-urls=all --clean-css="--s1 --advanced" \
  "$RC/skins/connect/styles/styles.less" > "$HERE/skin/connect/styles/styles.min.css"
cp "$HERE/skin/connect/styles/styles.min.css" "$RC/skins/connect/styles/styles.min.css"
echo "OK: $(wc -c < "$HERE/skin/connect/styles/styles.min.css") bytes em skin/connect/styles/styles.min.css"
