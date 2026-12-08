# Connect ERP 1.10.1

08/12/2026 (ADR 0806). Versão que vai para o servidor de produção, sobre a 1.10.0 (`docs/releases/ERP-1.10.0.md`).

## O que muda

- **Contas fixas no Meu Dia** de quem está no item Contas fixas do checklist (responsável ou equipe), do Financeiro e
  do Auxiliar administrativo; contas previstas dos meses à frente; aviso ao meio-dia das contas sem baixa (ADR 0746).
- **Boletos do mês agendados pelo WhatsApp** (Cobrança › Envio pelo WhatsApp, ADR 0805): a equipe agenda e o
  **Connect Talk 1.10.0** envia pelo número oficial, com o PDF e o botão Ver boleto, só para quem autorizou, dentro do
  limite de 24 h da Meta, e devolve enviado, entregue, lido ou falhou.

## Antes de ligar o WhatsApp

1. Aprovar o modelo `boleto_mensal` na Meta (texto em `docs/boletos-whatsapp.md` do Talk) e Sincronizar no Talk.
2. ERP › Integrações: escopo `billing.dispatch` no token do Talk.
3. Talk no Raspberry Pi: atualizar para a 1.10.0, rodar a migração 033 e ligar `BOLETOS_ERP=on`.
