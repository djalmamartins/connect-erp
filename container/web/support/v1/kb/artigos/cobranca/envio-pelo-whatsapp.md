---
codigo: CN-026
titulo: Envio dos boletos pelo WhatsApp
resumo: Agende o envio dos boletos do mês pelo WhatsApp oficial da Connect. Na hora marcada o Connect Talk manda o PDF e o link de cada boleto para quem autorizou e mostra o que foi entregue e lido.
categoria: cobranca
rota: /cobranca/envio-pelo-whatsapp
menu: Cobrança > Envio pelo WhatsApp
icone: logo-whatsapp
relacionados: boletos, proprietarios-e-inquilinos, previa-da-cobranca-do-mes
situacao: funciona
palavras: whatsapp, boleto do mês, envio em massa, disparo, agendar envio, mandar boleto, talk, PDF do boleto, entregue, lido, CN-026
manual: sim
rascunho: nao
---

Esta tela agenda o **envio dos boletos do mês pelo WhatsApp**. Quem envia é o **Connect Talk**, pelo número da **API oficial** do WhatsApp (o número aprovado pela Meta, não o do atendimento por QR Code). Cada pessoa recebe uma mensagem com o **PDF do boleto** e o botão **Ver boleto**.

O ERP decide **quem recebe e o quê**. O Talk só envia e devolve o resultado de cada boleto: enviado, entregue, lido ou com falha.

## Onde fica

Escolha o condomínio na barra superior e abra [[Cobrança > Envio pelo WhatsApp]].

## Quem recebe

Só recebe quem **autorizou** receber o boleto pelo WhatsApp. No cadastro da pessoa, em [[Cadastros > Proprietários e inquilinos]], marque **Recebe boleto pelo WhatsApp** e informe o telefone com DDD.

- Vai **um boleto para uma pessoa** por unidade: o **responsável financeiro** e, se não houver, o **proprietário**.
- Inquilino e morador não recebem a cobrança.
- Só entram boletos **registrados no banco e em aberto** da competência. Boleto pago antes da hora do envio não sai.

>! Marque a autorização só quando a pessoa pediu ou concordou (LGPD). Desmarcar tira a pessoa do próximo envio na hora.

## A prévia

Em **Competência**, escolha o mês e clique em {{Ver prévia}}. Os números mostram quantos boletos estão em aberto, quantos vão pelo WhatsApp, quantas unidades estão **sem autorização** e quantos boletos **já foram enviados** num envio anterior do mesmo mês. Logo abaixo aparecem as unidades sem autorização e as com telefone inválido.

> Quem fica de fora continua recebendo o boleto pelo e-mail (se autorizou) e pelo app do morador.

## Agendar o envio

1. Em **Agendar envio**, confira a **Competência**.
2. Escolha o **Dia e hora do envio**. Prefira horário comercial, de segunda a sexta.
3. Clique em {{Agendar}}.

Só existe um envio agendado ou em andamento por mês. A lista de boletos é montada **na hora do envio**, não na hora em que você agenda.

## O ritmo do envio

O Talk manda no ritmo que a Meta libera para o número oficial. No começo, a Meta deixa mandar para 250 pessoas por dia e esse limite sobe (2.000, 10.000 e assim por diante) enquanto a qualidade do número estiver boa. Se a lista passar do limite do dia, o Talk continua no dia seguinte. Se a qualidade do número cair, o Talk pausa sozinho e avisa a equipe.

>! O envio em massa nunca sai pelo número do atendimento (QR Code). Disparo por esse número é a forma mais rápida de perdê-lo.

## Acompanhar o resultado

A tabela **Envios deste condomínio** mostra cada envio com a situação (**Agendado**, **Enviando**, **Concluído** ou **Cancelado**) e quantos boletos foram enviados, entregues, lidos e quantos falharam. Clique na competência para ver cada boleto, com a unidade, para quem foi, o telefone (mascarado) e o motivo da falha.

## Cancelar e reenviar

- Envio **Agendado** pode ser cancelado no botão {{Cancelar}}.
- Depois que o Talk começa, pause ou cancele pelo Talk, em **Envio em massa**.
- Para mandar de novo para quem não recebeu, agende outro envio do mesmo mês: o que já foi enviado, entregue ou lido **não vai de novo**.

>> Veja também [Boletos](artigo:boletos) e [Proprietários e inquilinos](artigo:proprietarios-e-inquilinos).
