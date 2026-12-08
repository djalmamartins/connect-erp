---
codigo:
titulo: Livro da portaria, ocorrências e achados e perdidos
resumo: Como o porteiro anota recados no livro da portaria para o próximo turno, registra uma ocorrência que vira chamado da administração e guarda e devolve objetos em achados e perdidos.
categoria: app-portaria
rota:
menu: App da portaria > Turno
icone: reader-outline
situacao: guia
relacionados: entrar-no-turno-com-o-pin, inicio-do-app-da-portaria, abrir-chamado-ou-ocorrencia-no-app
palavras: livro da portaria, recado, ocorrência, barulho, chamado, achados e perdidos, objeto perdido, devolver
rascunho: nao
---

## Livro da portaria

O livro guarda os recados de um turno para o outro: portão com defeito, recado da administração, mudança marcada.

```tela app-portaria-turno
app: portaria
rota: /turno
legenda: Aba Turno com o livro da portaria
1: text=Passar o turno | Fecha o seu turno
2: textarea >> nth=0 | O que o próximo turno precisa saber
3: [aria-label="Anotar"] | Grava o recado
```

No alto, o cartão vinho mostra quem está no turno, desde que horas e a barra do tempo até o turno fechar sozinho.

Escreva o recado e toque no botão de enviar (**Anotar**). O recado fica com o seu nome e a hora, numa linha do tempo com os recados dos últimos 3 dias. O livro é apagado sozinho depois de 1 ano.

## Ocorrência

```tela app-portaria-ocorrencia
app: portaria
rota: /ocorrencia
legenda: Registrar ocorrência
1: text=Barulho | Assuntos prontos
2: input >> nth=0 | Assunto
3: textarea >> nth=0 | Hora, lugar e quem estava
4: text=Registrar e abrir chamado | Envia para a administração
```

1. Toque em **Ocorrência** no Início.
2. Toque num assunto pronto (Barulho, Garagem e portão, Vazamento, Elevador ou Outro) ou escreva o seu. Conte **o que aconteceu** e escolha a **urgência** (Baixa, Média ou Alta).
3. Toque em {{Registrar e abrir chamado}}. A ocorrência vira chamado **OCO** no SAC da Connect, na hora.

>! Não escreva dados de saúde nem documentos de pessoas: o chamado é lido pela administração.

## Achados e perdidos

```tela app-portaria-achados
app: portaria
rota: /achados
legenda: Achados e perdidos
1: input >> nth=0 | O que foi achado
2: input >> nth=1 | Onde (opcional)
3: text=Guardar na portaria | Registra o objeto
```

1. Toque em **Achados e perdidos**, descreva o objeto e onde foi achado, e toque em {{Guardar na portaria}}.
2. A lista **Na portaria** mostra o que está guardado; **Devolvidos**, o que já foi entregue.
3. Quando o dono aparecer, toque em **Devolver** no objeto e escreva **para quem foi devolvido**.
