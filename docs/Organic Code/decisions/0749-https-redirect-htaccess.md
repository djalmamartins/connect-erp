# ADR 0749 — http:// para https:// também no .htaccess

- Status: Aceito
- Data: 04/12/2026
- Relacionados: ADR 0364 (redirecionamento no PHP), ADR 0355 (HSTS), ADR 0338 (.htaccess da raiz)

## Contexto

O Djalma relatou que, sem digitar o protocolo, o sistema não abre. Conferência de 04/12/2026:

- **Produção (Hostinger):** os certificados de `connectcondominios.com.br`, `www`, `erp`, `studio`, `app` e `email`
  são válidos e `http://` chega ao `https://`. Os subdomínios ainda mostram o site antigo (o deploy novo não trocou o
  `public_html`), e `email.` responde 404 na raiz.
- **Laboratório (Mac):** o Apache compartilhado (`xampp/docker-compose.yml`) já tem `Redirect permanent` para
  `https://` em todos os `*.connect.lab`, mas a porta 80 do Mac não estava ligada (`LAB_HTTP_PORT=8080`). Quem digita
  `erp.connect.lab` sem `https://` caía na porta 80 e não abria nada.
- O redirecionamento do ADR 0364 roda no PHP: imagens, CSS, JS e qualquer arquivo servido direto pelo servidor não
  passavam por ele.

## Decisão

- Laboratório: `LAB_HTTP_PORT=80` no `.env` do xampp (fora do repositório; cópia em `.env.antes-https-20261204`).
- `.htaccess` da raiz, logo depois de `RewriteEngine On`: 301 para `https://` no mesmo host e caminho (a query segue)
  quando o host é `connectcondominios.com.br` ou um subdomínio dele, `HTTPS` não está ligado, a CDN não informou
  `X-Forwarded-Proto: https`, é a requisição original (`REDIRECT_STATUS` vazio), o método é GET/HEAD e o caminho não
  é `.well-known` (validação do SSL). A porta `:80` e o ponto final do host são tirados.
- POST e demais métodos continuam no PHP, que responde 308 e mantém o corpo (ADR 0364). `CONNECT_FORCE_HTTPS` segue
  valendo só para o PHP; se a CDN entrar em laço, a regra do `.htaccess` sai do ar comentando o bloco.
- O lab (`*.connect.lab`), o docker (`localhost:8088`) e hosts de fora não entram.

## Testes

- `HtaccessHttpsTest`: regra é a primeira, condições de segurança presentes, só hosts de produção (com `:80` e ponto
  final), nunca lab, `localhost`, `.evil.com` ou `evilconnect...`; porta e ponto final tirados do destino.
- Apache 2.4 real (04/12/2026): 301 em produção com query preservada; 200 no lab, no POST, com `X-Forwarded-Proto:
  https` e em `.well-known/acme-challenge`.

## Riscos

- A LiteSpeed da Hostinger lê as mesmas regras; a confirmação final é na produção, depois de trocar o `public_html`.
- O `webmail` (Roundcube em `~/webmail/atual`) não usa este `.htaccess`: o HTTPS dele vem do botão "Forçar HTTPS" do
  hPanel para o subdomínio `email`.
