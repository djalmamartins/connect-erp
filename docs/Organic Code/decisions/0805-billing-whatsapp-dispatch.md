# ADR 0805 — Envio dos boletos do mês pelo WhatsApp oficial, agendado no ERP e feito pelo Talk (CN-026)

- Status: Aceito
- Data: 07/12/2026
- ERP: 1.10.0 (era 0800 e ERP 1.9.63 no PR; renumerada no merge de 08/12) · Talk: próxima versão depois da 1.9.0
- Relacionadas: 0056 e 0601 (boleto por e-mail e opt-in), 0308 e 0623 (API e escopos do Talk), 0386 e 0757 (2ª via,
  PDF e link público /boleto/{token}), 0710 (telefone é WhatsApp); Talk: ADR 0003 (fala com o ERP só por API),
  decisão de 14/11/2026 (WhatsApp híbrido: QR Code no atendimento, API oficial no envio em massa)

## Contexto

O Djalma (07/12/2026) pediu que o envio em massa do Talk "converse com o ERP": o ERP cadastra o agendamento do envio
dos boletos, os boletos vão em PDF num padrão de mensagem, e o Talk gerencia a fila para mandar o mais rápido possível
sem o número ser bloqueado. A proposta (fluxo, padrão, ritmo e relatório) foi aprovada no cartão de decisão
("Aprovar e começar").

CONFIRMADO (código, branch do PR #935):
- O Talk já tinha envio em massa só pela API oficial da Meta (modelos aprovados, ritmo por minuto, SAIR/PARAR, situação
  enviado/entregue/lido pelo webhook) e a 2ª via com PDF (`GET /talk/charges/{id}/pdf`) e link assinado.
- O ERP não tinha agendamento de envio pelo WhatsApp nem opt-in de boleto pelo WhatsApp (só `billing_by_email`).
- A 2ª via limita a lista a 3 boletos e 60 dias e o PDF tem limite de 60 pedidos/min por IP: não serve para o envio do mês.

## Decisão

1. **Opt-in** `erp_residents.billing_by_whatsapp` ("Recebe boleto pelo WhatsApp", padrão desligado), que exige telefone.
   Recebe só o **responsável financeiro** e, sem ele, o **proprietário**, ativo e no período: um destinatário por boleto.
2. **Agendamento** por condomínio e competência (`erp_billing_dispatches`): scheduled → sending → done; canceled só
   antes de o Talk pegar. Um agendado ou enviando por condomínio e mês. Tela **Cobrança › Envio pelo WhatsApp**
   (CN-026, `/erp/cobranca/envio-pelo-whatsapp`) com prévia, agendar, lista, detalhe e cancelar; API da equipe
   `/api/v1/billing-dispatches` (ver: `erp.bank_charges.view`; agendar e cancelar: `erp.bank_charges.manage`).
3. **A lista é montada quando o Talk pega** (`POST /api/v1/talk/billing-dispatches/claim`, escopo novo
   `billing.dispatch`, fora dos escopos antigos): boletos registrados e em aberto da competência. Sem autorização ou
   com telefone inválido = linha "não enviado" com o motivo, para o relatório. Boleto já enviado/entregue/lido num envio
   anterior do mesmo mês não entra: agendar de novo = reenviar só o que faltou.
4. **O Talk envia** pelo número da API oficial com o modelo de utilidade aprovado (`boleto_mensal`): PDF no cabeçalho,
   texto com nome, condomínio, unidade, mês, valor e vencimento, e botão "Ver boleto" com URL dinâmica
   (`link_token` do link assinado da ADR 0757, válido até 10 dias depois do vencimento). PDF por
   `GET /talk/billing-dispatches/{id}/items/{item}/pdf`, que confere de novo envio, boleto em aberto e opt-in.
5. **Ritmo**: o limite é o da Meta (pessoas por 24 h no portfólio, 250 → 2.000 → 10.000 → 100.000 → sem limite, enquanto
   a qualidade do número estiver boa). O Talk manda dentro do limite, continua no dia seguinte se passar e pausa sozinho
   quando a qualidade cai. **Nada é desenhado para burlar a detecção do WhatsApp**, e o número do QR Code não faz envio
   em massa.
6. **Resultado**: `POST /talk/billing-dispatches/{id}/results` com a situação de cada boleto (só avança) e o fim do
   envio (o que ficou na fila vira "não enviado"). A tela mostra enviados, entregues, lidos, falhas e o motivo.

## Consequências

- LGPD: item 22 no registro de operações; o opt-in entra no relatório do titular e é zerado na anonimização.
- O token do Talk precisa ganhar o escopo `billing.dispatch` em Configurações › Integrações para o envio funcionar.
- O modelo `boleto_mensal` precisa ser aprovado na conta da Meta antes do primeiro envio (fora do código).
- PENDENTE: agendar vários condomínios de uma vez; prazo de guarda do resultado (5 anos INFERIDO); custo por mensagem
  de utilidade da Meta (por conta da Connect).
- Riscos: o link "Ver boleto" usa a regra da 2ª via (3 boletos mais antigos em até 60 dias); unidade com muitos boletos
  atrasados pode ter o link recusado, mas o PDF anexado continua indo.

## Testes

`tests/legacy/Integration/BillingDispatchesTest.php` (agendar, escopo, lista na hora do envio, opt-in, responsável
financeiro primeiro, resultado que só avança, reenvio só do que faltou, PDF) e
`tests/legacy/Unit/BillingDispatchRoutesTest.php` (rotas, escopo, OpenAPI, tela e migration).
