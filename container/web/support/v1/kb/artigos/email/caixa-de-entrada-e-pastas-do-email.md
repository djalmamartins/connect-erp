---
codigo:
titulo: Caixa de entrada, pastas e escrever e-mail
resumo: Ler e responder e-mails no E-mail Connect, escrever um e-mail novo com anexo e usar as pastas: Rascunhos, Enviados, Spam, Lixeira, Arquivo e as suas.
categoria: email
rota:
menu: E-mail > Caixa de entrada
icone: mail-outline
situacao: guia
relacionados: entrar-no-email-connect, contatos-e-agenda-do-email
palavras: caixa de entrada, enviados, rascunhos, spam, lixeira, arquivo, pasta, anexo, responder, encaminhar, webmail
rascunho: nao
---

Depois de entrar, o E-mail Connect abre a **caixa de entrada**. São três colunas: as pastas à esquerda, a lista de e-mails no meio e o e-mail aberto à direita.

```tela email-caixa
sistema: webmail
rota: /?_task=mail&_mbox=INBOX
legenda: Caixa de entrada com um e-mail aberto
antes: clicar #messagelist tbody tr:first-child td.subject
antes: esperar 1500
1: #taskmenu a.compose | Botão {{Criar email}}
2: #folderlist-content | Pastas da caixa
3: #messagelist | Lista de e-mails (os não lidos ficam em negrito)
```

## Ler e responder

1. Toque num e-mail da lista para abrir.
2. Use {{Responder}}, {{Responder a todos}} ou {{Encaminhar}} na barra de cima do e-mail.
3. As imagens de remetentes desconhecidos ficam escondidas, para proteger a sua caixa. Se confiar no remetente, toque em **Exibir imagens**.

## Escrever um e-mail

```tela email-escrever
sistema: webmail
rota: /?_task=mail&_mbox=INBOX
legenda: Escrever um e-mail novo
antes: clicar #taskmenu a.compose
antes: esperar 1500
1: #compose_to .input-group, #compose_to | Para quem vai
2: #compose-subject | Assunto
3: a.button.attach, #compose-attachments a.attach, button:has-text("Anexar") | Anexar arquivo
```

1. Toque em {{Criar email}}, o botão verde no alto do menu.
2. Preencha **Para**, **Assunto** e o texto. Para anexar, use **Anexar um arquivo**. O tamanho máximo aparece logo acima do botão.
3. Toque em {{Enviar}}. Fechou sem enviar? O e-mail fica em **Rascunhos**.

## As pastas

| Pasta | O que fica nela |
| --- | --- |
| Caixa de entrada | Os e-mails que chegam. |
| Rascunhos | O que você começou e não enviou. |
| Enviados | Cópia de tudo que saiu. |
| Spam | O que parece propaganda ou golpe. Marque um e-mail como **Spam** para levá-lo para lá. |
| Lixeira | O que foi apagado. Esvaziar a lixeira apaga de vez. |
| Arquivo | E-mails guardados com **Arquivar**, fora da caixa de entrada. |

Para criar uma pasta sua (por exemplo, uma por condomínio), vá em **Configurações** > **Pastas** e toque em **Criar**.

>! Desconfie de e-mail pedindo senha, código ou pagamento com urgência, mesmo com nome conhecido. Na dúvida, confirme por telefone antes.
