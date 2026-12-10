# Connect ERP 1.11.1

10/12/2026 (ADR 0811). Sobre a 1.11.0 de produção (`docs/releases/ERP-1.11.0.md`).

## O que muda

- **Minha empresa › Nota fiscal**: todas as notas da Connect para os condomínios (honorários), 50 por página, com
  filtros por mês, situação e condomínio ou número; XML, Conferir, Emitir de novo e Cancelar pedido.
- **Minha empresa › Emitir notas do mês**: pede as notas que faltam e envia a fila de uma vez, ou uma por uma.
- **Minha empresa › Certificado digital**: o e-CNPJ A1 da Connect.
- **Minha empresa › Dados fiscais**: inscrição municipal, regime, alíquotas, códigos e a emissão sozinha todo mês.
- **Condomínios › Honorários** fica só com o contrato e mostra a situação da nota, com atalho para Minha empresa.

Tudo só para o Administrador global. Migration nova: `20261210_0200_versions_erp_1_11_1` (Studio › Versões).
