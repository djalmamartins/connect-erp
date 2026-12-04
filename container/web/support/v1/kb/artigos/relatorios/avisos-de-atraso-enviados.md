---
codigo: CN-022
titulo: Avisos de atraso enviados
resumo: Os avisos de atraso que o sistema mandou sozinho ao morador com 10, 15, 30, 45 e 60 dias: a unidade, a conta, os dias de atraso e para quem foi.
categoria: relatorios
rota: /relatorios/avisos-de-atraso-enviados
menu: Relatórios > Gerais > Avisos de atraso enviados
icone: document-text-outline
situacao: funciona
relacionados: boletos-enviados, inadimplentes-unidade, fila-de-avisos
palavras: notificação de atraso, histórico de notificação, aviso de atraso, e-mail de atraso, cobrança, inadimplência, 10 dias, 15 dias, 30 dias, CN-022
manual: sim
rascunho: nao
---

Quando um boleto passa do vencimento, o sistema manda **sozinho** um e-mail ao responsável pela unidade com **10, 15, 30, 45 e 60 dias** de atraso. Este relatório é o **histórico** desses avisos: quando cada um saiu, para qual unidade e conta, com quantos dias de atraso e se o envio deu certo.

## Onde fica

No menu lateral, abra [[Relatórios > Gerais > Avisos de atraso enviados]]. Com um condomínio na barra superior, a tela mostra só os avisos dele; sem condomínio, os de todos os condomínios do seu escopo.

```tela avisos-de-atraso-enviados
rota: /relatorios/avisos-de-atraso-enviados
condominio: residencial-jardim-das-acacias
legenda: Avisos de atraso do Residencial Jardim das Acácias, em Belo Horizonte
1: menu | Avisos de atraso enviados no menu lateral
2: main form[method=get] | Período do aviso
3: main .erp-page-head__actions :is(a,button):has-text("Imprimir") | Botão {{Imprimir}}
4: main table thead | Colunas do relatório
```

## O que o relatório mostra

Escolha o período (**De** e **Até**, pela data do aviso) e clique em {{Gerar}}.

Colunas: **Data do aviso**, **Condomínio**, **Unidade**, **Cobrança** (o nosso número do boleto), **Descrição**, **Vencimento**, **Valor**, **Atraso** (10, 15, 30, 45 ou 60 dias), **Envio** (na fila, enviado ou falhou), **Enviado em** e **Para**.

- **Para** mostra o e-mail com só as primeiras letras, como a fila de avisos guarda (por exemplo, m***@gmail.com).
- O sistema **não registra se o morador abriu o e-mail**: isso exigiria um rastreador no e-mail, e a Connect não usa rastreadores (LGPD).
- Um boleto que já foi avisado com 10 dias não recebe outro aviso de 10 dias. Se o morador pagar, os próximos avisos param.

## Imprimir ou exportar

- {{Imprimir}} abre a versão para impressão. Para guardar em PDF, escolha **Salvar como PDF** na janela de impressão.
- {{Download}} baixa o histórico em PDF no papel timbrado da Connect, em Excel ou em CSV.

## Quem pode usar

Quem vê a fila de avisos e os lançamentos. Cada pessoa só vê os condomínios vinculados à própria conta, e o download fica registrado na auditoria.

>> Veja também: [Boletos enviados](artigo:boletos-enviados) e [Inadimplentes (Unidade)](artigo:inadimplentes-unidade).
