# AP-171 — Integrações

> **REINTERPRETAR (ADR-002):** Integrações do fornecedor; no Connect ERP vira a configuração das integrações próprias (bancos, e-mail), sem marketplace.

- **Domínio:** plataforma
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/central-cliente/inte`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0035, 0091, 0156, 0161, 0322, 0623, 0633 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Mostrar, numa tela só, o estado das integrações do Connect ERP (bancos, e-mail, índices de correção, fila de avisos
e antivírus) e gerir os tokens de acesso do Connect Talk. Não há marketplace nem integração de terceiros para
instalar (ADR-002).

## Campos, controles, filtros, colunas e links
- Quadro de estado, só leitura (ADR 0091 e 0161):
  - bancos: cada adaptador com "disponível" e a observação de que todos estão só no ambiente de teste do banco;
  - e-mail: modo efetivo da entrega (log, sandbox ou produção), se há caixa de teste configurada e se chega aos moradores;
  - índices de correção: última competência de cada índice e a situação (ok, atrasado há mais de 2 meses ou nunca carregado);
  - fila de avisos: pendentes e com falha na outbox, só dos condomínios do escopo;
  - antivírus: modo, se há antivírus configurado e quantos arquivos do Disco Virtual há em cada situação, com os que faltam verificar.
- Quadro "Tokens de acesso (Connect Talk)" (ADR 0623): lista com nome, final do token, usuário, escopos, validade, último uso e IP e situação; criar (nome, usuário de integração, validade de 30, 90, 180 ou 365 dias, escopos e IPs) e revogar com a modal do sistema. O token aparece uma vez, com botão de copiar.
- API REST: `GET /api/v1/integrations`, `GET/POST /api/v1/integration-tokens` e `POST /api/v1/integration-tokens/{id}/revoke`.

## Modelo de dados e dependências
- O estado é lido de `erp_price_indexes`, `erp_notification_outbox`, `erp_documents` (por `scan_status`), do cofre dos bancos (`BankVault`) e das variáveis do `.env` (`ERP_MAIL_DELIVERY`, `ERP_MAIL_SANDBOX_TO`, `ERP_AV_MODE`), sem mostrar valor, endereço nem credencial.
- Tokens em `erp_integration_tokens`, com escopos (`condominiums.read`, `people.read`, `residents.read`, `charges.read` e `tickets.write`), validade, IPs permitidos, último uso e IP.
- O usuário de integração é uma conta comum, ativa e com `support.manage`; o escopo de condomínios dele vale para tudo.

## Permissões e segurança
- `erp.settings.view` para ver a tela, o estado e a lista de tokens; `erp.settings.manage` para criar e revogar token. O menu esconde a tela de quem não tem a permissão (ADR 0685).
- Nada nesta tela liga, desliga ou testa conexão externa.
- Token sem o escopo da rota responde 403 `insufficient_scope`; vencido ou de IP fora da lista, 401; acima de 120 pedidos por minuto, 429.
- Criar e revogar vão para a auditoria com o final do token, escopos, validade e IPs; o token em si nunca.

## UI e estados
- Sem tokens, o quadro mostra só o formulário para quem pode criar.
- Escopo de escrita marcado pede confirmação antes de criar.

## Critérios de aceite
- [x] Regras do estado (índice atrasado, e-mail, antivírus) cobertas por `IntegrationStatusTest` e `QualityPassIntegrationTest`
- [x] Tokens, escopos, validade, IPs e limite cobertos por `IntegrationTokenScopesTest` e `IntegrationTokensTest`
- [x] Permissão da rota coberta por `NewRoutesPermissionMatrixTest` e a tela pelo `tests/erp/render-smoke.php`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- ~~O quadro de bancos ainda lista a Cora~~ FEITO em 29/11 (ADR 0726): a Cora saiu do quadro, da tela e dos textos; o código inativo fica (ADR 0322).
- Na produção, conferir aqui que o e-mail está em modo produção e o antivírus ligado antes de abrir para os moradores.
- Nenhum banco está homologado para produção; a cobrança real depende da homologação do Inter e da aprovação do Djalma.
