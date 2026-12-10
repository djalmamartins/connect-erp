# Checklist da versão de produção

Roteiro para pôr a primeira versão de produção do Connect ERP no ar em `connectcondominios.com.br`, na hospedagem Cloud
Startup (detalhes técnicos em `docs/process/HOSPEDAGEM.md`). Notas da versão em `docs/releases/`.

Número da produção: **ERP 1.11.2** (1.11.0 escolhida pelo Djalma em 09/12, ADR 0810; 1.11.1 e 1.11.2 em 10/12), com o Talk 1.10.0 no Raspberry Pi. A 1.10.0 (ADR 0804) e a
1.10.1 (ADR 0806) não chegaram a ir ao servidor; daqui em diante 1.11.3, 1.11.4…

Regras que valem para todo o roteiro:

- Nada de deploy, troca do `public_html` ou banco real sem o ok do Djalma no momento.
- O site antigo em `~/domains/connectcondominios.com.br/public_html` (deploy de 31/08) **não é apagado**, só renomeado.
- Os outros sites da conta (grupoecolar, moves, piuichacha e o `~/public_html`, que é link para o moves) não são tocados.
- Todo bloco para o Terminal do servidor começa com a trava do usuário e nunca usa `a && b || c`:
  `if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else ...; fi`.
- Senhas e chaves só no `.env` do servidor e no cofre do Djalma; nunca no chat nem no Git.

## 1. O que precisa estar na main

| Item | Situação em 08/12 |
| --- | --- |
| Segurança contra ataques e robôs (#936) e IP dos webhooks do banco (#937) | na main |
| Visual novo do Leituras (#929), Meu Dia (#930), Portaria (#932) e Ponto com raio de 30 m (#933) | na main |
| Tarifa fixa sem leitura (#941), lab e migrations (#940, #942), Central de Ajuda pelo container (#856), condomínio sem erro 500 (#924) | na main |
| `VERSION_ERP` 1.11.0 e Studio › Versões (ADR 0810); Talk 1.10.0 com o envio agendado (PR #18 do Talk) | na main |
| Nota fiscal da administradora e chave da nota para moradores (#946, ADR 0808); férias dos funcionários (#948, ADR 0809) | na main (09/12) |
| Contas fixas no Meu Dia do checklist (#881), Enviar aos moradores (#939) e Envio pelo WhatsApp agendado (#938) | na main (08/12, ADR 0804) |
| CondoConta (#727) | fora: falta o código do banco e a credencial do sandbox |

## 2. Conferência do código (na main final, antes da tag)

- [ ] `composer validate` e lint do PHP sem erro.
- [ ] `composer test:unit` e `composer test:integration` verdes no CI e no Mac (`bash tools/testar-main.sh`).
- [ ] `php tools/help.php check` (Central de Ajuda) verde. Em 08/12 faltam 3 prints na main: `comunicados-gerais-enviar-para`,
      `disco-virtual-quem-ve` e `previa-da-cobranca-do-mes` (gerar no Mac com `bash tools/help/prints.sh --only <slug>`).
- [ ] Passeio por papel: `bash tools/e2e/passeio.sh`.
- [ ] Manual de teste da produção (`/mnt/project-files/manual-de-teste/producao/`) regerado com a versão final e
      os "Falhou" que voltarem do Djalma corrigidos.
- [ ] `composer audit` revisado (PHPMailer 6.12 tem avisos; a correção pede troca de versão maior).
- [ ] Tag `v1.11.2` no commit da main que vai para o servidor.

## 3. Servidor antes da troca (o site antigo continua no ar)

Já feito até 26/11: clone em `~/connect` com a deploy key só de leitura, `composer install`, `.env` com chaves geradas
no servidor, rclone e o remoto cifrado `connect-backup`, banco de restauração.

- [ ] `.env` conferido item a item com `.env.production.example`, em especial:
  - [ ] `CONNECT_TRUSTED_PROXIES`: ver o `REMOTE_ADDR` que o PHP recebe atrás da CDN da Hostinger. Se for o IP da CDN,
        preencher as faixas dela; vazio faz todos caírem no mesmo IP e o limite de login vira bloqueio geral.
  - [ ] `BANK_WEBHOOK_ALLOWED_IPS` com os IPs que o Inter informar.
  - [ ] `ERP_AV_MODE`: decidir se liga o antivírus de upload (hoje `off`).
  - [ ] `TURNSTILE_SITE_KEY` e `TURNSTILE_SECRET_KEY` (conta gratuita na Cloudflare, ADR 0799): vazias, a verificação
        humana fica desligada e o `deploy-check` avisa.
  - [ ] Token do Talk com os escopos novos `dispatches.write` e `billing.dispatch` (tela Integrações) quando o Talk tiver o
        envio dos boletos; modelo `boleto_mensal` aprovado na Meta para o envio agendado.
  - [ ] 2FA obrigatório para a equipe, `ALERT_EMAIL`, SMTP (`no-reply@`), `MAIL_DKIM_SELECTOR`.
  - [ ] `RCLONE_BIN`, `BACKUP_RCLONE_REMOTE`, `BACKUP_RESTORE_DB/USER/PASS`.
- [ ] Banco **do zero** (Djalma, 10/12): a produção começa vazia, só com a conta do Djalma como Admin global e id 1.
      `composer db:install` (recusa banco com tabelas) e `php tools/hosting/criar-admin.php`. Conferido em 10/12 num
      MariaDB vazio: nenhum usuário, condomínio ou morador de exemplo; ficam só catálogos, papéis, plano de contas,
      Central de Ajuda, Studio › Versões, políticas e os 3 textos do blog do site; o administrador nasce com id 1. A senha
      é gerada pelo `criar-admin` e trocada no primeiro login, nunca digitada em comando. Se o banco já tiver tabelas,
      parar e combinar com o Djalma (backup antes de apagar qualquer coisa).

Bloco para ver se o banco está vazio (só leitura, nada muda):

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else cd ~/connect; php -r '$e=parse_ini_string(preg_replace("/^\s*#.*$/m","",file_get_contents(".env")),false,INI_SCANNER_RAW); $p=new PDO("mysql:host=".$e["DB_HOST"].";port=".($e["DB_PORT"]??3306).";dbname=".$e["DB_NAME"],$e["DB_USER"],trim($e["DB_PASS"],"\"")); $n=$p->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn(); echo $e["DB_NAME"].": $n tabelas\n"; foreach(["users","condominiums"] as $x){try{echo "$x: ".$p->query("SELECT COUNT(*) FROM $x")->fetchColumn()."\n";}catch(Throwable $z){}}'; fi
```

Bloco da instalação (só com o banco vazio; troque o CPF):

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else cd ~/connect; git pull --ff-only; composer install --no-dev; composer db:install; php tools/hosting/criar-admin.php --email=djalma.martins@moves.com.br --nome=Djalma --sobrenome=Martins --cpf=SEU_CPF; fi
```
- [ ] `php service/commands/deploy-check.php` sem erro (avisos lidos um por um).
- [ ] `bash tools/hosting/backup.sh` e `bash tools/hosting/restore-check.sh --remoto` com `OK`; anotar na tabela do §5
      do `HOSPEDAGEM.md`.
- [ ] Cron do §4 do `HOSPEDAGEM.md` cadastrado no hPanel (ainda apontando para `~/connect`, sem site público).
- [ ] PHP no hPanel: 8.2, `memory_limit` ≥ 512M, `upload_max_filesize` ≥ 50M, `post_max_size` maior.

Bloco para conferir a versão no servidor (só leitura, nada muda):

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else cd ~/connect; git fetch --tags; git log --oneline -1; php service/commands/deploy-check.php; composer db:status; fi
```

## 4. Troca do site antigo (só com o ok do Djalma)

1. Avisar o horário (madrugada ou fim de semana). O site antigo fica fora do ar alguns minutos.
2. Backup do site antigo: compactar a pasta inteira em `~/backups/site-antigo-AAAAMMDD.tar.gz` (fora da pasta pública).
3. Renomear `~/domains/connectcondominios.com.br/public_html` para `public_html-antigo-AAAAMMDD` (mesma pasta,
   fora do ar e fora da web). Nada é apagado.
4. Pôr no lugar um link `public_html` → `/home/u807812373/connect` (a conta já usa link no `~/public_html`).
5. hPanel: conferir a pasta de cada subdomínio (`erp`, `studio`, `app`, `www`) e apontar todos para a mesma pasta do
   sistema; SSL ativo em todos. `email` continua no `~/webmail`.
6. Conferência por HTTP:
   `php tools/hosting/smoke-http.php --domain=connectcondominios.com.br` e abrir `/.env`, `/.git/config` e
   `/source/` no navegador (precisam dar 403 ou 404).
7. As senhas que estavam no `.env` do site antigo (exposto em modo 644 numa pasta pública) são tratadas como vazadas:
   trocar no hPanel a senha do banco antigo e de qualquer e-mail ou serviço que estivesse lá.

Bloco do passo 2 e 3 (o Djalma roda; o nome leva a data do dia):

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else D=$(date +%Y%m%d); cd ~/domains/connectcondominios.com.br; mkdir -p ~/backups; tar -czf ~/backups/site-antigo-$D.tar.gz public_html; ls -lh ~/backups/site-antigo-$D.tar.gz; fi
```

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else D=$(date +%Y%m%d); cd ~/domains/connectcondominios.com.br; if [ -e public_html-antigo-$D ]; then echo "PARE: já existe public_html-antigo-$D"; else mv public_html public_html-antigo-$D; ln -s /home/u807812373/connect public_html; ls -la; fi; fi
```

**Voltar ao site antigo** (se algo der errado na troca):

```bash
if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else D=AAAAMMDD; cd ~/domains/connectcondominios.com.br; if [ -L public_html ]; then rm public_html; mv public_html-antigo-$D public_html; ls -la; else echo "PARE: public_html não é o link"; fi; fi
```

(`rm` aqui apaga só o link, nunca a pasta do sistema nem o site antigo.)

## 5. Depois de no ar

- [ ] Monitor externo (UptimeRobot ou similar) em `https://erp.connectcondominios.com.br/api/v1/health` procurando
      `"status":"ready"`.
- [ ] `php tools/hosting/email-teste.php --para=... --dkim-seletor=...` e e-mail chegando fora do spam.
- [ ] Teste de carga dos limites de login (§9 do `HOSPEDAGEM.md`), antes de abrir para os moradores.
- [ ] `php tools/hosting/watchdog.php --dry-run` e `php tools/hosting/housekeeping.php --dry-run` sem alarme.
- [ ] Login da equipe com 2FA; criar as contas reais pela tela Usuários do Sistema.
- [ ] Token do OneDrive que vazou no chat em 23/11 revogado e reautorizado.
- [ ] Banco Inter em produção só depois, com aprovação própria do Djalma (certificado, primeiro boleto de valor baixo).

## 6. Atualizações seguintes

`bash tools/hosting/update.sh <commit-ou-tag> --domain=connectcondominios.com.br` (§6 do `HOSPEDAGEM.md`): backup,
checkout, `composer install --no-dev`, `deploy-check`, migrations e conferência por HTTP, voltando sozinho se o
`deploy-check` falhar. Com migration que falhou, restaurar o backup antes de voltar o código.
