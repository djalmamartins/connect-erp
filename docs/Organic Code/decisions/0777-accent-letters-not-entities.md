# ADR 0777 — Acento gravado como letra, não como entidade HTML ("Mar&iacute;lia")

- Status: Aceito
- Data: 06/12/2026
- Versão: ERP 1.9.44

## Contexto

Djalma viu no SAC (conversa do chamado aberto pelo app do morador) o nome da solicitante como
"Mar&iacute;lia Andrade" em vez de "Marília Andrade".

- CONFIRMADO: o `User::save()` passava todos os campos por `FILTER_SANITIZE_FULL_SPECIAL_CHARS`. No PHP esse
  filtro é um `htmlentities()`: além de & < > " ', ele troca toda letra acentuada por entidade
  (`filter_var("Marília", FILTER_SANITIZE_FULL_SPECIAL_CHARS)` = `Mar&iacute;lia`). O mesmo filtro estava no
  `sanitize_keep_password()` (login do ERP, Studio e app do morador) e em duas rotas do site.
- CONFIRMADO: tela que imprime o nome cru mostra certo (o navegador desfaz a entidade), mas tela que escapa
  (Help Desk, `htmlspecialchars`), a API e os apps de celular mostram a entidade. O Studio já tinha remendo com
  `html_entity_decode` na lista de usuários.
- CONFIRMADO: os serviços mais novos (chamados, Meu Dia, Talk, portaria) já gravam texto com `strip_tags`,
  sem entidade.

## Decisão

1. `Source\Support\TextEntities::clean()` substitui o filtro: escapa só & < > " ' (a mesma proteção de antes
   para as telas antigas que imprimem o valor cru) e grava o acento como letra. Antes de escapar, desfaz a
   entidade de letra que já venha no valor, então salvar de novo um cadastro antigo também conserta.
2. `User::save()`, `sanitize_keep_password()` e as rotas do site (`forget`, `error`) usam o `TextEntities`.
   Mesma forma do filtro antigo: null e false viram "", número vira texto, lista segue item a item.
3. Dados já gravados:
   - migration `20261206_2000_users_name_accent_entities` troca em `users.first_name` e `users.last_name` as
     entidades das letras do português (á à â ã ä é è ê ë í ì î ï ó ò ô õ ö ú ù û ü ç ñ, maiúsculas, º e ª),
     inclusive escapadas duas vezes (`&amp;iacute;`);
   - `php tools/acentos-corrigir.php` procura em todas as colunas de texto do banco e só mostra a contagem;
     com `--aplicar` corrige (`Source\Services\Maintenance\LetterEntityRepair`). Pode rodar de novo.
4. Só entidade que vira caractere visível fora do ASCII é desfeita. &amp; &lt; &gt; &quot; &#039; e &nbsp;
   ficam como estão, para nenhuma tela que imprime cru passar a receber HTML.

## Consequências

- "Marília", "Conceição", "João" aparecem certos no Help Desk, no app do SAC, no app do morador e na API.
- PENDENTE (risco baixo): nome com apóstrofo ou & gravado pelo cadastro antigo ("D&#039;Ávila") continua com a
  entidade em tela que escapa ou no app; desfazer isso exigiria conferir o escape de toda tela antiga.
- Testes: `tests/legacy/Unit/TextEntitiesTest.php` e `tests/legacy/Integration/AccentEntitiesIntegrationTest.php`.
