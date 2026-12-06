# AP-153 — Permissões de Moradores

- **Domínio:** configuracoes
- **Rota de referência (APControle; NÃO rota obrigatória do Connect ERP):** `/configuracoes/permis`
- **Situação da rota na auditoria:** CONFIRMADA
- **Fonte:** `docs/reference/AUDITORIA_COMPLETA_APCONTROLE.pdf`, página 15
- **Natureza desta ficha:** atualizada em 29/11/2026 a partir do que já está implementado e das ADRs 0090, 0147, 0302, 0683 e 0685.
  O PDF continua só como referência; as regras abaixo são decisões do Connect ERP.

## Objetivo funcional
Escolher, por condomínio, quais funções o aplicativo do morador mostra. Desde o ADR 0768 tudo começa ligado:
a função que ninguém mexeu vale como ligada até a equipe desligar. Botões "Ligar todas" e "Desligar todas"
(`POST /api/v1/resident-portal-permissions/all {condominium_id, enabled}`, uma transação, auditoria por função).

## Campos, controles, filtros, colunas e links
- Pede um condomínio na barra superior.
- Uma caixa por função, que grava na hora e volta ao estado anterior se a API recusar:
  - Boletos e segunda via (`boletos`);
  - Reservas de áreas comuns (`reservations`);
  - Ocorrências (`occurrences`);
  - Comunicados (`announcements`);
  - Documentos do condomínio (`documents`);
  - Prestação de contas (`accountability`);
  - Encomendas (`deliveries`);
  - Visitantes (`visitors`);
  - Assembleias (`assemblies`);
  - Moradores da unidade (`household`), em que o proprietário cadastra inquilino e morador.
- API REST: `GET /api/v1/resident-portal-permissions?condominium_id=` e `POST /api/v1/resident-portal-permissions` (função e `true` ou `false`).

## Modelo de dados e dependências
- Tabela `erp_resident_portal_permissions` (migration `20261108_0544`, com down); funções novas nas migrations `20261114_0901` e `20261115_1000`.
- Linha ausente, condomínio inexistente, função desconhecida ou erro de leitura = desligado (`ResidentPortalPermissions::enabled`).
- O aplicativo do morador (web e celular) consulta a matriz antes de cada função; desligada, a API responde 403 `feature_disabled` e o app mostra "não disponível" (ADR 0302).
- A matriz liga a função para o condomínio, mas não amplia o que cada pessoa vê: boletos só para proprietário, inquilino e responsável financeiro, e o inquilino vê só as contas que ele paga, sem prestação de contas e assembleias (ADR 0683).

## Permissões e segurança
- `erp.access_admin.view` para ver e `erp.access_admin.manage` para mudar; o menu esconde a tela de quem não tem a permissão (ADR 0685).
- Condomínio conferido no servidor pelo escopo de quem muda.
- O valor aceita só `true` ou `false`; outro valor responde 422.
- Toda mudança vai para a auditoria com o antes e o depois.

## UI e estados
- Sem condomínio, a tela pede para escolher um.
- Sem `erp.access_admin.manage`, as caixas aparecem travadas, só para consulta.
- A recusa da API volta a caixa ao estado anterior e mostra a mensagem.

## Critérios de aceite
- [x] Matriz, valores aceitos e auditoria cobertos por `AccessAdminTest` e `AccessAdminIntegrationTest`
- [x] Tela coberta por `AccessScreensIntegrationTest`
- [x] Função desligada barrada no app coberta por `ResidentAppTest`, `ResidentAppIntegrationTest` e `ResidentAppExtrasIntegrationTest`
- [ ] Navegação e acessibilidade verificadas por pessoa no Mac

## Pendências
- Na implantação de cada condomínio, ligar as funções combinadas com o síndico antes de mandar os convites (AP-152).
