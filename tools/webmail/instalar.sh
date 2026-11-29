#!/usr/bin/env bash
# Webmail da Connect (ADR 0719): instala ou atualiza o Roundcube com o tema Connect na hospedagem.
#
# Roda SÓ no servidor, como u807812373, depois de:
#   1. criar o subdomínio no hPanel (ex.: email.connectcondominios.com.br) com SSL ligado;
#   2. criar no hPanel um banco MariaDB só para o webmail (nome, usuário e senha);
#   3. git pull em ~/connect (este arquivo vem de lá).
#
# Uso:
#   bash ~/connect/tools/webmail/instalar.sh            instala (ou atualiza) tudo
#   bash ~/connect/tools/webmail/instalar.sh tema       só copia o tema Connect de novo
#
# O que ele faz, sem apagar nada:
#   - baixa o Roundcube 1.7.7 e confere o SHA-256;
#   - baixa a agenda (Kolab 3.6.1) e a verificação em duas etapas em versões fixas e confere o commit;
#   - grava config/config.inc.php fora do Git (pergunta o banco; a senha não aparece na tela);
#   - cria as tabelas no banco novo;
#   - aponta a pasta do subdomínio para ~/webmail/atual/public_html (a pasta antiga é renomeada).
set -euo pipefail

if [ "$(whoami)" != "u807812373" ]; then
  echo "PARE: este script é só para o servidor da hospedagem (usuário u807812373)." >&2
  exit 1
fi

HERE="$(cd "$(dirname "$0")" && pwd)"
# shellcheck source=versoes.sh
source "$HERE/versoes.sh"

DOMAIN="${WEBMAIL_DOMAIN:-connectcondominios.com.br}"
SUBDOMAIN="${WEBMAIL_HOST:-email.${DOMAIN}}"
ERP_URL="${WEBMAIL_ERP_URL:-https://erp.${DOMAIN}}"
BASE="$HOME/webmail"
TARGET="$BASE/roundcubemail-${RC_VERSION}"
PHP_BIN="${PHP_BIN:-php}"
# Pasta do subdomínio criada pelo hPanel. Confira no Gerenciador de Arquivos e passe em WEBMAIL_DOCROOT se for outra.
DOCROOT="${WEBMAIL_DOCROOT:-$HOME/domains/${DOMAIN}/public_html/${SUBDOMAIN%%.*}}"

say() { printf '\n== %s\n' "$*"; }

copy_skin() {
  say "Tema Connect"
  rm -rf "$1/skins/connect.novo"
  cp -R "$HERE/skin/connect" "$1/skins/connect.novo"
  rm -f "$1/skins/connect.novo/styles/styles.less"
  if [ -d "$1/skins/connect" ]; then mv "$1/skins/connect" "$1/skins/connect.antigo-$(date +%Y%m%d%H%M%S)"; fi
  mv "$1/skins/connect.novo" "$1/skins/connect"
  cp "$HERE/plugins/twofactor_gauthenticator.config.inc.php" "$1/plugins/twofactor_gauthenticator/config.inc.php"
  echo "OK: tema em $1/skins/connect"
}

if [ "${1:-}" = "tema" ]; then
  [ -d "$BASE/atual" ] || { echo "Webmail ainda não instalado." >&2; exit 1; }
  copy_skin "$(readlink -f "$BASE/atual")"
  exit 0
fi

say "Conferindo o PHP"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' || { echo "PARE: o Roundcube ${RC_VERSION} precisa do PHP 8.1 ou mais novo ($PHP_BIN)." >&2; exit 1; }
for ext in pdo_mysql mbstring intl openssl dom json session xml ctype filter; do
  "$PHP_BIN" -m | grep -qi "^${ext}$" || { echo "PARE: falta a extensão $ext do PHP." >&2; exit 1; }
done
command -v composer >/dev/null || { echo "PARE: composer não encontrado." >&2; exit 1; }

mkdir -p "$BASE"
chmod 700 "$BASE"

if [ ! -d "$TARGET" ]; then
  say "Baixando o Roundcube ${RC_VERSION}, a agenda e a verificação em duas etapas (versões fixas)"
  webmail_build "$TARGET"
fi

copy_skin "$TARGET"

CONFIG="$TARGET/config/config.inc.php"
PREVIOUS=""
if [ -L "$BASE/atual" ] && [ "$(readlink -f "$BASE/atual")" != "$TARGET" ]; then
  PREVIOUS="$(readlink -f "$BASE/atual")/config/config.inc.php"
fi

FRESH_DB=0
if [ ! -f "$CONFIG" ]; then
  if [ -n "$PREVIOUS" ] && [ -f "$PREVIOUS" ]; then
    say "Usando a configuração da versão anterior (mesma chave e mesmo banco)"
    cp "$PREVIOUS" "$CONFIG"
  else
    say "Configuração nova"
    read -r -p "Nome do banco do webmail (hPanel): " DB_NAME
    read -r -p "Usuário do banco: " DB_USER
    read -r -s -p "Senha do banco (não aparece): " DB_PASS; echo
    export DB_NAME DB_USER DB_PASS DOMAIN ERP_URL
    "$PHP_BIN" -r '
      $model = file_get_contents($argv[1]);
      $dsn = sprintf("mysql://%s:%s@localhost/%s", rawurlencode(getenv("DB_USER")), rawurlencode(getenv("DB_PASS")), rawurlencode(getenv("DB_NAME")));
      $out = strtr($model, [
        "{{DB_DSN}}" => addcslashes($dsn, "\\\x27"),
        "{{IMAP_HOST}}" => "ssl://imap.hostinger.com:993",
        "{{SMTP_HOST}}" => "ssl://smtp.hostinger.com:465",
        "{{DOMAIN}}" => getenv("DOMAIN"),
        "{{ERP_URL}}" => getenv("ERP_URL"),
        "{{DES_KEY}}" => bin2hex(random_bytes(16)),
      ]);
      file_put_contents($argv[2], $out);
    ' "$HERE/config.inc.php.modelo" "$CONFIG"
    unset DB_PASS
    FRESH_DB=1
  fi
  chmod 600 "$CONFIG"
fi

say "Banco do webmail"
if [ "$FRESH_DB" = "1" ]; then
  ( cd "$TARGET" && "$PHP_BIN" bin/initdb.sh --dir=SQL \
    && "$PHP_BIN" bin/initdb.sh --package=libkolab --dir=plugins/libkolab/SQL \
    && "$PHP_BIN" bin/initdb.sh --package=calendar-database --dir=plugins/calendar/drivers/database/SQL )
else
  ( cd "$TARGET" && "$PHP_BIN" bin/updatedb.sh --dir=SQL --package=roundcube \
    && "$PHP_BIN" bin/updatedb.sh --package=libkolab --dir=plugins/libkolab/SQL \
    && "$PHP_BIN" bin/updatedb.sh --package=calendar-database --dir=plugins/calendar/drivers/database/SQL )
fi

# Pastas de trabalho do Roundcube fora do alcance do navegador (ficam fora de public_html).
chmod 700 "$TARGET/logs" "$TARGET/temp" "$TARGET/config"
rm -rf "$TARGET/installer"

say "Publicando"
ln -sfn "$TARGET" "$BASE/atual"
if [ -L "$DOCROOT" ]; then
  ln -sfn "$BASE/atual/public_html" "$DOCROOT"
elif [ -e "$DOCROOT" ]; then
  mv "$DOCROOT" "${DOCROOT}.antes-do-webmail-$(date +%Y%m%d%H%M%S)"
  ln -s "$BASE/atual/public_html" "$DOCROOT"
else
  [ -d "$(dirname "$DOCROOT")" ] || { echo "PARE: não achei $(dirname "$DOCROOT"). Crie o subdomínio no hPanel ou informe WEBMAIL_DOCROOT." >&2; exit 1; }
  ln -s "$BASE/atual/public_html" "$DOCROOT"
fi

say "Pronto"
echo "Webmail: https://${SUBDOMAIN}"
echo "Pasta do subdomínio: $DOCROOT -> $(readlink "$DOCROOT")"
echo "Falta no cron do hPanel (uma vez por dia): $PHP_BIN $BASE/atual/bin/cleandb.sh"
echo "Falta no .env do ERP: WEBMAIL_URL=https://${SUBDOMAIN}"
