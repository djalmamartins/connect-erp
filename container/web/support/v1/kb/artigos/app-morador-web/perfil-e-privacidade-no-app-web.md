---
codigo:
titulo: Perfil, segurança e privacidade no app web
resumo: O Perfil do app do morador no computador: dados do cadastro, verificação em duas etapas, avisos, privacidade e pedidos sobre os seus dados (LGPD), instalar no celular e sair.
categoria: app-morador-web
rota:
menu: App do morador web > Perfil
icone: person-circle-outline
situacao: guia
relacionados: entrar-no-app-do-morador-web, verificacao-em-duas-etapas-no-app, perfil-seguranca-e-privacidade
palavras: perfil, foto, dados, duas etapas, 2FA, privacidade, LGPD, meus dados, excluir dados, novidades, instalar no celular, sair
rascunho: nao
---

```tela app-web-perfil
rota: /!/app/perfil
sessao: morador
legenda: Perfil
1: text=E-mail de acesso | Os seus dados de acesso e do cadastro
2: .app-main >> text=Verificação em duas etapas >> nth=0 | Proteção a mais na entrada
3: .app-main >> text=Privacidade e meus dados >> nth=0 | Termos, novidades e pedidos sobre os dados
4: text=Instalar no celular | O app web na tela inicial do celular
```

## Dados do cadastro

O Perfil mostra o e-mail de acesso, o e-mail e o telefone do cadastro, o CPF (escondido) e desde quando você está na unidade. Algum dado errado? Peça a correção à administração pelo [Chamado](artigo:chamados-e-ocorrencias-no-app-web).

## Segurança

**Verificação em duas etapas** é opcional: além da senha, o app pede um código do app autenticador. O passo a passo é o mesmo do celular: [Verificação em duas etapas](artigo:verificacao-em-duas-etapas-no-app).

## Privacidade e meus dados

```tela app-web-privacidade
rota: /!/app/privacidade
sessao: morador
legenda: Privacidade e meus dados
1: text=Quero receber novidades | Liga ou desliga as novidades
2: select >> nth=-1 | Escolha o pedido sobre os seus dados
3: text=Enviar pedido | O pedido vira chamado com protocolo
```

- **Novidades**: ligue ou desligue quando quiser. Avisos do condomínio (boletos, assembleias, encomendas) chegam de qualquer jeito.
- **Pedir sobre meus dados**: acesso, correção, exclusão, cópia (portabilidade) ou com quem foram compartilhados. A resposta chega em até 15 dias. Dados que a lei manda guardar (como a contabilidade do condomínio) não podem ser apagados; a resposta explica o motivo.

## Instalar no celular e sair

- **Instalar no celular**: põe o app web na tela inicial do Android ou do iPhone, com o ícone da Connect.
- **Sair do aplicativo** encerra a sessão neste navegador.
