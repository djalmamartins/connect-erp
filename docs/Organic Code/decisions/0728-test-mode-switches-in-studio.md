# 0728 — Modo de teste no Studio: e-mails, fila, push e NFS-e sem mexer no .env

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 19h20 (Brasília). Ele pediu um botão nas Configurações para desligar o sandbox dos bancos
  e dos e-mails sem mexer no .env, gravando o .env sozinho. Também relatou que, em sandbox, os e-mails de criação de
  conta e de boas-vindas não chegavam à caixa de teste. A regra dele: "todo e-mail enviado a partir do sistema, enquanto
  estiver em sandbox, tem que vir pro meu e-mail de teste". A proposta abaixo, com prévia, foi aprovada às 19h34 ("ok aprovado").
- Usa: ADR 0055 (modo de entrega dos avisos), 0060 (SMTP no .env), 0156 (bancos só no sandbox), 0402 (chave da NFS-e),
  0602 (Configurações do Studio), 0656 (caixa de teste da fila), 0660 e 0642 (push).

## Contexto

O modo de teste existia só no `.env`: `ERP_MAIL_DELIVERY`, `ERP_MAIL_SANDBOX_TO`, `LAB_MAIL_QUEUE_SEND`,
`CONNECT_RESIDENT_PUSH` e `TEAM_PUSH_DELIVERY`. Mudar qualquer um deles exigia editar o arquivo e recriar os
containers. Foram três os motivos para **não** gravar o .env pela tela:

1. O processo do site precisaria de permissão de escrita no arquivo que guarda as senhas do banco e as chaves dos
   cofres. Uma falha em qualquer tela viraria acesso a tudo.
2. No laboratório não funcionaria: o compose passa `ERP_MAIL_DELIVERY: sandbox` direto ao scheduler, e o `getenv`
   vale sobre o `.env`.
3. Um erro de digitação na linha desliga o envio sem aviso, como o `ERP_MAIL_ELIVERY` de 26/11 (ADR 0656).

Havia também furos na regra do envio direto, aquele que não passa pela fila (link de senha da equipe, recuperação de
senha, 2FA, teste do Studio):

- Ele só ia para a caixa de teste com `ERP_MAIL_DELIVERY=sandbox` fora da produção. Com `log`, ou numa produção com
  `sandbox`, ia para o endereço real.
- Ele não deixava rastro: quando dava certo, não aparecia em lugar nenhum, nem na fila nem nos logs.

## Decisão

1. **Aba Studio › Configurações › Modo de teste**, só para quem tem `system.manage` (Admin global). As chaves ficam
   em `erp_settings`, com condomínio NULL e prefixo `system.`, por isso não há migration. Elas são lidas por
   `Source\Support\TestMode` e gravadas com auditoria (`system_test_mode`, e-mail mascarado). Nenhuma tela grava o `.env`.
2. **E-mail** (`TestMode::mailState`, regra pura):
   - fora de `APP_ENV=production`, nunca há envio real, qualquer que seja a chave;
   - na produção, o envio real exige `ERP_MAIL_DELIVERY=production` no `.env` (a trava, posta uma vez só) **e** a chave
     da tela desligada;
   - com o modo de teste ligado, a fila **e** o envio direto vão só para a caixa de teste, com [TESTE];
   - a caixa da tela vale sobre `ERP_MAIL_SANDBOX_TO`;
   - modo de teste ligado sem caixa válida recusa o envio direto, em vez de mandar ao real;
   - chave nunca gravada mantém a regra de antes do .env, com uma mudança: fora da produção, havendo caixa de teste, o
     envio direto vai para ela mesmo com `log`.
3. **Fila**: a chave "Enviar a fila de e-mails" pausa o `Email::sendQueue`. Nada sai e nada se perde.
4. **Histórico do envio direto**: todo envio direto também grava uma linha na `mail_queue`, como `sent`, ou como
   `failed` com `cancelled_at`. Assim ele aparece em Studio › Notificações. O corpo não é guardado, porque pode levar o
   link de senha: fica no lugar o marcador `<!--envio-direto-->`, e "Tentar de novo" recusa essas linhas.
5. **Push** do morador e da equipe: a chave só desliga (`log`). Ligada, vale o `.env` (`expo`).
6. **NFS-e**: a mesma chave `nfse.enabled` da ADR 0402, também nesta aba.
7. **Bancos**: Inter, Sicoob e CondoConta aparecem travados no sandbox, com o número de contas. A produção de cada
   banco ainda não existe no código (ADR 0156), e ligar exigirá homologação e aprovação explícita.
8. **Confirmação**: toda troca que faz algo sair de verdade pede digitar PRODUÇÃO e a senha. São elas: e-mail para
   produção, push ligado e NFS-e ligada. Cinco senhas erradas em 10 minutos bloqueiam a troca. Voltar ao teste vale na
   hora, sem senha.

## Consequências

- Na hospedagem, o `.env` recebe uma vez `ERP_MAIL_DELIVERY=production` (e `ERP_MAIL_SANDBOX_TO`). Depois, o teste é
  ligado e desligado pela tela.
- Uma produção que ainda tenha `ERP_MAIL_DELIVERY=sandbox` passa a mandar também o envio direto para a caixa de teste.
  Antes, o link de senha ia ao real.
- No lab com `ERP_MAIL_DELIVERY=log` e caixa de teste, o envio direto passa a ir para a caixa, e não mais ao real.
- Testes: `tests/legacy/Unit/TestModeTest.php` (regras) e `tests/legacy/Integration/TestModeIntegrationTest.php`
  (gravação, auditoria, histórico do envio direto e pausa da fila).
- Central de Ajuda: artigo `configuracoes/modo-de-teste`.
