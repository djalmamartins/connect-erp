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
1: text=Atrasado desde | Prazo do chamado
2: text="Assumir" | Botão {{Assumir}}
```

Chamado sem responsável mostra o botão {{Assumir}}. Toque nele e o chamado passa a ser seu.

## Responder e resolver

```tela app-sac-chamado
app: sac
rota: /chamados/301
legenda: Conversa do chamado
1: text="Ligar" | Liga ou escreve para quem pediu
2: text="Situação" | Situação, prioridade e passar
3: text=Conversa | Respostas e notas internas
4: text=nota interna | A nota interna só a equipe vê
```

1. Leia a **conversa**. As notas internas aparecem em amarelo.
2. Para falar com quem pediu, toque em {{Ligar}} ou {{E-mail}}.
3. Lá embaixo, escolha **Responder** (vai para quem pediu) ou **Nota interna** (só a equipe vê).
4. Escreva. Se quiser, junte fotos com {{Câmera}} ou {{Fotos}}, ou use uma {{Resposta rápida}}.
5. Toque em {{Enviar resposta}}. Se o problema acabou, toque em {{Enviar e resolver}}.

> O **tempo dedicado** conta sozinho enquanto o chamado está aberto na tela. Use {{Pausar}} ou {{Zerar}} quando precisar.

## Situação, prioridade e passar

- {{Situação}}: Aberto, Em atendimento, Aguardando cliente, Resolvido ou Fechado.
- {{Prioridade}}: Baixa, Média, Alta ou Urgente.
- {{Passar}}: entrega o chamado para outra pessoa da equipe, que recebe o aviso no celular.

>! A ocorrência (protocolo **OCO**) também é um chamado e é atendida do mesmo jeito.
