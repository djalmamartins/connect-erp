# AP-123 — Certidão de Débitos

- **Domínio:** documentos
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/documento/certidao-d`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 14
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0044, 0046, 0098, 0115, 0292, 0638 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
FEITO: emitir a certidão de débitos (CND) da unidade, que diz que ela não tem contas vencidas em aberto na data de
referência. REGRA (ADR 0638, 22/11): a certidão NUNCA sai com débito. Com conta vencida em aberto a emissão é recusada
(409 `debt_open`, recusa auditada) e uma data antiga não serve de atalho. Para provar o débito use a Declaração de
Inadimplência (AP-124).

## Campos, controles, filtros, colunas e links
FEITO:
- Quadro Emitir: Unidade (só as ativas do condomínio em contexto) e Data de referência (até hoje).
- Quadro Conferir código: digita o código de verificação e mostra se é autêntico.
- Lista dos documentos deste tipo, paginada: Unidade, Referência, Resultado, Total, Código, Situação e Ações (Abrir e
  Cancelar). Cancelar pede o motivo (5 a 255 caracteres); o documento cancelado fica no histórico e a verificação pública
  passa a dizer que foi cancelado.

## Modelo de dados e dependências
FEITO: tabela `erp_unit_documents` (migration `20261108_0526_unit_documents.sql`) com tipo, unidade, data de referência,
resultado, total, cópia do conteúdo em `payload_json` (o documento não muda se as contas mudarem depois), código de
verificação de 16 caracteres e cancelamento com motivo. O conteúdo vem das contas a receber da unidade (AP-028) na data de
referência, com correção, multa e juros pelas regras padrão (ADR 0039). O resumo dos documentos emitidos é
`GET /api/v1/reports/unit-documents` (ADR 0292).
- API: `GET/POST /api/v1/unit-documents`, `GET /api/v1/unit-documents/{id}`, `GET /api/v1/unit-documents/verify/{code}` e
  `POST /api/v1/unit-documents/{id}/cancel`.
- Verificação pública sem login em `/verificar-certidao-debitos` (ADR 0098): mostra só se é autêntico, o tipo, a data e o
  condomínio, nunca valores ou nomes.
- O morador não emite a certidão sozinho: no app ele só pede (`POST /api/v1/resident/certificates` devolve 202 e abre
  o chamado "Pedido de CND" no Help Desk); a equipe emite aqui e o pedido é respondido (`ResidentCertificates::fulfil`).
  O app mostra só certidões sem débito (`GET /api/v1/resident/certificates` e `/status`).
- Certidões antigas "com débitos", de antes da ADR 0638, continuam no histórico do ERP e na verificação pública.

## Permissões e segurança
FEITO: `erp.unit_documents.view` para ver e `erp.unit_documents.manage` para emitir e cancelar; escopo por condomínio
(404 fora dele); emissão, recusa e cancelamento auditados, com CSRF. A tela some do menu de quem não tem a permissão
(ADR 0685). Dados pessoais: o documento mostra unidade e condomínio, não o CPF do morador.

## UI e estados
FEITO: uma só tela para os quatro documentos (`container/erp/connect/v1/pages/documents/unit-document.php`, ADR 0046),
no condomínio da barra superior. Sem condomínio escolhido, o quadro Emitir pede para escolher um; a lista continua com os
documentos do escopo. Sem permissão ou sem banco a tela mostra a demonstração. O documento aberto (`?documento=ID`) sai
como folha A4 com assinaturas "Síndico(a)" e "Connect · administradora de condomínios", código de verificação e QR code
para o endereço fixo `/verificar-certidao-debitos` (ADR 0115). Cancelar usa o modal do sistema, sem `alert`/`confirm`.

## Critérios de aceite
- [x] Campos e regras confirmados ou decisões documentadas (ADRs acima)
- [x] Fluxo implementado ponta a ponta, com dados sintéticos
- [x] Isolamento, validações, auditoria e testes revisados (`tests/legacy/Unit/UnitDocumentsTest.php`,
  `ErpUnitDocumentsScreensTest.php` e `tests/legacy/Integration/UnitDocumentsIntegrationTest.php`)
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências / perguntas
- Nenhuma pendência conhecida além da verificação manual.
