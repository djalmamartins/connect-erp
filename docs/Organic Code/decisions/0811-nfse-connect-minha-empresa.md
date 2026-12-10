# 0811 — Nota fiscal da Connect em Minha empresa, em quatro páginas (ERP 1.11.1)

- Status: Aceito
- Data: 10/12/2026
- ERP: 1.11.1 (sobre a 1.11.0 de produção, ADR 0810)
- Relacionadas: 0808 (nota fiscal da Connect pela NFS-e Nacional), 0703 (Minha empresa), 0402 (honorários)

## Contexto

Na ERP 1.11.0 a nota fiscal da Connect para os condomínios ficava toda em Condomínios › Honorários: botões de pedir e
emitir na lista, histórico no contrato e, no fim da tela, o quadro "Nota fiscal da Connect" com os dados fiscais e o
certificado A1. Em 10/12 o Djalma pediu: "tira esses dados da Connect [...] coloca dentro da minha empresa, cria uma
página nova escrito nota fiscal e dentro de minha empresa acrescenta mais uma página certificado digital. E separa
também [...] as páginas ficam muito grandes. Ainda mais quando tiver que a gente cadastrar todos os clientes [...]
colocar uma paginação [...] pode criar até mais uma página para geração de notas", e autorizou a versão 1.11.1.

## Decisão

1. Quatro páginas novas no grupo Minha empresa, seção "Nota fiscal da Connect", só para quem tem
   `erp.company_finance.view` (consultar) e `erp.company_finance.manage` (agir), ou seja, o Administrador global:
   - CN-028 **Nota fiscal** (`/minha-empresa/notas-fiscais[/p/{n}]`): todas as notas, 50 por página, com competência,
     situação e busca por condomínio ou número; XML, Conferir, Emitir/Tentar de novo e Cancelar pedido.
   - CN-029 **Emitir notas do mês** (`/minha-empresa/emitir-notas[/p/{n}]`): contratos ativos, emitidas, fila e quem
     ainda não tem nota; "1. Pedir as que faltam", "2. Enviar as notas da fila" (até 50 por vez) e Emitir por linha.
   - CN-030 **Certificado digital** (`/minha-empresa/certificado-digital`): o A1 da Connect.
   - CN-031 **Dados fiscais** (`/minha-empresa/dados-fiscais`): inscrição, regime, alíquotas, códigos, série e
     "Emitir sozinha todo mês".
2. Condomínios › Honorários fica só com o contrato: a nota da competência e o histórico aparecem para leitura, com
   atalho para Minha empresa › Nota fiscal (só para o Administrador global). Saíram dessa tela as rotas
   `/condominios/honorarios/{id}/nota`, `/pedidos/{id}/emitir|cancelar|dps|xml` e `/connect/*`.
3. `CompanyNfse` ganha `notes()` (lista paginada com totais), `month()` (situação do mês), `requestMonthBy()` e
   `issueMonth()` (pedir e enviar o mês pela tela, com a mesma trava de um pedido aberto por contrato e mês) e
   `requestOne()`. As regras de emissão, o cron e a API (`/api/v1/nfse-requests/{id}/issue`) não mudam.
4. `VERSION_ERP` 1.11.1 e a linha da ERP 1.11.1 em Studio › Versões (migration `20261210_0200`).

## Consequências

- O Gerente com `erp.management_fees.manage` não pede mais nota pela tela; pela API continua igual.
- Telas menores, cada uma com uma tarefa; a lista aguenta todos os condomínios com paginação.
- Central de Ajuda: 4 artigos novos em Minha empresa e o de Honorários reescrito. Prints gerados no Mac
  (`tools/help/prints.sh`).
