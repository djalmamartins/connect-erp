# ADR 0806 — Connect no LAB do Mac mini (SSD externo, lab-network e lab-nginx)

- Status: Aceito
- Data: 08/12/2026
- Relacionados: ADR 0001 (ambiente local no xampp compartilhado), ADR 0012 (banco único legacy-db), ADR 0023 (proxies confiáveis), ADR 0364 (HTTPS), ADR 0752 (lab com porta 80)

## Contexto

Em 08/12 o Djalma passou a especificação oficial da infraestrutura LAB do Mac mini M4: projetos em
`/Volumes/SSD/Development/Projects`, rede Docker compartilhada `lab-network`, proxy central `lab-nginx`
(projeto compose `lab-infrastructure`, dono de `127.0.0.1:80` e `127.0.0.1:443`), certificado mkcert único
`/Volumes/SSD/Docker/Infrastructure/certs/lab.pem` com `*.connect.lab`, e domínios `connect.lab` com
`www`, `app`, `api`, `cms`, `erp` e `send` no `/etc/hosts`. Regras: nenhum projeto ocupa 80/443, nada de
proxy, rede ou certificado duplicado, backup antes de mexer na infraestrutura, sem prune, sem tocar em
`/Volumes/MAC HD`, e não presumir que os serviços planejados (`lab-mariadb`, `lab-mailpit` etc.) existem.

Até aqui o Connect rodava em `/Volumes/MAC HD/Docker/xampp/www/connect`, com o Apache do xampp nas portas
80/443 e o container `app` em `127.0.0.1:8088`.

## Decisão

- **`compose.lab.yaml`** (novo, só entra com `COMPOSE_FILE=compose.yaml:compose.lab.yaml` no `.env`): põe o
  `app` também na `lab-network` (externa) com o alias `connect-app`. O `compose.yaml` não muda, então o
  `testar-main.sh` não vê arquivo versionado alterado e quem não está no LAB segue igual.
- **Banco**: continua o `legacy-db` do projeto (MariaDB 11.8, volume `connect-erp_connect_legacy_db_data`).
  O `lab-mariadb` 11.4 é só planejado e seria uma versão abaixo da que o banco já usa; trocar exige plano de
  migração aprovado (CLAUDE.md). O banco não é publicado no Mac nem entra na `lab-network`.
- **`docker/lab-nginx/connect.conf`**: `connect.lab` → `https://www.connect.lab` (menos `/health`);
  `www`, `erp`, `studio`, `app`, `talk`, `api`, `cms`, `send` `.connect.lab` → `connect-app:80` por
  `resolver 127.0.0.11` (o nginx sobe mesmo com o Connect parado), com `X-Forwarded-Proto https`,
  `X-Forwarded-For`, WebSocket, 64 MB de upload e 300 s de leitura. Usa o certificado que o `lab-nginx`
  já usa; nenhuma porta nova.
- **`CONNECT_TRUSTED_PROXIES`** recebe a sub-rede da `lab-network`, para o IP real do visitante (limite de
  tentativas, logs) não virar o IP do proxy.
- **Scripts** em `tools/lab/`: `ssd-auditar.sh` (§13 da especificação, só leitura, sem valores de `.env`),
  `ssd-migrar.sh` (roda no clone do SSD; copia `.env`, `compose.override.yaml` e `storage/` do checkout
  antigo sem sobrescrever, grava `COMPOSE_FILE` e `CONNECT_TRUSTED_PROXIES`, backup do banco, `up` e
  conferência; importa um dump só se o banco estiver vazio) e `ssd-aplicar-nginx.sh` (UUID do SSD, recusa
  host do Connect em outro arquivo, backup do `conf.d`, `nginx -t`, `reload`; `--desfazer` tira só o
  `connect.conf`).
- `lab-app-host.sh` e `lab-studio-host.sh` (xampp) avisam e saem quando o LAB do SSD existe.

## Consequências

- O projeto compose continua `connect-erp` nas duas pastas: o `up` feito por último decide qual pasta está
  montada. Voltar para o xampp: `docker compose up -d` em `/Volumes/MAC HD/Docker/xampp/www/connect` e
  `bash tools/lab/ssd-aplicar-nginx.sh --desfazer`.
- `studio.connect.lab` e `talk.connect.lab` não estão na lista do `/etc/hosts` da especificação; sem eles o
  Studio, o SAC e o Talk não abrem pelo nome. A auditoria mostra se faltam; o Djalma acrescenta.
- A porta `127.0.0.1:8088` continua para as pontes dos apps de celular e o `/api/v1/health`.
- Acesso por outros aparelhos da rede (§11) continua fora: os apps de celular seguem pelas pontes do Mac.
