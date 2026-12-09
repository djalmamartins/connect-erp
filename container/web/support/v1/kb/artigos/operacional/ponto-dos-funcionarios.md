---
codigo: CN-015
titulo: Ponto dos funcionários
resumo: Acompanha o ponto dos funcionários dos condomínios e da equipe da Connect, batido no app Connect Ponto só no local de trabalho, com espelho do mês, ajustes e o QR code da portaria.
categoria: operacional
rota: /operacional/ponto
menu: SAC > Equipe > Ponto dos funcionários
icone: finger-print-outline
situacao: funciona
relacionados: app-ponto, funcionarios, vistorias, meu-dia
palavras: ponto, CN-015, relógio de ponto, marcação, espelho, horas, jornada, funcionário, porteiro, zelador, entrada, saída, ajuste, QR code, portaria, GPS, celular
rascunho: nao
---

Acompanha o ponto dos funcionários dos condomínios e da equipe da Connect. O ponto é batido no app [Connect Ponto](app-ponto) e só vale no local de trabalho.

```tela erp-ponto
rota: /operacional/ponto
condominio: residencial-jardim-das-acacias
legenda: Ponto dos funcionários
1: menu | SAC > Ponto dos funcionários no menu lateral
2: main :is(a,button):has-text("Ativar celular") >> nth=0 | Botão {{Ativar celular}}: gera o código de 6 números
```

## Onde fica

No menu lateral, abra [[SAC > Equipe > Ponto dos funcionários]]. Confira o condomínio na barra superior: a tela mostra só os funcionários dele. Quem tem acesso a todos os condomínios vê também o botão **Equipe da Connect**, com o ponto do escritório.

## Ativar o celular de um funcionário

1. Na lista, ache a pessoa e toque em **Ativar celular** (ou **Novo código**, se ela já tem um).
2. Aparece um código de 6 números. Ele vale por **24 horas** e **uma vez só**.
3. O código fica também na coluna **Celular**, na linha da pessoa, até ser usado. Assim dá para consultar de novo se ela perder o número. Ele não vai por e-mail.
4. A pessoa instala o app Connect Ponto, digita o **CPF** e o código. Depois disso o app fica conectado e ela não precisa digitar de novo.

Se o código vencer, a linha mostra **Código vencido**: toque em **Novo código**. Só quem pode gerar código vê o número.

Cada pessoa bate ponto em **um celular só**. Ativar um celular novo desliga o anterior. Se o celular for perdido ou a pessoa sair, toque em **Desligar**.

> O funcionário precisa ter CPF no cadastro de [[Cadastros > Funcionários]]. Na equipe da Connect, o CPF vem da conta do usuário.

## Espelho do mês

Toque em **Espelho** na linha da pessoa. Aparecem as marcações de cada dia, as horas trabalhadas e os dias incompletos (entrada sem saída). O porteiro da noite que entra às 19h e sai às 7h tem as horas contadas no dia em que entrou. Troque o mês no alto do espelho. Os dias de [férias](ferias-dos-funcionarios) marcados aparecem como **Férias**, mesmo sem marcação.

## Pedidos de ajuste

Quando a pessoa esquece de bater ou bate errado, ela pede o ajuste pelo app, com o motivo. O pedido aparece em **Pedidos de ajuste**. Toque em **Aprovar** ou **Recusar** e, se quiser, escreva uma nota.

- **Incluir marcação**: aprovado, entra uma marcação nova no horário pedido.
- **Desconsiderar marcação**: aprovado, a marcação deixa de contar nas horas.

A marcação original nunca é apagada nem alterada.

## Ajustar uma batida pelo ERP

Se a pessoa esqueceu de bater ou bateu errado e avisou você, ajuste direto, sem esperar o pedido pelo app:

1. Toque em **Espelho** na linha da pessoa e escolha o mês.
2. Em **Ajustar batida**, escolha o que fazer:
   - **Incluir batida esquecida**: informe o dia e a hora certos.
   - **Corrigir o horário de uma batida**: escolha a batida e informe o dia e a hora certos.
   - **Desconsiderar uma batida errada**: escolha a batida.
3. Escreva o **motivo** (obrigatório) e toque em **Salvar ajuste**.

O ajuste entra já aprovado, com o seu nome, o motivo e a hora em que foi feito, e aparece em **Pedidos de ajuste** como "feito no ERP". A batida original continua guardada: corrigir desconsidera a original e inclui uma nova. Dá para ajustar até 1 ano para trás, nunca no futuro.

## Local de trabalho e QR code da portaria

O ponto do prédio no mapa é o mesmo usado na vistoria, mas o ponto só vale **a até 30 metros** dele (mais uma folga pela precisão do GPS, de no máximo 30 metros). Prédio sem localização não aceita ponto: marque o local na vistoria ou no app Leituras antes de ativar os celulares.

Para lugares com GPS fraco, imprima o **QR code da portaria** em **Imprimir o QR code** e cole perto da entrada. O app aceita o QR só perto do prédio. Se o QR vazar, toque em **Trocar o QR code**: o impresso antes deixa de valer.

Na **Equipe da Connect**, em **Escritório da Connect**, cadastre o escritório com o nome, a localização e o raio em metros (começa com 30 m; vai de 30 a 300 m).

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- O ponto só vale no local de trabalho: o app Connect Ponto confere o GPS do celular contra o ponto do prédio (o mesmo da vistoria) e recusa local falso, GPS fraco e marcação longe do prédio. As tentativas recusadas ficam guardadas por 90 dias.
- Gerar código de ativação cria um código de 6 números que vale por 24 horas e uma vez só. Ele fica guardado cifrado e aparece na linha da pessoa até ser usado, só para quem pode gerar código. Ativar um celular novo desliga o anterior: cada pessoa bate ponto em um celular só.
- O ajuste feito pelo gestor fica registrado com quem fez, o motivo e a hora, e entra na mesma sequência numerada das marcações.
- Toda marcação recebe um número em sequência e uma assinatura que depende da anterior. Nenhuma marcação é apagada nem alterada: aprovar um ajuste cria uma marcação nova e a original continua guardada.
- Trocar o QR code faz o impresso antes deixar de valer. O QR só é aceito perto do prédio, então foto do QR usada de longe é recusada.
