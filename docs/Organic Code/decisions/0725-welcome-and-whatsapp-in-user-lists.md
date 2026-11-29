# 0725 — Reenviar boas-vindas e chamar no WhatsApp nas listas de usuários

- Status: aceita
- Data: 29/11/2026
- Pedido: Djalma, thread "Enviar boas-vindas a novos usuários"

## Contexto

Os botões de boas-vindas da equipe (ADR 0710) só existiam na ficha de cada pessoa, em ERP › Configurações ›
Usuários do Sistema. Djalma pediu o botão **Reenviar boas-vindas** na própria lista de usuários do ERP e do Studio,
e um botão para chamar a pessoa direto no WhatsApp.

## Decisão

- **ERP, Usuários do Sistema (lista)**: em cada linha que você pode administrar (papel abaixo do seu, no seu
  escopo), {{Reenviar boas-vindas}} manda o mesmo e-mail de criar a senha da ficha (StaffAccounts::passwordLink,
  POST /api/v1/erp-users/{id}/password-link, link de 72 horas), com a pergunta de confirmação de sempre. O ícone de
  conversa abre `https://wa.me/<número>` em branco, sem texto e sem link de senha, só quando o celular está marcado
  como WhatsApp. ErpAccess::users() devolve `whatsapp` (endereço ou null).
- **Studio, Usuários do sistema (lista)**: os mesmos dois ícones. Reenviar boas-vindas é a ação `welcome` do
  POST /user/{id} (CSRF, permissão users.manage, 10 envios a cada 10 minutos) e chama o mesmo
  StaffAccounts::passwordLink, que confere de novo o papel e o escopo. Só aparece para a equipe
  (StaffAccounts::ROLES) com papel abaixo do seu. Morador continua recebendo o convite em Proprietários e
  inquilinos (ADR 0710), não por aqui.
- O e-mail não muda: é o `staff-welcome` de sempre. A correção da entrega em sandbox fica com a thread do sandbox.

## Consequências

- Nenhum e-mail novo e nenhum dado novo guardado. O número completo aparece no link só para quem administra a pessoa.
- O link de senha pelo WhatsApp continua só na ficha (gera token), para não criar link de senha com um clique na lista.
