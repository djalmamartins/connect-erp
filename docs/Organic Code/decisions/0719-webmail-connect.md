# 0719 — Webmail da Connect (E-mail Connect) em email.connectcondominios.com.br

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0034 (ambientes), 0627 e 0711 (alternador Ambientes Connect), 0141 (Central de Ajuda),
  0656 (caixa de teste no lab), `docs/process/HOSPEDAGEM.md`.

## Contexto

A equipe lê os e-mails da Connect no webmail da Hostinger (mail.hostinger.com). O Djalma pediu um webmail
próprio, aberto por um item **E-mail** no ERP, com a tela de entrada no desenho do ERP, entrada só com o usuário
(`djalma.martins`, sem o `@connectcondominios.com.br`) e caixa de entrada, rascunhos, enviados, spam, lixeira,
pastas, contatos e agenda. Ícone: fundo dourado, floral branco e a carta só no contorno; na caixa, nada de
dourado: Escrever e botões em verde `#07884c`, sem bordas.

CONFIRMADO nas docs da Hostinger: IMAP `imap.hostinger.com:993` (SSL), SMTP `smtp.hostinger.com:465` (SSL),
usuário = e-mail completo. CONFIRMADO no servidor (22/11): PHP 8.2 e MariaDB 11.8, hospedagem compartilhada
(o Roundcube "de um clique" da Hostinger só existe em VPS). INFERIDO: a Hostinger não oferece CalDAV/CardDAV
para as caixas (não aparece nas docs), então agenda e contatos não sincronizam com o celular.

## Decisão

- **Roundcube 1.7.7** (GPL, PHP ≥ 8.1) num subdomínio da hospedagem, `email.connectcondominios.com.br`, lendo as
  caixas da Hostinger por IMAP/SMTP com SSL. Nenhuma senha de caixa fica guardada: a senha digitada vale só na
  sessão, cifrada com a `des_key` (AES-256-CBC).
- **Tema `connect`** (filho do Elastic, `tools/webmail/skin/connect`): login em dois painéis igual ao do ERP,
  menu verde-escuro, Escrever e botões verdes sem borda, sem modo escuro, ícone novo (`images/icone.svg`) e o
  link **ERP** (voltar ao ERP) no menu. CSS compilado por `tools/webmail/build-css.sh`.
- **Entrada só com o usuário:** `username_domain` + `username_domain_forced` completam e forçam o domínio da
  Connect; outro domínio digitado é trocado pelo da Connect.
- **Segurança:** HTTPS obrigatório, sessão presa ao IP, SameSite Strict, 30 min parada encerra, 3 tentativas
  erradas travam a entrada, instalador apagado, imagens externas bloqueadas (sem rastreador de e-mail
  marketing), log de entradas. **Verificação em duas etapas obrigatória** para todos (plugin
  `twofactor_gauthenticator`, MIT, commit fixo), sem "lembrar este aparelho" e sem lista de IPs liberados.
- **Agenda e contatos** no banco do próprio webmail (plugin `calendar` do Kolab 3.6.1 com driver `database`,
  commits fixos), num banco MariaDB só do webmail, separado do banco do ERP.
- **Versões fixas** em `tools/webmail/versoes.sh` (SHA-256 do pacote e commit de cada plugin, conferidos na
  instalação; `composer audit` no fim). Bibliotecas da agenda sem scripts de pacote; `http_request2` ≥ 2.7
  (a 2.5 tem a CVE-2025-43717).
- **Instalação** por `tools/webmail/instalar.sh`, só no servidor (confere o usuário `u807812373`): monta em
  `~/webmail/roundcubemail-<versão>`, grava `config/config.inc.php` fora do Git (chmod 600, a senha do banco é
  pedida sem aparecer), cria ou atualiza as tabelas e aponta a pasta do subdomínio para
  `~/webmail/atual/public_html` (a pasta antiga é renomeada, nada é apagado). Rodar de novo atualiza sem perder
  a configuração; `instalar.sh tema` só troca o tema.
- **ERP:** item **E-mail** no menu (abaixo do Meu Dia, abre em outra aba) e no alternador **Ambientes Connect**
  (ícone `email.png`), só para quem tem `erp.access` e só quando `WEBMAIL_URL` está no `.env` e é um endereço
  http(s) válido (`Environments::webmailUrl()`); sem ele, nenhum link morto. O link vai direto ao webmail, sem
  passar sessão do ERP: o webmail tem login próprio.
- **Central de Ajuda:** categoria **E-mail Connect** com 3 artigos; os prints saem de um webmail local com caixa
  fictícia (`tools/webmail/teste-local.sh` + `tools/help/webmail.mjs`, opção `sistema: webmail` no bloco
  `tela`), nunca de uma caixa real.

## Consequências

- Depende do Djalma no hPanel: criar o subdomínio com SSL, o banco MariaDB do webmail e o PHP 8.2 no
  subdomínio; depois rodar o `instalar.sh`, pôr o `cleandb.sh` no cron diário e o `WEBMAIL_URL` no `.env`.
- PENDENTE conferir no primeiro acesso real: os nomes das pastas da Hostinger (Sent, Drafts, Junk, Trash) e a
  entrada com o código das duas etapas (o cadastro obrigatório foi testado; a entrada com código, não).
- Agenda e contatos do webmail não aparecem no celular. Trocar de servidor de e-mail exigiria exportar (vCard e
  iCal pelo próprio webmail).
- Atualizar o Roundcube: trocar versão, SHA-256 e commits no `versoes.sh`, testar com o `teste-local.sh` e rodar
  o `instalar.sh` de novo (monta a versão nova ao lado e reaproveita a configuração).
- Lab: `email.connect.lab` hoje é a caixa de teste (Mailpit); onde o webmail fica no lab ainda está para decidir.
