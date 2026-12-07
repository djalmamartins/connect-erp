# ADR 0799 — Segurança contra ataques e robôs (avaliação de 07/12)

- Status: Aceito
- Data: 07/12/2026
- Versão: ERP 1.9.62
- Pedido: Djalma, 07/12 ("vamos trabalhar para ser 10 de 10 e o que mais podemos fazer para evitar ataques de IA e robôs")

## Contexto

Avaliação só de leitura da main a83e79c (07/12), com nota 7,5 de 10:

- CONFIRMADO: sessão, 2FA, LoginThrottle por conta e IP, CSRF da API, SQL com prepare, upload por conteúdo, tokens dos
  apps em sha256 e no cofre do celular, `.htaccess` fechando código e `.env`, escopo por condomínio nos serviços.
- CONFIRMADO: a CSP não limitava scripts (ADR 0387), cerca de 80 `<?= $obj->campo ?>` sem escape no Studio e no site
  (a proteção vinha só do `TextEntities` na gravação); PHPMailer 6.12 com 8 avisos (`composer audit`), corrigidos só na
  7.4; `csrf_verify()` comparava com `!=`.
- CONFIRMADO: não havia trava contra scanners, robôs de IA nem excesso de pedidos por IP fora de rotas avulsas; os
  formulários públicos só tinham armadilha em parte (proposta, Central de Ajuda).
- CONFIRMADO (documentação da Hostinger, 07/12): atrás da CDN, `REMOTE_ADDR` já chega com o IP do visitante.
  `CONNECT_TRUSTED_PROXIES` continua vazio; o risco de todos dividirem o mesmo IP não se confirma (conferir no servidor).
- PENDENTE: o deploy antigo de 31/08 na pasta pública da hospedagem (projeto inteiro, `.env` 644), fora do código.

## Decisão

1. **Escape na saída:** `esc()` (htmlspecialchars sem escapar de novo a entidade já gravada) em todos os
   `<?= $obj->campo ?>` de texto do Studio e do site; id do vídeo do YouTube com `rawurlencode`.
2. **CSP com scripts:** `script-src 'self'` + domínio da Connect e subdomínios + lista fechada
   `SecurityHeaders::SCRIPT_HOSTS` (unpkg dos ícones do Studio, Turnstile e o que o banner de cookies libera: Google
   Tag Manager/Analytics/Ads e Meta). `'unsafe-inline'` e `'unsafe-eval'` ficam porque as telas ainda usam `onclick` e
   `<script>` no HTML; o ganho é que um script injetado não puxa código de outro site. `worker-src 'self' blob:`.
3. **`BotGuard`** no `index.php`, antes das rotas: scanners (403), robôs de IA que treinam modelos (403 em tudo),
   assistentes de IA (403 fora do site e da Central de Ajuda), sondagem (`wp-login.php`, `.env`, `phpmyadmin`, `.php`
   solto: 404 e pontos; 10 pontos numa hora bloqueiam o IP por uma hora) e excesso de pedidos em 5 minutos por pessoa
   logada (1500), token dos apps (1500), IP sem login (API 600, formulário 120, página 900) e teto por IP (3000).
   Fora: CLI, `/api/v1/health`, webhook dos bancos, Talk e `.well-known`; no laboratório sem contadores.
   `CONNECT_BOT_GUARD=off` só para teste de carga (o deploy-check recusa). `robots.txt` fecha o site aos robôs de
   treino de IA.
4. **`HumanCheck`** no login do ERP/Studio/Help Desk/app web, senha esquecida, proposta do site, mensagem e widget da
   Central de Ajuda: armadilha `site_url`, tempo mínimo de 1,5 s desde a abertura do formulário e Cloudflare Turnstile
   conferido no servidor quando `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` estão no `.env` (Cloudflare fora do ar não
   tranca ninguém; fica no log). O app nativo segue com LoginThrottle e BotGuard.
5. **`PasswordPolicy`**: senha nova (User::save e as duas redefinições do Auth) recusada se estiver na lista curta
   das mais usadas ou no Have I Been Pwned (k-anonimato: só 5 caracteres do SHA-1 saem; fora do ar = passa).
6. **Vigia:** e-mail de alerta com 60 ou mais senhas erradas numa hora somando todas as contas (credential stuffing).
7. PHPMailer `^7.4` (7.4.1, `composer audit` limpo; `setLanguage` estático); `csrf_verify()` com `hash_equals` e só
   texto; deploy-check avisa Turnstile vazio, webhook do banco sem IPs e antivírus desligado.

## Consequências

- O que depende do Djalma: criar o widget no painel da Cloudflare (gratuito) e pôr as duas chaves no `.env`; pedir ao
  Inter os IPs do webhook; trocar o site antigo da pasta pública e rotacionar as senhas do `.env` antigo; conferir no
  Studio > Logs que o IP do login é o dele (CDN).
- A Cloudflare recebe o IP e dados do navegador de quem abre login e formulários do site, só quando as chaves estão
  ligadas: entra na lista de operadores da LGPD (`docs/security/LGPD_REGISTRO_OPERACOES.md`).
- Próximo passo para 10/10 na CSP: tirar `onclick`/`<script>` do HTML e usar nonce, removendo `'unsafe-inline'`.
- Testes: `BotGuardTest`, `HumanCheckTest`, `PasswordPolicyTest`, `SecurityHeadersTest` e `DeployReadinessTest`.
