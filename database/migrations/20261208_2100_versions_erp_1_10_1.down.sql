-- Reverte a ERP 1.10.1 em Studio > Versões e devolve as notas da 1.10.0 da migration 20261208_1200.
DELETE FROM movesos_versions WHERE created_by IS NULL AND product = 'erp' AND version = '1.10.1';
UPDATE movesos_versions SET status = IF(id = (SELECT id FROM (SELECT id FROM movesos_versions WHERE product = 'erp' ORDER BY published_at DESC, id DESC LIMIT 1) last), 'current', 'archived') WHERE product = 'erp';
UPDATE movesos_versions SET notes = 'Por que subiu: Versão que vai para o servidor de produção (decisão do Djalma).

O que mudou:
- Reúne tudo da 1.9: condomínios, financeiro, cobrança com Inter e Pix, leituras, assembleias, documentos, Meu Dia, SAC e os apps.
- Segurança contra ataques e robôs, IP de origem dos webhooks do banco e segredo fora do log.
- Ponto a 30 metros do local, tarifa fixa da água também sem leitura no mês e tela do condomínio sem erro quando falta atualizar o banco.
- Contas fixas no Meu Dia de quem está no item do checklist, contas previstas nos meses à frente e aviso ao meio-dia das contas sem baixa.
- Enviar aos moradores na Prévia da cobrança: boletos do mês por e-mail e pelo WhatsApp do Talk, aos poucos.
- Cobrança › Envio pelo WhatsApp: envio dos boletos do mês agendado, pelo WhatsApp oficial, para quem autorizou.
- Daqui em diante: 1.10.1, 1.10.2...'
WHERE product = 'erp' AND version = '1.10.0' AND created_by IS NULL;
