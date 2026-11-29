# 0730 — Relatório Uso dos aplicativos: quem entrou, quem nunca entrou e por onde

- Status: Aceito
- Data: 29/11/2026
- Origem: pedido do Djalma em 29/11/2026, logo depois de congelar o escopo da versão de produção, como exceção dele:
  "um relatório de quem está usando o app, dividindo por Android e iPhone... quem logou, quem não logou", geral para
  todos os apps e o sistema web, e "quem está navegando" mostrando iPhone, Android, app ou web.

## Contexto

Os apps de celular já mandam no login o nome do aparelho com o `Platform.OS` do React Native ("App Connect Morador
(ios)", "App Connect SAC (android)", "App Meu Dia (ios)", "Connect Ponto (iPhone)"), guardado em
`erp_resident_app_tokens.device_name` e `erp_time_clock_devices.device_name`, com o último uso tocado a cada 5 minutos.
Pelo navegador (ERP da equipe e `/app` do morador) nada era guardado; a tabela `app_session` que o Studio lê não é
gravada por ninguém.

## Decisão

1. Tela **Relatórios › Gerais › Uso dos aplicativos** (CN-019, `/relatorios/uso-dos-aplicativos`), pelo `Panel`
   (`AppUsageScreens`, template `pages/reports/app-usage`), e a API `GET /api/v1/reports/app-usage`, as duas pelo
   serviço `Source\Services\Erp\AppUsage`. Imprimir pela base única (`?imprimir=1`, ADR 0635).
2. Nada muda nos apps: o aparelho sai do nome que já vem no login (`AppUsage::fromDeviceName`). Os tokens antigos
   entram no relatório desde já.
3. Migration `20261129_2345_web_usage`: `erp_web_usage` (pessoa, canal `erp`/`resident`, tipo de aparelho
   `android`/`ios`/`desktop`, primeira e última vez). `AppUsage::touchWeb` grava no máximo a cada 10 minutos por sessão,
   em `Panel::layoutData` (ERP) e em `AppScreens::render` (app do morador na web), e nunca derruba a página (sem a
   tabela, não faz nada).
4. Situação de cada pessoa: Ativo (acesso nos últimos 30 dias), Sem acesso há mais de 30 dias, Nunca entrou (tem conta
   e nenhum acesso) e Sem conta (convite não aceito).
5. Permissões: `erp.residents.view` para a tela e a API, só nos condomínios do escopo; a lista da equipe, os apps da
   equipe (SAC, Meu Dia, Leituras) e o Ponto da equipe pedem também `erp.users.view`. Equipe = papel com `erp.access`
   (ou developer), menos a imobiliária.
6. Studio › Relatórios de acesso › Visitantes online: cada visitante do site mostra iPhone, Android ou computador (do
   navegador já gravado em `report_online.agent`), e entram as pessoas nos apps e no sistema nos últimos 15 minutos
   (`AppUsage::online`).

## LGPD

Só nome, unidade, datas e tipo de aparelho. Sem IP, localização, navegador completo ou páginas visitadas. As linhas de
`erp_web_usage` caem junto com a conta (`ON DELETE CASCADE`). Os prints da Central de Ajuda usam dados fictícios de
Belo Horizonte (demo-seed).

## Consequências

- O acesso pelo navegador só existe a partir de 29/11/2026; o relatório avisa.
- A Portaria é um aparelho do prédio, não uma pessoa: conta só como aparelho, sem plataforma (o app não manda).
- Reverter: `20261129_2345_web_usage.down.sql` apaga a tabela; a tela continua com os apps.
