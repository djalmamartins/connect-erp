# CN-014 — App da portaria

- Rota: `/erp/operacional/app-da-portaria` (controller `GatehouseAppScreens`, template `pages/operational/gatehouse-app`)
- Situação: CONFIRMADA (pedido do proprietário, 28/11/2026; ADR 0696)
- Permissões: `erp.access` + `erp.gatehouse_app.view` para ver; `erp.gatehouse_app.manage` para criar e desligar
  aparelhos e cadastrar porteiros. Papéis: Administrador global, Gerente e Operador.

## Conteúdo

- Vale para o condomínio da barra superior. Sem condomínio escolhido, a tela pede para escolher.
- Indicadores: aparelhos ativos, porteiros ativos, PIN travado.
- Aparelhos: nome, portaria (opcional), situação (esperando o código, código vencido, ativo, desligado), último uso.
  "Criar aparelho e gerar código" mostra o código de 8 caracteres uma vez; vale 24 horas. "Desligar" derruba o token
  e o turno aberto na hora.
- Porteiros: nome curto, situação, último turno; cadastrar com PIN de 4 números, trocar PIN (destrava), ativar e
  desativar. O PIN nunca volta para a tela.

## Regras

- Porteiro não é usuário do ERP: sem e-mail, papel ou acesso a outra tela.
- PIN fácil (1111, 1234, 9876) é recusado. 5 erros travam aquele porteiro por 15 minutos.
- O app (apps/portaria) usa só as rotas `/api/v1/gatehouse-app/*`, sempre no condomínio do aparelho.
- O que o porteiro grava cai nas telas da Portaria: Registro de acessos, Previsão de visita (vira realizada),
  Entregas, Achados e perdidos e Ocorrências (chamado OCO, origem "App Portaria").
- LGPD: do visitante, nome, unidade e horário; documento e placa só quando o condomínio exige; sem foto. Entradas e
  saídas ficam sem nome, documento e placa depois de 1 ano; o livro da portaria é apagado (tools/gatehouse-retention.php).

## Testes

- `tests/legacy/Unit/GatehouseAppTest.php`, `tests/legacy/Integration/GatehouseAppIntegrationTest.php`,
  `tests/erp/render-smoke.php` (CN-014), `apps/portaria/__tests__`.
