# CN-019 — Uso dos aplicativos

- Rota: `/erp/relatorios/uso-dos-aplicativos` (Panel + `AppUsageScreens`, template `pages/reports/app-usage`)
- API: `GET /api/v1/reports/app-usage?condominium_id=&situacao=&plataforma=` (`AppUsageReport`)
- Situação: CONFIRMADA (pedido do proprietário, 29/11/2026; ADR 0730)
- Permissões: `erp.access` + `erp.residents.view`; a equipe e os apps da equipe também `erp.users.view`.

## Conteúdo

- Cartões: moradores, já entraram (e ativos em 30 dias), nunca entraram, sem conta, iPhone, Android, navegador.
- Aparelhos por aplicativo: Morador, SAC, Meu Dia, Leituras, Ponto e Portaria, com iPhone, Android, outro, total e ativos.
- Usando agora (últimos 15 minutos), com por onde.
- Por condomínio (sem condomínio na barra e com mais de um no escopo).
- Moradores: condomínio, unidade, nome, vínculo, situação, primeiro e último acesso, por onde. Filtros: situação e por onde.
- Equipe da Connect: nome, papel, situação, último acesso, por onde.
- Imprimir pela base única (`?imprimir=1`).

## Regras

- Ativo = acesso nos últimos 30 dias; Nunca entrou = tem conta e nenhum acesso; Sem conta = convite não aceito.
- Aparelho dos apps pelo nome do login (`Platform.OS`); navegador por `erp_web_usage` (desde 29/11/2026).
- Só condomínios do escopo.
- LGPD: nome, unidade, datas e tipo de aparelho; sem IP, localização ou páginas.

## Testes

- `tests/legacy/Unit/AppUsageTest.php` (regras puras), `tests/legacy/Integration/AppUsageIntegrationTest.php`,
  `tests/erp/render-smoke.php` (CN-019).
