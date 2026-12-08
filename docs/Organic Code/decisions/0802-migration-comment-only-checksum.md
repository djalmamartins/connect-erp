# 0802 — Migration que mudou só no comentário não para mais o lab; porta escolhida à mão no Expo Go

- Status: Aceito
- Data: 07/12/2026
- ERP: 1.9.65

## Contexto

1. No Mac do Djalma o `bash tools/lab-atualizar.sh` parou com "Migration alterada depois de aplicada:
   20261201_1900_talk_staff_sessions.sql", e o `tools/apps/expo-go-todos.sh` parou junto (migrations pendentes).
   CONFIRMADO no Git: a migration foi aplicada no lab numa versão anterior do branch do Talk (PR #879) e depois só o
   **comentário** da primeira linha mudou (número do ADR 0744 → 0745 → 0759). O SQL sem as linhas `--` é idêntico
   nas três versões (conferido em 07/12). O `database-migrate.php` compara a soma SHA-256 do arquivo inteiro.
2. O Djalma pediu para poder escolher a porta de um app à mão no `expo-go-todos.sh` (ADR 0789).

## Decisão

1. `service/commands/migration-checksums-aceitos.php` lista, por migration, somas antigas aceitas. Quando a soma
   gravada no banco está nessa lista, o `database-migrate.php` grava a soma atual e segue (`[aplicada] ... (só o
   comentário mudou; soma atualizada)`). Qualquer outra diferença continua parando com "Migration alterada depois de
   aplicada". Só entra na lista migration cujo SQL sem comentários é idêntico ao atual. Primeira entrada: as duas
   versões antigas de `20261201_1900_talk_staff_sessions.sql`.
2. `expo-go-todos.sh` aceita `app=porta` para o Metro (`morador=9081`) e `ponte-app=porta` para a ponte
   (`ponte-morador=9090`). Porta escolhida ocupada para com aviso; as outras continuam automáticas (próxima livre).

## Consequências

- Mudar o comentário de uma migration já aplicada continua sendo evitado; quando acontecer, a soma antiga entra na
  lista no mesmo PR.
- `MigrationChecksumsAcceptedTest` confere que cada entrada aponta para uma migration existente e nunca repete a
  soma atual. O caminho no banco não foi testado aqui (sem MariaDB); a lógica é uma comparação e um UPDATE.

## Ajuste de 08/12/2026 (ERP 1.9.67)

Logo depois, o lab parou de novo com "Migration alterada depois de aplicada: 20261206_2330_meter_app_all_buildings.sql".
CONFIRMADO no Git: o Djalma aplicou a migration pelo branch aberto do app Leituras e, antes do merge, ela mudou
(comentário e o UPDATE da versão atual). Uma lista por migration não acompanha esse ritmo. Agora, **no lab**
(`APP_ENV` `local`, `lab`, `development` ou `dev`; o `compose.yaml` usa `local`), uma migration alterada depois de
aplicada só gera `[aviso]`: o migrate grava a soma atual e segue, **sem rodar o SQL de novo**. Em produção (e em
qualquer outro `APP_ENV`) continua parando, e a lista de somas aceitas continua valendo lá.
