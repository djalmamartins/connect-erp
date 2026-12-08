#!/usr/bin/env bash
# Connect ERP — traz a main, faz backup, instala, testa, aplica as migrations e mostra o resumo.
#
#   cd /Volumes/SSD/Development/Projects/connect      # LAB no SSD (ADR 0806); no xampp antigo: MAC HD/Docker/xampp/www/connect
#   bash tools/testar-main.sh
#
# Opções (variáveis antes do comando):
#   SEM_PULL=1          não faz git pull (testa o que já está na pasta)
#   MIGRATE_UNTIL=20261108_0546   aplica as migrations só até esse prefixo
#   SEM_HTTP=1          pula a conferência das páginas por HTTP
#   LAB_SEM_2FA=1       não cria nem liga o 2FA no .env (passo 6b)
#   FORCAR_MIGRATIONS=1 aplica as migrations mesmo com falha na integração (o backup é feito antes)
#
# Ordem e travas:
#   0. confere a pasta: precisa estar na main e sem alteração local em arquivo versionado;
#   0b. merge pela metade (MERGE_HEAD) sem conflito é concluído com `git commit --no-edit`; com conflito, para;
#   1. git pull --ff-only da main. Se a main local tiver commits só dela (ex.: o trabalho de rede local), faz
#      `git merge --no-edit origin/main`, que guarda esses commits; conflito = `git merge --abort` e para.
#      Nada abre o editor (GIT_MERGE_AUTOEDIT=no) e nada reescreve o histórico;
#   2. sobe o banco (legacy-db) e o app pelo compose;
#   3. backup do banco (tools/backup-database.sh) e dos arquivos privados (tools/backup-files.sh).
#      Sem backup, para aqui;
#   4. composer install dentro do container;
#   5. testes: unitários, integração e smoke das telas do ERP. Os testes rodam SÓ por
#      `composer test:unit` / `composer test:integration`, que usam o banco movesos_test
#      (o nome precisa terminar em _test). NUNCA rode vendor/bin/phpunit direto: em 07/11/2026
#      isso esvaziou o banco real connect_legacy;
#   6. migrations no banco do lab, só se os testes de integração passaram;
#   7. reconstrói o scheduler e confere as páginas principais por HTTP;
#   8. mostra o resumo. Tudo fica gravado em .local/logs/testar-main-AAAAMMDD-HHMMSS/.
#
# O script não apaga nada, não roda `docker compose down -v` e não envia e-mail nem boleto real.
set -uo pipefail
# Merge nunca abre o vim: a mensagem padrão do git basta (o vim aberto deixava o merge pela metade).
export GIT_MERGE_AUTOEDIT=no

project=$(cd "$(dirname "$0")/.." && pwd)
cd "$project" || exit 1
# Um script de cada vez: outro testar-main.sh ou lab-atualizar.sh rodando junto derruba os testes deste.
# shellcheck source=tools/trava-testes.sh
source "$project/tools/trava-testes.sh"
trava_pegar "testar-main.sh" || exit 1

stamp=$(date +%Y%m%d-%H%M%S)
logs="$project/.local/logs/testar-main-$stamp"
mkdir -p "$logs"

# Resumo: uma linha por etapa ("etapa|situação|detalhe"). Compatível com o bash 3.2 do macOS.
summary=()
add() { summary+=("$1|$2|$3"); }
say() { printf '\n\033[1m== %s\033[0m\n' "$1"; }
strip() { sed -E $'s/\x1b\\[[0-9;]*m//g'; }

# Linha final do PHPUnit ("OK (501 tests, ...)" ou "Tests: 10, Assertions: ..., Failures: 1").
phpunit_line() {
  local line
  line=$(strip <"$1" | grep -E '^(OK \(|OK, but|Tests: |FAILURES!|ERRORS!|No tests executed)' | tail -1)
  if [ -z "$line" ] && grep -q 'exceeded the timeout' "$1"; then
    line="o composer cortou a suíte por tempo (process-timeout)"
  fi
  # 06/12/2026: o container app parou no meio da suíte (outro script mexeu no Docker) e o resumo saía em branco.
  if grep -qE 'container [0-9a-f]+ is not running|service "app" is not running' "$1"; then
    line="o container app parou no meio da suíte (o código não chegou a falhar); rode de novo sem outro script junto"
  fi
  [ -n "$line" ] || line=$(strip <"$1" | grep -m1 -E 'Exception|Error:' | cut -c1-140)
  echo "$line"
}

finish() {
  trava_soltar
  say "RESUMO"
  printf '%-34s %-9s %s\n' "Etapa" "Estado" "Detalhe"
  printf '%-34s %-9s %s\n' "-----" "------" "-------"
  local line step state detail
  for line in ${summary[@]+"${summary[@]}"}; do
    step=${line%%|*}; line=${line#*|}
    state=${line%%|*}; detail=${line#*|}
    case "$state" in
      OK) color='\033[32m' ;;
      FALHOU) color='\033[31m' ;;
      *) color='\033[33m' ;;
    esac
    # Preenche pelo número de caracteres (o printf do bash 3.2 conta bytes e desalinha os acentos).
    printf "%s%*s ${color}%s\033[0m%*s %s\n" "$step" $((34 - ${#step})) '' "$state" $((9 - ${#state})) '' "$detail"
  done
  echo
  echo "Logs completos: $logs"
  echo "Guia das páginas: docs/guides/GUIA_DO_SISTEMA.md"
}
trap finish EXIT

stop() {
  echo "PARADO: $1" >&2
  exit 1
}

# --- 0. conferências -------------------------------------------------------------------------
say "0/8 conferindo a pasta"
git rev-parse --git-dir >/dev/null 2>&1 || stop "esta pasta não é um repositório git."
branch=$(git rev-parse --abbrev-ref HEAD)
if [ "$branch" != "main" ]; then
  add "Pasta" FALHOU "está no branch $branch; rode: git checkout main"
  stop "o script só roda na main."
fi
if [ -f "$(git rev-parse --git-dir)/MERGE_HEAD" ]; then
  if [ -n "$(git diff --name-only --diff-filter=U)" ]; then
    git diff --name-only --diff-filter=U >"$logs/merge-conflitos.txt"
    add "Pasta" FALHOU "merge pela metade com conflito (ver merge-conflitos.txt)"
    stop "há um merge com conflito; mande a lista de arquivos para o Claude resolver."
  fi
  if git commit --no-edit 2>&1 | tee "$logs/merge-concluido.log"; then
    add "Merge pendente" OK "concluído com git commit --no-edit ($(git rev-parse --short HEAD))"
  else
    add "Merge pendente" FALHOU "ver merge-concluido.log"
    stop "não foi possível concluir o merge que estava pela metade."
  fi
fi
# Arquivos que o próprio sistema regrava sozinho (bundles minificados a cada acesso local e o tsconfig que o Expo
# reescreve ao abrir cada app, e o package-lock que o npm regrava). Alterados só por isso, não devem parar o teste: guarda uma cópia nos logs e volta à
# versão do repositório (o git pull traz a nova, e o próximo acesso gera de novo).
# Vale para todo app em apps/ (morador, meu-dia, sac, leituras, portaria, ponto e os que vierem; ADR 0702).
generated="container/app/connect/v1/assets/style.css container/app/connect/v1/assets/scripts.js container/erp/connect/v1/assets/erp.min.css container/erp/connect/v1/assets/erp.min.js"
# package.json e app.json: o prebuild do tools/apps/simulador.sh regrava os dois; se ele foi fechado sem chegar ao
# fim (janela fechada, Mac desligado), o devolver_arquivos_app não rodou e a pasta ficava "alterada" (06/12/2026).
for file in apps/*/tsconfig.json apps/*/package-lock.json apps/*/package.json apps/*/app.json; do
  [ -f "$file" ] && generated="$generated $file"
done
restored=""
for file in $generated; do
  if [ -f "$file" ] && ! git diff --quiet -- "$file" 2>/dev/null && git diff --cached --quiet -- "$file" 2>/dev/null; then
    mkdir -p "$logs/regravados/$(dirname "$file")"
    cp "$file" "$logs/regravados/$file"
    git checkout -- "$file"
    restored="$restored $file"
  fi
done
if [ -n "$restored" ]; then
  add "Arquivos gerados" OK "voltaram à versão do repositório (cópia em regravados/):$restored"
fi
if ! git diff --quiet || ! git diff --cached --quiet; then
  git status --short | grep -v '^??' >"$logs/alteracoes-locais.txt"
  add "Pasta" FALHOU "há arquivos versionados alterados (ver alteracoes-locais.txt)"
  echo "Arquivos alterados nesta pasta:" >&2
  cat "$logs/alteracoes-locais.txt" >&2
  stop "guarde ou descarte essas alterações antes (o script não mexe nelas)."
fi
[ -f .env ] || { add "Pasta" FALHOU "falta o .env (LEGACY_DB_PASSWORD)"; stop "sem .env o compose não sobe."; }
docker info >/dev/null 2>&1 || { add "Pasta" FALHOU "Docker Desktop não está rodando"; stop "abra o Docker Desktop."; }
add "Pasta" OK "main, sem alterações locais"

# --- 1. git pull ------------------------------------------------------------------------------
say "1/8 trazendo a main"
before=$(git rev-parse --short HEAD)
if [ "${SEM_PULL:-0}" = "1" ]; then
  add "git pull" PULADO "SEM_PULL=1; ficou em $before"
else
  if git pull --ff-only origin main 2>&1 | tee "$logs/git-pull.log"; then
    after=$(git rev-parse --short HEAD)
    if [ "$before" = "$after" ]; then
      add "git pull" OK "já estava atualizada em $after"
    else
      add "git pull" OK "$before -> $after ($(git rev-list --count "$before..$after") commits)"
    fi
  elif git fetch origin main >>"$logs/git-pull.log" 2>&1 && [ -n "$(git rev-list origin/main..HEAD)" ]; then
    # A main local tem commits só dela: junta a origin/main sem perder esses commits e sem abrir editor.
    local_only=$(git rev-list --count origin/main..HEAD)
    if git merge --no-edit origin/main 2>&1 | tee -a "$logs/git-pull.log"; then
      add "git pull" OK "$before -> $(git rev-parse --short HEAD) (merge da origin/main; $local_only commits locais mantidos)"
    else
      git diff --name-only --diff-filter=U >"$logs/merge-conflitos.txt"
      git merge --abort 2>/dev/null
      add "git pull" FALHOU "conflito ao juntar a origin/main; merge desfeito (ver merge-conflitos.txt)"
      stop "a main local e a origin/main mexem nos mesmos arquivos; mande merge-conflitos.txt para o Claude."
    fi
  else
    add "git pull" FALHOU "ver git-pull.log"
    stop "não foi possível atualizar a main."
  fi
fi
echo "main em $(git log -1 --format='%h %s')"

# --- 2. containers ----------------------------------------------------------------------------
say "2/8 subindo o banco e o app"
if docker compose up -d --wait legacy-db app 2>&1 | tee "$logs/compose-up.log"; then
  add "Containers" OK "legacy-db e app saudáveis"
else
  add "Containers" FALHOU "ver compose-up.log"
  stop "o compose não ficou saudável."
fi

# --- 3. backup --------------------------------------------------------------------------------
say "3/8 backup do banco e dos arquivos privados"
backup=$(bash tools/backup-database.sh 2>"$logs/backup.err")
if [ -n "$backup" ] && [ -s "$backup" ] && [ "$(gzip -dc "$backup" 2>/dev/null | head -c 2000 | wc -c)" -gt 100 ]; then
  files_backup=$(bash tools/backup-files.sh 2>>"$logs/backup.err") || files_backup=""
  if [ -n "$files_backup" ]; then
    add "Backup" OK "$(basename "$backup") ($(du -h "$backup" | cut -f1)) + arquivos"
    echo "banco: $backup"
    echo "arquivos: $files_backup"
  else
    add "Backup" FALHOU "arquivos privados (ver backup.err)"
    stop "backup dos arquivos falhou; nada foi alterado."
  fi
else
  add "Backup" FALHOU "dump vazio ou com erro (ver backup.err)"
  stop "sem backup do banco o script não continua; nada foi alterado."
fi

# --- 4. composer install ----------------------------------------------------------------------
say "4/8 dependências (composer install no container)"
if docker compose exec -T app composer install --no-interaction --no-progress --prefer-dist >"$logs/composer-install.log" 2>&1; then
  add "composer install" OK ""
else
  tail -20 "$logs/composer-install.log"
  add "composer install" FALHOU "ver composer-install.log"
  stop "dependências não instalaram; o banco não foi tocado."
fi

# --- 5. testes --------------------------------------------------------------------------------
say "5/8 testes (banco movesos_test, nunca o connect_legacy)"
# A suíte cria o movesos_test no mesmo MariaDB (legacy-db) com o usuário root do .env. A senha vai
# pelo ambiente (-e sem valor), não pela linha de comando.
MOVESOS_TEST_DB_PASS=$(grep -E '^LEGACY_DB_ROOT_PASSWORD=' .env | tail -1 | cut -d= -f2- | sed -E "s/^[\"']//; s/[\"']\$//")
export MOVESOS_TEST_DB_PASS
# COMPOSER_PROCESS_TIMEOUT=0: o composer corta qualquer script em 300 s e a suíte no Mac passa
# disso quando o Docker está lento (15/11: o corte só deixava a linha de uso do composer no log).
test_env=(-e MOVESOS_TEST_DB_HOST=legacy-db -e MOVESOS_TEST_DB_USER=root -e MOVESOS_TEST_DB_PASS -e COMPOSER_PROCESS_TIMEOUT=0)
[ -n "$MOVESOS_TEST_DB_PASS" ] || echo "AVISO: LEGACY_DB_ROOT_PASSWORD não está no .env; os testes não vão conseguir criar o movesos_test." >&2

# PHPs de teste e conexões que sobraram de uma rodada interrompida seguram a trava do banco de
# teste e a suíte fica parada sem mostrar nada (16/11). O banco de teste é descartável; o detalhe
# vai para test-db-sessions.log. Conexões do connect_legacy nunca são tocadas.
LIMPEZA_LOG="$logs/test-db-sessions.log" bash tools/limpar-banco-teste.sh
echo "-- unitários"
if docker compose exec -T "${test_env[@]}" app composer test:unit >"$logs/test-unit.log" 2>&1; then
  add "Testes unitários" OK "$(phpunit_line "$logs/test-unit.log")"
else
  add "Testes unitários" FALHOU "$(phpunit_line "$logs/test-unit.log") (ver test-unit.log)"
  strip <"$logs/test-unit.log" | grep -m6 -A2 -E '^[0-9]+\) ' || true
fi
tail -3 "$logs/test-unit.log" | strip

echo "-- integração"
integration_ok=0
if docker compose exec -T "${test_env[@]}" app composer test:integration >"$logs/test-integration.log" 2>&1; then
  integration_ok=1
  add "Testes de integração" OK "$(phpunit_line "$logs/test-integration.log")"
else
  add "Testes de integração" FALHOU "$(phpunit_line "$logs/test-integration.log") (ver test-integration.log)"
  strip <"$logs/test-integration.log" | grep -m6 -A2 -E '^[0-9]+\) ' || true
fi
tail -3 "$logs/test-integration.log" | strip

echo "-- smoke das telas do ERP (sem banco)"
if docker compose exec -T app php tests/erp/render-smoke.php >"$logs/render-smoke.log" 2>&1; then
  add "Smoke das telas do ERP" OK "$(grep -E 'verificações' "$logs/render-smoke.log" | tail -1)"
else
  add "Smoke das telas do ERP" FALHOU "$(grep -E 'verificações' "$logs/render-smoke.log" | tail -1) (ver render-smoke.log)"
fi

# --- 6. migrations ----------------------------------------------------------------------------
say "6/8 migrations no banco do lab"
until_arg=""
[ -n "${MIGRATE_UNTIL:-}" ] && until_arg="--until=$MIGRATE_UNTIL"
docker compose exec -T app php service/commands/database-migrate.php status $until_arg >"$logs/migrations-antes.log" 2>&1
pending=$(grep -c '^\[pendente\]' "$logs/migrations-antes.log" || true)
echo "pendentes antes: $pending"
if [ "$integration_ok" != "1" ] && [ "${FORCAR_MIGRATIONS:-0}" != "1" ]; then
  add "Migrations" PULADO "integração falhou; $pending pendente(s) sem aplicar (FORCAR_MIGRATIONS=1 aplica assim mesmo)"
elif [ "$pending" = "0" ]; then
  add "Migrations" OK "nenhuma pendente; última: $(grep '^\[aplicada\]' "$logs/migrations-antes.log" | tail -1 | sed 's/\[aplicada\] //')"
else
  if docker compose exec -T app php service/commands/database-migrate.php apply $until_arg 2>&1 | tee "$logs/migrations-apply.log"; then
    add "Migrations" OK "$pending aplicada(s); última: $(grep '^\[executada\]' "$logs/migrations-apply.log" | tail -1 | sed 's/\[executada\] //')"
  else
    add "Migrations" FALHOU "ver migrations-apply.log; restaurar com o backup $(basename "$backup") se preciso"
  fi
fi

# --- 6b. 2FA do lab ---------------------------------------------------------------------------
# O login do ERP só pede 2FA com CONNECT_2FA_ENFORCE_FROM no .env, e o cofre TOTP precisa de
# CONNECT_2FA_KEY (32 bytes em base64). Sem as duas, o login entrava direto. O script cria o que
# faltar no .env local (fora do Git) e só liga a obrigatoriedade com a tabela do 2FA já aplicada,
# porque obrigatório sem tabela bloqueia todo login. LAB_SEM_2FA=1 pula este passo.
env_has() { grep -qE "^$1=.+" .env; }
if [ "${LAB_SEM_2FA:-0}" = "1" ]; then
  add "2FA no login" PULADO "LAB_SEM_2FA=1"
else
  docker compose exec -T app php service/commands/database-migrate.php status >"$logs/migrations-2fa.log" 2>&1
  if ! grep -q '^\[aplicada\] 20261107_0001_two_factor' "$logs/migrations-2fa.log"; then
    add "2FA no login" ATENÇÃO "tabela do 2FA ainda não aplicada; obrigatoriedade não ligada"
  else
    changed=""
    [ -z "$(tail -c1 .env)" ] || echo >>.env   # garante quebra de linha no fim antes de acrescentar
    if ! env_has CONNECT_2FA_KEY; then
      key=$(openssl rand -base64 32)
      sed -i.bak '/^CONNECT_2FA_KEY=/d' .env && rm -f .env.bak
      printf '\n# 2FA, gerado por tools/testar-main.sh: chave do cofre TOTP. Trocar a chave invalida os 2FA já cadastrados.\nCONNECT_2FA_KEY=%s\n' "$key" >>.env
      changed="chave criada"
    fi
    if ! env_has CONNECT_2FA_ENFORCE_FROM; then
      sed -i.bak '/^CONNECT_2FA_ENFORCE_FROM=/d' .env && rm -f .env.bak
      printf '# 2FA obrigatório no login a partir desta data, no formato AAAA-MM-DD.\nCONNECT_2FA_ENFORCE_FROM=%s\n' "$(date +%Y-%m-%d)" >>.env
      changed="${changed:+$changed, }obrigatório a partir de hoje"
    fi
    if [ -n "$changed" ]; then
      add "2FA no login" OK "$changed (.env); no próximo login o ERP pede para configurar o autenticador"
    else
      add "2FA no login" OK "já configurado no .env (desde $(grep -E '^CONNECT_2FA_ENFORCE_FROM=' .env | tail -1 | cut -d= -f2-))"
    fi
  fi
fi

# --- 6b2. Cofre dos bancos do lab (ADR 0688) ---------------------------------------------------
# Integrações > Banco Inter grava as credenciais do sandbox cifradas com CONNECT_BANK_VAULT_KEY (32 bytes em
# base64, separada da chave do 2FA). Sem ela, "Testar e gravar" falhava (teste 6.3 do manual). O script cria
# a chave que faltar no .env local (fora do Git) e nunca troca uma existente: trocar a chave faz as
# credenciais já gravadas deixarem de abrir. O ERP lê o .env a cada página; não precisa recriar o app.
if env_has CONNECT_BANK_VAULT_KEY; then
  add "Cofre dos bancos" OK "chave já está no .env"
else
  [ -z "$(tail -c1 .env)" ] || echo >>.env
  key=$(openssl rand -base64 32)
  sed -i.bak '/^CONNECT_BANK_VAULT_KEY=/d' .env && rm -f .env.bak
  printf '\n# Cofre dos bancos, gerado por tools/testar-main.sh. Trocar a chave invalida as credenciais bancárias gravadas.\nCONNECT_BANK_VAULT_KEY=%s\n' "$key" >>.env
  add "Cofre dos bancos" OK "chave criada no .env; grave de novo as credenciais do Inter em Integrações"
fi

# --- 6c. Central de Ajuda (ADR 0141): publica os artigos da base no /suporte ---------------
docker compose exec -T app php service/commands/database-migrate.php status >"$logs/migrations-ajuda.log" 2>&1
if grep -q '^\[aplicada\] 20261109_0901_help_center' "$logs/migrations-ajuda.log"; then
  if docker compose exec -T app php tools/help.php sync >"$logs/ajuda-sync.log" 2>&1; then
    add "Central de Ajuda" OK "$(tail -1 "$logs/ajuda-sync.log" | cut -c1-80)"
  else
    add "Central de Ajuda" FALHOU "ver ajuda-sync.log"
  fi
else
  add "Central de Ajuda" PULADO "migration 20261109_0901 ainda não aplicada"
fi

# --- 7. scheduler e HTTP ----------------------------------------------------------------------
say "7/8 scheduler e páginas por HTTP"
if docker compose up -d --build scheduler >"$logs/scheduler.log" 2>&1; then
  add "Scheduler" OK "reconstruído (avisos só em log/sandbox)"
else
  add "Scheduler" FALHOU "ver scheduler.log"
fi

if [ "${SEM_HTTP:-0}" = "1" ]; then
  add "HTTP" PULADO "SEM_HTTP=1"
else
  # Sem login: as páginas protegidas devem redirecionar (302) para o login; as públicas, 200.
  # Formato: "URL|códigos aceitos|nome".
  checks=(
    "http://127.0.0.1:${CONNECT_HTTP_PORT:-8088}/api/v1/health|200|API /api/v1/health"
    "https://erp.connect.lab/login|200|ERP login"
    "https://erp.connect.lab/dashboard|302 303|ERP dashboard (sem login → login)"
    "https://erp.connect.lab/verificar-certidao-debitos|200|Verificação pública /verificar-certidao-debitos"
    "https://erp.connect.lab/verificar|301|Endereço antigo /verificar (redireciona)"
    "https://erp.connect.lab/convite|200|Convite de morador /convite"
    "https://www.connect.lab/studio/login|200|Studio login"
    "https://www.connect.lab/helpdesk/login|200|Help Desk login"
    "https://www.connect.lab/app/login|200|Aplicativo do morador /app/login"
    "https://www.connect.lab/|200 302 503|Site público"
  )
  : >"$logs/http.log"
  http_fail=0; http_ok=0
  for c in "${checks[@]}"; do
    url=${c%%|*}; rest=${c#*|}; want=${rest%%|*}; name=${rest#*|}
    code=$(curl -ks -o /dev/null -m 15 -w '%{http_code}' "$url" || echo 000)
    if echo " $want " | grep -q " $code "; then
      http_ok=$((http_ok + 1)); mark=OK
    else
      http_fail=$((http_fail + 1)); mark=FALHOU
    fi
    printf '%-7s %s  %s  (%s)\n' "$mark" "$code" "$name" "$url" | tee -a "$logs/http.log"
  done
  if [ "$http_fail" = "0" ]; then
    add "HTTP (sem login)" OK "$http_ok de ${#checks[@]} responderam como esperado"
  else
    add "HTTP (sem login)" FALHOU "$http_fail de ${#checks[@]} fora do esperado (ver http.log)"
  fi
fi

say "8/8 estado das migrations depois"
docker compose exec -T app php service/commands/database-migrate.php status >"$logs/migrations-depois.log" 2>&1
left=$(grep -c '^\[pendente\]' "$logs/migrations-depois.log" || true)
echo "pendentes agora: $left"
add "Migrations pendentes agora" "$([ "$left" = "0" ] && echo OK || echo ATENÇÃO)" "$left"

failed=0
for line in ${summary[@]+"${summary[@]}"}; do
  case "$line" in *"|FALHOU|"*) failed=1 ;; esac
done
exit $failed
