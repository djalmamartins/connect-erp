# 0751 — Conferência dos relatórios do sistema anterior e os que faltavam (ERP 1.9.9)

- Status: Aceito
- Data: 04/12/2026
- Origem: Djalma (04/12/2026) mandou 33 PDFs de relatórios do sistema que a Connect usa hoje e pediu: "verifica se tem
  todos estes relatórios e acrescenta no sistema". Os PDFs servem só como lista de conteúdo (dados e colunas); nada
  de marca, visual ou texto do outro sistema foi copiado.
- Relacionadas: ADR 0084 (relatórios cadastrais), ADR 0143 (tela única dos relatórios), ADR 0314 (download em PDF,
  Excel e CSV), ADR 0601 (e-mails do morador), ADR 0635 (Imprimir como folha A4), ADR 0748 (papel timbrado).

## Contexto

O catálogo do ERP já tinha quase todos os relatórios com o mesmo nome. A conferência coluna a coluna achou três que
não existiam e cinco que existiam sem colunas que a equipe usa. A tabela completa (tem / parcial / falta) foi
entregue ao Djalma no documento da thread "Conferir e criar os relatórios que faltam".

## Decisão

Relatórios novos, na tela única (`ReportScreens`), com API, download no papel timbrado e artigo na Central de Ajuda:

1. **CN-020 Configurações de cobrança** (`GET /api/v1/reports/billing-settings`): todos os condomínios do escopo com o
   dia de vencimento padrão das faturas (`finance.default_due_day`), multa, juros ao mês, índice e quebra de acordo
   (`erp_billing_rules`, com a regra padrão quando o condomínio não tem a dele). Exige `erp.condominiums.view` e
   `erp.settings.view`. Mês de encerramento e percentual do fundo de reserva não existem como parâmetro no ERP e
   ficam fora (o fundo é lançamento, não percentual).
2. **CN-021 Lista de protocolo** (`GET /api/v1/reports/protocol`): pessoas ativas de um condomínio (proprietários e
   inquilinos por padrão) com bloco, unidade, vínculo, nome, documento **mascarado** (só os 2 últimos números: a
   folha circula pelo prédio) e espaços em branco para assinatura e data. O assunto é texto livre e vai só no
   título. Exige `erp.residents.view`.
3. **CN-022 Avisos de atraso enviados** (`GET /api/v1/reports/overdue-notices`): o histórico dos avisos automáticos
   de 10, 15, 30, 45 e 60 dias (`erp_resident_charge_notices` + fila), com unidade, cobrança, vencimento, valor,
   dias, situação do envio e o e-mail mascarado como a fila guarda. **Sem "lido/visualizado"**: isso exigiria
   rastreador no e-mail, proibido pela checklist legal (nenhum rastreador).

Colunas novas nos relatórios que já existiam (tela, CSV, PDF e Excel):

- **AP-046 Consumo (Unidade)**: agora mês a mês por relógio, com leitura anterior e atual (cobre "consumo por
  unidade" e, com uma competência só, "consumo geral do mês").
- **AP-070 Relatório de boletos**: gerado em e competência.
- **AP-086 Relatório de unidades**: bloco, proprietário e inquilino (nomes só com `erp.residents.view`) e o filtro
  Inquilino (sem inquilino = salas e lojas vazias).
- **AP-089 Relatório de condomínios**: endereço, bairro, síndico, telefone do síndico (mascarado) e fim do mandato.
- **AP-090 Relatório de ocorrências**: número e quem registrou.

## Fora desta entrega

- "Visualizado em" nos boletos e comunicados enviados: sem rastreador (LGPD), como no item 3.
- Comunicado com verso para os Correios (destinatário e remetente no verso): o modelo existe só na carta de
  cobrança; fica como próxima etapa se o Djalma quiser mandar comunicado por carta.
- Rateio analítico em colunas por tipo de cobrança (taxa, fundo, água, gás): o ERP mostra o mesmo valor por conta
  em linhas (AP-064); a versão em colunas fica para depois.

## Consequências

- Versão do ERP 1.9.9 (teto 1.9, só o último número).
- Testes: `RegistryReportsMissingTest` (regras puras e tabelas de exportação), `MissingReportsIntegrationTest`
  (consultas no MariaDB, escopo e máscaras) e o render-smoke das três páginas novas.
