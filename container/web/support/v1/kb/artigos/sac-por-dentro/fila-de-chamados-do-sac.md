---
codigo:
titulo: A fila de chamados do SAC
resumo: Como a equipe da Connect usa a Fila de chamados do Moves SAC (Help Desk): os contadores por situação, a busca, os filtros por prioridade, responsável, condomínio, origem e prazo, e a mudança de situação de vários chamados de uma vez.
categoria: sac-por-dentro
rota:
menu: Moves SAC > Fila de chamados
icone: headset-outline
situacao: funciona
relacionados: atender-um-chamado-no-sac, abrir-chamado-e-respostas-rapidas-no-sac, chamados, chamados-do-whatsapp
palavras: SAC, help desk, fila, chamados, protocolo, filtro, origem, prazo, SLA, responsável, prioridade, em massa
rascunho: nao
---

O **Moves SAC** é o atendimento por dentro: todos os chamados da Connect num lugar só, chegando do site, do app do morador, da portaria, do ERP, da API e do WhatsApp (Connect Talk). Entra quem tem login na equipe, pelo alternador de ambientes do ERP ou do Studio.

```tela sac-fila
rota: /!/helpdesk/tickets
legenda: Fila de chamados
1: .studio-helpdesk-counters | Quantos chamados em cada situação
2: .studio-helpdesk-filters input[name=q] | Busca por protocolo, assunto ou solicitante
3: select[name=origin] | De onde o chamado veio
4: .studio-helpdesk-bulk | Muda a situação dos marcados
5: .studio-ticket-protocol >> nth=0 | Abre o chamado
```

## Passo a passo

1. Abra **Fila de chamados**. Os contadores no alto mostram **Todos**, **Novo**, **Em atendimento**, **Aguardando cliente**, **Resolvido** e **Fechado**. Clique num deles para ver só aquela situação.
2. Para achar um chamado, digite o **protocolo** (SAC ou OCO), o assunto ou o nome de quem pediu.
3. Use os filtros e clique em {{Filtrar}}:
   - **prioridade**: Baixa, Média, Alta ou Crítica;
   - **responsável**, ou **Sem responsável**;
   - **condomínio**;
   - **origem**: SAC, ERP, Site, Portal dos moradores, API ou WhatsApp (Connect Talk);
   - **prazo**: **Vence hoje** ou **SLA vencido**.
4. Clique no protocolo ou no assunto para atender.

## Vários chamados de uma vez

Marque os chamados na primeira coluna, escolha a situação em **Com selecionados…** e clique em {{Executar}}.

> A coluna **SLA** mostra o prazo de resposta de cada chamado. Quando passa, o chamado entra no filtro **SLA vencido** e aparece em vermelho no app do SAC.
