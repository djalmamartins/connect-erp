# AP-126 — Avisos de Recebimento

- **Domínio:** documentos
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/documento/aviso-rece`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0014, 0047, 0050, 0052, 0215, 0216 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: registrar as correspondências com aviso de recebimento (AR), como a notificação de multa, do envio até a entrega ou a devolução, com o comprovante.

## Campos, controles, filtros, colunas e links
FEITO (`source/Services/Erp/Registry/Definitions.php`):
- Condomínio (da barra), Unidade (opcional), Destinatário (obrigatório, até 160), Código de rastreio (obrigatório,
  até 40), Assunto (até 160, ex.: notificação de multa), Enviado em (obrigatório), Entregue em (não antes do envio),
  Comprovante (AR) pelo Disco Virtual e Observações.
- Situação: Em trânsito, Entregue ou Devolvido. Lista: Unidade, Destinatário, Código de rastreio e Enviado em; a busca
  procura destinatário, rastreio e assunto.

## Modelo de dados e dependências
FEITO: tabela da migration `20261108_0529_document_registries.sql`, com API REST gerada pelo motor:
`GET/POST /api/v1/delivery-notices` e `GET/PUT/PATCH/DELETE /api/v1/delivery-notices/{id}`.
- Documentos em trânsito (ADR 0215): `GET /api/v1/reports/document-transit` aponta os ARs em trânsito há mais de N
  dias (padrão 7), sem destinatário, assunto nem rastreio no JSON.
- Baixa em lote (ADR 0216): `POST /api/v1/document-transit/settle` marca vários ARs como entregues ou devolvidos na mesma
  data, pelo formulário, tudo ou nada, com prévia.

## Permissões e segurança
FEITO: `erp.delivery_notices.view` para ver e `erp.delivery_notices.manage` para gravar; escopo por condomínio (404 fora dele); exclusão lógica;
gravações auditadas, com CSRF. O anexo é conferido no servidor: o arquivo do Disco Virtual precisa existir e ser do
mesmo condomínio, e só é baixado pela API do Disco Virtual, com permissão (ADR 0047 e 0052). A tela some do menu de
quem não tem a permissão (ADR 0685). Destinatário e rastreio são dados pessoais: ficam só no cadastro e não saem nos relatórios.

## UI e estados
FEITO: tela gerada pelo motor único de cadastros (ADR 0014), no condomínio da barra superior, com lista, busca, paginação e
formulário. O anexo usa o seletor do Disco Virtual: escolher um arquivo do condomínio
ou enviar um novo no mesmo modal (ADR 0052). Sem permissão ou sem banco a tela mostra a demonstração; modais do
sistema, sem `alert`/`confirm` do navegador.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/DocumentRegistriesTest.php`,
  `ErpRegistryAttachmentFieldTest.php`, `DocumentTransitTest.php` e `DocumentTransitSettlementTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- O relatório de documentos parados e a baixa em lote existem só na API; ainda não há botão na tela.
- Verificação manual no Mac.
