---
codigo: AP-159
titulo: Alertas do sistema
resumo: Alertas: alertar unidade em atraso há mais de (dias); alertar contrato e seguro que vencem em (dias); alertar conta bancária com saldo abaixo de.
categoria: configuracoes
rota: /configuracoes/alertas
menu: Configurações > Aplicativo e notificações > Alertas
icone: options-outline
situacao: funciona
palavras: alertas, configurações, dia da leitura, dia dos boletos, adiantamento, Meu Dia, AP-159
rascunho: nao
manual: sim
---

## Para que serve

Aqui ficam os parâmetros de **Alertas**. Cada um tem um padrão do sistema; a Connect pode mudar o padrão para todos os condomínios, e cada condomínio pode ter o seu valor quando o parâmetro permite. As mudanças passam pela API `POST /api/v1/settings` e ficam na auditoria.

## Onde fica

No menu lateral, abra [[Configurações > Aplicativo e notificações > Alertas]].

```tela alertas
rota: /configuracoes/alertas
condominio: residencial-jardim-das-acacias
legenda: Tela Alertas
1: menu | Alertas no menu lateral
2: main form[data-setting-form] | Um parâmetro, com a origem do valor
3: main form[data-setting-form] button[type=submit] | Botão {{Salvar}}
```

## Os parâmetros

- **Alertar unidade em atraso há mais de (dias)**: número inteiro, de 1 a 365. Padrão do sistema: 30. Cada condomínio pode ter o seu.
- **Alertar contrato e seguro que vencem em (dias)**: número inteiro, de 1 a 365. Padrão do sistema: 30. Cada condomínio pode ter o seu.
- **Alertar conta bancária com saldo abaixo de**: valor em reais. Padrão do sistema: R$ 0,00. Cada condomínio pode ter o seu.
- **Meu Dia: dia de fazer as leituras de água e gás**: de 1 a 28. Padrão do sistema: 28. Cada condomínio pode ter o seu.
- **Meu Dia: dia de começar a gerar os boletos do mês seguinte**: de 1 a 28. Padrão do sistema: 28. Cada condomínio pode ter o seu.
- **Meu Dia: dia do adiantamento dos funcionários (0 = sem adiantamento)**: de 0 a 28. Padrão do sistema: 0. Cada condomínio pode ter o seu.

## Onde o alerta aparece

Os três valores valem nos alertas do [[Dashboard]], cada condomínio com o seu:

- **Unidades em atraso há mais de N dias**: conta as unidades com conta vencida há mais dias que o limite. Só aparece para quem vê o financeiro.
- **Seguros e contratos a renovar**: entram os que vencem dentro do prazo escolhido.
- **Contas bancárias com saldo abaixo do mínimo**: com o padrão de R$ 0,00, alerta só a conta com saldo negativo. Só aparece para quem vê o financeiro.

Os três dias do **Meu Dia** marcam quando as rotinas automáticas aparecem no [[Meu Dia]] de cada papel: a leitura para o operacional, os boletos e o adiantamento para o financeiro. O prazo de **contrato e seguro** também vale para o aviso de renovação no Meu Dia do gerente.

## Como alterar

1. Para mudar o padrão da Connect, deixe "Todos os condomínios" na barra superior. Para mudar só um condomínio, escolha-o na barra.
2. Altere o valor do parâmetro e clique em {{Salvar}} ao lado dele.
3. O selo abaixo do campo mostra de onde vem o valor: **Padrão do sistema**, **Padrão da Connect** ou **Próprio do condomínio**.
4. Para desfazer, clique em {{Voltar ao padrão}}: o condomínio volta a seguir o padrão da Connect, e a Connect volta ao padrão do sistema.

>! O padrão da Connect só muda com acesso a todos os condomínios. Parâmetro que vale para todos não aparece para edição com um condomínio escolhido.

## Quem pode usar

Ver exige a permissão **erp.settings.view**; salvar, **erp.settings.manage**. O administrador libera o acesso no cadastro do usuário, em [[Studio > Usuários]].
