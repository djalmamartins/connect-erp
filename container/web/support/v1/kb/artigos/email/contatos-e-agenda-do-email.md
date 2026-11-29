---
codigo:
titulo: Contatos e agenda do E-mail Connect
resumo: Guardar contatos e marcar compromissos na agenda do E-mail Connect. Eles ficam no próprio webmail e não aparecem sozinhos no celular.
categoria: email
rota:
menu: E-mail > Contatos / Agenda
icone: calendar-outline
situacao: guia
relacionados: entrar-no-email-connect, caixa-de-entrada-e-pastas-do-email
palavras: contatos, catálogo de endereços, agenda, calendário, compromisso, evento, reunião, assembleia
rascunho: nao
---

O E-mail Connect tem **Contatos** e **Calendário** no menu da esquerda.

## Contatos

```tela email-contatos
sistema: webmail
rota: /?_task=addressbook
legenda: Contatos do E-mail Connect
1: #taskmenu a.contacts | Contatos no menu
```

- Para guardar alguém, toque em **Criar** e preencha nome e e-mail.
- Quem recebe e-mail seu entra sozinho em **Destinatários coletados**, e o endereço aparece como sugestão quando você escreve.
- Para trazer contatos de outro lugar, use **Importar** com um arquivo vCard (.vcf) ou CSV.

## Agenda

```tela email-agenda
sistema: webmail
rota: /?_task=calendar
legenda: Agenda da semana
1: #taskmenu a.calendar | Calendário no menu
```

1. Toque em **Calendário**. Ele abre na semana atual, das 8h às 18h em destaque.
2. Toque e arraste num horário (ou use **Criar**) para marcar um compromisso, como uma assembleia ou uma vistoria.
3. Dê um nome, ajuste data e horário e toque em {{Salvar}}.

>! A agenda e os contatos ficam **guardados no webmail**, não na Hostinger. Eles não aparecem sozinhos no app de e-mail ou no calendário do celular. Para tarefas e visitas da equipe, use o [Meu Dia](artigo:criar-uma-tarefa-no-meu-dia).
