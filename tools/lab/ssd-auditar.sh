#!/usr/bin/env bash
# Connect ERP — auditoria do LAB do Mac mini (§13 da especificação da infraestrutura, ADR 0807). Só lê, não muda nada.
#
#   bash tools/lab/ssd-auditar.sh                 # mostra na tela
#   bash tools/lab/ssd-auditar.sh > auditoria.txt # para mandar ao Claude
#
# Nenhuma senha sai: do .env e do .env.services mostra só os nomes das chaves e a permissão do arquivo.
set -uo pipefail
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"

SSD=${LAB_SSD:-/Volumes/SSD}
SSD_UUID=${LAB_SSD_UUID:-DD920182-EE03-4538-AB70-7339E3B844C3}
INFRA=${LAB_INFRA:-$SSD/Docker/Infrastructure}
DEST=${LAB_CONNECT_DIR:-$SSD/Development/Projects/connect}
OLD=${LAB_CONNECT_OLD:-"/Volumes/MAC HD/Docker/xampp/www/connect"}

sec() { printf '\n===== %s\n' "$*"; }
run() { printf '$ %s\n' "$*"; "$@" 2>&1; printf '(saída %s)\n' "$?"; }
keys() { [ -f "$1" ] && { ls -l "$1"; sed -nE 's/^[[:space:]]*([A-Za-z_][A-Za-z0-9_]*)=.*/\1/p' "$1" | sort | tr '\n' ' '; echo; } || echo "não existe: $1"; }

sec "Sistema"
run uname -m
run sw_vers
run whoami
echo "HOME=$HOME"

sec "SSD"
uuid=$(diskutil info "$SSD" 2>/dev/null | awk -F': *' '/Volume UUID/ {print $2; exit}')
echo "UUID do $SSD: ${uuid:-não encontrado} (esperado $SSD_UUID)"
[ "$uuid" = "$SSD_UUID" ] && echo "UUID confere" || echo "ATENÇÃO: UUID diferente ou SSD não montado"
diskutil info "$SSD" 2>&1 | grep -E 'Mount Point|File System Personality|Volume Free Space|Container Free Space' || true
run df -h /System/Volumes/Data "$SSD"

sec "Docker"
run docker context ls
docker info --format 'Servidor {{.ServerVersion}} | {{.OperatingSystem}} | {{.Architecture}} | CPUs {{.NCPU}} | Memória {{.MemTotal}} | Raiz {{.DockerRootDir}}' 2>&1
run docker compose version
run docker ps -a --format 'table {{.Names}}\t{{.Image}}\t{{.Status}}\t{{.Ports}}'
run docker network ls
docker network inspect lab-network --format 'lab-network: driver {{.Driver}} | sub-rede {{range .IPAM.Config}}{{.Subnet}} {{end}}| containers {{range .Containers}}{{.Name}} {{end}}' 2>&1
run docker volume ls

sec "Infraestrutura central"
run ls -lah "$INFRA"
run ls -lah "$INFRA/nginx/conf.d"
run ls -lah "$INFRA/certs"
for f in compose.services.yaml .env.services apache php; do
  [ -e "$INFRA/$f" ] && echo "existe: $INFRA/$f" || echo "não existe: $INFRA/$f"
done
echo "Chaves do .env.services (sem valores):"; keys "$INFRA/.env.services"
echo "Montagens do lab-nginx:"
docker inspect lab-nginx --format '{{range .Mounts}}{{.Source}} -> {{.Destination}}{{"\n"}}{{end}}' 2>&1
echo "Certificados e server_name já usados no conf.d:"
grep -HnE 'ssl_certificate|server_name|listen|connect' "$INFRA"/nginx/conf.d/*.conf 2>&1
run docker exec lab-nginx nginx -t

sec "HTTPS"
ca="$(mkcert -CAROOT 2>/dev/null)/rootCA.pem"
for h in connect.lab www.connect.lab erp.connect.lab studio.connect.lab app.connect.lab talk.connect.lab; do
  code=$(curl --cacert "$ca" -s -o /dev/null -w '%{http_code}' --max-time 10 "https://$h/health")
  printf '%-22s /health -> %s\n' "$h" "$code"
done
curl --cacert "$ca" -fsS --max-time 10 https://connect.lab/health 2>&1; echo
for h in www erp app studio talk; do
  printf '/etc/hosts %s.connect.lab: ' "$h"; grep -cE "^[^#]*[[:space:]]$h\.connect\.lab([[:space:]]|$)" /etc/hosts
done
echo "Portas 80/443/8088/3306 ocupadas no Mac:"
lsof -nP -iTCP:80 -iTCP:443 -iTCP:8088 -iTCP:3306 -sTCP:LISTEN 2>/dev/null | awk 'NR==1 || !seen[$1 $9]++' || true

sec "Connect"
for d in "$DEST" "$OLD"; do
  echo "--- $d"
  if [ -d "$d/.git" ]; then
    git -C "$d" log --oneline -1 2>&1; git -C "$d" status -sb 2>&1 | head -5
    echo "Chaves do .env (sem valores):"; keys "$d/.env"
    du -sh "$d/storage" "$d/.local" 2>/dev/null
  elif [ -d "$d" ]; then
    echo "existe, mas não é um checkout Git:"; ls -la "$d" | head -20
  else
    echo "não existe"
  fi
done
echo "Containers e volumes do projeto connect-erp:"
docker ps -a --filter label=com.docker.compose.project=connect-erp --format '{{.Names}} | {{.Status}} | {{.Label "com.docker.compose.project.working_dir"}}' 2>&1
docker volume ls --filter name=connect 2>&1
echo "Containers do xampp antigo (dev-apache, dev-mysql):"
docker ps -a --filter name=dev- --format '{{.Names}} | {{.Status}} | {{.Ports}}' 2>&1

sec "Fim da auditoria (nada foi alterado)"
