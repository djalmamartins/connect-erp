# ADR 0815 — Scripts sem exec/passthru/shell_exec na hospedagem (ERP 1.11.4)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0396 (instalação limpa), ADR 0361 (update.sh), ADR 0354 (deploy-check)

## Contexto

A Hostinger (PHP 8.2 do CloudLinux) desliga `passthru`, `exec` e `shell_exec` (conferido em 10/12: `passthru=nao`).
Em PHP 8 a função desligada não existe e a chamada é erro fatal (código 255, sem mensagem com `display_errors` off):
`composer db:install` parou depois da configuração, e o `deploy-check` parava antes do resultado, então o
`update.sh` voltava sempre para o commit anterior ("o deploy-check acusou erro").

## Decisão

- `deploy-check`: sem `exec`, conta as migrations pendentes no próprio processo (`Source\Support\MigrationFiles`).
- `db:install`: sem `passthru`, mostra os comandos que faltam (`database-migrate.php apply`, `help.php sync`).
- `housekeeping.php`, `bank-credentials.php` e `PdfAnnexPages` conferem `function_exists` antes (`NfseCertificates` já
  conferia).
- `VERSION_ERP = "1.11.4"`, migration `20261210_2140`.
