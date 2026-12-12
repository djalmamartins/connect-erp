---
codigo:
titulo: Registrar uma ocorrência pelo app
resumo: Como o morador avisa a administração de um problema no condomínio pelo celular (ocorrência OCO): barulho, vazamento, lâmpada queimada, algo quebrado.
categoria: app-morador
rota:
menu: App do morador > Resolva fácil > Ocorrência
icone: alert-circle-outline
situacao: guia
relacionados: abrir-um-chamado-pelo-app, consultar-chamados-no-app
palavras: ocorrência, OCO, barulho, vazamento, infiltração, lâmpada, quebrado, reclamação, problema
rascunho: nao
---

**Ocorrência** é um problema no condomínio: barulho fora de hora, vazamento, lâmpada queimada, portão quebrado. O protocolo começa com **OCO** e cai no SAC da Connect.

```tela app-morador-nova-ocorrencia
app: morador
rota: /chamados/novo?tipo=ocorrencia
legenda: Registrar ocorrência
1: input >> nth=0 | O que aconteceu, em poucas palavras
2: textarea >> nth=0 | Onde e a que horas
3: input >> nth=1 | Quando aconteceu (em branco = hoje)
4: [role=button]:has-text("Registrar ocorrência") >> nth=-1 | Botão {{Registrar ocorrência}}
```

## Passo a passo

1. Toque em **Resolva fácil > Ocorrência**.
2. Escreva o **assunto** (ex.: "Vazamento na garagem") e conte **o que aconteceu, onde e a que horas**.
3. Informe **quando aconteceu**, escolha a **urgência** e toque em {{Registrar ocorrência}}.
4. O protocolo aparece na hora, por exemplo **OCO202612120002**. Acompanhe em [Consultar chamados](artigo:consultar-chamados-no-app).

>! Emergência (incêndio, gás, alguém ferido) não espera o app: ligue para o 193 (Bombeiros) ou o 190 (Polícia) e avise a portaria.
