---
codigo:
titulo: Propostas no Studio (consulta)
resumo: O que o site pede, como a equipe é avisada de um pedido novo e por que o Studio agora só consulta as propostas (criar, anexar e enviar ficam no ERP).
categoria: configuracoes
rota: /studio/proposals
menu: Studio > Gestão > Propostas
icone: document-text-outline
situacao: guia
relacionados: configuracao-geral-do-sistema, propostas-do-site-no-erp
palavras: proposta, orçamento, pedido de proposta, site, comercial, funil, sininho, notificação, aviso, síndico, administradora
manual: sim
rascunho: nao
---

Quando alguém preenche **Solicite uma proposta** no site (`/solicite-sua-proposta`), o pedido chega no ERP, em **Comunicação > Comercial > Propostas**, e também aparece no Studio para consulta. Só quem tem a permissão de **gerenciar propostas** vê o item no menu e abre a tela.

```tela studio-propostas
rota: /!/studio/proposals
legenda: Propostas no Studio
```

## O que o site pede

O formulário pede só o necessário para responder: **nome**, **WhatsApp**, **e-mail**, **condomínio**, **número de unidades**, a **função** da pessoa (síndico, conselheiro, morador, administrador ou outro) e, se ela quiser, uma mensagem.

- Para enviar, a pessoa marca que leu a **Política de Privacidade**. Sem essa marca, nada é gravado.
- Receber **novidades** por e-mail ou WhatsApp é outra marca, opcional e desmarcada. Só mande conteúdo de divulgação para quem marcou.
- Cada envio ganha um **protocolo** (por exemplo `PROP-261122-A1B2C3`), e a pessoa recebe um e-mail confirmando o pedido.

>! O pedido que não virar contrato fica guardado por até 2 anos depois do último contato, como diz a Política de Privacidade.

## Aviso de proposta nova

A cada pedido novo, todas as pessoas que podem abrir **Propostas** recebem:

1. um aviso no **sininho**, com o nome do condomínio e o número de unidades; o aviso abre o pedido no ERP;
2. um e-mail interno com os dados do pedido e o botão para abrir no ERP.

## O Studio agora só consulta

Desde 26/11/2026, criar uma proposta, anexar os PDFs, enviar por e-mail e mudar a situação ou o responsável são feitos **só no ERP**. Em [[Studio > Gestão > Propostas]] você ainda vê a lista, os dados de cada pedido, a situação e as versões em PDF já geradas, mas não muda nada. Use {{Abrir no ERP}} para ir à mesma proposta no ERP.

Nenhum dado se perdeu: os pedidos e os PDFs feitos antes no Studio aparecem também no ERP.

>> Veja como fazer no ERP: [Propostas: criar, anexar e enviar (ERP)](artigo:propostas-do-site-no-erp).
