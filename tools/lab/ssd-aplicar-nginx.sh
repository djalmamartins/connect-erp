#!/usr/bin/env bash
# Connect ERP — liga *.connect.lab no proxy central do LAB (lab-nginx), ADR 0807.
#
#   bash tools/lab/ssd-aplicar-nginx.sh             # aplica docker/lab-nginx/connect.conf
#   bash tools/lab/ssd-aplicar-nginx.sh --desfazer  # tira o connect.conf (guarda uma cópia) e recarrega
#
# Passos: confere o UUID do SSD -> recusa se outro arquivo do conf.d já tem um host do Connect -> backup do conf.d
# em /Volumes/SSD/Docker/Backups/lab-nginx -> descobre o certificado que o lab-nginx já usa -> copia
# connect.conf -> nginx -t -> nginx -s reload. Se o nginx -t falhar, devolve o conf.d como estava e não recarrega.
# Não mexe em portas, certificados, /etc/hosts, compose do proxy nem em outro projeto. Não recria o container.
set -euo pipefail
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"

project=$(cd "$(dirname "$0")/../.." && pwd)
SSD=${LAB_SSD:-/Volumes/SSD}
SSD_UUID=${LAB_SSD_UUID:-DD920182-EE03-4538-AB70-7339E3B844C3}
INFRA=${LAB_INFRA:-$SSD/Docker/Infrastructure}
CONF_D="$INFRA/nginx/conf.d"
BACKUPS=${LAB_BACKUPS:-$SSD/Docker/Backups/lab-nginx}
NGINX=${LAB_NGINX:-lab-nginx}
src="$project/docker/lab-nginx/connect.conf"
dst="$CONF_D/connect.conf"

stop() { printf 'PAROU: %s\n' "$*" >&2; exit 1; }
say() { printf '\n== %s\n' "$*"; }

uuid=$(diskutil info "$SSD" 2>/dev/null | awk -F': *' '/Volume UUID/ {print $2; exit}')
[ "$uuid" = "$SSD_UUID" ] || stop "o SSD em $SSD não tem o UUID $SSD_UUID (achou: ${uuid:-nada}). Nada foi alterado."
[ -d "$CONF_D" ] || stop "não achei $CONF_D."
docker inspect "$NGINX" >/dev/null 2>&1 || stop "o container $NGINX não existe."

reload() {
  local out
  out=$(docker exec "$NGINX" nginx -t 2>&1) || { echo "$out"; return 1; }
  echo "$out"
  if echo "$out" | grep -q "conflicting server name"; then echo "nginx -t avisou nome em conflito"; return 1; fi
  docker exec "$NGINX" nginx -s reload
}

if [ "${1-}" = "--desfazer" ]; then
  # O aplicar só acrescenta connect.conf: desfazer é tirar esse arquivo (com backup) e recarregar.
  [ -f "$dst" ] || stop "não há $dst; nada a desfazer."
  mkdir -p "$BACKUPS"
  saved="$BACKUPS/connect.conf-removido-$(date +%Y%m%d-%H%M%S)-$$"
  mv "$dst" "$saved"
  if ! reload; then
    mv "$saved" "$dst"
    stop "nginx -t falhou sem o connect.conf; o arquivo voltou e nada foi recarregado."
  fi
  echo "Desfeito: o Connect saiu do lab-nginx (cópia em $saved)."
  exit 0
fi

[ -f "$src" ] || stop "não achei $src."

say "1/5 hosts do Connect em outros arquivos"
# Só nomes exatos colidem; o *.connect.lab do projects.conf perde para eles sem aviso. server_name pode ter várias linhas.
server_names() { awk '/^[[:space:]]*#/ {next} /server_name/ {f=1} f {print} f && /;/ {f=0}' "$1" | tr ';\n' '  ' | sed 's/server_name//g'; }
names=$(server_names "$src")
clash=""
for f in "$CONF_D"/*.conf; do
  [ "$(basename "$f")" = connect.conf ] && continue
  used=$(server_names "$f")
  for n in $names; do
    for u in $used; do [ "$n" = "$u" ] && clash="$clash $(basename "$f"):$n"; done
  done
done
if [ -n "$clash" ]; then
  echo "Hosts do Connect que outro arquivo já responde com o mesmo nome exato:$clash"
  stop "tire esses nomes do outro arquivo (ou mande esta saída ao Claude). Nada foi alterado."
fi
echo "nenhum conflito"

say "2/5 backup do conf.d"
stamp=$(date +%Y%m%d-%H%M%S)-$$
mkdir -p "$BACKUPS"
cp -Rp "$CONF_D" "$BACKUPS/conf.d-$stamp"
echo "backup: $BACKUPS/conf.d-$stamp"

say "3/5 certificado que o lab-nginx já usa"
cert=$(grep -hE '^[[:space:]]*ssl_certificate[[:space:]]' "$CONF_D"/*.conf 2>/dev/null | grep -v connect | head -1 | awk '{print $2}' | tr -d ';')
key=$(grep -hE '^[[:space:]]*ssl_certificate_key[[:space:]]' "$CONF_D"/*.conf 2>/dev/null | grep -v connect | head -1 | awk '{print $2}' | tr -d ';')
[ -n "$cert" ] && [ -n "$key" ] || stop "nenhum ssl_certificate no conf.d; diga ao Claude onde o lab.pem está montado no $NGINX."
docker exec "$NGINX" test -r "$cert" || stop "o $NGINX não lê $cert."
docker exec "$NGINX" test -r "$key" || stop "o $NGINX não lê a chave em $key."
echo "certificado: $cert"

say "4/5 copiando connect.conf"
tmp=$(mktemp)
sed -e "s#__LAB_CERT__#$cert#g" -e "s#__LAB_KEY__#$key#g" "$src" >"$tmp"
install -m 0644 "$tmp" "$dst"
rm -f "$tmp"

say "5/5 nginx -t e reload"
if ! reload; then
  rm -f "$dst"
  cp -p "$BACKUPS/conf.d-$stamp"/* "$CONF_D"/ 2>/dev/null || true
  docker exec "$NGINX" nginx -t >/dev/null 2>&1 || true
  stop "nginx -t recusou a configuração; o conf.d voltou como estava e o nginx não foi recarregado."
fi

if ! docker network inspect lab-network --format '{{range .Containers}}{{.Name}} {{end}}' 2>/dev/null | grep -q connect-erp-app; then
  echo "Aviso: o app do Connect ainda não está na lab-network (as páginas dão 502). Rode tools/lab/ssd-migrar.sh."
fi
ca="$(mkcert -CAROOT 2>/dev/null)/rootCA.pem"
for h in connect.lab erp.connect.lab www.connect.lab studio.connect.lab app.connect.lab; do
  printf '%-22s ' "$h"; curl --cacert "$ca" -s -o /dev/null -w '%{http_code}\n' --max-time 15 "https://$h/" || echo erro
done
echo "Pronto. Para desfazer: bash tools/lab/ssd-aplicar-nginx.sh --desfazer"
