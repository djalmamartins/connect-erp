# ADR 0693 — Cores internas do Meu Dia e do SAC iguais às dos ícones

- **Status:** Aceito
- **Data:** 28/11/2026

## Contexto
Com os ícones novos (ADR 0692), o Djalma pediu (28/11/2026) que o layout interno de cada app use as mesmas cores
do seu ícone, para ter coerência visual. O layout em si estava aprovado; são ajustes.

## Decisão
- **Meu Dia** (`apps/meu-dia/src/theme.ts`): o verde das ações vira o azul do ícone `#1b4d8c`; o verde-escuro dos
  destaques (progresso do dia, painel da visita, vistoria, aviso, login) vira azul-escuro `#123a6e`; fundos,
  bordas e textos apagados ganham um leve tom azulado. Verde continua só para "feito" e vermelho para atraso.
- **SAC** (`apps/sac/src/theme.ts`): o botão principal deixa o verde-escuro e passa ao dourado-escuro `#8a6a12`
  com texto branco (contraste 5,1:1, AA); detalhes escuros (iniciais, aviso, remover foto) em grafite quente
  `#2e2b22`. Cinza-claro e dourado continuam a base.
- Login e tela de desbloqueio (Meu Dia) usam o mesmo fundo com o floral da abertura; no SAC o login fica claro,
  com a barra de status escura.
- Sombras que eram verde-escuras seguem a cor escura de cada app.

## Consequências
- Só aparência; nenhuma regra, rota ou dado muda.
