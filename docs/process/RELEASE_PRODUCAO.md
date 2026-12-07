# Checklist da versão de produção

Roteiro para pôr a primeira versão de produção do Connect ERP no ar em `connectcondominios.com.br`, na hospedagem Cloud
Startup (detalhes técnicos em `docs/process/HOSPEDAGEM.md`). Notas da versão em `docs/releases/`.

Situação em 07/12/2026: main em ERP 1.9.61 (PR #931). Número da produção: **ERP 1.10.0** (escolhido pelo Djalma em 07/12; em 06/12 ele disse
"quando finalizar tudo" passa para 1.10.0; até lá a main segue 1.9.x). A troca do número é o último PR antes do deploy.

Regras que valem para todo o roteiro:

- Nada de deploy, troca do `public_html` ou banco real sem o ok do Djalma no momento.
- O site antigo em `~/domains/connectcondominios.com.br/public_html` (deploy de 31/08) **não é apagado**, só renomeado.
- Os outros sites da conta (grupoecolar, moves, piuichacha e o `~/public_html`, que é link para o moves) não são tocados.
- Todo bloco para o Terminal do servidor começa com a trava do usuário e nunca usa `a && b || c`:
  `if [ "$(whoami)" != "u807812373" ]; then echo "PARE: não é o servidor"; else ...; fi`.
- Senhas e chaves só no `.env` do servidor e no cofre do Djalma; nunca no chat nem no Git.

## 1. O que precisa estar na main

| Item | Situação em 07/12 |
| --- | --- |
| PR de segurança (itens 2 a 5 da avaliação de 07/12 + proteção anti-robô) | em andamento na thread de segurança |
| Visual novo do Leituras (#929) e do Meu Dia (#930) | na main |
| Visual novo do Portaria (#932) e do Ponto (#933) | aguardam o ok do Djalma |
| PRs antigos abertos (#924, #890, #881, #879, #856, #727) | decidir: entram, ficam para depois ou fecham (escopo congelado desde 29/11) |
| Número da versão (`VERSION_ERP` em `source/Boot/Settings.php` + migration de `movesos_versions` + Central de Ajuda) | último PR, depois de todos os outros |

O #924 (Condomínios sem erro 500 quando falta a migration dos prazos da assembleia) é o único da lista antiga que mexe
em erro visível; os outros são Talk, banco CondoConta e ferramenta do Mac, fora do escopo congelado.

## 2. Conferência do código (na main final, antes da tag)

- [ ] `composer validate` e lint do PHP sem erro.
- [ ] `composer test:unit` e `composer test:integration` verdes no CI e no Mac (`bash tools/testar-main.sh`).
- [ ] `php tools/help.php check` (Central de Ajuda) verde.
- [ ] Passeio por papel: `bash tools/e2e/passeio.sh`.
- [ ] Manual de teste da produção (`/mnt/project-files/manual-de-teste/producao/`) regerado com a versão final e
      os "Falhou" que voltarem do Djalma corrigidos.
- [ ] `composer audit` revisado (PHPMailer 6.12 tem avisos; a correção pede troca de versão maior).
- [ ] Tag `v1.10.0` (ou o número escolhido) no commit da main que vai para o servidor.

## 3. Servidor antes da troca (o site antigo continua no ar)

Já feito até 26/11: clone em `~/connect` com a deploy key só de leitura, `composer install`, `.env` com chaves geradas
no servidor, rclone e o remoto cifrado `connect-backup`, banco de restauração.

- [ ] `.env` conferido item a item com `.env.production.example`, em especial:
  - [ ] `CONNECT_TRUSTED_PROXIES`: ver o `REMOTE_ADDR` que o PHP recebe atrás da CDN da Hostinger. Se for o IP da CDN,
        preencher as faixas dela; vazio faz todos caírem no mesmo IP e o limite de login vira bloqueio geral.
  - [ ] `BANK_WEBHOOK_ALLOWED_IPS` com os IPs que o Inter informar.
  - [ ] `ERP_AV_MODE`: decidir se liga o antivírus de upload (hoje `off`).
  - [ ] 2FA obrigatório para a equipe, `ALERT_EMAIL`, SMTP (`no-reply@`), `MAIL_DKIM_SELECTOR`.
  - [ ] `RCLONE_BIN`, `BACKUP_RCLONE_REMOTE`, `BACKUP_RESTORE_DB/USER/PASS`.
- [ ] Banco: se ainda vazio, `composer db:install` e `php tools/hosting/criar-admin.php ...`; se já instalado,
      `composer db:status` sem pendência depois de `composer db:migrate`.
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
