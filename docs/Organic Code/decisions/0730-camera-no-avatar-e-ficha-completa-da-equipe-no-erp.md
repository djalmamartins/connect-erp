# 0730 — Câmera no avatar e ficha completa da equipe no ERP

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 19:54 (Brasília): "queria poder cadastrar usuários da própria Connect dentro do ERP, sem
  precisar ir no Studio ... trazer todas as funções ... a parte da foto do usuário tá muito grande ... tira essa parte de
  foto privada, foto de usuário, e na foto lá em cima da pessoa onde que está o nome ... coloca uma câmerazinha ...
  quando clicar nela você pode alterar a foto" e "faz essa mudança em todos os lugares onde tem usuário e acrescenta
  no ERP também o usuário". Prévia aprovada às 20:03.

## Contexto

Desde a ADR 0691 o ERP (Configurações › Acesso › Usuários do Sistema, AP-149) já cria a conta da equipe e muda dados,
papel, condomínios, acessos de cada sistema, link de senha, 2FA e bloqueio. Faltava o que só o Studio tinha: foto,
data de nascimento, gênero e endereço. A foto, no Studio, ocupava um quadro grande ("Foto privada / Foto do usuário")
ao lado do cadastro; no ERP (Minha conta) e no app do morador também era um quadro próprio.

## Decisão

1. **Câmera no avatar, um componente só.** `Source\Support\PhotoEditor` desenha o avatar do topo (o `Avatar` da ADR
   0699) com uma câmera pequena no canto. Ela abre um menu com "Trocar a foto" (abre o Finder/Explorer e salva na
   hora, com prévia no próprio avatar) e "Remover a foto" (pergunta na modal do sistema). Comportamento em
   `container/shared/assets/avatar/photo-edit.js`, visual em `avatar.css`, carregados pelos layouts do ERP, do Studio
   (e Help Desk) e do app web do morador. Teclado: Enter abre, setas andam, Esc fecha.
2. **Sem o quadro grande** em: perfil do usuário no Studio/Help Desk (o cadastro passa a ocupar a largura toda, em
   três colunas; a aba vira "Dados"), Minha conta do ERP (`/seguranca`) e Perfil do app do morador (que mantém o limite
   de 10 MB e "a foto aparece só para você", ADR 0302).
3. **Troca da foto num lugar só:** `Source\Services\ProfilePhoto` (JPG, PNG ou WebP até 3 MB conferidos pelo conteúdo,
   600 px sem EXIF, foto antiga apagada, auditoria com a origem). Usado por Minha conta, pelo Studio (ações novas
   `photo` e `photo_remove`, sem mexer nos outros dados) e pela ficha do ERP.
4. **Ficha da equipe no ERP em abas** (Dados, Endereço, Condomínios, Acessos por sistema, Senha e conta), com a câmera
   no avatar de quem pode mexer na pessoa (as regras da ADR 0691: só papel menor que o seu, nunca a própria conta).
   Dados ganham data de nascimento e gênero (opcionais, como no Studio); Endereço é o mesmo `app_address` do Studio.
   A aba aberta fica no endereço (`#aba-endereco`) e volta depois de salvar.
5. **API REST junto:** `POST /erp-users/{id}/profile` aceita `datebirth` e `genre` (sem a chave, não mudam);
   `POST /erp-users/{id}/address`; `POST /erp-users/{id}/photo` (multipart, limite de 30 trocas em 10 minutos) e
   `POST /erp-users/{id}/photo/remove`. OpenAPI atualizada.

## Consequências

- O Studio › Usuários continua igual nas permissões; o status Ativo/Inativo do Studio segue lá, e no ERP o equivalente
  é Bloquear conta.
- A sua própria foto continua em Meu perfil (o ERP não deixa mexer na própria conta pela ficha).
- Testes: `tests/legacy/Unit/ProfilePhotoEditorTest.php` (regras e marcação) e `tests/erp/render-smoke.php` (ficha,
  Minha conta). Artigo da Central de Ajuda `configuracoes/usuarios-da-equipe-no-erp` e `primeiros-passos/foto-do-perfil`
  atualizado.
