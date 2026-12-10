# CN-008 — Honorários

Origem: pedido do proprietário em 14/11/2026 ("quando eu cadastro um condomínio, o valor que ele vai me pagar, para ter um
controle como se fosse uma assinatura, e aí eu poderia solicitar a nota"). Não existe no inventário APControle; é página
própria da Connect. Não é cobrança de SaaS (ADR-002): é o contrato da Connect com os condomínios que ela administra.
Rota: `/erp/condominios/honorarios` (grupo Condomínios). Decisão: ADR 0402.
API: `GET /api/v1/management-fees`, `POST /api/v1/condominiums/{id}/management-fee`, `GET|POST /api/v1/condominiums/{id}/nfse-requests`,
`POST /api/v1/nfse-requests/{id}/cancel`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Lista os condomínios do escopo com valor mensal, situação do contrato e nota da competência | CONFIRMADO |
| Total mensal e quantidade dos contratos ativos | CONFIRMADO |
| Um contrato por condomínio: valor, início, fim opcional, dia de vencimento (1 a 28), descrição do serviço, situação, observações | CONFIRMADO |
| Chave `nfse.enabled` (Configurações › Financeiro), desligada por padrão; desligada, nenhum pedido é aceito e o botão some | CONFIRMADO (pedido do proprietário, 14/11/2026) |
| Pedido de nota só com contrato ativo e competência dentro do contrato; um pedido aberto por competência | CONFIRMADO |
| Cancelar pedido não emitido, com motivo; libera a competência | CONFIRMADO |
| Consultar exige `erp.management_fees.view`; gravar exige `erp.management_fees.manage` (pedir e cancelar pela tela passaram para Minha empresa; a API continua com `erp.management_fees.manage`) | CONFIRMADO |
| Auditoria em toda gravação, sem dados pessoais | CONFIRMADO |
| Envio da nota à NFS-e Nacional com o certificado A1 da Connect (ADR 0808). Desde a ERP 1.11.1 (ADR 0811) pedir, emitir, conferir, baixar e cancelar ficam em Minha empresa (CN-028 a CN-031); aqui a nota e o histórico são só leitura, com atalho para o Administrador global | CONFIRMADO (pedido do proprietário, 10/12/2026) |
| Emissão automática todo mês, a partir do dia escolhido, para cada contrato ativo (cron diário `tools/nfse-administradora.php`) | CONFIRMADO |
| Dados fiscais e certificado da Connect saíram desta tela para Minha empresa › Dados fiscais (CN-031) e › Certificado digital (CN-030), ADR 0811 | CONFIRMADO (pedido do proprietário, 10/12/2026) |
| Emissor Nacional obrigatório para ME/EPP do Simples desde 1º/11/2026 (Resolução CGSN 191/2026); Conselheiro Lafaiete aderiu | CONFIRMADO (fonte oficial) |
| cTribNac 17.12.01, ISS do município do prestador, campos do Simples no leiaute | INFERIDO (confirmar na produção restrita e com o contador) |

## PENDENTE

- Dados da Connect (precisa-djalma): regime tributário, inscrição municipal, CNPJ em Studio › Configurações, e-CNPJ A1, alíquotas e códigos do IBS/CBS.
- Cancelamento de nota autorizada (evento e101101) e DANFSe em PDF: por enquanto no Emissor Nacional.
- Lançar os honorários emitidos como receita em Minha empresa.

## Estados

- Sem banco: "Honorários indisponíveis".
- Sem condomínios no escopo: estado vazio.
- Condomínio fora do escopo em `?editar=`: aviso de erro, lista continua. O parâmetro não pode ser `?condominio=`, que é o filtro da barra superior (ADR 0030) e some da URL antes da tela abrir.
