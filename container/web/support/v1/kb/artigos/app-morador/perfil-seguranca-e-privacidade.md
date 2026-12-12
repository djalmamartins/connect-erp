---
codigo:
titulo: Perfil, verificação em duas etapas e privacidade
resumo: O que o morador faz no Perfil do app: trocar a foto, rever as dicas, ligar a verificação em duas etapas, escolher se recebe novidades, pedir cópia ou exclusão dos dados, trocar de unidade e sair.
categoria: app-morador
rota:
menu: App do morador > Perfil
icone: person-circle-outline
situacao: guia
relacionados: entrar-no-app-do-morador, primeiro-acesso-no-app-do-morador
palavras: excluir conta, perfil, foto, sair, trocar unidade, duas etapas, 2FA, autenticador, privacidade, LGPD, meus dados, excluir dados, novidades
rascunho: nao
---

```tela app-morador-perfil
app: morador
rota: /perfil
legenda: Perfil do morador
1: text=Lúcia Andrade >> nth=0 | Toque na foto para trocar ou remover
2: text=Verificação em duas etapas | Proteção a mais na entrada
3: text=Privacidade e meus dados | Termos, novidades e pedidos sobre os dados
4: text=Trocar de unidade | Para quem tem mais de uma unidade
5: text=Sair >> nth=-1 | Sai do app neste aparelho
```

## Foto

Toque na foto para tirar outra, escolher da galeria ou remover.

## Verificação em duas etapas

É opcional para o morador. Ligada, além da senha o app pede um código de 6 números que muda a cada 30 segundos, gerado por um app autenticador (Google Authenticator, Microsoft Authenticator e outros). Guarde os **códigos de recuperação** que aparecem ao ligar: eles servem se você trocar de celular.

## Privacidade e meus dados

```tela app-morador-privacidade
app: morador
rota: /privacidade
legenda: Privacidade e meus dados
1: text=Ler os Termos de Uso | Os termos aceitos e a data
2: text=Quero receber novidades | Liga ou desliga as novidades
3: text=Quero uma cópia dos meus dados | Pedido de acesso aos dados (LGPD)
```

- **Novidades**: ligue ou desligue quando quiser. Os avisos do condomínio (boleto, assembleia, encomenda) chegam de qualquer jeito.
- **Pedir sobre meus dados**: cópia, correção ou exclusão. O pedido vira chamado com protocolo e a resposta chega em até 15 dias. Dados que a lei manda guardar (por exemplo, a contabilidade do condomínio) não podem ser apagados; nesse caso, a resposta explica o motivo.

- **Excluir minha conta**: apaga o acesso na hora, com a senha e a palavra EXCLUIR.

>> Passo a passo: [Excluir minha conta do app do morador](artigo:excluir-minha-conta)

## Sair

{{Sair}} encerra a sessão só neste aparelho. Para sair de todos de uma vez, use a opção de segurança na versão do computador.
