# 0823 — Abrir chamado: solicitante no topo, preenchido pela pessoa escolhida, chavinha "Sou eu" e modal com uma só rolagem (ERP 1.11.10)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Pedido do Djalma (11/12/2026, exceção ao escopo congelado): no modal **Abrir chamado** do ERP (ADR 0622), o nome do solicitante já sugeria pessoas (ADR 0687) e preenchia o e-mail, mas ficava no fim do formulário, depois do condomínio e da unidade, e o telefone, o condomínio e a unidade continuavam à mão. O "Quem pediu" eram dois botões de opção.

## Decisão
1. Ordem do formulário: chavinha **Sou eu** (padrão `.erp-switch`, `role="switch"`), depois nome, e-mail e telefone, depois condomínio e unidade, depois assunto, descrição, área e prioridade. A chavinha começa desligada; ligada, esconde os três campos. O envio continua com `requester=me|other` (campo escondido `other` antes da caixa `me`), então o controlador não mudou.
2. A busca é a mesma API da ADR 0687 (`GET /api/v1/suggest/people`), sem busca própria. `with` passa a aceitar lista (`email,contact`). Com `contact`, cada pessoa traz `phone` (só dígitos, o primeiro preenchido) e `places` (`condominium_id`, `condominium_name`, `unit_id`, `unit_label`). O componente pede isso com o atributo `data-cx-suggest-contact` e entrega no evento `cx-suggest:choose`.
3. LGPD: `contact` só vale para quem atende chamados (`support.manage`); sem a permissão é ignorado em silêncio. Os moradores continuam limitados ao escopo de condomínios de quem busca. Documento nunca sai. A auditoria `people_suggest` ganha `contact` quando o contato saiu, sem o texto digitado. A conta escolhida continua conferida no servidor por `accountAllowed()`.
4. No formulário (erp.js, bloco `[data-tk-open]`): a pessoa escolhida preenche o telefone; o condomínio mostra só os dela (um só = escolhido; vários = aviso "está em N condomínios"); a unidade mostra só as do condomínio escolhido e, havendo pessoa, só as dela. Editar o nome ou ligar "Sou eu" volta as listas completas. Quem não está na lista é digitado à mão, como antes.
5. Modal (pedido do Djalma às 13:17 de 11/12: "duas barras de rolagem, uma por fora e outra por dentro"): o `.erp-modal--wide` limitava o corpo a `100vh - 220px` e o próprio `<dialog>` a `100vh - 48px`, então o diálogo também rolava. O novo `.erp-modal--full` ocupa quase a tela (até 1320 px de largura, altura da janela menos 32 px; no celular a tela inteira), é uma coluna flexível com cabeçalho e rodapé fixos e só o corpo rola. Na tela de 1024 px ou mais, duas colunas: quem pediu, condomínio, unidade, área e prioridade à esquerda; assunto e descrição à direita. Conferido em 1440×900, 1366×768, 1024×700, 800×900 e 390×844: o diálogo nunca rola, só o corpo quando falta espaço. Os outros modais continuam como estavam.
6. O nome deixa de filtrar a busca pelo condomínio já escolhido (`data-cx-suggest-condominium=""`): agora o nome vem antes e é ele que acha o condomínio.

## Consequências
- Telefone da equipe vem de `users.phone_cell` ou `users.phone` quando as colunas existem (base legada); numa base sem elas sai vazio.
- O Help Desk (Studio) não mudou; pode usar `data-cx-suggest-contact` no futuro.
