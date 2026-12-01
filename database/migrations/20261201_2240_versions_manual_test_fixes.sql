-- ADR 0745: correções do teste do manual de produção (ERP 1.9.4; a versão não passa da 1.9, regra do Djalma em 01/12/2026).
-- Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.4','Correções do teste do manual','Por que subiu: Correção: erros encontrados no teste com o manual de produção.

O que mudou:
- A equipe (Gerente, Financeiro, Operador, Atendente e Auxiliar administrativo) aparece nas listas de responsável, no Meu Dia e nos chamados.
- Lançamento fixo novo já gera a conta do mês.
- Contas a pagar e a receber: botão Dar baixa na linha, Estornar a baixa na ficha e filtro de vencimento de/até (também em Lançamentos).
- Boletos: quem paga e a unidade, linha digitável curta, ações em ícones e Emitir de novo no boleto cancelado.
- Encargos abertos em multa, juros e correção no atendimento de cobrança, nos acordos e nos relatórios de inadimplência.
- Link da prestação de contas para os moradores na tela da prestação de contas; saldo inicial na lista de contas bancárias.','archived',NULL,'2026-12-01 22:40:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.4', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-01 22:40:00') manual);
