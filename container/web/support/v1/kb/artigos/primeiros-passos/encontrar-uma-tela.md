---
codigo:
titulo: Encontrar uma tela pelo menu ou pela pesquisa
resumo: Como usar o menu lateral, a troca de sistema (Studio, ERP, Help Desk), a pesquisa de páginas (Ctrl + K), as notificações e o botão de ajuda que abre o tutorial da tela em que você está.
categoria: primeiros-passos
rota: /dashboard
menu:
icone: navigate-outline
situacao: guia
relacionados: escolher-o-condominio, pedir-ajuda, dashboard
palavras: menu, trocar de sistema, ambientes connect, nova aba, suporte, central de ajuda, studio, help desk, pesquisar página, aviso de sucesso, salvo com sucesso, atalho, ctrl k, ajuda desta página, notificações, navegação
manual: sim
rascunho: nao
---

Todas as telas do ERP Connect Condomínios ficam no **menu lateral**, separadas por assunto: Condomínios, Cadastros, Financeiro, Cobrança, Prestação de contas e assim por diante.

## O menu lateral e a barra superior

```tela menu-geral
rota: /dashboard
condominio: residencial-jardim-das-acacias
legenda: Menu lateral e barra superior
1: .erp-nav | Menu lateral com os assuntos do sistema
2: [data-erp-navsearch-toggle] | Pesquisar páginas
3: .erp-navbar__actions summary[aria-label="Suporte"] | Suporte: ajuda desta página e chamados
4: .erp-navbar__actions summary[aria-label^="Notificações"] | Notificações
5: .erp-user-chip | Seu nome: perfil e {{Sair}}
```

- Clique no nome de um assunto para abrir as telas dele. A tela aberta fica destacada no menu.
- Nos tutoriais desta Central, o caminho no menu aparece assim: [[Cadastros > Unidades]].
- No celular, o menu fica escondido no botão de três linhas, no canto superior esquerdo.

## Trocar de sistema

No alto do menu lateral, o quadro **ERP / Connect Condomínios** mostra em que sistema você está. Clique nele para abrir **Ambientes Connect** e ir para outro sistema da Connect sem entrar de novo:

- **Studio**: conteúdo do site, usuários e configurações.
- **ERP**: a gestão dos condomínios (este sistema).
- **SAC**: a fila de chamados da equipe.
- **Moradores**: o aplicativo do morador.
- **Talk**: o atendimento por WhatsApp, para quem atende por lá.
- **Suporte**: esta Central de Ajuda, com os tutoriais de todas as telas.
- **Site**: o site institucional.

Cada pessoa vê só os sistemas liberados para ela: quem tem acesso ao ERP e ao SAC vê só o ERP e o SAC. O **Suporte** e o **Site** aparecem para todo mundo. Ao clicar em outro sistema, ele abre numa **nova aba** e o sistema em que você estava continua aberto.

Cada sistema aparece com o próprio ícone, o mesmo da aba do navegador ou do app no celular: o pino dourado no verde-escuro para o ERP, o pino branco no roxo para o Studio, o fone dourado para o SAC, o pino dourado no branco para Moradores e para o site, o pino dourado no verde-claro para o Suporte e o "Talk" no cinza para o Talk. O sistema em que você está fica destacado e marcado **Atual**. O quadro é o mesmo no ERP, no Studio e no Help Desk; só a cor muda (verde no ERP, roxo no Studio, azul no Help Desk).

```tela menu-ambientes
rota: /dashboard
condominio: residencial-jardim-das-acacias
legenda: Troca de sistema aberta
antes: clicar .cx-envswitch__toggle
antes: esperar 300
1: .cx-envswitch__toggle | Sistema em que você está: clique para trocar
2: .cx-envswitch__panel | Ambientes Connect: escolha o sistema
3: .cx-envswitch__item.is-current | Sistema atual
```

> Também dá para abrir pelo teclado: com o quadro em foco, aperte a seta para baixo, escolha com as setas e aperte **Enter**. **Esc** fecha.

## Pesquisar uma página

Quando você não lembra em que assunto está uma tela, pesquise pelo nome:

1. Clique na lupa da barra superior, ou aperte **Ctrl + K** (no Mac, **⌘ + K**).
2. Digite parte do nome, por exemplo `boleto` ou `acordo`.
3. Clique no resultado, ou use as setas e aperte **Enter**.

```tela menu-pesquisa
rota: /dashboard
condominio: residencial-jardim-das-acacias
legenda: Pesquisa de páginas aberta
antes: clicar [data-erp-navsearch-toggle]
antes: preencher #erp-navsearch-panel input => boleto
antes: esperar 400
1: #erp-navsearch-panel | Digite o nome da tela e escolha o resultado
```

> A pesquisa procura só os nomes das telas. Para achar um morador, uma unidade ou uma fatura, use o campo de busca dentro da própria lista.

## Ajuda desta página

O ponto de interrogação na barra superior abre o menu **Suporte**:

- **Ajuda desta página** abre o tutorial da tela em que você está, com os prints e o passo a passo. Se a tela ainda não tiver tutorial, abre a página inicial da Central de Ajuda.
- **Abrir chamado** e **Meus chamados** levam aos seus chamados com a equipe da Connect.

```tela menu-suporte
rota: /dashboard
condominio: residencial-jardim-das-acacias
legenda: Menu Suporte aberto
antes: clicar .erp-navbar__actions summary[aria-label="Suporte"]
antes: esperar 300
1: .erp-dropdown__item:has-text("Ajuda desta página") | Tutorial da tela atual
2: .erp-dropdown__item:has-text("Abrir chamado") | Abrir um chamado
```

>> Veja também [Como pedir ajuda e abrir um chamado](artigo:pedir-ajuda).

## Quando você salva

Os avisos do sistema aparecem no canto superior direito, cada um com a sua cor:

- **Sucesso** (verde): o cadastro ou a alteração deu certo. A marca da Connect se apaga, vira uma bolinha que desenha um check, e o texto diz o que foi feito, por exemplo "Fornecedor cadastrado com sucesso.".
- **Atenção** (amarelo): algo precisa da sua atenção, por exemplo a sessão que expirou.
- **Erro** (vermelho): não deu certo. O texto explica o que precisa ser corrigido.
- **Informação** (azul): um recado, sem nada para corrigir.

Os avisos somem sozinhos em alguns segundos. Enquanto o mouse está em cima, o aviso não some. Para fechar antes, clique no **X** ou aperte **Esc**.
