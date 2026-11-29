# 0711 — Ícone real de cada sistema no alternador "Ambientes Connect"

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0627 (alternador de ambientes único), 0034 (lista e links dos ambientes),
  favicons por sistema (PR #524), 0692 (ícones dos apps SAC e Morador).

## Contexto

O painel **Ambientes Connect** (ERP, Studio e SAC/Help Desk) mostrava ícones de traço genéricos: prédios para o
ERP, quadradinhos para o Studio, fone para o SAC, casa para Moradores, balão para o Talk e globo para o site. O
Djalma pediu que cada item mostre o ícone de verdade do sistema: o favicon do ERP, do Studio e do site e o ícone
do app do SAC, do morador e do Talk.

## Decisão

- Os ícones ficam em `container/shared/assets/envswitch/icons/`, ao lado do CSS e do JS do alternador:
  - `erp.svg` = favicon do ERP (`container/erp/connect/v1/assets/images/favicon.svg`);
  - `studio.svg` = favicon do Studio (`favicon-studio.svg`);
  - `site.svg` = favicon do site (`container/web/default/v1/assets/images/favicon.svg`);
  - `helpdesk.png` = ícone do app Connect SAC (`apps/sac/assets/icon.png`), 96×96;
  - `residents.png` = ícone do app do morador (`apps/morador/assets/icon.png`), 96×96;
  - `talk.png` = ícone final do Connect Talk (opção B de 28/11), 96×96.
- `EnvironmentSwitcher::render()` passa `url(ICON_DIR)` e cada item vira `<img alt="">` de 30×30 com canto
  arredondado e `?v=` pela data do arquivo. O nome do sistema continua escrito ao lado, por isso o `alt` é vazio.
- Os favicons copiados são conferidos byte a byte pelo `EnvironmentSwitcherTest`: se um favicon mudar, o teste
  avisa para atualizar a cópia do alternador.

## Consequências

- O item atual continua destacado pelo fundo claro e pelo texto na cor do sistema; o ícone mantém as cores dele.
- Moradores e Site têm ícones parecidos (pino dourado no branco); o site tem a borda clara. Os nomes ao lado
  distinguem os dois.
- Se um app ganhar ícone novo, basta regravar o arquivo na pasta `icons/`.
