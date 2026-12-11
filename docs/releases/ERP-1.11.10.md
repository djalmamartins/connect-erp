# Connect ERP 1.11.10

11/12/2026 (ADR 0823). Pedido do Djalma: abrir chamado no ERP mais rápido, buscando quem pediu no cadastro.

- SAC › Atendimento › Chamados › Abrir chamado: nome, e-mail e telefone do solicitante sobem para o topo. O nome sugere a equipe e os moradores cadastrados (componente único da ADR 0687) e a escolha preenche e-mail, telefone, condomínio e unidade.
- Pessoa em mais de um condomínio: o seletor de condomínio mostra só os dela, com aviso; a unidade mostra só as dela no condomínio escolhido (uma só = já marcada). Editar o nome volta as listas completas.
- "Quem pediu" (dois botões de opção) virou a chavinha **Sou eu**: ligada, esconde nome, e-mail e telefone. Começa desligada.
- O modal Abrir chamado ocupa quase a tela toda, com uma só barra de rolagem: duas colunas na tela larga (quem pediu e onde à esquerda, assunto e descrição à direita) e uma no notebook pequeno e no celular.
- API: `GET /api/v1/suggest/people` aceita `with=email,contact`; `contact` devolve `phone` e `places` só para quem tem `support.manage`, e a auditoria marca `contact`.

Migration nova: `20261211_1313_versions_erp_1_11_10` (com down).
