# Webmail da Connect (E-mail Connect, ADR 0720)

Roundcube 1.7.7 com o tema Connect, em `email.connectcondominios.com.br`, lendo as caixas da Hostinger.

| Arquivo | Para quê |
| --- | --- |
| `versoes.sh` | Versões fixas (Roundcube com SHA-256, agenda do Kolab e duas etapas por commit) e a montagem. |
| `instalar.sh` | Instala ou atualiza na hospedagem (só como `u807812373`). `instalar.sh tema` só troca o tema. |
| `config.inc.php.modelo` | Modelo da configuração; o `instalar.sh` grava a de verdade fora do Git. |
| `plugins/twofactor_gauthenticator.config.inc.php` | Configuração das duas etapas, guardada só para o caso de religar. Desligadas desde 10/12/2026 (ADR 0820). |
| `skin/connect/` | Tema: login no desenho do ERP; caixa clara com verde só no selecionado, botões com respiro e fonte Inter (ADR 0820); ícone. |
| `build-css.sh` | Recompila `skin/connect/styles/styles.min.css` depois de mexer no `styles.less`. |
| `teste-local.sh` | Webmail local com caixa fictícia (pymap) em http://127.0.0.1:8099, entrar com `djalma.martins` / `teste123`. |
| `teste/semear.py` | E-mails fictícios de Minas Gerais para a caixa local. |

## Na hospedagem (uma vez)

1. hPanel: criar o subdomínio `email` com SSL e PHP 8.2; criar um banco MariaDB só para o webmail.
2. No Terminal do servidor: `git pull` em `~/connect` e `bash ~/connect/tools/webmail/instalar.sh`
   (pergunta nome, usuário e senha do banco; a senha não aparece).
3. Cron diário no hPanel: `php ~/webmail/atual/bin/cleandb.sh`.
4. `.env` do ERP: `WEBMAIL_URL=https://email.connectcondominios.com.br` (sem ele o item E-mail não aparece).

## Mexer no tema

1. Editar `skin/connect/` (`styles/styles.less` para cores e tela de entrada).
2. `bash tools/webmail/build-css.sh .local/webmail/roundcubemail-1.7.7` (depois de um `teste-local.sh`).
3. Conferir no `teste-local.sh`, regerar os prints (`node tools/help/webmail.mjs`) e, na hospedagem,
   `bash ~/connect/tools/webmail/instalar.sh tema`.

## Duas etapas (desligadas)

Desde 10/12/2026 o webmail entra só com usuário e senha (ADR 0820). Numa instalação que já existe, tirar
`'twofactor_gauthenticator'` da linha `$config['plugins']` de `~/webmail/atual/config/config.inc.php`
(com cópia antes). Para religar, pôr o nome de volta nessa linha.
