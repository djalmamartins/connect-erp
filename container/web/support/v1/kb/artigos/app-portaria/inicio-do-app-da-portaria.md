---
codigo:
titulo: Início do app da portaria
resumo: O que o porteiro vê no Início do app da portaria: os botões Chegou visitante e Chegou encomenda, ocorrência, achados e perdidos, os números do dia, as encomendas paradas, as reservas de hoje e o livro da portaria.
categoria: app-portaria
rota:
menu: App da portaria > Início
icone: home-outline
situacao: guia
relacionados: chegou-visitante-ou-prestador, encomendas-na-portaria, livro-ocorrencias-e-achados-e-perdidos
palavras: início, portaria, tablet, visitas previstas, encomendas, reservas de hoje, livro da portaria
rascunho: nao
---

```tela app-portaria-inicio
app: portaria
rota: /
legenda: Início no celular
1: text=Chegou visitante >> nth=0 | Visitante, prestador ou entregador
2: text=Chegou encomenda >> nth=0 | Registrar uma encomenda
3: text="Ocorrência" >> nth=0 | Vira chamado para a administração
4: text=Achados e perdidos >> nth=0 | Guardar e devolver objetos
```

No tablet deitado, o turno e os botões ficam numa coluna vinho à esquerda, e o resto à direita, sem precisar rolar. Ali aparece também quem está no prédio agora:

```tela app-portaria-inicio-tablet
app: portaria
rota: /
tamanho: tablet
legenda: Início no tablet do balcão
```

## O que tem no Início

- **No alto, em vinho**: o prédio, o cumprimento e desde quando o turno está aberto (e a hora em que fecha sozinho).
- **Chegou visitante** e **Chegou encomenda**: os dois botões mais usados, lado a lado.
- **Ocorrência** e **Achados e perdidos**, em botões menores.
- **Números do dia**, numa faixa só: no prédio agora, visitas previstas, encomendas na portaria e ocorrências abertas. Toque num número para abrir a aba dele.
- **Precisa de atenção**: as encomendas paradas há 5 dias ou mais, em amarelo, com o número da unidade em destaque.
- **Hoje no condomínio**: as reservas do dia (salão, churrasqueira), com o horário e a unidade.
- **Último recado do livro**: o recado mais novo entre os turnos. Toque para abrir a aba **Turno**.

Embaixo ficam as abas **Início**, **Visitas**, **Encomendas** e **Turno**.
