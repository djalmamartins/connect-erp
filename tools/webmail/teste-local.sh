#!/usr/bin/env bash
# Webmail local para testar e tirar os prints da Central de Ajuda (ADR 0719).
#
# Monta o mesmo Roundcube da hospedagem (versoes.sh) em .local/webmail, com o tema Connect da pasta
# tools/webmail/skin, banco SQLite e uma caixa de e-mail FICTÍCIA (pymap, só na memória, porta 1143).
# Nenhuma caixa real é lida e nada sai do computador.
#
# Uso:
#   bash tools/webmail/teste-local.sh          monta (se preciso) e sobe em http://127.0.0.1:8099
#   bash tools/webmail/teste-local.sh tema     só copia o tema de novo (depois de mexer no skin)
# Entrar com: djalma.martins / teste123. Ctrl+C para parar.
# Precisa de: php 8.1+ (pdo_sqlite, intl, mbstring), composer, git, curl e python3.
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
# shellcheck source=versoes.sh
source "$HERE/versoes.sh"

BASE="$ROOT/.local/webmail"
TARGET="$BASE/roundcubemail-${RC_VERSION}"
PORT="${WEBMAIL_PORT:-8099}"
IMAP_PORT="${WEBMAIL_IMAP_PORT:-1143}"
USER_MAIL="djalma.martins@connectcondominios.com.br"

copy_skin() {
  rm -rf "$TARGET/skins/connect"
  cp -R "$HERE/skin/connect" "$TARGET/skins/connect"
  rm -f "$TARGET/skins/connect/styles/styles.less"
  cp "$HERE/plugins/twofactor_gauthenticator.config.inc.php" "$TARGET/plugins/twofactor_gauthenticator/config.inc.php"
  # Só aqui: sem cadastro obrigatório das duas etapas, para os prints abrirem direto na caixa.
  echo "\$rcmail_config['force_enrollment_users'] = false;" >> "$TARGET/plugins/twofactor_gauthenticator/config.inc.php"
}

mkdir -p "$BASE"
if [ ! -d "$TARGET" ]; then
  echo "== Baixando o Roundcube ${RC_VERSION} (versões fixas)"
  webmail_build "$TARGET"
fi
copy_skin
[ "${1:-}" = "tema" ] && { echo "OK: tema copiado."; exit 0; }

CONFIG="$TARGET/config/config.inc.php"
if [ ! -f "$CONFIG" ]; then
  php -r '
    $out = strtr(file_get_contents($argv[1]), [
      "{{DB_DSN}}" => "sqlite:///" . $argv[3] . "/webmail.sqlite?mode=0640",
      "{{IMAP_HOST}}" => "127.0.0.1:" . $argv[4],
      "{{SMTP_HOST}}" => "",
      "{{DOMAIN}}" => "connectcondominios.com.br",
      "{{ERP_URL}}" => "https://erp.connect.lab:8444",
      "{{DES_KEY}}" => bin2hex(random_bytes(16)),
    ]);
    // Só no teste local: sem HTTPS e sem amarrar a sessão ao IP.
    $out .= "\n\$config[\x27force_https\x27] = false;\n\$config[\x27use_https\x27] = false;\n\$config[\x27ip_check\x27] = false;\n";
    file_put_contents($argv[2], $out);
  ' "$HERE/config.inc.php.modelo" "$CONFIG" "$BASE" "$IMAP_PORT"
  # Com SQLite o Roundcube cria as tabelas dele na primeira conexão; falta só a agenda.
  ( cd "$TARGET" && php bin/initdb.sh --package=calendar-database --dir=plugins/calendar/drivers/database/SQL )
fi

if [ ! -x "$BASE/pymap/bin/pymap" ]; then
  echo "== Caixa de e-mail fictícia (pymap)"
  python3 -m venv "$BASE/pymap"
  "$BASE/pymap/bin/pip" install -q --disable-pip-version-check "pymap==0.36.7"
fi

"$BASE/pymap/bin/pymap" --host 127.0.0.1 --port "$IMAP_PORT" --no-tls dict --demo-data \
  --demo-user "$USER_MAIL" --demo-password teste123 >"$BASE/pymap.log" 2>&1 &
IMAP_PID=$!
trap 'kill $IMAP_PID 2>/dev/null || true' EXIT
for _ in 1 2 3 4 5 6 7 8 9 10; do
  python3 -c "import socket; socket.create_connection(('127.0.0.1', $IMAP_PORT), 1)" 2>/dev/null && break
  sleep 1
done
python3 -I "$HERE/teste/semear.py" "$IMAP_PORT"

echo "== Webmail local em http://127.0.0.1:${PORT} (djalma.martins / teste123). Ctrl+C para parar."
php -S "127.0.0.1:${PORT}" -t "$TARGET/public_html"
