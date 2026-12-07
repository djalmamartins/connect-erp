# Proteção contra robôs e ataques automatizados (ADR 0799)

O que o sistema faz sozinho e o que precisa ser ligado na hospedagem.

## Camadas

| Camada | Onde | O que faz |
| --- | --- | --- |
| `BotGuard` | `index.php`, antes das rotas | 403 para scanners e robôs de IA de treino; assistentes de IA só no site e na Central de Ajuda; 404 + pontos para sondagem (`wp-login.php`, `.env`, `phpmyadmin`, `.php` solto), 10 pontos numa hora bloqueiam o IP por 1 hora; 429 para excesso de pedidos em 5 minutos |
| `HumanCheck` | login (ERP, Studio, Help Desk, app web), senha esquecida, proposta do site, mensagem e widget da Central de Ajuda | armadilha `site_url`, tempo mínimo de 1,5 s e Cloudflare Turnstile quando as chaves estão no `.env` |
| `LoginThrottle` | todo login e 2FA, inclusive dos apps | 6 erros por conta e 30 por IP em 15 minutos |
| `PasswordPolicy` | senha nova (cadastro, convite, troca e recuperação) | recusa as senhas mais usadas e as que aparecem no Have I Been Pwned (só 5 caracteres do SHA-1 saem) |
| Vigia (`tools/hosting/watchdog.php`) | cron de hora em hora | e-mail para `ALERT_EMAIL` com 60 ou mais senhas erradas numa hora, somando todas as contas |
| CSP | `SecurityHeaders` | script só do próprio sistema e da lista `SCRIPT_HOSTS` |
| `robots.txt` | site | robôs de treino de IA fora de todas as páginas |

Limites do `BotGuard` por 5 minutos: pessoa logada 1500, token dos apps 1500, IP sem login 600 (API), 120
(formulário) e 900 (página), teto por IP 3000. Ficam de fora `/api/v1/health`, o webhook dos bancos, o Talk e o
`.well-known`; no laboratório (`*.lab`) não há contadores.

## Ligar o Turnstile (gratuito)

1. Painel da Cloudflare › **Turnstile** › **Add widget**. Nome: Connect. Domínios: `connectcondominios.com.br`
   (vale para os subdomínios). Modo: **Managed**. Não precisa mudar o DNS para a Cloudflare.
2. No `.env` do servidor:

   ```
   TURNSTILE_SITE_KEY=<Site Key>
   TURNSTILE_SECRET_KEY=<Secret Key>
   ```

3. `php service/commands/deploy-check.php` não pode mostrar erro de Turnstile.
4. Abra `https://erp.connectcondominios.com.br/login` numa janela anônima: a caixa da Cloudflare aparece por um
   instante e o login funciona.

No laboratório, as chaves de teste da Cloudflare sempre passam: `1x00000000000000000000AA` e
`1x0000000000000000000000000000000AA`.

## Teste de carga

`CONNECT_BOT_GUARD=off` no `.env` desliga o `BotGuard` (os limites de 5 minutos derrubariam o teste). Volte para `on`
logo depois: o deploy-check acusa erro com `off`.

## Quando alguém da equipe for bloqueado

- "Muitos pedidos em pouco tempo": espera até 5 minutos.
- "Acesso recusado" em tudo: o IP pediu endereços de robô e ficou bloqueado por 1 hora. Para liberar antes, apague
  os contadores: `rm -f storage/temp/rate-limit/*` (zera também os outros limites por IP).
- Senha travada (6 erros): 15 minutos ou Studio › Usuários › redefinir senha.
