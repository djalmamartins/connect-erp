---
codigo: CN-025
titulo: Prévia da cobrança do mês
resumo: Quanto cada unidade vai pagar no mês, com cada fatura, a água, o gás e as cobranças extras, o que já foi emitido e o que ainda falta emitir.
categoria: financeiro
rota: /financeiro/previa-da-cobranca
menu: Financeiro > Contas e pagamentos > Prévia da cobrança do mês
icone: list-outline
relacionados: faturas, leituras, contas-a-receber, boletos, cobrancas-extras
situacao: funciona
palavras: enviar boleto, enviar aos moradores, whatsapp, e-mail do boleto, connect talk, quanto a unidade paga, valor do condomínio, cota, rateio, taxa condominial, fundo de reserva, água, gás, prévia, conferir antes de emitir, boleto do mês, CN-025
manual: sim
rascunho: nao
---

Esta tela responde à pergunta **"quanto esta unidade vai pagar de condomínio neste mês?"**. Ela soma, por unidade, tudo o que entra na cobrança do mês: cada **fatura** (taxa condominial, fundo de reserva, rateio extra), a **água**, o **gás** e a **energia** das leituras e as **cobranças extras**, multas e acordos.

A prévia só lê o que já existe. Nada é cobrado nem gravado aqui.

## Onde fica

Escolha o condomínio na barra superior e abra [[Financeiro > Contas e pagamentos > Prévia da cobrança do mês]]. Em **Competência**, escolha o mês e clique em {{Ver}}. Ao abrir, a tela mostra o mês de hoje.

```tela previa-da-cobranca-do-mes
rota: /financeiro/previa-da-cobranca
condominio: residencial-jardim-das-acacias
legenda: Prévia da cobrança do mês no Residencial Jardim das Acácias, em Belo Horizonte
1: menu | Prévia da cobrança do mês no menu lateral
2: main form[method=get] | Competência e o botão {{Ver}}
3: main .erp-grid--kpi | Os números do topo
4: main #bp-units | Uma linha por unidade
```

## Os números do topo

- **Total do mês**: a soma de todas as unidades.
- **Já emitido**: o que já virou conta a receber (fatura emitida, água faturada, cobrança extra lançada).
- **Falta emitir**: fatura ainda **em preparação** e leitura com valor **ainda não faturada**. Confira antes de gerar os boletos.
- **Sem cobrança**: unidade ativa sem nada no mês. Veja se ela ficou fora do rateio da fatura.
- **Mudou muito**: unidade com mais de 20% de diferença em relação ao mês anterior. Pode ser um vazamento de água ou um valor digitado errado.
- **Em dobro?**: unidade com duas cobranças iguais no mesmo item (por exemplo, a taxa mensal emitida e de novo em preparação) ou com duas contas de água, gás ou energia no mesmo mês. Cada unidade tem um relógio ativo de cada tipo; duas águas quase sempre é um relógio cadastrado duas vezes.

Logo abaixo, um aviso resume o que conferir antes de gerar os boletos. Só as unidades com aviso precisam de atenção: não é preciso abrir uma por uma. Quando está tudo certo, aparece **Tudo conferido** com o link **Gerar os boletos**.

## A tabela das unidades

Cada linha é uma unidade e cada coluna é uma cobrança: uma coluna por tipo de fatura, depois **Água**, **Gás** e **Energia**, e as demais receitas pelo nome da conta do plano (por exemplo, **Multas**). No fim:

- **Total**: quanto a unidade paga no mês. Sem nada, aparece **Sem cobrança** em vermelho.
- **Falta emitir**: a parte que ainda não foi emitida, em amarelo.
- **Mês anterior**: o total emitido no mês anterior. Quando a diferença passa de 20%, aparece a porcentagem ao lado.

O rodapé soma cada coluna.

## O detalhe da unidade

Clique no número da unidade para ver cada item: de onde veio, a descrição, a situação (**Emitida**, **Emitida e paga**, **Fatura em preparação** ou **Leitura ainda não cobrada**) e o vencimento. O item que falta emitir traz o link para resolver:

- **Emitir em Faturas**, para a fatura em preparação;
- **Faturar em Leituras**, para a água, o gás ou a energia.

## A água não aparece na fatura

A água não é um tipo de fatura. Cada leitura vira a conta da **própria unidade** quando você clica em **Faturar** na tela [Leituras](artigo:leituras), no mês e no tipo certos, e vai **no mesmo boleto** da fatura do mês da unidade. Enquanto isso não acontece, a prévia mostra a água em amarelo como **falta emitir**, e a tela [Faturas](artigo:faturas) avisa no topo que há água ainda não cobrada, com o link para as Leituras.

O valor da água de cada unidade é a **tarifa fixa mais o consumo** do mês, pelas faixas de [[Leituras > Tarifas]]. A unidade com relógio que ficou sem leitura no mês aparece só com a **tarifa fixa** ("sem leitura no mês: só a tarifa fixa"), e o Faturar cobra esse mesmo valor.

Se a leitura aparece com R$ 0,00, falta a tarifa do tipo em [[Leituras > Tarifas]] (por exemplo, a tarifa fixa e as faixas da Copasa). No gás, você também pode dividir a conta do prédio pelo consumo ao faturar.

## Boleto único

Depois de emitidas, as contas da mesma unidade e do mesmo mês saem juntas no boleto único da unidade. Por isso o total da prévia é o valor do boleto quando todas as contas têm o mesmo vencimento. Desconto de pontualidade, multa e juros de atraso não entram na prévia: eles só aparecem no pagamento.

## Emitir os boletos de uma vez

Depois de conferir, marque as unidades na primeira coluna da tabela (a caixa do título marca todas) e clique em {{Emitir boletos}}. Escolha a **Conta bancária de cobrança** e clique em {{Emitir}}. Cada unidade recebe **um boleto só**, com a taxa, a água, o gás e as cobranças extras somados e o vencimento da fatura.

- Só dá para marcar a unidade com tudo emitido. Se ainda falta emitir a fatura ou faturar a leitura, a caixa fica desligada: passe o mouse para ver o motivo.
- Unidade que já tem boleto não ganha outro.
- Boleto recusado pelo banco não é refeito aqui: corrija o cadastro e emita pela tela [Boletos](artigo:boletos).

## Enviar os boletos aos moradores

Depois de emitir, o quadro **Enviar aos moradores**, no fim da tela, manda os boletos registrados do mês por **e-mail** e pelo **WhatsApp** do Connect Talk, juntos para cada unidade. O quadro mostra antes quantos boletos estão prontos e quantas unidades têm e-mail, WhatsApp ou nenhum dos dois. Clique em {{Enviar aos moradores}} e confirme.

O envio é **aos poucos**, para o número do WhatsApp não ser bloqueado: por padrão, 2 unidades a cada 60 segundos, das 8h às 20h. Um condomínio de 100 unidades leva cerca de 50 minutos. O ritmo fica em [[Configurações > Acesso > Administrativo]], no grupo **Connect Talk**, e vale para todos os condomínios juntos.

- **WhatsApp**: vai para quem paga a unidade (o inquilino, quando a unidade diz que ele paga; senão o responsável financeiro ou o proprietário), só se o telefone estiver marcado **É WhatsApp** no cadastro. A mensagem traz valor, vencimento, Pix copia e cola, linha digitável e o PDF do boleto.
- **E-mail**: vai para quem autorizou receber a cobrança por e-mail. Ele soma ao e-mail do dia do vencimento: o morador recebe o boleto quando fica pronto e é lembrado de novo no dia.
- Quem responde **SAIR** no WhatsApp deixa de receber a cobrança por lá.

A tabela do envio mostra, para cada unidade, a situação do e-mail e do WhatsApp (**Na fila**, **Enviando**, **Enviado**, **Entregue**, **Lido**, **Falhou**, **Sem WhatsApp**) e atualiza sozinha. Você pode {{Pausar}}, {{Retomar}} ou {{Cancelar o que falta}}; o que já saiu não volta. Em uma unidade com falha, clique em {{Reenviar}}.

>! Se o Talk não confirmar o WhatsApp em 15 minutos, a unidade fica como **Falhou**. O sistema nunca reenvia sozinho, para o morador não receber duas vezes: confira no Talk antes de clicar em {{Reenviar}}.

> Boleto pago ou cancelado antes da vez sai da fila sem ser enviado. Boleto emitido depois do envio entra num envio novo: clique de novo em {{Enviar aos moradores}}.

## Imprimir

Clique em {{Imprimir}} para abrir a prévia como folha A4, no papel timbrado da Connect.
