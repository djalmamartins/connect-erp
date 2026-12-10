# CN-030 — Minha empresa › Certificado digital

Origem: pedido do proprietário em 10/12/2026 ("tira esses dados da Connect [...] coloca dentro da minha empresa, cria uma página nova escrito nota fiscal e [...] mais uma página certificado digital. E separa também [...] as páginas ficam muito grandes [...] colocar uma paginação [...] pode criar até mais uma página para geração de notas"). Decisão: ADR 0811 (sobre a ADR 0808). Grupo Minha empresa, seção Nota fiscal da Connect. Serviço: `Source\Services\Erp\Nfse\CompanyNfse`; controlador: `CompanyNfseScreens`.
Rota: `/erp/minha-empresa/certificado-digital`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Mostra titular, CNPJ, emissor e validade; amarelo com 30 dias ou menos, vermelho vencido | CONFIRMADO |
| Enviar/trocar o A1 (.pfx/.p12 + senha); o CNPJ precisa ser o da Connect (Studio › Configurações) | CONFIRMADO |
| Certificado e senha cifrados pelo BankVault; nunca voltam para a tela nem são baixados | CONFIRMADO |
| Remover com confirmação; as notas param até enviar outro | CONFIRMADO |
| Consultar exige `erp.company_finance.view`; agir exige `erp.company_finance.manage` (só o Administrador global, com acesso a todos os condomínios) | CONFIRMADO |
| CSRF e PRG em todo POST; auditoria pelo `CompanyNfse`/`ManagementFees` | CONFIRMADO |

## PENDENTE

- e-CNPJ A1 da Connect (precisa-djalma, issue #947).

## Estados

- Sem banco: indisponível. Sem certificado: orientação para enviar.
