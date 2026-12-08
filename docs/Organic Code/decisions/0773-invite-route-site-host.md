# 0773 — Convite do morador também no host do site

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.38
- Relacionadas: 0767 (links dos e-mails com o endereço do ambiente), 0112 (token depois do #), 0302 (host do app)

## Contexto

Depois da ADR 0767, o convite enviado no lab passou a levar para `https://www.connect.lab/convite#<token>`, mas a
página deu 404. CONFIRMADO no `index.php`: as rotas `/convite` existiam só nos hosts do ERP, do app e do Studio. O
host do site (www) nunca teve a rota. Como o envio pela fila usa `CONF_URL_SSL` (host do site), o mesmo 404
aconteceria na produção, em `www.connectcondominios.com.br/convite`.

## Decisão

As quatro rotas do convite (`GET /convite/{token}`, `POST /convite/abrir`, `GET /convite`, `POST /convite`) entram
também no host do site, antes da chave `CONF_ACCESS_SITE`: o convite abre mesmo com o site institucional desligado.
O controlador é o mesmo (`ResidentInvite`), com CSRF, token só na sessão e limite de tentativas como nos outros hosts.

## Consequências

- O link do convite que já foi enviado com `www.connect.lab` passa a abrir depois da atualização; não precisa reenviar.
- Teste: `tests/legacy/Unit/ResidentInviteSiteRouteTest.php`.
