# CN-031 — Minha empresa › Dados fiscais

Origem: pedido do proprietário em 10/12/2026 ("tira esses dados da Connect [...] coloca dentro da minha empresa, cria uma página nova escrito nota fiscal e [...] mais uma página certificado digital. E separa também [...] as páginas ficam muito grandes [...] colocar uma paginação [...] pode criar até mais uma página para geração de notas"). Decisão: ADR 0811 (sobre a ADR 0808). Grupo Minha empresa, seção Nota fiscal da Connect. Serviço: `Source\Services\Erp\Nfse\CompanyNfse`; controlador: `CompanyNfseScreens`.
Rota: `/erp/minha-empresa/dados-fiscais`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Inscrição municipal, regime tributário, alíquotas do Simples e do ISS, código IBGE (3118304), cTribNac (171201), NBS, série da DPS, cIndOp/CST/cClassTrib (os três ou nenhum) | CONFIRMADO |
| Emitir sozinha todo mês e dia de emitir (1 a 28), cron diário `tools/nfse-administradora.php` | CONFIRMADO |
| CNPJ e razão social vêm de Studio › Configurações | CONFIRMADO |
| Sem `manage`, campos desabilitados e sem botão de gravar | CONFIRMADO |
| cTribNac 17.12.01 e campos do Simples | INFERIDO (confirmar com o contador e na produção restrita) |
| Consultar exige `erp.company_finance.view`; agir exige `erp.company_finance.manage` (só o Administrador global, com acesso a todos os condomínios) | CONFIRMADO |
| CSRF e PRG em todo POST; auditoria pelo `CompanyNfse`/`ManagementFees` | CONFIRMADO |

## PENDENTE

- Regime, inscrição municipal e códigos do contador (precisa-djalma, issue #947).

## Estados

- Sem banco: "Dados indisponíveis".
