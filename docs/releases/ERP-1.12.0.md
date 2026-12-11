# Connect ERP 1.12.0

11/12/2026 (ADR 0831). Pedido do Djalma: enquete feita no grupo do WhatsApp pelo Connect Talk ligada à assembleia, com os votos guardados no ERP como prova.

- Card **Enquetes do WhatsApp** na Assembleia Virtual e no Parecer: pergunta, grupo, item da pauta, placar (último voto de cada pessoa) e histórico de todos os votos com o código de conferência.
- Registro de prova: não entra na apuração oficial da assembleia.
- API do Talk com escopo novo `polls.write` (marcar no token do Talk): assembleias do condomínio, registrar a enquete e os votos.

Migrations novas: `20261211_2240_talk_group_polls` e `20261211_2241_versions_erp_1_12_0` (com down).
