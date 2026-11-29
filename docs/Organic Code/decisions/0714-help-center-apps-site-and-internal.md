# 0714 — Central de Ajuda completa e aberta: apps de celular, site, SAC por dentro, Studio e Talk

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11 (13h18 e 13h27), thread "Completar a Central de Ajuda": criar a base de conhecimento de todos
  os apps (Morador, Portaria, Ponto, Leituras, Meu Dia e SAC), do site (proposta, chamado, protocolo) e do ERP, SAC por
  dentro, Studio e Talk, com passo a passo e prints. Primeiro pediu partes só para quem está logado; às 13h27 mudou:
  "é melhor deixar toda a base de conhecimento aberta [...] coloca todos os sistemas funcionando".
- Usa: ADR 0141 (Central de Ajuda e prints marcados), 0309 (Sobre esta tela), 0604 (cookies e aceite), 0637
  (protocolo SAC/OCO), 0659 a 0697 (apps). Número: 0708 a 0713 já estão em uso.

## Decisão

- **Tudo aberto.** A Central de Ajuda continua pública, sem login, para todas as áreas. Nenhum artigo mostra dado real:
  os prints vêm só de dados fictícios.
- **10 categorias novas** em `kb/categorias.json`: uma por app (`app-morador`, `app-portaria`, `app-ponto`,
  `app-leituras`, `app-meu-dia`, `app-sac`), `site-e-atendimento`, `sac-por-dentro`, `studio` e `talk`. Os artigos da
  equipe que já existiam (operacional, comunicação) continuam e ligam para os novos.
- **Prints dos apps sem servidor** (`tools/help/apps.mjs`, `tools/help/apps.sh`): cada app é exportado para a web pelo
  Expo, servido localmente e aberto no Chromium em tamanho de iPhone (390 × 844, tablet deitado na portaria). Toda chamada
  para `/api/v1` é respondida por `tools/help/apps/<app>.mjs`, com prédios e pessoas de Minas Gerais inventados. A hora é
  fixa (29/11/2026, 9h12). O `react-native-web` entra só para o export (`--no-save`). O artigo mostra esses prints numa
  moldura de celular (`kb-shot--phone`).
- **`shots.mjs` ganhou opções** para o site e as telas internas: `tamanho: celular`, `host: app`, `cookies: sim`,
  `altura: janela` e a variável `HELP_IONICONS_DIR`. O aviso de cookies fica fora dos prints, salvo `cookies: sim`.
- **Base de demonstração:** `demo-seed.php` cria um convite pendente fictício (para o print de "Ative sua conta") e as
  tabelas antigas que o Studio ainda usa (`report_access`, `report_online`, `app_session`), a partir de
  `database/base/schema.sql`. Sem elas, o Painel e Usuários do Studio davam erro 500 na base de demonstração.
- **Correção no site:** as telas "Verificar certidão ou documento" e "Ative sua conta" (convite) não tinham estilo: a
  marca aparecia do tamanho da tela e os rótulos dos campos sumiam, porque o script de ícones trocava o texto do rótulo
  (`span.icon-*`) por um ícone. Agora têm cartão branco sobre o verde da Connect (`pages.css`) e rótulos sem classe de
  ícone.
- **Talk:** as telas do Talk ficam no computador do escritório (ADR 0359) e não estão neste repositório. Os 4 artigos
  do Talk são guias sem print, escritos a partir das telas do Talk de 16/11 (ADR 0324) e do artigo
  `chamados-do-whatsapp`. INFERIDO: o Talk do escritório pode ter mudado depois; os prints dependem de rodar o Talk.

## Consequências

- 264 artigos na base (`php tools/help.php check`), 58 deles novos, com 81 prints novos (59 de apps).
- Tela nova de app precisa da rota da API no fixture do app, senão o print sai com "Não encontrado".
- O Mac regera os prints dos apps com `bash tools/help/apps.sh` e os do ERP/site com `bash tools/help/prints.sh`.
- Pendente: prints do Talk (rodar no escritório) e conferência dos textos do Talk pelo Djalma.
- 29/11 (16h10), Djalma: "coloque print em toda a base de conhecimento". Os 27 artigos que ainda não tinham print
  ganharam um (ERP, Studio, apps e o link público da prestação de contas). O `demo-seed.php` marca o mês passado do
  primeiro condomínio como fechado e cria o link da prestação com token fixo (`/prestacao/611092d7...`), só na base
  fictícia. Ficam sem print só os 4 artigos do Talk, que roda no computador do escritório.
