# ADR 0812 — Studio › Versões certo na instalação do zero (ERP 1.11.2)

- Status: Aceito
- Data: 10/12/2026
- Relacionados: ADR 0396 (instalação limpa), ADR 0729 (histórico de versões), ADR 0810 (1.11.0)

## Contexto

Na conferência antes de subir a produção com o banco do zero (pedido do Djalma, 10/12), `composer db:install` num
MariaDB vazio deixou ERP e App como "ALFA" em Studio › Versões. O catálogo antigo
`20260815_movesos_version_settings.sql` grava "Fundação Web/App/Studio/ERP" com `created_by = 1` e
`published_at = NOW()`. As migrations de versão tratam linha com `created_by` como escrita à mão e mais nova, e não
trocavam a atual. O canto do ERP mostrava o número certo (`erp_version()` ignora "ALFA"), mas o Studio não.

## Decisão

- Migration `20261210_1840_versions_clean_install_current` (com down): apaga as quatro linhas "Fundação" do catálogo
  antigo (pelo nome e pelo texto exato) e deixa como atual a versão mais recente de site, app, Studio e ERP.
- `VERSION_ERP = "1.11.2"`, com a linha da 1.11.2 em Studio › Versões.

## Consequências

- Conferido num banco vazio: só a conta do administrador (id 1), nenhum condomínio, nenhuma versão "ALFA", ERP 1.11.2
  atual. No lab, as linhas "Fundação" de 15/08 também saem; a atual passa a ser a mais recente de cada produto.
