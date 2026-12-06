---
codigo:
titulo: Fazer as leituras do mês pelo celular
resumo: Passo a passo da leitura de cada relógio no app Connect Leituras: o Início com o que falta, a foto do relógio, a conferência do número e do consumo e o aviso quando o consumo foge da média.
categoria: app-leituras
rota:
menu: App de leituras > Leituras
icone: speedometer-outline
situacao: guia
relacionados: entrar-no-app-de-leituras, relogios-do-predio-no-app, enviar-as-leituras-guardadas, app-leituras
palavras: leitura, hidrômetro, relógio, gás, água, energia, foto, câmera, consumo, média, vazamento, pular, sem acesso
rascunho: nao
---

```tela app-leituras-inicio
app: leituras
rota: /
legenda: Início do Connect Leituras
1: text=Residencial Serra do Curral >> nth=0 | O prédio onde você está
2: text=Leituras deste mês | Quanto falta de cada tipo
3: text=Próximo relógio | O próximo da sequência
4: text="Fazer leitura" | Começa a leitura
```

## Passo a passo

1. No Início, confira o prédio e o que falta no mês (água, gás e energia).
2. Toque em {{Fazer leitura}}. O app abre o **próximo relógio** da sequência, com a unidade e onde ele fica.
3. Ponha o relógio no **quadrado verde**, com os números na faixa tracejada, e segure parado. O app lê os números sozinho e abre a conferência preenchida. Se demorar, tire a foto pelo botão.
4. Confira o número na tela **Conferir a leitura**. Se o app leu errado, toque nos números e corrija. Na água e no gás, digite só os números: a vírgula entra sozinha antes dos 3 últimos.
5. Toque em {{Confirmar e ir para o próximo}}. A leitura vai para o ERP com a foto, e o app abre o próximo relógio da **mesma unidade** (depois da água, o gás) e só então a unidade seguinte. Os botões **Água** e **Gás** no alto trocam de relógio na mesma unidade.

```tela app-leituras-conferir
app: leituras
rota: /leitura/502
legenda: Conferir a leitura
1: text=Número do relógio | O número lido na foto, para corrigir
2: text=Consumo do mês | Leitura de agora menos a anterior
3: text=Pode ser vazamento | Aviso quando o consumo foge da média
4: text="Confirmar e ir para o próximo" | Grava e vai para o próximo
```

## Quando o consumo foge do normal

O app compara o consumo com a **média dos últimos meses**, com a mesma regra da Conferência das leituras do ERP:

- mais que o **dobro** da média: pode ser vazamento ou número errado;
- menos que a **metade** da média, ou **zero**: confira se a unidade está vazia;
- menor que a leitura anterior: o número está errado. O app não deixa confirmar.

Se o número está certo, confirme assim mesmo e escreva uma **observação** ("relógio embaçado", "vazamento aparente"). A equipe confere no ERP.

## Sem câmera ou sem acesso ao relógio

Na câmera, toque em {{Digitar à mão}} para digitar o número. Se não deu para ler (relógio trancado, quebrado), toque em {{Pular (sem acesso)}} e escolha o motivo. O relógio fica marcado como pulado neste celular, para fazer depois.

```tela app-leituras-sem-camera
app: leituras
rota: /leitura/505
legenda: Sem a câmera, digite o número
1: text="Digitar à mão" | Abre a conferência para digitar
```

## O app não achou o prédio

- O app abre sozinho o prédio quando você está **dentro do ponto** guardado para ele. Longe do prédio, ou se o prédio ainda não tem ponto, toque em {{Escolher}} no Início e busque pelo nome ou endereço. Ao chegar no prédio, use {{Estou aqui: guardar a localização}} para o app achar sozinho da próxima vez.
- A lista mostra **todos os prédios do seu acesso**. Os que ainda não têm relógio cadastrado vêm no fim, com "sem relógio cadastrado". Cadastre os relógios no ERP, em **Operacional › Relógios**, e puxe a tela para atualizar.
- Se o prédio não aparece de jeito nenhum, ele não está liberado para o seu usuário: peça à administração para dar acesso ao condomínio.
