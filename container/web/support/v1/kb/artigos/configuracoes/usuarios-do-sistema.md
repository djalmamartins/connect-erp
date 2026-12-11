---
codigo: AP-149
titulo: Usuários do sistema
resumo: Crie e edite as contas da equipe da Connect sem ir ao Studio: dados, foto, endereço, papel, condomínios e o que cada pessoa abre no ERP, no SAC, no Talk e em cada parte do Studio.
categoria: configuracoes
rota: /configuracoes/usuarios-do-sistema
menu: Configurações > Acesso > Usuários do Sistema
icone: list-outline
situacao: funciona
relacionados: permissoes-de-usuarios, administrativo, usuarios-de-imobiliarias
palavras: usuários do sistema, criar usuário, ativa, inativa, ativar conta, inativar, nova conta, equipe, papel, perfil, condomínios, studio, sac, talk, bloquear, senha, 2fa, foto, câmera, endereço, nascimento, gênero, AP-149
rascunho: nao
manual: sim
---

## Para que serve

É aqui que se faz toda a gestão da equipe, sem precisar entrar no Studio: criar a conta, preencher os dados, a foto e o endereço, escolher o papel e os condomínios, mandar o link de senha, zerar o 2FA, bloquear e escolher, pessoa a pessoa, o que cada uma abre no ERP, no SAC (Help Desk e app Connect SAC), no Talk e em cada parte do Studio.

## Onde fica

No menu lateral, abra [[Configurações > Acesso > Usuários do Sistema]]. Com um condomínio na barra superior, a lista mostra só quem acessa aquele condomínio.

```tela usuarios-do-sistema
rota: /configuracoes/usuarios-do-sistema
condominio: residencial-jardim-das-acacias
legenda: Tela Usuários do Sistema
1: menu | Usuários do Sistema no menu lateral
2: main [data-erp-access] | Nova conta, ficha da pessoa e a lista de usuários
```

## O que cada papel abre

Todos os papéis da equipe entram no ERP, no SAC e no Talk. O Studio não vem pelo papel (só o Administrador global tem tudo): você libera por pessoa, parte por parte.

- **Administrador global**: tudo, em todos os condomínios.
- **Gerente**: todo o ERP dos condomínios ligados, sem mexer em usuários, permissões e configurações.
- **Auxiliar administrativo**: o Financeiro e o Operador juntos, para quem faz as duas coisas.
- **Financeiro**: lançamentos, faturas, boletos, cobrança, acordos e fechamento.
- **Operador**: cadastros e rotina, vistorias e chamados, sem financeiro.
- **Atendente**: chamados e atendimento aos moradores; consulta boletos sem alterar.

## Como criar a conta de uma pessoa

1. Abra **Nova conta da equipe**.
2. Preencha nome, sobrenome, e-mail (o e-mail é o login) e CPF. O celular é opcional; se ele for WhatsApp, marque **É WhatsApp** logo abaixo.
3. Escolha o **Papel** e marque os condomínios que a pessoa vai ver. Enquanto não houver nenhum condomínio cadastrado, o Administrador global cria a conta sem marcar e marca depois na ficha da pessoa.
4. Clique em {{Criar conta}}.

A pessoa recebe um e-mail com o botão **Criar minha senha**. O link vale 72 horas; se vencer, abra a ficha dela e clique em {{Enviar boas-vindas}}. Ninguém digita a senha de outra pessoa.

### Conta ativa e inativa

A conta nova nasce **Inativa** e aparece assim na lista de usuários. Ela fica **Ativa** sozinha quando a pessoa cria a senha pelo link de boas-vindas. Conta inativa não entra no ERP, no SAC, no Talk, no Studio nem nos apps: quem tenta entrar vê "Sua conta está inativa. Fale com a administradora para ativar o acesso."

No Studio, em **Usuários**, o campo **Status** da pessoa também ativa ou inativa a conta. Ao inativar, a pessoa sai na hora de todas as sessões e apps. O "Esqueci a senha" troca a senha, mas não ativa uma conta inativa; para reativar, mande as boas-vindas de novo ou mude o status no Studio.

Na própria lista de usuários, cada pessoa que você administra tem {{Reenviar boas-vindas}}, que manda de novo esse e-mail, e, com o celular marcado como WhatsApp, o ícone de conversa, que abre o WhatsApp já na conversa com ela, sem texto pronto.

Com o celular marcado como WhatsApp, a ficha também tem {{Enviar pelo WhatsApp}}: abre o WhatsApp de quem clicou, já na conversa com a pessoa e com o texto de boas-vindas e o link de senha (72 horas). Confira e aperte enviar. O sistema não manda nada pelo WhatsApp sozinho.

## A ficha da pessoa

Na lista **Usuários**, clique em {{Ver}} na linha da pessoa. No alto ficam a foto, o nome, o papel, o e-mail, o celular e a data em que a conta foi criada. Embaixo, a ficha tem abas:

- **Dados**: nome, sobrenome, e-mail, CPF, celular (com **É WhatsApp**), papel, data de nascimento e gênero. Clique em {{Salvar dados}}.
- **Endereço**: CEP, rua, número, complemento, bairro, cidade e UF. Clique em {{Salvar endereço}}. É o mesmo endereço do Studio.
- **Condomínios**: marque e desmarque e clique em {{Salvar condomínios}}.
- **Acessos por sistema**: escolha para cada linha **Segue o papel**, **Liberar** ou **Bloquear**. Grava na hora.
- **Senha e conta**: link de senha, WhatsApp, 2FA e bloqueio (abaixo).

Depois de salvar, a página volta na mesma aba.

```tela usuarios-do-sistema-ficha
rota: /configuracoes/usuarios-do-sistema
antes: clicar main a[href*="usuario="] >> nth=0
recorte: main #ficha
legenda: Ficha da pessoa, com a câmera na foto e as abas
1: main #ficha .erp-avatar--head | Foto da pessoa: na ficha de quem você pode editar, a câmera no canto troca ou remove a foto
2: main #ficha [role=tablist] | Abas Dados, Endereço, Condomínios, Acessos e Senha e conta
```

### Foto da pessoa

Clique na **câmera** no canto da foto, no alto da ficha, e escolha {{Trocar a foto}} (abre o Finder ou o Explorador de Arquivos; JPG, PNG ou WebP até 3 MB) ou {{Remover a foto}}. A foto é salva na hora e aparece no lugar das iniciais em todo o sistema.

Exemplo: para um atendente que vai cuidar só do conteúdo do site, deixe ERP, SAC e Talk como estão e escolha **Liberar** em Páginas, Artigos, Mídia, Destaques, Depoimentos e FAQ. A entrada no Studio é liberada junto, e ao entrar ele cai direto em Páginas; o resto do Studio continua fechado para ele.

As telas do ERP, uma a uma, ficam em [[Configurações > Acesso > Permissões de Usuários]] (o link está na ficha).

## Senha, 2FA e bloqueio

- {{Enviar boas-vindas}} manda de novo o e-mail para a pessoa criar ou trocar a senha.
- O Administrador global também vê {{Enviar boas-vindas}} na ficha e na lista de outro Administrador global, que ele não edita: só manda o link, sem mudar dados nem papel.
- {{Enviar pelo WhatsApp}} faz o mesmo pelo WhatsApp (precisa do celular com **É WhatsApp** marcado). Gera um link novo e o anterior deixa de valer.
- {{Zerar 2FA}} aparece quando a pessoa tem o 2FA ligado; no próximo login ela configura de novo.
- {{Bloquear conta}} fecha ERP, SAC, Talk e Studio de uma vez e encerra as sessões abertas. {{Desbloquear conta}} volta tudo como estava pelo papel, com as partes do Studio que estavam liberadas.

Para quem já tinha conta (por exemplo, criada antes no Studio), use **Dar acesso a uma conta que já existe** e marque só os condomínios.

>! Você só mexe em quem tem papel abaixo do seu e nunca na sua própria conta. Só se libera o que você mesmo tem. Tudo fica na auditoria.
