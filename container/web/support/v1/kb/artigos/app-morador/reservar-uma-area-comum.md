---
codigo:
titulo: Reservar salão de festas, churrasqueira e outras áreas
resumo: Como o morador escolhe a área comum, vê os dias livres no calendário, pede a reserva para o síndico aprovar, entra na lista de espera e acompanha ou cancela as reservas pelo app.
categoria: app-morador
rota:
menu: App do morador > Resolva fácil > Reservas
icone: albums-outline
situacao: guia
relacionados: resolva-facil-e-unidade, boletos-no-app-do-morador
palavras: reserva, salão de festas, churrasqueira, quadra, área comum, calendário, lista de espera, cancelar reserva, taxa
rascunho: nao
---

Em **Resolva fácil > Reservas** ficam as áreas do condomínio que podem ser reservadas.

## 1. Escolha a área

```tela app-morador-reservas
app: morador
rota: /reservas
legenda: Áreas que podem ser reservadas
1: text=Nova reserva | Áreas disponíveis
2: text=Minhas reservas | As suas reservas e a lista de espera
3: text=Gratuitos | Filtro: só as áreas sem taxa
4: text=Salão de festas >> nth=0 | Toque na área para ver o calendário
```

Cada área mostra a **taxa** (que vem no boleto do condomínio), a **capacidade** e o **horário**. Use os filtros **Todos**, **Gratuitos** e **Com taxa**.

## 2. Escolha o dia e o horário

```tela app-morador-reservar-calendario
app: morador
rota: /reservar/31
antes: clicar [aria-label*="róximo"] >> nth=0
legenda: Calendário do salão de festas
1: text=Dezembro de 2026 | Mês do calendário (use as setas para mudar)
2: text="12" >> nth=0 | Toque no dia
```

No calendário:

- **branco**: dia livre;
- **amarelo**: parte do dia já reservada;
- **vermelho**: ocupado;
- **cinza**: fora do prazo (muito em cima da hora ou longe demais).

Toque no dia, veja os horários já reservados (sem o nome de quem reservou), escolha o horário e toque em {{Reservar}}.

## 3. Aprovação do síndico

Todo pedido vai para o síndico avaliar. O app avisa **Pedido enviado para o síndico** e a reserva fica **Aguardando o síndico** em **Minhas reservas**. Quando a administração aprova, a reserva fica **Aprovada** e aparece o aviso no Início do app.

## Dia ocupado: lista de espera

Se o dia estiver ocupado, toque em {{Entrar na lista de espera}}. Se a data ficar livre, você é avisado.

## Cancelar

Em **Minhas reservas**, toque na reserva e em cancelar. Confira no regimento do prédio o prazo para cancelar sem cobrança da taxa.
