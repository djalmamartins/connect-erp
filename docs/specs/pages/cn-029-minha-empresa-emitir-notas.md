# CN-029 — Minha empresa › Emitir notas do mês

Origem: pedido do proprietário em 10/12/2026 ("tira esses dados da Connect [...] coloca dentro da minha empresa, cria uma página nova escrito nota fiscal e [...] mais uma página certificado digital. E separa também [...] as páginas ficam muito grandes [...] colocar uma paginação [...] pode criar até mais uma página para geração de notas"). Decisão: ADR 0811 (sobre a ADR 0808). Grupo Minha empresa, seção Nota fiscal da Connect. Serviço: `Source\Services\Erp\Nfse\CompanyNfse`; controlador: `CompanyNfseScreens`.
Rota: `/erp/minha-empresa/emitir-notas[/p/{n}]?competencia=AAAA-MM`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Mostra contratos ativos no mês, notas emitidas, na fila e condomínios sem pedido (50 por página, `/p/N`) | CONFIRMADO |
| 1. Pedir as que faltam: cria o pedido de cada contrato ativo sem pedido aberto no mês (origem manual), sem repetir | CONFIRMADO |
| 2. Enviar as notas da fila: envia até 50 pedidos em aberto do mês e mostra emitidas, com dado faltando, recusadas e sem resposta | CONFIRMADO |
| Emitir por linha: pede e envia a nota de um condomínio | CONFIRMADO |
| Condomínio sem CNPJ aparece marcado | CONFIRMADO |
| Com as notas desligadas (`nfse.enabled`), os botões somem e o servidor recusa | CONFIRMADO |
| Consultar exige `erp.company_finance.view`; agir exige `erp.company_finance.manage` (só o Administrador global, com acesso a todos os condomínios) | CONFIRMADO |
| CSRF e PRG em todo POST; auditoria pelo `CompanyNfse`/`ManagementFees` | CONFIRMADO |

## PENDENTE

- Nada além da ADR 0808.

## Estados

- Sem banco: indisponível. Mês completo: "Todos os contratos do mês já têm pedido".
