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

Toque em {{Chegou visitante}}. Digite o número, o bloco ou o nome do morador.

```tela app-portaria-buscar-unidade
app: portaria
rota: /buscar
legenda: Visita para qual unidade?
1: input >> nth=0 | Número, bloco ou nome do morador
2: text=Bloco A · Apto 104 | Toque na unidade
```

## 2. Confira e registre a entrada

```tela app-portaria-unidade
app: portaria
rota: /unidade/1104
legenda: Unidade com quem mora, avisos e o formulário de entrada
1: text=Quem mora | Primeiro nome de quem mora
2: text=Não deixar entrar | Pessoas bloqueadas pela unidade
3: text=Previsto hoje: Marcos Pereira (eletricista) | Visita que o morador avisou pelo app
4: text="Visitante" | Tipo: Visitante, Prestador ou Entregador
```

A tela da unidade mostra, nesta ordem:

- **Quem mora**: só o primeiro nome de cada morador.
- **Não deixar entrar**: quem a unidade bloqueou. Não libere.
- **Previsto hoje**: quem o morador avisou pelo app. Toque para preencher a entrada com os dados dessa visita.
- **Autorizado**: quem tem entrada liberada, como a diarista.

Depois:

1. Escolha **Quem é**: Visitante, Prestador ou Entregador.
2. Preencha o **nome**. Documento e placa são opcionais: preencha só quando o condomínio pedir.
3. Toque em registrar a entrada. A visita prevista fica como realizada.

> Na dúvida, interfone para a unidade antes de liberar.

## 3. Marque a saída

Na aba **Visitas**, a lista **No prédio agora** mostra quem entrou e ainda não saiu. Toque em {{Saiu}} quando a pessoa for embora.

```tela app-portaria-visitas
app: portaria
rota: /visitas
legenda: Visitas do dia
1: text=No prédio agora | Quem está dentro do prédio
2: text=Saiu >> nth=0 | Marca a saída
3: text=Previstas para hoje | Avisos dos moradores
```

>! O app não tira foto do visitante e não mostra o telefone do morador. As entradas e saídas ficam sem nome, documento e placa depois de 1 ano.
