# 0719 — Ponto: código de ativação à vista no ERP, ajuste de batida pelo gestor e porta própria da ponte

- **Status:** aceito
- **Data:** 2026-11-29
- **Relacionados:** 0697 (app Connect Ponto, CN-015), 0696 (app Portaria), 0023/0028 (cofre `CONNECT_2FA_KEY`).

## Contexto

Testando o app Connect Ponto no lab, o Djalma (29/11/2026):

1. procurou o código de ativação no e-mail. O código só aparecia uma vez, no aviso verde depois de "Ativar celular",
   e sumia ao recarregar a página. Ele pediu que o código ficasse salvo e à vista para consultar de novo;
2. digitou o código no app (Expo Go no iPhone) e recebeu "Sem conexão com o servidor";
3. pediu uma tela no ERP para ajustar a batida quando a pessoa esquece ou erra.

Causa do item 2: `tools/app-ponto/celular.sh` e `tools/app-portaria/celular.sh` usavam as mesmas portas (ponte 8094,
Expo 8085). Com a Portaria aberta antes, a ponte do Ponto não abria (porta ocupada), o script não percebia (a conferência
`/api/v1/health` respondia pela ponte da Portaria) e, quando a Portaria era fechada, o celular ficava sem servidor.

## Decisão

- **Código à vista:** ao gerar, o código vai também cifrado (AES-256-GCM, `SecretBox` com `CONNECT_2FA_KEY`, contexto por
  pessoa) em `erp_time_clock_devices.activation_code_enc`. A lista do ponto mostra o número na coluna Celular enquanto vale,
  **só para quem tem `erp.time_clock.manage`** (tela e `GET /api/v1/time-clock/workers`). Some ao ativar, ao gerar outro
  e ao desligar; vencido aparece "Código vencido". O conferido no login continua sendo o sha256. Sem a chave configurada,
  nada é guardado e o código aparece só uma vez, como antes. Não vai por e-mail.
- **Ajuste pelo gestor:** no espelho da pessoa, "Ajustar batida": incluir batida esquecida, corrigir o horário de uma batida
  (= desconsiderar a original + incluir a nova) ou desconsiderar uma batida errada. Motivo obrigatório (5 a 255 letras),
  até 366 dias atrás, nunca no futuro. Grava em `erp_time_clock_adjustments` já aprovado, com `requested_by` (coluna nova),
  `decided_by`, hora e nota "Ajuste feito pelo gestor no ERP"; a batida nova entra na cadeia de NSR com `method = adjustment`.
  Nada é apagado. Auditado. API: `POST /api/v1/time-clock/manual-adjustments`.
- **Portas:** o Ponto passa a usar ponte 8095 e Expo 8086. A ponte (`ponte.mjs`) sai com aviso claro se a porta estiver
  ocupada e todos os `tools/app-*/celular.sh` param na hora nesse caso, em vez de o app dar "Sem conexão".

## Consequências

- Migration `20261129_1800_time_clock_code_and_adjust` (só colunas novas; down remove).
- Quem só vê o ponto (`.view`) não vê o código nem o formulário de ajuste.
- Portaria 671 (REP-P) continua pendente: o ajuste fica como tratamento de controle interno, com original guardada.
- Central de Ajuda: artigos `ponto-dos-funcionarios` e `ativar-o-app-de-ponto` atualizados (sem página nova, sem prints novos).
