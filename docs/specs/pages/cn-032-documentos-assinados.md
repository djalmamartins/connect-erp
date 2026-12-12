# CN-032 — Documentos assinados

Origem: pedido do proprietário em 11/12/2026 (atas e tudo que tiver assinatura do síndico e da administradora, gerado e
impresso só pelos administradores master, já com certificado digital). Não existe no inventário APControle; é página
própria da Connect. Decisão: ADR 0828.
Rota: `/erp/comunicacao/documentos-assinados` (Comunicação › Canais). PDF: `/erp/comunicacao/documentos-assinados/{id}/pdf`.
Link público de quem assina: `/assinar/{token}` no host do app. API: `/api/v1/signed-documents`.

## Regras implementadas

| Regra | Situação |
|---|---|
| Só o Administrador global (`erp.signed_documents.manage` + acesso a todos os condomínios); os outros recebem 403 | CONFIRMADO (pedido) |
| Ata (assembleia encerrada) e edital (qualquer situação menos cancelada) da Assembleia Virtual | CONFIRMADO (pedido) |
| PDF timbrado assinado (PAdES/CAdES-BES, SHA-256) com o A1 da Connect e o A1 do condomínio, os mesmos da nota fiscal | CONFIRMADO (pedido e escolha no cartão) |
| Sem o A1 do condomínio ou da Connect, nada é gerado; a mensagem diz onde enviar | INFERIDO |
| e-CPF do síndico nunca fica no sistema; ele assina pelo link (gov.br ou certificado próprio) | CONFIRMADO (MP 2.200-2, art. 6º; escolha no cartão) |
| Quem assina pelo link é escolhido em cada documento (papel e nome), até 6 | INFERIDO (Código Civil não define; vale a convenção) |
| Arquivo devolvido tem que começar com a versão atual, todas as assinaturas válidas, a última nova e cobrindo o arquivo | CONFIRMADO |
| Nome do certificado diferente do digitado: aceita e marca "Confira" | INFERIDO |
| Link de 30 dias, guardado só como SHA-256, mostrado uma vez, com texto para o WhatsApp; link novo derruba o anterior | INFERIDO |
| Cada assinatura vira uma versão; nada é apagado; leitura confere o SHA-256 | CONFIRMADO |
| PDF da ata com linhas de assinatura (`/assemblies/{id}/minutes/pdf`) só para o Administrador global | CONFIRMADO (pedido) |
| Auditoria em gerar, baixar, link novo, assinar e cancelar | CONFIRMADO |
| Certidão de débitos (nada consta) e declaração de quitação do inquilino já emitidas saem assinadas pelo botão Assinar digitalmente no documento da unidade | CONFIRMADO (pedido de 11/12, 20:30) |
| Certidão com conta vencida em aberto hoje, cancelada ou que mostra débito não sai assinada (ADR 0638) | CONFIRMADO (regra de 22/11) |
| Papel sugerido com o nome em branco não conta como pessoa | INFERIDO |

## PENDENTE

- Carimbo do tempo e política de assinatura ICP-Brasil (AD-RB) no CMS.
- Confirmar com o cartório de Conselheiro Lafaiete se aceita a assinatura do gov.br no registro da ata.

## Estados

- Sem permissão ou sem acesso global: 403 com a explicação.
- Sem assembleia: aviso no formulário.
- Erro de certificado ou arquivo: aviso amarelo com o motivo.
- Link vencido, usado ou cancelado: página "Este link não vale mais".
