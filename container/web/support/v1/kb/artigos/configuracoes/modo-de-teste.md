---
codigo:
titulo: Modo de teste (Studio)
resumo: Como ligar e desligar o modo de teste do sistema sem mexer no .env. Com ele ligado, todo e-mail vai só para a caixa de teste. A aba também pausa a fila, desliga as notificações no celular, mostra os bancos no sandbox e liga as notas fiscais.
categoria: configuracoes
rota: /studio/settings
menu: Studio > Sistema > Configurações > Modo de teste
icone: list-outline
situacao: guia
relacionados: configuracao-geral-do-sistema, fila-de-avisos, integracoes
palavras: sandbox, modo de teste, caixa de teste, produção, e-mail de teste, homologação, push, notificação, nfse, nota fiscal, env
manual: sim
rascunho: nao
---

A aba **Modo de teste** fica em Studio › Configurações. Ela troca o sistema entre **teste** e **produção** sem ninguém precisar editar o arquivo `.env` do servidor. Só o **Admin global** vê e muda a aba. Toda mudança fica na auditoria.

```tela studio-modo-de-teste
rota: /!/studio/settings#testmode
legenda: Aba Modo de teste nas Configurações do Studio
```

## E-mails do sistema

- **Modo de teste dos e-mails**: ligado, **todo** e-mail que o sistema manda vai só para a caixa de teste, com **[TESTE]** no começo do assunto. Isso vale para convites, boas-vindas, criação e recuperação de senha, código de 2FA, boletos, avisos, chamados e propostas. Desligado, cada e-mail vai para quem deve receber.
- **Caixa de teste**: o endereço que recebe tudo enquanto o modo de teste estiver ligado. Se a caixa não for preenchida aqui, vale a do `.env` (`ERP_MAIL_SANDBOX_TO`).
- **Enviar a fila de e-mails**: desligado, os e-mails ficam parados na fila e nada sai. Ao ligar de novo, eles saem na ordem.

Todo e-mail enviado aparece em **Studio › Notificações**, já enviado ou com o erro. Isso vale para os da fila e também para os que saem direto, como as boas-vindas e o link de senha. O conteúdo de um envio direto não fica guardado, porque pode levar um link de acesso. Para mandar de novo, refaça a ação na tela de origem.

>! No **laboratório**, o modo de teste fica sempre ligado. Nenhum e-mail do laboratório vai para um endereço real.

Os links dos e-mails (convite do morador, senha, boleto, atraso, prestação de contas e comunicado) usam o endereço do ambiente em que foram enviados. No laboratório eles abrem o próprio laboratório, por exemplo `https://www.connect.lab/convite`; na produção, o domínio do site. Um convite enviado antes desta correção ainda leva para o domínio do site: reenvie o convite.

## Passar para produção

1. No servidor de produção, o `.env` precisa ter **uma vez só** a linha `ERP_MAIL_DELIVERY=production`. Ela é a trava que permite o envio de verdade.
2. Em {{Modo de teste}}, desligue **Modo de teste dos e-mails**.
3. Na janela que abre, digite **PRODUÇÃO**, informe a sua senha e clique em {{Passar para produção}}.

Para voltar ao teste, basta ligar a chave de novo. A volta vale na hora e não pede senha.

>! Cinco senhas erradas seguidas bloqueiam a troca por 10 minutos.

## Bancos

Cada banco aparece com a sua situação. Hoje o **Banco Inter**, o **Sicoob** e a **CondoConta** funcionam só no **sandbox**. A chave de cada um fica travada porque o sistema ainda não tem a produção de nenhum banco. Cada banco passa antes por certificado de produção, homologação e aprovação. As credenciais de cada conta continuam em ERP › Integrações.

## Outras chaves

- **Notificações no celular do morador** e **Notificações nos apps da equipe**: desligadas, os avisos só ficam registrados e nada chega ao celular. Para ligar, o servidor precisa ter o envio pronto no `.env`: `CONNECT_RESIDENT_PUSH=expo` e `TEAM_PUSH_DELIVERY=expo`.
- **Notas fiscais (NFS-e)**: é a mesma chave de ERP › Configurações › Financeiro.
- **Notas fiscais em produção**: com ela desligada, as notas dos condomínios vão para a produção restrita da Receita (teste, sem valor fiscal). Só pode ser ligada no servidor de produção; no laboratório fica travada. Veja [Nota fiscal do condomínio](artigo:nota-fiscal).

Ligar qualquer coisa que sai de verdade pede **PRODUÇÃO** e a sua senha.

>> Servidor de e-mail e e-mail de teste: [Configuração geral do sistema](artigo:configuracao-geral-do-sistema)
