-- Volta as notas da ERP 1.10.0 ao texto da migration 20261208_0100.
UPDATE movesos_versions SET notes = 'Por que subiu: Versão que vai para o servidor de produção (decisão do Djalma).

O que mudou:
- Reúne tudo da 1.9: condomínios, financeiro, cobrança com Inter e Pix, leituras, assembleias, documentos, Meu Dia, SAC e os apps.
- Segurança contra ataques e robôs, IP de origem dos webhooks do banco e segredo fora do log.
- Ponto a 30 metros do local, tarifa fixa da água também sem leitura no mês e tela do condomínio sem erro quando falta atualizar o banco.
- Daqui em diante: 1.10.1, 1.10.2...'
WHERE product = 'erp' AND version = '1.10.0' AND created_by IS NULL;
