# 0710 — Enviar boas-vindas por e-mail ou pelo WhatsApp e a marcação "É WhatsApp" do telefone

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026, thread "Enviar boas-vindas a novos usuários": botão de boas-vindas no cadastro e na lista
  de proprietários e inquilinos, por e-mail e pelo WhatsApp; no telefone, marcar que é WhatsApp.
- Usa: ADR 0090 e 0093 (convite do morador), 0112 (token depois do `#`), 0601 (os cinco e-mails do morador), 0691
  (contas da equipe e link de senha de 72 horas). Número: 0708 e 0709 estão em branches de outras threads.

## Contexto

Antes desta decisão:

- **Equipe da Connect:** ao criar a conta em Configurações › Acesso › Usuários do Sistema, sai na hora o e-mail com o
  link de criar a senha (72 horas); a ficha tem "Enviar link de senha".
- **Proprietário e inquilino:** cadastrar não manda nada. O convite do app só saía pela tela AP-152 (Criação de
  usuários para moradores), que só o Administrador global usa (`erp.access_admin.manage`). Do cadastro ou da lista de
  Proprietários e inquilinos não dava para mandar, e a lista não mostrava quem já tinha entrado.

## Decisão

1. **Boas-vindas = o convite de sempre.** Não há e-mail novo para o morador: a regra dos cinco e-mails (ADR 0601,
   `ResidentEmailPolicy::ALLOWED`) continua igual. Por e-mail, `ResidentInvitations::invite()` com uma pessoa só, pela
   outbox.
2. **WhatsApp sem API.** O servidor não manda nada pelo WhatsApp. `ResidentInvitations::inviteByLink()` cria o convite
   (mesmas regras: ativo, e-mail e CPF/CNPJ válidos, teto do dia, um pendente por morador) **sem** o evento da outbox,
   porque a entrega do e-mail trocaria o token. A API devolve `https://wa.me/55DDDNUMERO?text=...` e a tela abre o
   WhatsApp de quem clicou, na conversa e com o texto pronto; a pessoa da equipe confere e aperta enviar. Sem conta
   do WhatsApp Business, sem custo e sem operador de dados novo.
3. **Texto curto.** Só o primeiro nome, o condomínio (ou o papel, para a equipe) e o link. Nada de CPF, e-mail,
   unidade ou valor. O token vai depois do `#` (ADR 0112) e não entra na auditoria nem no log.
4. **Quem manda.** Quem cadastra pessoas: `erp.residents.view` e `erp.residents.manage` (Gerente, Operador, Atendente e
   Admin global, conforme o papel). A tela AP-152, em lote, continua só para quem tem `erp.access_admin.manage`.
5. **Ninguém recebe nada sozinho.** No cadastro novo, o grupo "Boas-vindas" vem em "Não enviar agora". "Enviar por
   e-mail ao salvar" manda e volta para a lista; "Enviar pelo WhatsApp ao salvar" abre a ficha com o aviso para
   clicar em "Abrir no WhatsApp" (o navegador bloqueia janela aberta sem clique).
6. **Situação na lista e na ficha.** Coluna "Acesso ao app": Sem acesso, Convite enviado, Convite vencido ou Já
   entrou (`ResidentWelcome::state`, a partir de `erp_residents.user_id` e do convite mais recente). Quem já entrou não
   tem botão (esqueceu a senha = "Esqueci a senha" no app).
7. **"É WhatsApp".** Migration `20261129_1600_phone_whatsapp`: `erp_residents.phone_whatsapp` e
   `users.phone_cell_whatsapp` (tinyint, 0 de começo). No cadastro de pessoas, a caixa fica ao lado do Telefone e exige
   o telefone. Na ficha da equipe, a caixa fica abaixo do Celular e libera "Enviar pelo WhatsApp", que gera o link de
   senha de 72 horas (`StaffAccounts::whatsappLink`, o anterior deixa de valer).
8. **API.** `GET|POST /api/v1/resident-welcome/{id}` (`{channel: email|whatsapp}`) e
   `POST /api/v1/erp-users/{id}/password-link/whatsapp`, com limite de envios por sessão. OpenAPI atualizado.

## Consequências

- A equipe manda as boas-vindas da própria lista e vê quem falta entrar no app.
- O envio por WhatsApp sai do número de quem clicou. A Connect pode depois trocar por um número oficial sem mudar a
  tela: basta a API devolver outro endereço.
- Ícones novos `mail` e `chat` (traço próprio, sem a marca do WhatsApp).
- Testes: `ResidentWelcomeTest` (unidade: número, texto, situação, o que falta) e `ResidentWelcomeIntegrationTest`
  (marca exige telefone, e-mail pela outbox, WhatsApp sem outbox com token que abre o convite e some do log, mandar de
  novo cancela, fora do escopo = 404, quem já entrou = 409, link de senha da equipe pelo WhatsApp).
- Prints da Central de Ajuda de Proprietários e inquilinos ainda com a tela anterior: regerar com
  `bash tools/help/prints.sh --only proprietarios-e-inquilinos` no Mac.
