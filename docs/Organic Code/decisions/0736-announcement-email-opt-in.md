# 0736 — Comunicado também por e-mail, quando marcado

- Status: Aceito
- Data: 30/11/2026
- Origem: o Djalma pediu em 30/11 que o comunicado possa ir também por e-mail e pelo WhatsApp. No cartão de decisão
  ele escolheu "E-mail agora, WhatsApp depois". Isso muda a regra dos 5 e-mails do morador (ADR 0601), que foi ele
  mesmo quem criou: o comunicado só vai por e-mail quando a equipe marca.

## Decisão

1. O formulário do comunicado (AP-111) ganha a caixa **Também enviar por e-mail**, desmarcada por padrão. A escolha
   fica em `erp_announcements.send_email` (migration `20261130_1800_announcement_email`) e aparece no detalhe.
2. Com a caixa marcada, cada unidade vira `announcement.email` na fila; sem ela, continua `announcement.published`,
   que fica só no histórico (ADR 0601). `ResidentEmailPolicy::ALLOWED` passa a ter os quatro da fila mais
   `announcement.email`.
3. Destinatários: as pessoas ativas da unidade com e-mail válido que não recusaram comunicado (`notices_opt_out`),
   até 5 por unidade, filtradas pelos mesmos grupos do app (`Announcements::visibleTo`, ADR 0735).
4. **Descadastro (LGPD):** todo e-mail de comunicado leva no rodapé o link da pessoa,
   `/descadastrar/{id}.{assinatura}` no app do morador (`NoticeUnsubscribe`, HMAC-SHA256 com o segredo do banco e
   a chave `CONNECT_2FA_KEY` que o sistema já usa, sem prazo). A página pede um clique (POST com CSRF), para que um leitor automático de
   links não descadastre ninguém, e marca `notices_opt_out = 1`, a mesma caixa do cadastro. Auditado. Boleto,
   atraso, prestação de contas, convite e senha continuam chegando.
5. O e-mail traz o texto formatado e um link para o app, onde ficam os anexos e o PDF. Os anexos não vão no e-mail,
   para não lotar a caixa (são até 5 de 10 MB cada).
6. Editar o comunicado depois não manda o e-mail de novo (ADR 0735). Fora de produção, o e-mail vai só para o log ou
   para a caixa de teste (`ERP_MAIL_DELIVERY`).

## Fica para depois

- **WhatsApp pelo Talk:** mandar para muita gente exige a conta oficial da Meta, com um modelo de mensagem aprovado e
  cobrança por conversa, e uma fila agendada no Talk do Raspberry Pi. Um número comum disparando em massa corre
  risco de bloqueio.

## Testes

- `ResidentEmailPolicyTest`: a lista nova.
- `AnnouncementLetterheadTest::testUnsubscribeTokenIsSignedAndStrict`: o token.
- `AnnouncementLetterheadIntegrationTest::testMarkedAnnouncementGoesByEmailToItsGroupsWithUnsubscribe`:
  - sem a marcação, nenhum e-mail sai;
  - com ela, o e-mail chega aos grupos certos, com o link de descadastro;
  - depois de descadastrar, a pessoa não recebe mais.
