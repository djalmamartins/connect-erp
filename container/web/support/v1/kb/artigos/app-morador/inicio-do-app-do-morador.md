---
codigo:
titulo: Início do app: saldo, atalhos e notificações
resumo: O que aparece no Início do app do morador: o cartão com o valor em aberto e o próximo vencimento, a 2ª via e o código do boleto, os atalhos dos serviços, o sino de notificações e a barra de baixo.
categoria: app-morador
rota:
menu: App do morador > Início
icone: home-outline
situacao: guia
relacionados: boletos-no-app-do-morador, resolva-facil-e-unidade, perfil-seguranca-e-privacidade
palavras: início, saldo, em aberto, vencimento, notificações, sino, atalhos, esconder valores
rascunho: nao
---

O **Início** é a primeira tela depois de entrar. Ele mostra o mais importante da sua unidade.

```tela app-morador-inicio
app: morador
rota: /
legenda: Início do app do morador
1: text=Residencial Serra do Curral >> nth=0 | Condomínio e unidade (toque para trocar, se tiver mais de uma)
2: text=R$ 487,50 >> nth=0 | Valor em aberto e o próximo vencimento
3: text=2ª via do boleto | Abre o boleto em PDF
4: text=Copiar código | Copia a linha digitável para pagar no banco
5: [aria-label*="otifica"] >> nth=0 | Sino das notificações, com o número de avisos novos
```

## O cartão da unidade

- **Em aberto**: a soma das contas que ainda não foram pagas. O **olho** ao lado esconde os valores (bom para abrir o app em público).
- **Próximo vencimento**: a data da próxima conta.
- {{2ª via do boleto}} e {{Copiar código}} aparecem quando a próxima conta já tem boleto.

## Atalhos

Abaixo do cartão ficam até seis botões grandes com os serviços que o seu condomínio ligou: Boletos, Reservas, Chamados, Autorizar entrada, Documentos e Prestação de contas. Um serviço que o condomínio não usa não aparece.

## Notificações

O **sino** no alto abre a lista de avisos: encomenda na portaria, resposta em chamado, comunicado novo, assembleia, reserva chegando, conta vencida. Toque num aviso para abrir a tela dele. As últimas notificações também aparecem no fim do Início, com {{Ver todas}}.

```tela app-morador-notificacoes
app: morador
rota: /avisos
legenda: Lista de notificações
1: text=Encomenda na portaria | Toque no aviso para abrir a tela dele
```

## A barra de baixo

**Início**, **Resolva fácil**, **Unidade** e **Perfil**. Para atualizar qualquer tela, puxe-a para baixo.

>> Veja o que tem em cada parte: [Resolva fácil e Unidade](artigo:resolva-facil-e-unidade)
