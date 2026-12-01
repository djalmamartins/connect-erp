# 0740 — "Ambientes Connect" só com os sistemas liberados, item Suporte e nova aba

- **Status:** aceito
- **Data:** 2026-11-30
- **Relacionados:** 0034 (lista e links dos ambientes), 0627 (alternador único), 0711 (ícones reais), 0720 (E-mail).

## Contexto

Desde 09/11 todo usuário logado via no painel **Ambientes Connect** o Studio, o ERP, o SAC e Moradores, mesmo sem
poder entrar neles (só o Talk e o E-mail eram filtrados). No teste da versão de produção (30/11) o Djalma pediu:
quem não tem acesso ao Studio não deve ver o Studio; quem tem ERP e SAC vê só ERP e SAC; o mesmo para Moradores e
Talk; o Site aparece para todos. Pediu também um item para a Central de Ajuda e que todo item abra em nova aba.

## Decisão

- `Environments::canAccess()` passa a exigir a permissão de cada ambiente: Studio `studio.access`, ERP
  `erp.access`, SAC `support.manage`, Moradores `app.access`, Talk `talk.access`, E-mail `erp.access` (e só com
  `WEBMAIL_URL`). Falha na checagem nega (`Access::can`).
- `Environments::OPEN_TO_ALL` = Site e **Suporte**: aparecem para todo usuário logado.
- Novo ambiente `support` ("Suporte", "Central de Ajuda e tutoriais"): link direto para `/suporte` no host do
  site, sem a troca com código (a Central é pública). Ícone = favicon da Central (`icons/support.svg`, cópia
  conferida pelo teste).
- No painel, todo item que não é o sistema atual abre em nova aba (`target="_blank" rel="noopener"`). O item
  **Atual** continua na mesma aba.
- A mesma regra vale para a troca em `/ambiente/{ambiente}`: quem chega por link direto sem a permissão recebe a
  recusa, como antes era só com o Talk.

## Consequências

- Usuário sem papel e com nível baixo vê só Suporte e Site. Admin global e Desenvolvedor veem tudo.
- Os papéis da equipe (Gerente, Financeiro, Operador, Atendente) têm `app.access` e por isso veem Moradores.
- Abrir em nova aba mantém o sistema de origem aberto; o código de troca continua de uso único e 60 s.
