---
codigo: CN-027
titulo: Férias dos funcionários
resumo: Controla as férias dos funcionários dos condomínios pela CLT: período aquisitivo, período concessivo e vencimento, férias marcadas, aviso de 30 dias e pagamento, com alerta no Meu Dia 45 dias antes.
categoria: operacional
rota: /operacional/ferias
menu: SAC > Equipe > Férias dos funcionários
icone: sunny-outline
situacao: funciona
relacionados: funcionarios, ponto-dos-funcionarios, meu-dia
palavras: férias, CN-027, período aquisitivo, período concessivo, vencimento, férias vencidas, férias em dobro, aviso de férias, abono, vender férias, 1/3, CLT, porteiro, zelador, funcionário
rascunho: nao
---

Controla as férias dos funcionários dos condomínios (porteiro, zelador, faxineira...) pelas regras da CLT. A tela mostra quando cada um ganha o direito, até quando precisa tirar e o que falta fazer: marcar, avisar o funcionário e pagar.

```tela erp-ferias
rota: /operacional/ferias
condominio: residencial-jardim-das-acacias
legenda: Férias dos funcionários
1: menu | SAC > Férias dos funcionários no menu lateral
2: main :is(a,button):has-text("Marcar férias") >> nth=0 | Botão {{Marcar férias}}: abre o formulário do período
```

## Onde fica

No menu lateral, abra [[SAC > Equipe > Férias dos funcionários]]. Com um condomínio na barra superior, a tela mostra só os funcionários dele. Sem condomínio escolhido, mostra os funcionários de todos os condomínios que você atende, com o nome do prédio em cada linha.

Os funcionários vêm de [[Cadastros > Funcionários]]. A **data de admissão** precisa estar certa: todas as contas saem dela.

## Os períodos de cada funcionário

- **Período aquisitivo**: os 12 meses de trabalho que dão direito a 30 dias de férias. Exemplo: o porteiro admitido em 02/03/2025 completa o primeiro período em 01/03/2026.
- **Tirar até (vencimento)**: o fim do **período concessivo**, os 12 meses seguintes, em que as férias têm que ser tiradas. No exemplo, até 01/03/2027. A linha mostra também o último dia em que as férias ainda podem **começar**.
- **Situação**: *Em aquisição* (ainda trabalhando o período), *A marcar*, *Vence logo* (faltam 45 dias ou menos para o último dia de começar), *Vencidas (em dobro)*, *Marcadas* e *Tiradas*.

Depois do vencimento, a CLT manda pagar as férias **em dobro** (art. 137).

## Marcar as férias

1. Na linha do período, toque em **Marcar férias**.
2. Escolha o dia em que começam e quantos dias de descanso.
3. Na primeira parte do período, informe as **faltas sem justificativa** (mais de 5 diminuem os dias: 24, 18 ou 12) e, se o funcionário pedir, os **dias vendidos** (até 1/3, o abono).
4. Toque em **Marcar férias**.

Dá para dividir em até **3 partes**: uma com pelo menos **14 dias** e as outras com pelo menos **5**. O sistema não deixa marcar fora dessas regras nem antes de o funcionário completar o período aquisitivo.

> Evite começar na sexta, no sábado ou na véspera de feriado: a CLT não deixa as férias começarem nos 2 dias antes do descanso semanal ou de feriado. Como a portaria em escala 12×36 nem sempre descansa no domingo, o sistema só avisa: confira a escala.

## Avisar o funcionário

O aviso de férias é **por escrito** e tem que chegar ao funcionário **30 dias antes** do início (CLT art. 135).

1. Em **Férias marcadas**, toque em **Imprimir o aviso de férias**. Ele sai no papel timbrado, com o condomínio como empregador.
2. Entregue ao funcionário e peça a assinatura de ciente. O síndico assina como empregador.
3. Volte à tela, escolha o dia em que o funcionário assinou e toque em **Registrar aviso**.

## Pagar as férias

As férias com o adicional de 1/3 são pagas **até 2 dias antes** do início (CLT art. 145). Lance o pagamento no Financeiro, como as outras despesas da folha, e depois toque em **Registrar pagamento** na linha das férias.

## No Meu Dia

O Meu Dia de quem cuida do financeiro do condomínio avisa sozinho:

- **Avisar o funcionário das férias**: aparece **45 dias antes** do início, com o prazo de 30 dias antes para entregar o aviso. Sai quando o aviso é registrado.
- **Pagar as férias**: aparece 7 dias antes, com o prazo de 2 dias antes. Sai quando o pagamento é registrado.
- **Marcar as férias**: aparece 45 dias antes do último dia em que as férias ainda podem começar sem passar do vencimento. Sai quando os dias são marcados.

O gerente e o administrador acompanham esses avisos. Tocar no aviso abre esta tela já no condomínio do funcionário.

## No espelho do Ponto

Os dias de férias aparecem como **Férias** no espelho do mês em [[SAC > Equipe > Ponto dos funcionários]], mesmo sem marcação.

## Férias de antes do sistema

Quando o funcionário já trabalhava antes de o condomínio entrar no sistema, os períodos antigos aparecem como *Vencidas*. Se ele já tirou essas férias, toque em **Já tirou** na linha do período: ele sai dos vencidos. Se lembrar as datas, prefira **Marcar férias** com as datas certas.

## Cancelar

Toque em **Cancelar** na linha das férias marcadas e escreva o motivo. Nada é apagado: o registro fica guardado com quem cancelou e o motivo.

> Os dados das férias são dados pessoais do funcionário: ficam guardados enquanto valer o contrato e por 5 anos depois, como o ponto.

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- As contas seguem a CLT: 30 dias de férias a cada 12 meses de trabalho (menos dias com mais de 5 faltas sem justificativa), tiradas nos 12 meses seguintes. O que passar do fim desse prazo é pago em dobro.
- As férias podem ser divididas em até 3 partes, uma com pelo menos 14 dias e as outras com pelo menos 5. Dá para vender até 1/3 dos dias.
- O Meu Dia do Financeiro avisa 45 dias antes do início das férias, com o prazo de 30 dias antes para entregar o aviso por escrito ao funcionário, e lembra o pagamento até 2 dias antes. Também avisa 45 dias antes do último dia em que as férias ainda podem começar sem pagar em dobro.
- Os alertas saem sozinhos quando o aviso e o pagamento são registrados aqui. Cancelar não apaga nada: o motivo fica guardado.
- Os dias de férias aparecem no espelho do Ponto do funcionário.
