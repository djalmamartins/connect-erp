# ADR 0796 — App SAC: visual novo das 6 telas e trava com Face ID / digital

- Status: Aceito
- Data: 07/12/2026
- Versões: app SAC 1.6.0 (sobre o SAC 1.5.0 do modo sem internet, ADR 0791)

## Contexto

Djalma (07/12) pediu para o SAC a mesma revisão visual feita no Leituras: prints das telas de hoje, prévias de cada
tela ao lado da proposta e só depois o código. As prévias ficaram em
`/mnt/project-files/app-sac/revisao-visual-07-12/` (previa-1 e previa-2) e ele aprovou as 6 telas em 07/12 00:33 UTC.

- CONFIRMADO: na Fila, o balão do site, o aviso de atrasados, o cartão do Meu Dia e a faixa de condomínios ficavam
  antes do primeiro chamado (o primeiro chamado começava perto do meio da tela).
- CONFIRMADO: no chamado, a caixa de resposta ficava no meio da rolagem, depois da conversa, e o histórico no fim.
- CONFIRMADO: o SAC não tinha a trava por biometria que o Meu Dia (ADR 0667) e o Leituras (ADR 0789) têm.
- Mantidos por decisão do Djalma: ícone A, cinza-claro #f1f2f1 e dourado #a9871f, abertura padrão (ADR 0705) e a
  barra de abas flutuante (ADR 0722).

## Decisão

- **Fila**: "Olá, nome" com a data, selo "Online no site" (toca e vai ao Perfil), quatro números grandes (Meus,
  Sem resp., Atrasados em vermelho, Todos = `open_total`) que são o filtro e substituem o aviso de atrasados;
  condomínio num botão só (escolha em lista, mesmo filtro guardado da ADR 0670) e atalho "Meu Dia · N" com
  pontinho vermelho quando há atraso lá.
- **Linha do chamado** (Fila e Buscar): faixa da cor da prioridade, assunto primeiro, condomínio e unidade, canal
  com ícone, quem pediu, prazo num selo ("Atrasado 1h30" vermelho, "Vence 16:20", "Aguardando cliente") e protocolo
  com há quanto tempo embaixo. Regras puras em `src/lib/tickets.ts` (`dueBadge`, `shortDuration`, `highlightParts`,
  `pushRecent`, `PRIORITY_COLORS`).
- **Chamado**: topo fixo com voltar, assunto, protocolo e o cronômetro (toque: pausar/continuar ou zerar); selos que
  se tocam para Situação, Prioridade e Responsável e o botão Assumir; quem pediu com Ligar, WhatsApp (`wa.me`, com
  55 quando o número tem DDD) e E-mail; conversa como no WhatsApp; histórico recolhido ("Ver histórico (N)");
  resposta presa embaixo com Responder/Nota interna, Rápida, Resolver (= enviar e resolver), câmera, galeria e enviar.
  As respostas guardadas sem internet (ADR 0791) continuam na conversa.
- **Novo chamado**: três blocos (Onde, Quem pediu, O pedido); unidades em botões (11 primeiras + "todas" com busca);
  canal com ícone; prioridade com a cor da faixa; barra "Fica comigo / Abrir chamado" presa acima das abas, que some
  com o teclado aberto. A caixa de saída sem internet (ADR 0791) não mudou.
- **Buscar**: a linha nova com a palavra buscada marcada (sem diferença de acento), quantos achou, situações com cor
  e "Buscas recentes" (até 6, no cofre do aparelho, `connect.sac.recent_searches`).
- **Perfil**: cartão escuro com foto/iniciais, e-mail e papel; lista com "Aparecer no balão do site" (a chave saiu da
  Fila), "Abrir com Face ID", "Avisos no celular" (abre os ajustes do celular), "Abrir o Meu Dia" e a versão; Sair
  com contorno vermelho (variante `outline-danger` do `Button`, que também ganhou `icon`).
- **Trava**: a mesma do Leituras (ADR 0789): `src/auth/biometrics.ts`, estado `locked` no `AuthContext`, chave
  `connect.sac.biometric`, oferecida uma vez depois de entrar, pedida ao abrir e depois de 5 minutos fora. A tela
  mostra o ícone e o nome do SAC sobre o fundo da abertura e avisa quantos envios estão guardados sem internet.
  A biometria só destrava o token do cofre; a senha nunca fica e o servidor não muda.
- Os arquivos sem internet iguais nos apps (`offlineCopy.ts`, `useAutoSend.ts`, `OfflineBanner.tsx`) não mudaram.

## Consequências

- Nenhuma mudança de API, banco ou permissão. `VERSION_SAC` = 1.6.0 (Studio › Versões) e `APP_VERSION` no app.
- Central de Ajuda: os 4 artigos do app SAC foram reescritos e os prints regerados com `tools/help/apps.mjs`.
- Testes: `__tests__/visual.test.ts` (prazo, tempo curto, marca da busca, buscas recentes, link do WhatsApp) e
  `__tests__/biometrics.test.ts` (copiado do Leituras). TypeScript e Jest passando.
- Não testado em celular de verdade nesta entrega: a trava e a barra presa acima das abas com teclado precisam do
  teste no iPhone e no Android (`bash tools/apps/simulador.sh sac`).
