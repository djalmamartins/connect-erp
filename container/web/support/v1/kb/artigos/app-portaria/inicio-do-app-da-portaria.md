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
3: text=Registrar ocorrência >> nth=0 | Vira chamado para a administração
4: text=Achados e perdidos >> nth=0 | Guardar e devolver objetos
```

No tablet deitado, a mesma tela mostra tudo lado a lado:

```tela app-portaria-inicio-tablet
app: portaria
rota: /
tamanho: tablet
legenda: Início no tablet do balcão
```

## O que tem no Início

- **Chegou visitante** e **Chegou encomenda**: os dois botões mais usados, sempre no alto.
- **Registrar ocorrência** e **Achados e perdidos**.
- **Números do dia**: visitas previstas, visitantes no prédio agora, encomendas na portaria e ocorrências abertas.
- **Encomendas esperando há mais tempo**: as que estão paradas há 5 dias ou mais ficam em destaque.
- **Reservas de hoje**: salão, churrasqueira, com o horário e a unidade.
- **Livro da portaria**: os últimos recados entre os turnos.

Embaixo ficam as abas **Início**, **Visitas**, **Encomendas** e **Turno**.
