---
codigo:
titulo: Conferir se uma certidão de débitos é verdadeira
resumo: Como qualquer pessoa, como um comprador, um cartório ou uma imobiliária, confere no site da Connect se uma certidão de débitos ou outro documento do condomínio é verdadeiro, pelo código impresso no rodapé.
categoria: site-e-atendimento
rota:
menu: Site > Verificar certidão
icone: shield-checkmark-outline
situacao: guia
relacionados: pedir-a-cnd-pelo-app, certidao-de-debitos
palavras: certidão, CND, nada consta, débitos, verificar, autenticidade, código de verificação, cartório, imobiliária, venda
rascunho: nao
---

Toda certidão e declaração que a Connect emite tem um **código de verificação** no rodapé. Com ele, qualquer pessoa confere no site se o documento é verdadeiro e se ainda vale.

```tela site-certidao
rota: /!/verificar-certidao-debitos
sessao: nenhuma
legenda: Verificar certidão ou documento
1: #verify-code | Código do rodapé do documento
2: form.ajax_off button | Botão {{Verificar}}
```

## Passo a passo

1. Abra a página **Verificar certidão** (`/verificar-certidao-debitos`). O endereço também vem impresso no documento.
2. Digite o **código de verificação** do rodapé, no formato XXXX-XXXX-XXXX-XXXX.
3. Clique em {{Verificar}}.

Se o documento é verdadeiro, aparecem o **tipo**, a **data de emissão** e o **condomínio**. Se o código não existe ou o documento foi cancelado, a página avisa.

>! A certidão de débitos só é emitida pela equipe da Connect, nunca com débito em aberto. O morador pede pelo app, em **Documentos**.
