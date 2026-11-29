# 0699 — Foto do perfil no lugar das iniciais em todo o sistema (avatar único)

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 28/11/2026 21:24 (Brasília): "Quando o usuário colocar a foto dele, aonde fica o símbolozinho com o
  nome tipo DM, D, JL [...] deveria aparecer em todo o sistema, em todos os sistemas a foto da pessoa, se ela colocar."
- Número: 0698 ficou com a equipe no item do checklist de chegada (PR #782), por isso esta é a 0699. A equipe do item
  (`team`) também mostra a foto.

## Contexto

Cada tela desenhava o círculo de iniciais do seu jeito (uma letra na barra do ERP e no Studio, duas no checklist, uma
nos chamados) e só o menu do Studio e o balão do SAC (ADR 0631) usavam a foto. A foto da equipe já existia em
`users.photo` (enviada em Minha conta no Studio), mas quem só usa o ERP não tinha onde colocar a foto.

## Decisão

1. **Componente único `Source\Support\Avatar`**: `initials()` (primeira letra do primeiro e do último nome: "DM", "D"),
   `url($userId)` (miniatura 160 × 160 de `users.photo` pelo `image()`, ou null), `preload($ids)` (uma consulta por
   página, guardada durante a requisição), `html()` e `forUser()`. Arquivo apagado, miniatura que falha ou erro no
   banco voltam às iniciais; a página nunca cai por causa da foto. A classe de cada tela (`erp-avatar`, `chk-avatar`,
   `erp-ticket-avatar`, `studio-erp-avatar`, `studio-person-avatar`, `app-profile__avatar`) continua dando tamanho e
   cor; `cx-avatar` e `container/shared/assets/avatar/avatar.css` fazem a foto ocupar o círculo.
2. **Onde aparece**: barra e menu lateral do ERP; checklist de chegada (equipe da página, responsável e equipe do item, escolha da equipe e conversa); chamado no
   ERP (quem pediu e cada resposta); Studio e Help Desk (barra, menu lateral, menu do usuário e conversa do chamado);
   menu lateral do app web do morador (a própria foto, que já aparecia no topo).
3. **Apps da equipe**: a API devolve `photo` em `GET /api/v1/team/me` e em `assigned_to` dos chamados (OpenAPI). O
   `PersonAvatar` dos apps do SAC e do Meu Dia mostra a foto ou as iniciais: fila do SAC (responsável), Perfil do SAC
   e Conta do Meu Dia.
4. **Onde colocar a foto**: no ERP, Minha conta (`/seguranca#foto`, "Meu perfil" no menu do usuário e o nome no fim do
   menu lateral), com Escolher foto, Trocar a foto e Remover a foto. JPG, PNG ou WebP até 3 MB, conferido pelo
   conteúdo, regravado em 600 px pelo envio de imagens de sempre (o mesmo do Studio, sem EXIF), só da própria conta,
   CSRF, limite de 20 trocas em 10 minutos, auditoria (`users`, campo `photo`) e a foto anterior apagada do disco.
   No Studio continua em Minha conta.
5. **Morador**: a foto do app do morador continua só dele (ADR 0302): fica fora da pasta pública e não passa pelo
   avatar das telas da equipe. Quem pediu o chamado aparece com a foto só quando é alguém da equipe com foto.

## Consequências

- As iniciais passam a ter duas letras em todo o sistema (antes, uma na barra do ERP e no Studio).
- "Meu perfil" do menu do usuário do ERP leva a Minha conta, e não mais à lista de usuários (que pede permissão).
- Telas novas com pessoa usam `Avatar::forUser()` (PHP) ou `PersonAvatar` (apps), sem círculo próprio.
- Fora do escopo: mostrar a foto do morador para a equipe exigiria rever a ADR 0302 e o aviso de privacidade.
- Testes: `tests/legacy/Unit/AvatarTest.php` e o smoke das telas do ERP; typecheck e Jest dos apps do SAC e do Meu Dia.
