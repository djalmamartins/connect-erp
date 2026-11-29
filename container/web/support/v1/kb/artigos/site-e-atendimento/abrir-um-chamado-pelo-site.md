---
codigo:
titulo: Abrir um chamado pelo site
resumo: Como qualquer pessoa, morador ou não, abre um chamado no SAC da Connect pelo site: pelo botão de atendimento no canto da tela ou pelo formulário Deixe a sua mensagem da Central de Ajuda, com o protocolo na hora.
categoria: site-e-atendimento
rota:
menu: Site > Atendimento > Abrir chamado
icone: chatbubbles-outline
situacao: guia
relacionados: acompanhar-um-chamado-pelo-protocolo, usar-a-central-de-ajuda, pedir-ajuda, abrir-chamado-ou-ocorrencia-no-app
palavras: abrir chamado, SAC, atendimento, fale conosco, mensagem, protocolo, anexo, reclamação, pedido, dúvida
rascunho: nao
---

Não precisa ter login para abrir um chamado. Ele cai no SAC da Connect, ganha um **protocolo** e a resposta chega no seu e-mail. Morador com conta também pode abrir pelo app do morador.

## Pelo botão de atendimento

```tela site-atendimento
rota: /!/suporte/widget
sessao: nenhuma
tamanho: celular
legenda: Janela de atendimento do site
1: text=Abrir chamado | Abre um chamado novo
2: text=Acompanhar protocolo | Consulta um chamado aberto
3: text=Central de Ajuda >> nth=-1 | Tutoriais passo a passo
```

1. Em qualquer página do site ou da Central de Ajuda, clique no **botão de atendimento** (o fone) no canto da tela.
2. Escolha {{Abrir chamado}}.
3. Preencha **nome**, **e-mail**, **assunto** e a **mensagem**. Se tiver foto ou documento, junte em **Anexos**.
4. Clique em {{Enviar chamado}}. O **protocolo** aparece na hora (por exemplo, SAC202611290004).

```tela site-atendimento-abrir
rota: /!/suporte/widget
sessao: nenhuma
tamanho: celular
antes: clicar text=Abrir chamado
legenda: Abrir chamado pela janela de atendimento
1: [data-view=create] input[name=name] | Nome
2: [data-view=create] input[name=email] | E-mail para a resposta
3: [data-view=create] input[name=subject] | Assunto
4: [data-view=create] textarea[name=message] | O que aconteceu
```

> Fora do horário (segunda a sexta, das 8h às 18h), a janela avisa **Estamos fora do horário**. O chamado é respondido no próximo dia útil.

## Pelo formulário da Central de Ajuda

Na página inicial da Central de Ajuda, role até **Deixe a sua mensagem**, preencha e clique em {{Enviar mensagem}}. A mensagem também vira um chamado no SAC. Marque **Aceito resposta por WhatsApp** se preferir a resposta por lá.

>! Não mande senha, número de cartão ou documento pessoal no chamado. A equipe da Connect nunca pede a sua senha.
