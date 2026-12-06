# 0769 — Convite de moradores em lista, morador novo pela tela do convite e portal ligado por padrão

- Status: Aceito
- Data: 06/12/2026
- ERP: 1.9.30
- Relacionadas: 0090 (acesso de imobiliárias e moradores), 0147 (telas de acesso), 0685 (menu só com as telas do
  perfil), 0710 (boas-vindas por e-mail ou WhatsApp), 0682 (papéis simplificados)

## Contexto

Em 06/12/2026, testando o manual de produção, o Djalma pediu (print da tela "Convidar moradores"):

1. que a grade de caixas virasse uma **lista** com um botão para **marcar todos** de uma vez;
2. o mesmo em **Permissões de Moradores**, e que tudo **comece ligado**;
3. um botão para **criar o morador** (proprietário, inquilino...) direto da tela de convite.

No mesmo dia avisou que a Bianca (papel Operador) não via nada em Configurações › Acesso, então não conseguia
mandar o convite pedido na parte 13 do manual. CONFIRMADO no código: a tela AP-152 e a API pediam
`erp.access_admin.view`/`.manage`, que o Operador não tem e o Gerente só tem para ver; o manual diz que Operador,
Gerente e Administrador global gravam o convite e que o Financeiro não vê.

## Decisão

1. **Convite em lista** (AP-152): tabela com unidade, morador, vínculo, e-mail mascarado e situação; botões
   "Marcar todos (N)" e "Desmarcar todos" e a caixa do cabeçalho (com estado intermediário). Morador sem e-mail fica
   cinza, desabilitado e fora do marcar todos.
2. **Novo morador** na própria tela: modal com unidade (ou o texto da unidade, se o condomínio ainda não tem
   unidades), vínculo, nome, CPF/CNPJ, e-mail e telefone, gravada por `POST /api/v1/residents` (o mesmo cadastro e as
   mesmas validações de Proprietários e inquilinos). CPF/CNPJ e e-mail são obrigatórios aqui porque o convite exige.
   Depois de gravar, a tela recarrega e a pessoa volta marcada. Erro de campo do cadastro (422) aparece com o rótulo.
3. **Quem convida**: tela e API do convite (listar, enviar, revogar) pedem `erp.residents.view` e
   `erp.residents.manage`, como as boas-vindas da lista (ADR 0710). Operador, Gerente e Administrador global; o
   Financeiro (só `erp.residents.view`) não vê. Imobiliárias (AP-148) e o portal (AP-153) continuam em
   `erp.access_admin.*`.
4. **Portal ligado por padrão** (muda o ADR 0090): função sem linha em `erp_resident_portal_permissions` vale
   **ligada** até a equipe desligar. Condomínio inválido, função desconhecida e erro de leitura continuam desligados
   (fail-closed). Condomínios já configurados mantêm o que foi gravado.
5. **Ligar todas / Desligar todas** (AP-153): `POST /api/v1/resident-portal-permissions/all {condominium_id,
   enabled}`, uma transação, auditoria só das funções que mudaram. Desligar todas pede confirmação na modal do
   sistema, dizendo que dá para ligar de novo.

## INFERIDO

"Sempre inicia ligado, tudo ligado quando criar um morador": a matriz do portal é por condomínio, não por pessoa,
então lemos como "o portal de um condomínio começa com tudo ligado". Não há permissão por morador.

## Consequências

- Condomínio que nunca mexeu na matriz passa a mostrar todas as funções no app do morador assim que a versão sobe.
  Quem quiser esconder algo desliga em Permissões de Moradores.
- Migration `20261206_1510_resident_invites_quick` só registra a 1.9.30 em Studio › Versões.
- Testes: `AccessAdminTest` (padrão ligado e fail-closed), `NewRoutesPermissionMatrixTest` (convite com
  `erp.residents.manage`, ligar todas com `write()`), `AccessScreensIntegrationTest` (Operador convida e cadastra,
  não vê o portal; ligar/desligar todas com auditoria) e `AccessAdminIntegrationTest`.
- Artigos da Central de Ajuda AP-152 e AP-153 atualizados; manual de teste de produção (parte 13) atualizado.
