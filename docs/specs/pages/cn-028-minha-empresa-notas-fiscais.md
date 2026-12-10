# CN-028 — Minha empresa › Nota fiscal

Origem: pedido do proprietário em 10/12/2026 ("tira esses dados da Connect [...] coloca dentro da minha empresa, cria uma página nova escrito nota fiscal e [...] mais uma página certificado digital. E separa também [...] as páginas ficam muito grandes [...] colocar uma paginação [...] pode criar até mais uma página para geração de notas"). Decisão: ADR 0811 (sobre a ADR 0808). Grupo Minha empresa, seção Nota fiscal da Connect. Serviço: `Source\Services\Erp\Nfse\CompanyNfse`; controlador: `CompanyNfseScreens`.
Rota: `/erp/minha-empresa/notas-fiscais[/p/{n}]`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Lista de todas as notas da Connect (honorários), 50 por página, competência mais nova primeiro, paginação `/p/N` com o filtro na URL | CONFIRMADO |
| Filtros: competência (AAAA-MM), situação (em andamento, emitidas, canceladas) e busca por condomínio ou número da nota | CONFIRMADO |
| Totais do filtro: emitidas, em andamento e valor | CONFIRMADO |
| Ações: XML da nota autorizada, Conferir (DPS sem assinatura), Emitir/Tentar de novo e Cancelar pedido não emitido com motivo | CONFIRMADO |
| Nota autorizada só se cancela no Emissor Nacional | CONFIRMADO |
| Consultar exige `erp.company_finance.view`; agir exige `erp.company_finance.manage` (só o Administrador global, com acesso a todos os condomínios) | CONFIRMADO |
| CSRF e PRG em todo POST; auditoria pelo `CompanyNfse`/`ManagementFees` | CONFIRMADO |

## PENDENTE

- Cancelamento de nota autorizada (evento e101101) e DANFSe em PDF.

## Estados

- Sem banco: "Notas indisponíveis". Filtro sem notas: estado vazio. Notas desligadas: aviso no alto.
