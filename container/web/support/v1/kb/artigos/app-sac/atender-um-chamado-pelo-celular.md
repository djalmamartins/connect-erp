---
codigo:
titulo: Atender um chamado pelo celular
resumo: Como assumir um chamado no app Connect SAC, responder a quem pediu, escrever nota interna, mudar a situação e a prioridade, passar para outra pessoa, mandar foto, contar o tempo e resolver.
categoria: app-sac
rota:
menu: App do SAC > Chamado
icone: chatbubbles-outline
situacao: guia
relacionados: a-fila-do-app-do-sac, abrir-um-chamado-pelo-app-do-sac
palavras: assumir, responder, nota interna, resolver, situação, prioridade, passar, transferir, foto, resposta rápida, tempo dedicado, ligar
rascunho: nao
---

## Assumir

```tela app-sac-assumir
app: sac
rota: /chamados/302
legenda: Chamado sem responsável
1: [aria-label^="Situação"] | Situação, prioridade e responsável
2: text="Assumir" | Botão {{Assumir}}
```

Chamado que não está com você mostra o botão dourado {{Assumir}} no topo. Toque nele e o chamado passa a ser seu.

## Responder e resolver

```tela app-sac-chamado
app: sac
rota: /chamados/301
legenda: Conversa do chamado
1: [aria-label="Ligar"] | Ligar, WhatsApp ou e-mail para quem pediu
2: text=Nota interna · | A nota interna só a equipe vê
3: text="Resolver" | Envia a resposta e resolve
4: [aria-label="Enviar resposta"] | Enviar a resposta
```

1. Leia a **conversa**, como no WhatsApp: quem pediu à esquerda, a equipe à direita em dourado e as notas internas no meio, em amarelo com cadeado.
2. Para falar com quem pediu, use os botões redondos ao lado do nome: **ligar**, **WhatsApp** ou **e-mail**.
3. A caixa de resposta fica presa embaixo. Escolha **Responder** (vai para quem pediu) ou **Nota interna** (só a equipe vê).
4. Escreva. Se quiser, junte fotos com a câmera ou a galeria, ou toque em {{Rápida}} para usar uma resposta pronta.
5. Toque na setinha para enviar. Se o problema acabou, toque em {{Resolver}}: a resposta vai e o chamado fica resolvido.

> O **tempo dedicado** conta sozinho no relógio do topo enquanto o chamado está aberto na tela. Toque nele para pausar ou zerar. O **histórico** das mudanças fica no fim da conversa, em {{Ver histórico}}.

## Situação, prioridade e responsável

Os selos do topo se tocam para mudar:

- **Situação**: Aberto, Em atendimento, Aguardando cliente, Resolvido ou Fechado.
- **Prioridade**: Baixa, Média, Alta ou Urgente.
- **Responsável**: entrega o chamado para outra pessoa da equipe, que recebe o aviso no celular.

>! A ocorrência (protocolo **OCO**) também é um chamado e é atendida do mesmo jeito.
