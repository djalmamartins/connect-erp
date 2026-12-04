# 0750 — Manutenções agendadas no Meu Dia de toda a equipe (ERP 1.9.10)

- Status: Aceito
- Data: 04/12/2026
- Origem: pedido do Djalma (04/12/2026): "Todos os agendamentos de manutenção têm que ir para o Meu Dia também. Cair
  para todo mundo lembrar."
- Relacionadas: ADR 0630 (Meu Dia), ADR 0658 (ficou para trás), ADR 0706 (contas da semana no Meu Dia), ADR 0745
  (quem é da equipe, `TeamMembers`), ADR 0208 (conclusão de manutenções com a próxima agendada), ADR 0248
  (cumprimento do plano de manutenções), ADR-002 (escopo por condomínio).

## Contexto

O cadastro de Manutenções (AP-110, `erp_maintenances`) guarda o serviço, o fornecedor, a data prevista, a
periodicidade e a situação (agendada, em execução, concluída, cancelada). Ninguém era lembrado da data: a manutenção
só aparecia na lista de Manutenções, no resumo do condomínio e no painel operacional. O Djalma quer que toda manutenção
agendada caia no Meu Dia de todo mundo da administração, para ninguém esquecer.

## Decisão

1. **Quem vê**: toda a equipe (`Source\Support\TeamMembers::sql()`, papel com `erp.access`; nunca `level >= 5`).
   Não há responsável por manutenção: todos recebem. Cada pessoa vê só os condomínios do seu acesso
   (`CondominiumScope::allowedIds`; quem acessa todos vê todos). Morador e imobiliária nunca.
2. **O que aparece** (`MyDayMaintenances`): no dia da data prevista, a manutenção agendada, em execução ou concluída
   (marcada como feita). Cancelada e excluída não aparecem. No ERP, no alto do dia ("o dia todo") e na visão Semana; no
   app Meu Dia, a seção Manutenções em Hoje e a linha no dia da Semana. Cada linha leva à ficha da manutenção.
3. **Ficou para trás** (ADR 0658): agendada ou em execução com a data prevista antes de hoje, até 30 dias, entra no
   quadro vermelho de todos (tipo `maintenance`), conta no selo do menu e no aviso das 7h. Sai quando alguém conclui a
   manutenção (na ficha ou na conclusão em lote, que já agenda a próxima das periódicas).
4. **API**: `GET /api/v1/my-day` ganha `maintenances`, `day_maintenances` e `summary.week_maintenances`
   (`count`, `open`, `overdue`); `overdue` aceita `kind: maintenance`. Sem rota nova.
5. **Só leitura**: o Meu Dia não muda a manutenção; não há tabela nem migration de dados. Só a linha da versão 1.9.10 em
   Studio › Versões.

## Consequências

- Um prédio com muitas manutenções atrasadas enche o "Ficou para trás" de todos. É o efeito pedido: some quando alguém
  conclui. Cancelar a manutenção que não vai mais acontecer também tira.
- Fora do escopo: concluir a manutenção direto pelo Meu Dia e push no celular no dia da manutenção.

## Testes

- `tests/legacy/Unit/MyDayMaintenancesRulesTest.php`: linha, atraso e resumo da semana.
- `tests/legacy/Integration/MyDayMaintenancesTest.php`: operador e financeiro do prédio veem as mesmas manutenções,
  global vê todos os prédios, morador não vê, cancelada/excluída/antiga ficam fora, concluir tira do atraso.
- `tests/legacy/Integration/MyDayTest.php`: resumo com `week_maintenances`.
