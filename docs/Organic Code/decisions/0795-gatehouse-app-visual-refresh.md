# ADR 0795 — App Portaria: visual novo de todas as telas, na cor de hoje

- Status: Aceito
- Data: 07/12/2026
- Versões: app Portaria 1.2.0 (`VERSION_PORTARIA`)

## Contexto

Djalma (07/12) pediu para o Portaria a mesma revisão visual feita no Leituras, no SAC, no Meu Dia e no Ponto: prints
das telas de hoje, prévias de cada tela ao lado da proposta e só depois o código. Prints e prévias em
`/mnt/project-files/app-portaria/revisao-visual-07-12/` (painel-1..4 e previa-1..5).

- Ele viu 3 paletas novas (petróleo, grafite e laranja, terracota) e decidiu **manter a cor de hoje** (vinho #7a1d36
  e dourado #c5a131, ícone A da ADR 0696). As paletas ficaram em `cor-b/` só como registro.
- Aprovou as prévias das 14 telas e do tablet em 07/12 01:04 UTC ("ok pode melhorar").
- CONFIRMADO (prints da main a71d383): no celular, os quatro botões grandes do Início ocupavam a primeira tela inteira
  e os números do dia ficavam para baixo; "Chegou visitante/encomenda" se repetia em botão grande nas abas Visitas e
  Encomendas; o formulário da unidade era longo e o botão de registrar ficava no fim da rolagem; marcar saída usava a
  janela de confirmação genérica.
- Mantidos: abertura padrão (ADR 0705), barra de abas flutuante (ADR 0722), API e regras da ADR 0696 (LGPD: primeiro
  nome, documento mascarado, sem telefone).

## Decisão

- Tons novos em `src/theme.ts`: `dark` #4a1124 (vinho escuro dos topos e da entrada), `goldLight`, `goldDeep` e as
  transparências sobre o vinho. Nada da paleta antiga mudou.
- Peças novas em `src/ui/blocks.tsx`: lista num cartão só (`ListCard`/`ListRow`), quadrado da unidade (`UnitTile`),
  `Segmented` com contador e bolinha de cor, `Pill`, `HeaderAction` ("+ Chegou"), `MainButton`, folha de baixo
  (`Sheet`), `Avatar` com iniciais e `Tag`. O `Screen` do kit ganhou `footer` (botão fixo no pé) e, com voltar, o
  `right` vai para a linha do voltar.
- **Ativar**: topo vinho com o ícone, código em 8 quadrinhos (o campo de verdade fica por trás) e o aviso da LGPD.
- **Quem está no turno / PIN**: fundo vinho escuro, cartões com iniciais em cores diferentes, teclado redondo com
  pontos dourados e "Não sou (nome)".
- **Início**: topo vinho com o turno (desde/fecha às), "Chegou visitante" e "Chegou encomenda" lado a lado,
  Ocorrência e Achados em botões pequenos, os 4 números numa faixa (tocáveis), "Precisa de atenção" (paradas há
  5 dias ou mais), "Hoje no condomínio" e o último recado do livro. No tablet deitado: coluna vinho fixa com o turno e
  as ações; à direita também "No prédio agora" (mais uma chamada a `GET /gatehouse-app/visits`, só no tablet).
- **Busca da unidade**: campo grande e unidades em quadrados por andar (`groupByFloor`, `unitShort`, `unitRest`).
  O selo "Visita prevista" das prévias ficou de fora: precisa de um dado novo em `/gatehouse-app/units`.
- **Chegou visitante**: "Quem chegou?" com previstos e autorizados como cartões de escolher e "Outra pessoa";
  Visitante/Prestador/Entregador em segmento; documento, placa e observação recolhidos; "Registrar entrada de (nome)"
  fixo no pé.
- **Chegou encomenda**: moradores da unidade em botões ("Para quem?", o primeiro já marcado) e "Outro nome";
  transportadora em quadrados com ícone; o aviso "Não deixar entrar" não aparece aqui (é só de visita).
- **Visitas**: "+ Chegou" no topo, hora de entrada à esquerda, saída numa folha de baixo com entrou / sai agora /
  tempo no prédio.
- **Encomendas**: contadores no segmento (as duas listas carregam juntas), grupo amarelo "Há 5 dias ou mais",
  retirada numa folha com o destinatário já marcado ou "Outra pessoa".
- **Turno**: cartão vinho com a barra do tempo do turno (`shiftProgress`) e "Passar o turno"; livro em linha do
  tempo com o campo de anotar numa linha; ocorrências numa lista.
- **Ocorrência**: assuntos prontos em botões (`OCCURRENCE_TOPICS`, só preenchem o assunto), urgência com cor e o botão
  fixo no pé. **Achados**: "Achou alguma coisa?" compacto, Na portaria / Devolvidos e devolução numa folha.

## Consequências

- Nenhuma mudança de API, banco ou permissão. `VERSION_PORTARIA` = 1.2.0 (Studio › Versões).
- Central de Ajuda: os 6 artigos do app da portaria foram atualizados e os 12 prints regerados com
  `tools/help/apps.mjs --only portaria`.
- Testes: `__tests__/portaria.test.ts` ganhou `unitShort`, `unitRest`, `floorOf`, `groupByFloor`, `initials`,
  `duration`, `shiftProgress` e `timeInside`. TypeScript e Jest passando.
- Não testado em tablet ou celular de verdade nesta entrega (só no navegador, com dados fictícios): a folha de baixo
  com o teclado aberto e a barra de status clara no Início precisam do teste no aparelho
  (`bash tools/apps/simulador.sh portaria`).
