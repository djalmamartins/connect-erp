---
codigo:
titulo: Pets da unidade no app
resumo: Como cadastrar e tirar pelo celular os animais de estimação da unidade, com espécie, porte, raça e vacinação.
categoria: app-morador
rota:
menu: App do morador > Unidade > Pets
icone: paw-outline
situacao: guia
relacionados: veiculos-no-app, moradores-da-unidade-no-app
palavras: pet, animal, cachorro, gato, vacina, vacinação, porte, raça, cadastrar pet
rascunho: nao
---

Em **Unidade > Pets** ficam os animais da unidade. O proprietário, o inquilino e o morador cadastram e tiram; o responsável financeiro só vê.

```tela app-morador-pets
app: morador
rota: /pets-e-veiculos?secao=pets
legenda: Pets da unidade
1: text=Paçoca | Nome, espécie e raça
2: text=Cadastrar pet >> nth=0 | Cadastra outro animal
```

## Cadastrar

1. Toque em **Unidade > Pets**.
2. Toque em {{Cadastrar pet}}, digite o **nome** e escolha a **espécie**.
3. Se quiser, escolha o **porte**, digite a **raça** e marque **Vacinação em dia**.
4. Toque em {{Cadastrar pet}} para salvar.

## Tirar

O pet não mora mais aí? Toque em {{Tirar da unidade}} no cartão dele e confirme.

> O regimento interno do condomínio pode ter regras para animais (elevador, áreas comuns). Ele fica em [Documentos](artigo:documentos-no-app).
