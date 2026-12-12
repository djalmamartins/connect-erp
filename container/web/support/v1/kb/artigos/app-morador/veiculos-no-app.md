---
codigo:
titulo: Veículos da unidade no app
resumo: Como cadastrar e tirar pelo celular os carros e motos da unidade, para a portaria e a administração conferirem a placa.
categoria: app-morador
rota:
menu: App do morador > Unidade > Veículos
icone: car-outline
situacao: guia
relacionados: pets-no-app, moradores-da-unidade-no-app
palavras: veículo, carro, moto, placa, garagem, vaga, cadastrar veículo, tirar veículo
rascunho: nao
---

Em **Unidade > Veículos** ficam os carros e motos da unidade. O proprietário, o inquilino e o morador cadastram e tiram; o responsável financeiro só vê.

```tela app-morador-veiculos
app: morador
rota: /pets-e-veiculos?secao=veiculos
legenda: Veículos da unidade
1: text=RTA-1B23 | Placa, tipo, modelo e vaga
2: text=Cadastrar veículo >> nth=0 | Cadastra outro carro ou moto
```

## Cadastrar

1. Toque em **Unidade > Veículos**.
2. Toque em {{Cadastrar veículo}}, digite a **placa** (ex.: ABC1D23) e escolha o **tipo** (carro, moto, utilitário ou outro).
3. Se quiser, preencha a **marca e modelo** e a **cor**.
4. Toque em {{Cadastrar veículo}} para salvar. A portaria e a administração veem na hora.

## Tirar

Vendeu o carro? Toque em {{Tirar da unidade}} no cartão dele e confirme.

>! A **vaga** de garagem é definida pela administração. Placa já cadastrada em outra unidade do condomínio não entra: fale com a administração pelo [Chamado](artigo:abrir-um-chamado-pelo-app).
