# Connect ERP 1.11.0

10/12/2026 (ADR 0810). Versão que vai para o servidor de produção, sobre a 1.10.1 (`docs/releases/ERP-1.10.1.md`) e a
1.10.0 (`docs/releases/ERP-1.10.0.md`), que não chegaram ao servidor.

## O que muda

- **Nota fiscal da Connect para cada condomínio** (Condomínios › Honorários, ADR 0808): NFS-e Nacional dos honorários
  com o certificado A1 da Connect, na hora (Emitir agora) ou sozinha no dia do mês; Tentar de novo, Conferir e XML.
  Dados da empresa e certificado só para o Admin global.
- **Chave Nota para moradores** (Condomínios › Nota fiscal): a nota do condomínio para proprietários e inquilinos agora
  pode ser desligada, e vem desligada.
- **Férias dos funcionários dos condomínios pela CLT** (SAC › Equipe, CN-027, ADR 0809): períodos aquisitivo e
  concessivo com vencimento, marcar em partes e com abono, aviso de férias para imprimir, pagamento 2 dias antes,
  alerta no Meu Dia do Financeiro 45 dias antes e os dias de férias no espelho do Ponto.
- **LAB do Mac mini** no SSD com o proxy central (ADR 0807); não muda nada no servidor.

## Migrations novas desde a 1.10.1

`20261209_2200_nfse_administradora`, `20261209_2230_employee_vacations` e `20261210_0040_versions_erp_1_11_0`, todas
com down. O `update.sh` roda as três; backup antes, como sempre.

## Antes da primeira nota da administradora

1. ERP › Minha empresa (Admin global): dados da Connect e certificado A1.
2. Conferir o ambiente da NFS-e Nacional (homologação antes da produção).
3. O cron do servidor (`tools/hosting/cron.sh`) já roda `tools/nfse-administradora.php` todo dia; só emite para o
   condomínio com "Emitir sozinha todo mês" ligado.
