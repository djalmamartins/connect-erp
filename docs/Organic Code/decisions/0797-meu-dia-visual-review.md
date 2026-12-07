# ADR 0797 — Visual novo do app Meu Dia (revisão de 07/12)

- Status: Aceito
- Data: 07/12/2026
- Versão: app Meu Dia 1.7.0 e ERP 1.9.60 (artigos da Central de Ajuda); migration 20261207_0230_meu_dia_visual
- Base: branch do PR #925 (Meu Dia 1.6.0, sem internet, ADR 0791)

## Contexto

Em 07/12 o Djalma pediu para o Meu Dia a mesma revisão visual feita no Leituras e no SAC: prints atuais com dados
fictícios de BH, pontos a melhorar e prévias "hoje × proposta" (`/mnt/project-files/app-meu-dia/revisao-visual-07-12/`).
Ele aprovou as 7 telas ("vamos melhorar").

- CONFIRMADO (prints de 07/12): a tela Hoje empilhava atrasadas, cartão do progresso, 4 números que repetiam o
  progresso e 8 listas, e a agenda só aparecia depois de rolar; a faixa de dias cortava o 7º dia; a Nova tarefa era um
  formulário longo com o Salvar no fim; a Conta e a trava do Face ID não seguiam o desenho do SAC e do Leituras.

## Decisão

Só o app muda; a API, as regras e o modo sem internet (arquivos compartilhados `offlineCopy.ts`, `useAutoSend.ts`,
`outbox.ts`, `OutboxContext.tsx` e `OfflineBanner.tsx`) ficam iguais. Mantidos: abertura própria, barra de abas
flutuante, cores azuis do Meu Dia e Face ID.

- **Hoje:** "Bom dia/Boa tarde/Boa noite, <primeiro nome>" e a foto, que abre a Conta; faixa com os 7 dias na largura
  (janela de 7 em volta do dia escolhido se vier mais); cartão azul com anel do andamento (N de M feitos) e o próximo
  compromisso com quanto falta; atrasadas numa caixa curta, uma linha cada, com quem está e há quantos dias; agenda com
  a hora à esquerda e a linha dourada do "agora"; o resto do dia (contas, rotinas, vistorias, manutenções, chamados,
  equipe, vencimentos e Visitas) em blocos de "Também hoje", que abrem a lista completa logo abaixo com as mesmas ações.
- **Semana:** setas ao lado do título, gráfico de barras dos 7 dias (tocar abre o dia em Hoje) com as contas da semana,
  data grande à esquerda de cada dia, ponto na cor do tipo e dias livres seguidos numa linha só.
- **Nova tarefa:** tipos com ícone numa linha; bloco Quando (Hoje, Amanhã, o dia da semana que vem, Outro dia, início e
  fim lado a lado); Para quem com as fotos; Repetir num seletor de 4; Detalhes recolhido; Salvar fixo acima das abas,
  dizendo para quando vai (`footer` novo no `Screen` do kit).
- **Visitas da quinzena:** anel no resumo, prédios numa lista com o selo da visita (`visitBadge`, "Hoje 14:00",
  "Falta marcar") e Agendar numa barra embaixo, que abre quem vai e quantas por dia.
- **Conta:** cartão azul com foto, e-mail e papel; Ver o dia de com fotos; lista com lembretes, Face ID, Abrir o SAC
  (`connectsac://`, só para quem atende o SAC) e a versão; Sair com contorno vermelho.
- **Trava do Face ID:** ícone e nome do app, "Olá de novo, <nome>", um botão e o link Entrar com e-mail e senha;
  avisa quantas ações guardadas sem internet continuam no celular. O nome fica guardado no aparelho
  (`connect.meudia.last_name`, cofre do celular) e é apagado ao sair. "Não deu certo" só aparece quando o toque no
  botão falha, não no pedido automático da abertura.
- Anel sem biblioteca nova (`src/ui/ProgressRing.tsx`, duas metades recortadas).

## Consequências

- Testes novos em `__tests__/day.test.ts` (cumprimento, primeiro nome, quanto falta, linha do agora, semana no topo) e
  `__tests__/repeat.test.ts` (selo e linha dos prédios). Central de Ajuda: artigos do app Meu Dia e prints refeitos.
- Pendente: o número de atrasadas de cada pessoa em Ver o dia de (a prévia mostrava) precisa de um campo novo na API
  `/my-day/team`; ficou de fora para não mexer no ERP nesta etapa.
- Reverter: voltar os arquivos do app; a migration 20261207_0050 só registra a versão em Studio > Versões.
