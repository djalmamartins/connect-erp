---
codigo:
titulo: Fazer as leituras do mês pelo celular
resumo: Passo a passo da leitura de cada relógio no app Connect Leituras: o Início com o anel do que já foi lido, a foto do relógio no quadro, a conferência do número e do consumo, o aviso quando o consumo foge da média e o aviso do dia 28.
categoria: app-leituras
rota:
menu: App de leituras > Leituras
icone: speedometer-outline
situacao: guia
relacionados: entrar-no-app-de-leituras, relogios-do-predio-no-app, enviar-as-leituras-guardadas, app-leituras
palavras: leitura, hidrômetro, relógio, gás, água, energia, foto, câmera, consumo, média, vazamento, pular, sem acesso, dia 28, aviso, notificação, continuar leitura
rascunho: nao
---

```tela app-leituras-inicio
app: leituras
rota: /
legenda: Início do Connect Leituras
1: text=Residencial Serra do Curral >> nth=0 | O prédio onde você está
2: text=relógios lidos | Quanto já foi lido no prédio, com Água e Gás ao lado
3: text=/ar leitura$/ | Abre a lista das unidades
4: text=Próximo prédio | O prédio mais perto que ainda tem leitura
```

## Passo a passo

1. No Início, confira o prédio e o anel com o que já foi lido no mês. Toque em {{Continuar leitura}} (no começo do mês, {{Começar leitura}}).
2. Na lista, escolha a unidade. Em **Os dois**, aparece embaixo um cartão para **Água** e outro para **Gás**, com o lugar do relógio e a leitura anterior: toque em {{Ler}}. Use a seta ao lado da busca para descer do alto, ou busque pelo número da unidade. Não há ordem obrigatória.
3. Ponha o relógio dentro dos **cantos verdes** (fora deles a tela escurece), com os números na faixa tracejada, e segure parado. O app lê os números sozinho e abre a conferência preenchida. Se demorar, tire a foto pelo botão.
4. Confira o número. A foto fica no alto (toque para ampliar ou em **Tirar outra**), e embaixo vêm a leitura **Anterior** e o **Consumo do mês**. Se o app leu errado, toque nos números e corrija. Na água e no gás, digite só os números: a vírgula entra sozinha antes dos 3 últimos.
5. Toque em {{Confirmar e voltar à lista}}. A leitura vai para o ERP com a foto e o app volta para a lista. Os botões **Água** e **Gás** no alto trocam de relógio na mesma unidade.

```tela app-leituras-conferir
app: leituras
rota: /leitura/502
legenda: Conferir a leitura
1: text=Número do relógio | O número lido na foto, para corrigir
2: text=Consumo do mês | Leitura de agora menos a anterior
3: text=Pode ser vazamento | Aviso quando o consumo foge da média
4: text="Confirmar e voltar à lista" | Grava e volta para a lista
```

## Quando o consumo foge do normal

O app compara o consumo com a **média dos últimos meses**, com a mesma regra da Conferência das leituras do ERP:

- mais que o **dobro** da média: pode ser vazamento ou número errado;
- menos que a **metade** da média, ou **zero**: confira se a unidade está vazia;
- menor que a leitura anterior: o número está errado. O app não deixa confirmar.

Se o número está certo, confirme assim mesmo e toque em **Adicionar observação** ("relógio embaçado", "vazamento aparente"). A equipe confere no ERP.

## Sem câmera ou sem acesso ao relógio

Na câmera, toque em {{Digitar}} para digitar o número. Se não deu para ler (relógio trancado, quebrado), toque em {{Sem acesso}} e escolha o motivo. O relógio fica marcado como pulado neste celular, para fazer depois.

```tela app-leituras-sem-camera
app: leituras
rota: /leitura/505
legenda: Sem a câmera, digite o número
1: text="Digitar à mão" | Abre a conferência para digitar
```

## Aviso do dia da leitura

Todo mês, no **dia 28 às 8h**, quem tem o Connect Leituras no celular recebe o aviso **"Hoje é dia de leitura"**. Se o dia 28 cair no **sábado ou no domingo**, o aviso vem antes, na **sexta-feira**. O aviso sai uma vez por mês para cada pessoa. Para receber, permita as notificações quando o app pedir, logo depois de entrar.

## O app não achou o prédio

- O app abre sozinho o prédio quando você está **dentro do ponto** guardado para ele. Longe do prédio, ou se o prédio ainda não tem ponto, toque em {{Escolher}} no Início e busque pelo nome ou endereço. Ao chegar no prédio, use {{Estou aqui: guardar a localização}} para o app achar sozinho da próxima vez.
- A lista mostra **todos os prédios do seu acesso**. Os que ainda não têm relógio cadastrado vêm no fim, com "sem relógio cadastrado". Cadastre os relógios no ERP, em **Operacional › Relógios**, e puxe a tela para atualizar.
- Se o prédio não aparece de jeito nenhum, ele não está liberado para o seu usuário: peça à administração para dar acesso ao condomínio.
