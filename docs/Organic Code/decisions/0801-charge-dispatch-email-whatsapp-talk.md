# 0801 — Enviar aos moradores: boletos do mês por e-mail e pelo WhatsApp do Connect Talk, aos poucos

Status: Aceito · Data: 07/12/2026 · Entra na versão de produção 1.10.0 (Djalma, 08/12: tudo que está pronto entra na 1.10)

## Contexto
Djalma (07/12/2026): quando os boletos de um condomínio ficam prontos (emissão em lote na Prévia da cobrança, ADR 0792),
o ERP deve iniciar um envio que agenda no Connect Talk a remessa por e-mail e por WhatsApp, tudo junto, e o Talk manda
"de 2 em 2 a cada X tempo, de forma que não trave o sistema". Proposta no documento "Envio dos boletos por e-mail e
WhatsApp pelo Talk — proposta". Decisões dele nos cartões de 07/12: entra **depois** da 1.10.0; o e-mail do boleto pronto
**soma** ao e-mail do dia do vencimento (vira o 8º item da regra dos e-mails do morador, ADR 0601).

Fatos do repositório que moldaram o desenho:
- O Talk roda no Raspberry Pi do escritório atrás da VPN (Tailscale). Ele chama o ERP com o token `ctk_`; o ERP não
  consegue chamar o Talk. Então o Talk **busca** o trabalho, como já faz com as respostas dos chamados (ADR 0634).
- O Talk não envia e-mail. O ERP já tem a fila (`erp_notification_outbox` + `NotificationDispatcher`), o layout, o público
  `billing` (só quem autorizou cobrança por e-mail) e a caixa de teste do lab (ADR 0656).
- O WhatsApp sai pela Evolution (não oficial), que bloqueia número que dispara muito de uma vez.

## Decisão
1. **Botão "Enviar aos moradores" na Prévia da cobrança (CN-025)**: cria um envio por condomínio e competência
   (`erp_charge_dispatches`) com uma linha por boleto registrado e em aberto que ainda não foi enviado
   (`erp_charge_dispatch_items`). Um envio em andamento por competência. Mostra antes quantos têm e-mail, WhatsApp ou
   nenhum dos dois. Ver exige `erp.bank_charges.view`; enviar, pausar, retomar, cancelar e reenviar, `erp.bank_charges.manage`.
2. **O ritmo fica no ERP e o Talk só pede**: `POST /api/v1/talk/charge-dispatches/claim` (escopo novo `dispatches.write`)
   entrega no máximo `talk.dispatch_batch` unidades a cada `talk.dispatch_every_seconds` segundos, só entre
   `talk.dispatch_from_hour` e `talk.dispatch_to_hour` (padrão 2 a cada 60 s, das 8h às 20h; Configurações › Administrativo (grupo Connect Talk)),
   somando todos os condomínios. Fora disso devolve vazio e `retry_after`. A trava é a linha mais recente de `claimed_at`
   (`FOR UPDATE`), então dois pedidos juntos não passam do limite.
3. **Os dois canais saem juntos**: no claim o ERP grava o e-mail `charge.ready` na própria fila (sai no próximo minuto do
   cron) e devolve ao Talk o WhatsApp pronto (telefone, primeiro nome, texto com valor, vencimento, Pix copia e cola,
   linha digitável e link do app) e o caminho do PDF (`GET /talk/charge-dispatches/items/{id}/pdf`).
4. **Quem recebe o WhatsApp**: o responsável pelo pagamento (inquilino quando a unidade diz que o inquilino paga; senão
   responsável financeiro e depois proprietário), com telefone marcado "É WhatsApp" (ADR 0710), válido e sem SAIR.
   Sem ninguém assim, a unidade fica "Sem WhatsApp" e recebe só o e-mail.
5. **Situação por unidade**: o Talk devolve `sent`, `delivered`, `read` ou `failed` em
   `POST /talk/charge-dispatches/items/{id}/status`; a situação só anda para a frente. Sem retorno em 15 minutos, vira
   falha ("o Talk não confirmou"): **nunca reenviamos sozinhos**, para não mandar duas vezes. A tela mostra e-mail e
   WhatsApp de cada unidade, atualiza a cada 15 s e tem Reenviar (os dois canais, com chave de e-mail nova).
6. **SAIR**: `POST /talk/charge-dispatches/opt-out {phone}` marca `erp_residents.whatsapp_opt_out` nos cadastros com aquele
   telefone no escopo do token. O texto do WhatsApp termina com "responda SAIR".
7. **Boleto pago ou cancelado antes da vez** sai da fila como cancelado. Cancelar o envio cancela só o que não saiu.
8. Migration `20261207_0830_charge_dispatches` (reversível). Tudo auditado; telefone mascarado na auditoria.

## Consequências
- O morador que autorizou cobrança por e-mail passa a receber o boleto quando ele fica pronto e de novo no vencimento.
- O Talk (repositório `djalmamartins/talk`) precisa da parte dele: pedir o claim a cada `retry_after`, enviar texto + PDF
  pela Evolution, devolver a situação (inclusive os avisos de entrega e leitura) e tratar SAIR. Sem o Talk ligado, nada
  se perde: as unidades ficam na fila e o envio continua quando ele voltar. O e-mail só sai quando o Talk pega a unidade.
- O token do Talk precisa ganhar o escopo `dispatches.write` em Configurações › Integrações (token antigo não ganha sozinho).
- Nada de banco real: no lab o e-mail vai à caixa de teste e o Talk só manda WhatsApp para os números de teste dele.
- Lacunas: sem aviso no sininho quando o Talk fica muito tempo sem pedir; envio automático logo depois da emissão fica
  para depois (hoje é o botão).
