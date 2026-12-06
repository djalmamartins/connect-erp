-- ADR 0786 e 0787: Prévia da cobrança do mês por unidade (CN-025), tarifa fixa e água/gás no boleto da fatura, ERP 1.9.51 (a versão não passa da 1.9).
-- Só a linha de Studio > Versões: a tela lê tabelas que já existem. Idempotente; versões manuais do Studio ficam.
INSERT INTO movesos_versions (product,version,name,notes,status,created_by,published_at) VALUES
('erp','1.9.51','Prévia da cobrança do mês','Por que subiu: Melhoria pedida pelo Djalma ("como vejo quanto uma unidade vai pagar no mês?").

O que mudou:
- Nova tela Financeiro › Prévia da cobrança do mês: escolha o mês e veja quanto cada unidade paga, com cada fatura, a água, o gás e as cobranças extras.
- Mostra o que já foi emitido e o que ainda falta emitir (fatura em preparação e leitura ainda não cobrada).
- Avisa a unidade sem cobrança e a que mudou mais de 20% em relação ao mês anterior.
- Clique na unidade para ver cada item, com a situação e o vencimento.
- Tarifas com faixa pronta (0 a 5, 5 a 10...) e tarifa fixa cobrada todo mês, como na Copasa.
- Ao faturar a água ou o gás nas Leituras, a conta vai no mesmo boleto da fatura da unidade.
- No gás (ou água), dá para dividir a conta do prédio pelo consumo de cada unidade.','archived',NULL,'2026-12-06 23:10:00')
ON DUPLICATE KEY UPDATE
  notes = IF(created_by IS NULL AND name = 'Fundação', VALUES(notes), notes),
  published_at = IF(created_by IS NULL AND name = 'Fundação', VALUES(published_at), published_at),
  name = IF(created_by IS NULL AND name = 'Fundação', VALUES(name), name);

UPDATE movesos_versions SET status = IF(version = '1.9.51', 'current', 'archived') WHERE product = 'erp' AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM movesos_versions WHERE product = 'erp' AND created_by IS NOT NULL AND published_at > '2026-12-06 23:10:00') manual);
