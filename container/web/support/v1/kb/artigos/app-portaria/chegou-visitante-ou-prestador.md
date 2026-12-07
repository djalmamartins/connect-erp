---
codigo:
titulo: Chegou visitante, prestador ou entregador
resumo: Como o porteiro procura a unidade, confere quem mora, quem foi avisado para hoje, quem está autorizado e quem está bloqueado, registra a entrada e depois marca a saída no app da portaria.
categoria: app-portaria
rota:
menu: App da portaria > Chegou visitante
icone: people-outline
situacao: guia
relacionados: inicio-do-app-da-portaria, visitantes-encomendas-veiculos-e-pets, encomendas-na-portaria
palavras: visitante, prestador, entregador, entrada, saída, liberar, bloqueado, autorizado, visita prevista, placa
rascunho: nao
---

## 1. Procure a unidade

Toque em {{Chegou visitante}}. Digite o número, o bloco ou o nome do morador. As unidades aparecem em quadrados, separadas por andar, com o número grande.

```tela app-portaria-buscar-unidade
app: portaria
rota: /buscar
legenda: Visita para qual unidade?
1: input >> nth=0 | Número, bloco ou nome do morador
2: [aria-label="Bloco A · Apto 104"] | Toque na unidade (o número grande, o bloco embaixo)
```

## 2. Confira e registre a entrada

```tela app-portaria-unidade
app: portaria
rota: /unidade/1104
legenda: Unidade com quem mora, avisos e quem chegou
1: text=Mora: Lúcia, Pedro, Júlia | Primeiro nome de quem mora
2: text=Não deixar entrar: Ex-inquilino Paulo R. | Pessoas bloqueadas pela unidade
3: text=Marcos Pereira (eletricista) | Visita que o morador avisou pelo app
4: [aria-label="Visitante"] | Tipo: Visitante, Prestador ou Entregador
5: text=Escolha quem chegou | O botão fica fixo no pé da tela
```

A tela da unidade mostra, nesta ordem:

- **Mora**: só o primeiro nome de cada morador, embaixo do número da unidade.
- **Não deixar entrar**, em vermelho: quem a unidade bloqueou. Não libere.
- **Quem chegou?**: quem o morador avisou para hoje (selo verde **Prevista hoje**), quem tem entrada liberada (como a diarista, **Autorizada sempre**) e **Outra pessoa**.

Depois:

1. Toque em quem chegou. O cartão fica marcado com um visto verde. Se for outra pessoa, toque em **Outra pessoa** e escreva o nome.
2. Escolha o tipo: Visitante, Prestador ou Entregador.
3. Documento, placa e observação ficam recolhidos: toque na linha para abrir, só quando o condomínio pedir.
4. Toque no botão do pé da tela, **Registrar entrada de** (o nome). A visita prevista fica como realizada.

> Na dúvida, interfone para a unidade antes de liberar.

## 3. Marque a saída

Na aba **Visitas**, a lista **No prédio agora** mostra quem entrou e ainda não saiu. Toque em {{Saiu}} quando a pessoa for embora. Sobe uma folha com a hora em que entrou, a hora de agora e quanto tempo ficou; confirme em **Marcar saída**.

```tela app-portaria-visitas
app: portaria
rota: /visitas
legenda: Visitas do dia
1: text=No prédio agora | Quem está dentro do prédio
2: text=Saiu >> nth=0 | Marca a saída
3: text=Previstas para hoje | Avisos dos moradores
```

>! O app não tira foto do visitante e não mostra o telefone do morador. As entradas e saídas ficam sem nome, documento e placa depois de 1 ano.
