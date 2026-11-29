# 0717 — Passeio de ponta a ponta por papel e o que ele encontrou

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0141 (Central de Ajuda e prints), 0681–0685 (papéis simplificados e menu filtrado), 0111
  (painel operacional), 0684 (imobiliária), 0660 (apps da equipe), 0601 (cinco e-mails do morador), 0610
  (Moves Editor), PR #823 (parâmetros gravados sem efeito e banners fora do app).

## Contexto

Os testes anteriores conferiam a renderização das telas, não o funcionamento: havia telas que ainda mostravam o
modelo com dados inventados, parâmetros que eram gravados e nenhum módulo lia e banners que não chegavam ao app. O
Djalma pediu um teste com todas as páginas e com cada tipo de usuário, conferindo que as ações funcionam.

## Decisão

### Ferramenta

- `tools/e2e/seed.php` monta o banco `connect_e2e_test` (recusa nome que não termine em `_test`) a partir da base
  fictícia da Central de Ajuda, devolve os papéis da equipe e cria uma conta por papel em `@connect.demo`:
  Administrador global (todos os condomínios), Gerente, Financeiro, Operador e Atendente (condomínios 1 e 2),
  Imobiliária (condomínio 1, três unidades) e Morador. O condomínio 3 (Contagem) fica fora das contas da equipe
  para conferir o isolamento. Exemplos de Minas Gerais.
- `tools/e2e/passeio.mjs` (Playwright) entra com cada papel no ERP, Studio, Help Desk, app web do morador, API e
  site, abre todas as páginas alcançáveis e confere: código HTTP, erro do PHP, erro de JavaScript, chamada que
  falhou, tela de demonstração, item do menu ou link que dá 403, condomínio não ligado visível e entrada direta
  pela URL. Com `E2E_ACOES` (padrão: Administrador global e Morador) também envia os filtros, abre a impressão,
  clica nos botões (botão sem efeito = "só visual") e preenche e envia os formulários com uma marca única,
  conferindo que a marca volta (gravou de verdade). Na API, o morador abre um chamado, o SAC responde e o morador
  recebe a resposta. Pedidos para fora do servidor são bloqueados.
- `tools/e2e/passeio.sh` roda tudo no Mac pelo compose (banco, servidor PHP na porta 8091 e Playwright em
  container), como o `tools/help/prints.sh`. Relatório em `.local/e2e/<data>-<nome>/relatorio.md` e `.json`,
  com prints das falhas. Sai com código 1 quando há achado de gravidade alta.

### Correções feitas com o passeio

- **Studio e Help Desk:** o `jquery.mask.js` faltava no pacote do Studio (`$(...).mask is not a function` parava
  o JavaScript de todas as telas). "Minha conta" no Studio leva a `/user/{id}` só com `users.manage`; os demais
  vão à Segurança do ERP (antes, 403).
- **Parâmetros que eram gravados e não usados:** dia de vencimento padrão das faturas
  (`finance.default_due_day`), limites dos alertas por condomínio (atraso, renovação e saldo mínimo, AP-159),
  máximo de linhas dos relatórios (`params.report_max_rows`, totais e CSV continuam completos), nome do app
  (`app.display_name`) e aviso de mês fechado ao conselho (`closing.notify_board`, só no app, sem e-mail pela
  regra dos cinco e-mails). As chaves que ainda não têm efeito mostram o selo "Ainda sem efeito" em Parâmetros.
- **Banners** (Configurações › Banners) aparecem no início do app do morador, web e celular, só no período.
- **Telas sem função pronta** (AP-031 Pagamentos (Bancos) e AP-037 Remessas) não mostram mais o modelo com dados
  inventados (que trazia até condomínio não ligado): dizem que ainda não funcionam e levam ao que já funciona.
- **Imobiliária nos apps da equipe:** o papel `erp_partner` tem `erp.access` (consulta no ERP), mas não é
  equipe; `TeamAppSessions::isTeam()` recusa conta só de imobiliária (403 `not_team`).
- **Painel:** os cards e alertas operacionais seguem a permissão da tela para onde levam
  (`OperationalDashboard::CARD_PERMISSIONS`); o Financeiro via quantas ocorrências, entregas e reservas havia e o
  link dava 403. Atividades recentes sem permissão da tela aparecem sem link, e ação sem rótulo não aparece com o
  nome técnico (`ticket_follow`).
- **Menu:** telas que pedem uma segunda permissão (aviso de cobrança pede acordos; listas com moradores pedem
  moradores) só aparecem com as duas (`Panel::menuAllows`).
- **Vistoria:** o cabeçalho `Permissions-Policy` bloqueava a localização (`geolocation=()`), e o check-in da
  vistoria nunca recebia a posição. Agora `geolocation=(self)`.
- **Visões gerais dos módulos** (Cadastros, Operacional...) só mostram os cards das telas que o papel abre, com a
  regra do menu; a migalha da imobiliária não leva às visões gerais da equipe.
- **App do morador:** o service worker era registrado com escopo `/app` e o servidor só permite `/app/`; o
  navegador recusava em todas as telas e o modo sem internet nunca ligava. O escopo agora termina em `/`.
- **Studio › Logs:** o formulário tem um campo `action`, então `form.action` devolvia o campo e não o endereço; as
  caixas de seleção ficavam sem número e a ação em lote não marcava nada. Agora lê `getAttribute('action')`.
- **Moves Editor:** dentro de outro formulário, o navegador descartava o `<form>` dos diálogos (link, imagem,
  tamanho da imagem) e "Inserir link" dava erro e enviava o formulário de fora. O formulário do diálogo é criado
  pelo DOM.

## Consequências

- O passeio grava dados fictícios: só roda contra `connect_e2e_test`, nunca contra o `connect_legacy`.
- Papéis fora de `E2E_ACOES` só abrem as páginas e conferem o acesso; o que cada página faz é conferido com o
  Administrador global. Formulário com arquivo obrigatório fica como "salvar não testado".
- O passeio completo leva cerca de uma hora no Mac; `E2E_PAPEIS` e `E2E_SISTEMAS` encurtam.
- Ficam como lacunas: Pagamentos (Bancos) e Remessas dependem da homologação do Inter; chaves marcadas "Ainda sem
  efeito" (avisos do app e intervalo de cobrança, cobertos pela regra dos cinco e-mails; opções da prestação de
  contas).
