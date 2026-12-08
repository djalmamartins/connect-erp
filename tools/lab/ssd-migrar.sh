#!/usr/bin/env bash
# Connect ERP — passa o lab do Connect para o SSD (ADR 0807). Rode DE DENTRO do clone novo no SSD:
#
#   git clone https://github.com/djalmamartins/connect-erp.git /Volumes/SSD/Development/Projects/connect
#   cd /Volumes/SSD/Development/Projects/connect
#   bash tools/lab/ssd-migrar.sh
#
# Opções (variáveis antes do comando):
#   ORIGEM=/caminho      checkout antigo de onde vêm .env e arquivos fora do Git (padrão: MAC HD/xampp/www/connect).
#                        Só é LIDO: nada é gravado nem apagado lá.
#   DUMP=arquivo.sql.gz  importa esse backup quando o banco connect_legacy estiver vazio (Docker novo, sem o volume).
#
# Passos: UUID do SSD -> copia .env, compose.override.yaml e storage/ da ORIGEM sem sobrescrever nada que já exista
# aqui -> grava COMPOSE_FILE (compose.lab.yaml) e CONNECT_TRUSTED_PROXIES (sub-rede da lab-network) no .env daqui
# -> backup do banco -> docker compose up (recria app e scheduler montando esta pasta; o legacy-db e o volume
# connect-erp_connect_legacy_db_data são os mesmos) -> importa o DUMP se pedido e o banco estiver vazio -> confere.
# Não apaga volume, não roda prune, não mexe no MAC HD, nas portas 80/443 nem no lab-nginx (isso é o ssd-aplicar-nginx.sh).
#
# Voltar para o lab antigo: cd "/Volumes/MAC HD/Docker/xampp/www/connect" && docker compose up -d
# (o projeto compose se chama connect-erp nas duas pastas: quem roda o up por último é quem fica no ar).
set -euo pipefail
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"

project=$(cd "$(dirname "$0")/../.." && pwd)
cd "$project"
SSD=${LAB_SSD:-/Volumes/SSD}
SSD_UUID=${LAB_SSD_UUID:-DD920182-EE03-4538-AB70-7339E3B844C3}
ORIGEM=${ORIGEM:-"/Volumes/MAC HD/Docker/xampp/www/connect"}
DUMP=${DUMP-}

stop() { printf '\nPAROU: %s\n' "$*" >&2; exit 1; }
say() { printf '\n== %s\n' "$*"; }
env_has() { grep -qE "^[[:space:]]*$1=" .env 2>/dev/null; }
env_get() { grep -E "^[[:space:]]*$1=" .env | tail -1 | cut -d= -f2- | sed -E "s/^[\"']//; s/[\"']\$//"; }

say "1/7 conferências"
uuid=$(diskutil info "$SSD" 2>/dev/null | awk -F': *' '/Volume UUID/ {print $2; exit}')
[ "$uuid" = "$SSD_UUID" ] || stop "o SSD em $SSD não tem o UUID $SSD_UUID (achou: ${uuid:-nada})."
case "$project/" in "$SSD"/*) ;; *) stop "rode a partir do clone no SSD ($SSD/Development/Projects/connect), não de $project." ;; esac
[ -f compose.lab.yaml ] || stop "falta compose.lab.yaml: a pasta está numa versão antiga (git pull)."
docker network inspect lab-network >/dev/null 2>&1 || stop "a rede lab-network não existe; a infraestrutura central não está de pé."
echo "SSD $uuid, pasta $project"

say "2/7 arquivos fora do Git (só copia o que falta aqui)"
if [ -d "$ORIGEM" ]; then
  [ -f .env ] || { cp -p "$ORIGEM/.env" .env && chmod 600 .env && echo ".env copiado de $ORIGEM"; }
  # O compose.override.yaml antigo subia um Mailpit nas portas 1025/8025, que agora são do lab-mailpit: não copia.
  if [ ! -f compose.override.yaml ] && [ -f "$ORIGEM/compose.override.yaml" ]; then
    if grep -q mailpit "$ORIGEM/compose.override.yaml" && docker inspect lab-mailpit >/dev/null 2>&1; then
      echo "compose.override.yaml NÃO copiado: o Mailpit dele brigaria com o lab-mailpit (use lab-mailpit:1025)."
    else
      cp -p "$ORIGEM/compose.override.yaml" . && echo "compose.override.yaml copiado"
    fi
  fi
  if [ -d "$ORIGEM/storage" ]; then
    rsync -a --ignore-existing --exclude cache/ --exclude sessions/ --exclude temp/ --exclude tmp/ "$ORIGEM/storage/" storage/
    echo "storage/ copiado ($(du -sh storage | cut -f1))"
  fi
else
  echo "ORIGEM $ORIGEM não existe; seguindo só com o que está aqui."
fi
if [ ! -f .env ]; then
  # Sem pasta antiga: .env novo do .env.example, com senhas aleatórias do banco (ficam só neste Mac).
  sed -e "s#^LEGACY_DB_PASSWORD=.*#LEGACY_DB_PASSWORD=$(openssl rand -hex 24)#" \
      -e "s#^LEGACY_DB_ROOT_PASSWORD=.*#LEGACY_DB_ROOT_PASSWORD=$(openssl rand -hex 24)#" .env.example >.env
  echo ".env novo criado do .env.example (senhas do banco aleatórias)"
fi
chmod 600 .env

say "3/7 .env do LAB"
files="compose.yaml:compose.lab.yaml"
[ -f compose.override.yaml ] && files="$files:compose.override.yaml"
if env_has COMPOSE_FILE; then
  echo "COMPOSE_FILE já existe: $(env_get COMPOSE_FILE)"
  case "$(env_get COMPOSE_FILE)" in *compose.lab.yaml*) ;; *) stop "o COMPOSE_FILE do .env não tem compose.lab.yaml; ajuste para $files." ;; esac
else
  printf '\n# LAB no SSD (ADR 0807): app na lab-network atrás do lab-nginx.\nCOMPOSE_FILE=%s\n' "$files" >>.env
  echo "COMPOSE_FILE=$files"
fi
subnet=$(docker network inspect lab-network --format '{{range .IPAM.Config}}{{.Subnet}} {{end}}' | awk '{print $1}')
if [ -z "$(env_get CONNECT_TRUSTED_PROXIES 2>/dev/null || true)" ] && [ -n "$subnet" ]; then
  if env_has CONNECT_TRUSTED_PROXIES; then
    sed -i '' -E "s#^[[:space:]]*CONNECT_TRUSTED_PROXIES=.*#CONNECT_TRUSTED_PROXIES=$subnet#" .env
  else
    printf 'CONNECT_TRUSTED_PROXIES=%s\n' "$subnet" >>.env
  fi
  echo "CONNECT_TRUSTED_PROXIES=$subnet (IP real do visitante por trás do lab-nginx)"
fi
docker compose config --quiet || stop "docker compose config recusou os arquivos."

say "4/7 backup do banco"
mkdir -p .local/backups
if docker compose ps --status running --services 2>/dev/null | grep -qx legacy-db; then
  backup=$(bash tools/backup-database.sh)
  [ -s "$backup" ] || stop "backup vazio: $backup"
  echo "backup: $backup ($(du -h "$backup" | cut -f1))"
else
  echo "legacy-db não está rodando: não há o que copiar agora."
fi

say "5/7 subindo o Connect a partir desta pasta"
docker compose up -d --build --wait legacy-db || stop "o banco não ficou saudável (docker compose logs legacy-db)."
# Clone novo não tem vendor/: o app sobe, instala as dependências e só então responde ao /api/v1/health.
docker compose up -d --build app
docker compose exec -T app composer install --no-interaction --no-progress --prefer-dist
docker compose up -d --build scheduler

say "6/7 banco"
tables=$(docker compose exec -T legacy-db sh -c 'mariadb -N -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"' 2>/dev/null | tr -d '\r')
echo "tabelas em uso: ${tables:-?}"
if [ "${tables:-0}" = "0" ]; then
  [ -n "$DUMP" ] || stop "o banco está vazio. Rode de novo com DUMP=caminho/do/backup.sql.gz (ou, para começar do zero: docker compose exec -T app composer db:install)."
  [ -s "$DUMP" ] || stop "não achei $DUMP."
  gunzip -c "$DUMP" | docker compose exec -T legacy-db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
  echo "importado $DUMP"
elif [ -n "$DUMP" ]; then
  echo "DUMP ignorado: o banco já tem $tables tabelas e nada é sobrescrito."
fi

say "7/7 conferência"
port=$(env_get CONNECT_HTTP_PORT 2>/dev/null || true)
for _ in 1 2 3 4 5 6 7 8 9 10 11 12; do
  curl -fsS "http://127.0.0.1:${port:-8088}/api/v1/health" && { echo; break; }
  sleep 5
done
docker network inspect lab-network --format '{{range .Containers}}{{.Name}} {{end}}' | tr ' ' '\n' | grep connect-erp || true
echo "Montagem do app: $(docker inspect connect-erp-app-1 --format '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}' 2>/dev/null)"
echo
echo "Próximo passo: bash tools/lab/ssd-aplicar-nginx.sh   (liga https://erp.connect.lab no lab-nginx)"
echo "Depois: bash tools/testar-main.sh (desta pasta) para o teste completo."
