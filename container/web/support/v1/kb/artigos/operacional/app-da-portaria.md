---
codigo: CN-014
titulo: App da portaria (tablet e celular)
resumo: O app Connect Portaria fica no tablet ou celular da portaria do prédio. O porteiro entra com um PIN, registra visitantes, prestadores e encomendas, escreve no livro da portaria e abre ocorrências, e tudo cai na hora nas telas da Portaria do ERP.
categoria: operacional
rota: /operacional/app-da-portaria
menu: Portaria > App da portaria
icone: shield-checkmark-outline
situacao: funciona
relacionados: registro-de-acessos, previsao-de-visita, entregas, achados-e-perdidos, ocorrencias
palavras: portaria, porteiro, tablet, celular, app, aplicativo, visitante, prestador, encomenda, entrega, PIN, código, ativação, livro da portaria, turno
manual: sim
rascunho: nao
---

O **Connect Portaria** é o aplicativo que fica no **tablet ou celular da portaria** do prédio. O porteiro usa o app para liberar visitantes, receber encomendas, passar o turno e abrir ocorrências. Tudo o que ele grava aparece na hora nas telas da Portaria do ERP.

Nesta tela, [[Portaria > App da portaria]], a equipe da Connect ativa o aparelho e cadastra os porteiros de cada prédio.

```tela erp-app-portaria
rota: /operacional/app-da-portaria
condominio: residencial-jardim-das-acacias
legenda: Tablets e porteiros do app da portaria
1: menu | Portaria > App da portaria no menu lateral
```

## Ao abrir o app

O app abre com uma animação curta, igual à dos outros apps da Connect: no vinho, com o floral da Connect, a marca da Connect gira e some, entra o **escudo dourado** do ícone e aparece **Portaria**. Leva cerca de 2 segundos e some sozinha. Com **Reduzir movimento** ligado no celular, aparece só o símbolo, sem movimento.

## Quem usa

- **Equipe da Connect** (Administrador global, Gerente e Operador): ativa e desliga aparelhos e cadastra porteiros, por esta tela.
- **Porteiro**: só usa o app. Ele **não ganha conta no ERP**, não tem e-mail nem senha e não vê nenhuma outra tela. Entra no app com um **PIN de 4 números**.

> Escolha o condomínio na barra superior antes. Aparelhos e porteiros são de cada prédio.

## Ativar o tablet da portaria

1. Em **Aparelhos**, dê um nome (por exemplo, "Tablet do balcão") e, se o prédio tiver mais de uma portaria, escolha qual.
2. Toque em {{Criar aparelho e gerar código}}. Aparece um **código de 8 letras e números**, como ABCD-EF23.
3. No tablet, abra o app **Connect Portaria** e digite o código. Pronto: o tablet fica preso a este condomínio.

>! O código aparece **uma vez só** e vale **24 horas**. Perdeu? Desligue o aparelho e crie outro.

Para tirar um aparelho de uso (tablet quebrado, roubado ou trocado), toque em {{Desligar}}. O app dele volta na hora para a tela de ativação e o turno aberto termina.

## Cadastrar os porteiros

Em **Porteiros**, informe o **nome curto** (como ele é chamado) e um **PIN de 4 números**, e toque em {{Cadastrar porteiro}}. Passe o PIN só para o porteiro.

- PIN fácil, como 1111 ou 1234, é recusado.
- Errou o PIN 5 vezes, o porteiro fica **travado por 15 minutos**. Para destravar na hora, troque o PIN em {{Trocar PIN}}.
- Quem saiu do prédio: toque em {{Desativar}}. Ele some do app na hora.

## O que o porteiro faz no app

- **Entrar no turno**: toca no nome dele e digita o PIN. O turno vale até 14 horas. Em {{Passar o turno}}, o próximo porteiro entra com o PIN dele.
- **Chegou visitante**: busca a unidade e vê quem a unidade já liberou para hoje, quem tem acesso liberado e quem está **bloqueado**. Toca na pessoa e em {{Liberar entrada}}. A entrada vai para [Registro de acessos](artigo:registro-de-acessos) e a visita prevista fica realizada.
- **Prestador e entregador**: mesma coisa, com o tipo escolhido no alto.
- **Saída**: em **Visitas**, a lista "Dentro agora" tem o botão {{Saída}}.
- **Chegou encomenda**: escolhe a unidade, o destinatário e a transportadora, e o código de rastreio se quiser. A encomenda aparece em [Entregas](artigo:entregas) e no app do morador, na parte de encomendas.
- **Retirada**: em **Encomendas**, toca na encomenda, informa quem levou e confirma.
- **Livro da portaria**: anotações do turno para quem entra depois (portão com defeito, recado da administração).
- **Ocorrência**: assunto e o que aconteceu. Vira **chamado OCO no SAC**, com origem "App Portaria", e aparece em [Ocorrências](artigo:ocorrencias).
- **Achados e perdidos**: guarda o item e marca a devolução.

## Dados pessoais (LGPD)

- Do visitante, o app guarda só **nome, unidade e horário**. Documento e placa são opcionais: preencha só quando o condomínio exige.
- O app **não tira foto** do visitante e **não mostra o telefone** do morador ao porteiro.
- Documento de visitante aparece com parte escondida.
- Entradas e saídas ficam **sem nome, documento e placa depois de 1 ano**, e o livro da portaria é apagado depois de 1 ano. Isso roda sozinho todo dia.

>> Tudo sobre a portaria no ERP: [Registro de acessos](artigo:registro-de-acessos), [Previsão de visita](artigo:previsao-de-visita) e [Entregas](artigo:entregas)

## O que acontece por trás

Quando você usa esta tela, o sistema faz o seguinte:

- O código de ativação aparece uma vez só e vale 24 horas. Ativado, o aparelho fica preso ao condomínio escolhido na barra superior.
- Porteiro não é usuário do ERP: não tem e-mail nem senha e não vê nenhuma outra tela. PIN errado 5 vezes trava o porteiro por 15 minutos.
- O que o porteiro grava no app cai em Registro de acessos, Previsão de visita, Entregas, Achados e perdidos e Ocorrências (chamado OCO no SAC).
- Desligar o aparelho ou desativar o porteiro derruba o turno aberto na hora. Entradas e saídas e o livro da portaria são apagados depois de 1 ano.
