# ADR 0804 — Versão de produção ERP 1.10.0 e o que entra nela

- Status: Aceito
- Data: 08/12/2026
- Relacionados: ADR 0715 (versão no canto do ERP), ADR 0729 (Studio › Versões), ADR 0799 (segurança contra robôs)

## Contexto

Desde 01/12 o `VERSION_ERP` subia só o último número (1.9.x). Em 06/12 o Djalma disse que, ao finalizar tudo, passaria
para 1.10.0, e em 07/12 escolheu 1.10.0 como o número da primeira versão de produção. Em 08/12 pediu para resolver as
threads abertas e fechar a 1.10.0 sem esperar por ele.

## Decisão

- `VERSION_ERP = "1.10.0"`; Studio › Versões ganha ERP 1.10.0 e a Portaria 1.2.0 (que entrou pelo PR #932 sem linha no
  histórico) pela migration `20261208_0100_versions_erp_1_10_0`. Daqui em diante: 1.10.1, 1.10.2…
- Entram na 1.10.0 (na main em 08/12): segurança contra ataques e robôs (#936), IP dos webhooks do banco (#937), API do
  Talk 1.9.0 (#935), tarifa fixa sem leitura (#941), visual do Portaria (#932) e do Ponto com raio de 30 m (#933), lab que
  só avisa por migration alterada (#940, #942), sync da Central de Ajuda pelo container (#856) e tela do condomínio sem
  erro 500 com migration pendente (#924).
- Ficam para depois da 1.10.0 (abertos, sem mexer; revisto na atualização abaixo):
  - #881 contas fixas no Meu Dia de quem está no checklist e aviso do meio-dia: correção real, mas parada desde 02/12 e
    com conflito em `MyDayBills`, no `cron.sh` e no app Meu Dia; refazer sobre a main como 1.10.1.
  - #938 e #939 envio dos boletos do mês por WhatsApp oficial e e-mail: recurso novo, fora do escopo congelado de 29/11.
  - #727 CondoConta no sandbox: banco fora da v1 (cobrança só pelo Inter).
- Roteiro do lançamento em `docs/process/RELEASE_PRODUCAO.md` e notas em `docs/releases/ERP-1.10.0.md`.

## Atualização de 08/12/2026 (manhã)

O Djalma pediu: "tudo que temos pronto pode acrescentar agora e vamos para versão de 1.10". Como a 1.10.0 ainda não foi
para o servidor, o número fica 1.10.0 e entram nela:

- #881 contas fixas no Meu Dia de quem está no checklist e aviso do meio-dia (ADR 0746), juntado com o fim de semana e
  feriado do Meu Dia (ADR 0771): a conta prevista também aparece no dia útil.
- #939 Enviar aos moradores na Prévia da cobrança, por e-mail e WhatsApp do Talk (ADR 0801).
- #938 Cobrança › Envio pelo WhatsApp, agendado pelo WhatsApp oficial (CN-026). Era a ADR 0800, número que a main já
  usava para os webhooks do banco: virou ADR 0805. O Djalma escolheu no cartão que entram os dois envios (#938 e #939),
  cada um com suas tabelas, rotas e escopo do Talk (`billing.dispatch` e `dispatches.write`).
- As migrations de versão próprias desses PRs (1.9.5 e 1.9.63) saíram; as notas da 1.10.0 em Studio › Versões são
  atualizadas pela migration `20261208_1200_versions_erp_1_10_0_notes`.

Continua fora: #727 CondoConta, porque falta o código do banco da conta (o adaptador usa o provisório 999) e a credencial
do sandbox.

## Consequências

- O número muda antes do deploy; o servidor recebe a tag `v1.10.0` pelo `tools/hosting/update.sh`.
- Os três prints que faltavam na Central de Ajuda na main (comunicados-gerais-enviar-para, disco-virtual-quem-ve,
  previa-da-cobranca-do-mes) ainda precisam ser gerados no Mac (`bash tools/help/prints.sh --only <slug>`).
