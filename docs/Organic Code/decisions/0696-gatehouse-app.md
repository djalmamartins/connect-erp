# 0696 — App Portaria: tablet da portaria ativado por código e porteiro com PIN, gravando nas telas da Portaria

- Status: Aceito
- Data: 28/11/2026
- Pedido: Djalma, 28/11/2026 13:17 (Brasília): "preciso de um aplicativo portaria também [...] com as funções da
  portaria, aí cria um logo, vê uma cor que ficaria legal [...] para poder ficar na portaria dos prédios". Prévias em
  `/mnt/project-files/app-portaria/` (ícone A escudo vinho e B cancela âmbar, telas do celular e do tablet, PLANO.md).
  Às 13:34 escolheu o **ícone A** e mandou desenvolver; a entrada recomendada (tablet ativado no ERP + PIN do porteiro)
  foi seguida.

## Decisão

1. **App novo `apps/portaria`** (Expo 58, a mesma base de `apps/leituras` e `apps/sac`), para celular e **tablet**
   (com tablet deitado: menu à esquerda). Abas Início, Visitas, Encomendas e Turno. Ícone A: vinho `#9a2645→#5c1326`,
   floral Connect branco transparente e escudo dourado com a marca Connect; cor de botões e topo vinho `#7a1d36`.
2. **O porteiro não é usuário do ERP.** O aparelho é ativado na tela nova **CN-014 App da portaria** (Portaria ›
   App da portaria) por um código de 8 caracteres que vale 24 horas e aparece uma vez. O código vira o token do
   aparelho (`gdv_` + 64 hex). Cada porteiro tem nome curto e **PIN de 4 números** (hash), por condomínio. O PIN abre
   o turno (`gsh_` + 64 hex, até 14 horas, um turno aberto por aparelho). PIN fácil é recusado; 5 erros travam o
   porteiro 15 minutos. Desligar o aparelho ou desativar o porteiro encerra o turno na hora. Só o sha256 dos tokens
   fica no banco. Motivo: o porteiro costuma ser de empresa terceirizada e trocar muito; conta no ERP daria acesso a
   mais do que a portaria precisa (minimização, ADR-002).
3. **API `/api/v1/gatehouse-app/*`** com middleware próprio (`GatehouseApiAuthenticated`): só esses tokens, sem sessão,
   cookie ou CSRF; nenhuma outra rota aceita esses tokens. Tudo no condomínio do aparelho; o resto é 404. Limite por
   IP na ativação, no PIN e em token errado (429).
4. **Grava nas mesmas tabelas das telas da Portaria** (sem tabela paralela): entrada e saída em `erp_access_logs`
   (visita prevista vira realizada), encomenda e retirada em `erp_deliveries` (aparece no app do morador), achados e
   perdidos em `erp_lost_found`, ocorrência em `erp_occurrences` com o chamado OCO aberto na mesma transação
   (ADR 0305/0637), com a **origem nova "portaria"** (rótulo "App Portaria") e o porteiro como quem pediu, sem conta.
   `gatehouse_staff_id` em acessos e entregas e a auditoria com o nome do porteiro dizem quem fez. Novo: o **livro da
   portaria** (`erp_gatehouse_logbook`), anotações do turno; o app mostra os últimos 3 dias.
5. **LGPD** (registro de operações, linha 4): do visitante, só nome, unidade e horário; documento e placa opcionais
   (o condomínio decide); sem foto; documento volta mascarado; o telefone do morador não vai ao app. Prazo de guarda:
   entradas e saídas com mais de **1 ano** ficam sem nome, documento, placa e observação; livro da portaria com mais
   de 1 ano é apagado; turnos com mais de 90 dias saem (`tools/gatehouse-retention.php`, no cron diário).
6. Migration `20261128_1700_gatehouse_app` (com `.down`): 4 tabelas, 2 colunas, a origem "portaria" e as permissões
   `erp.gatehouse_app.view`/`.manage` para Administrador global, Gerente e Operador.

## Fora desta etapa (PENDENTE)

- Aviso por push no celular do morador quando chega encomenda ou visita, e "pedir liberação no app do morador"
  (precisa de aviso sem chamado no app do morador; hoje os avisos são só de chamado, ADR 0641).
- Código de retirada da encomenda gerado no app do morador.
- Leitura automática da etiqueta da encomenda pela câmera (a prévia mostrava; nesta etapa a unidade e o destinatário
  são escolhidos à mão).
- Fila sem internet no app (como no Meu Dia e no Leituras).

## Consequências

- Mais uma porta de entrada na API, isolada por middleware e por condomínio; tokens revogáveis pela equipe.
- Testes: `tests/legacy/Unit/GatehouseAppTest.php`, `tests/legacy/Integration/GatehouseAppIntegrationTest.php`,
  `tests/erp/render-smoke.php` (CN-014) e `apps/portaria/__tests__`.
