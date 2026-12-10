# Connect ERP 1.11.4

10/12/2026 (ADR 0815). Correção no primeiro dia da produção.

- A conferência do `update.sh` não depende mais de comandos que a hospedagem bloqueia; a atualização deixa de voltar
  sozinha para a versão anterior.
- A instalação do zero avisa os comandos que faltam quando a hospedagem não deixa um comando chamar outro.

Migration nova: `20261210_2140_versions_erp_1_11_4` (com down).
