# ADR 0809 — Férias dos funcionários dos condomínios pela CLT, com alerta no Meu Dia 45 dias antes (CN-027)

- Status: Aceito
- Data: 09/12/2026
- ERP: entra na versão de produção 1.11.0 (decisão do Djalma em 09/12/2026; a troca do número é feita no PR da versão)
- Relacionadas: 0697 e 0721 (Ponto), 0758 (Meu Dia automático por papel), 0771 (fim de semana no Meu Dia), 0754 (papel
  timbrado), 0225 (desligamento), 0808 (nota fiscal da administradora, mesmo dia)

## Contexto

O Djalma (09/12/2026) perguntou se o ERP controla as férias dos funcionários dos condomínios. Não controlava: os
funcionários ficam em `erp_employees` (empregador = o condomínio) e batem ponto pelo app Connect Ponto, mas "férias" só
aparecia na troca de responsável dos chamados. Pedido dele: "pode fazer, aí tem que entrar no Meu Dia e avisar quando
estiver chegando o período de férias com 45 dias antes para comunicar com 30 o funcionário". É exceção ao escopo
congelado, pedida por ele.

Regras da CLT usadas (texto da lei; conferidas em 09/12/2026):
- art. 130: 30 dias a cada 12 meses (período aquisitivo), menos com faltas sem justificativa (6–14 = 24; 15–23 = 18;
  24–32 = 12; mais de 32 = nenhum).
- art. 134: concedidas nos 12 meses seguintes (período concessivo); até 3 partes, uma com 14 dias ou mais e as outras
  com 5 ou mais (§1º); não começar nos 2 dias antes de feriado ou do descanso semanal (§3º).
- art. 135: aviso por escrito com 30 dias de antecedência, com ciência do empregado.
- art. 137: o que passar do concessivo é pago em dobro.
- art. 143: abono pecuniário de até 1/3.
- art. 145: pagamento até 2 dias antes do início. (Desde a ADPF 501 do STF, o atraso no pagamento não gera mais a
  dobra da Súmula 450; o prazo continua.)

## Decisão

1. **Tabela `erp_employee_vacations`** (migration `20261209_2230`): uma linha por parte das férias, ligada ao período
   aquisitivo pelo dia em que ele começa (`accrual_start`); `kind = previous` lança um período antigo como tirado antes
   do sistema. Aviso (`notice_on`) e pagamento (`paid_on`) são datas; cancelar não apaga (`status`, `cancel_reason`).
   Os períodos não são gravados: saem da admissão (`EmployeeVacationRules`, regra pura).
2. **Tela Férias dos funcionários** (CN-027, `/erp/operacional/ferias`, menu SAC › Equipe, ao lado do Ponto): resumo
   (vencem logo, vencidas, aviso ou pagamento pendente), férias marcadas com registrar aviso, registrar pagamento,
   imprimir o aviso de férias em papel timbrado e cancelar; períodos de cada funcionário com a situação (em aquisição,
   a marcar, vence logo, vencidas em dobro, marcadas, tiradas, sem direito) e o Marcar férias. Sem condomínio na barra,
   mostra todos do escopo.
3. **Regras que barram** (422, nada é gravado): começar antes de completar o aquisitivo; passar do desligamento; parte
   com menos de 5 dias; mais dias que o saldo; mais de 3 partes; sobra menor que 5; nenhuma parte com 14 dias; partes
   encavaladas; abono acima de 1/3; faltas e abono fora da primeira parte; mais de 32 faltas. **Avisos que não barram**:
   começo na sexta/sábado ou nos 2 dias antes de feriado (nacional, do estado ou da cidade) — porque a escala 12×36 da
   portaria nem sempre descansa no domingo; passar do concessivo (dobro); menos de 30 dias para avisar.
4. **Meu Dia** (rotinas automáticas da ADR 0758, área **Financeiro**, porque férias são da folha — mesma regra do
   Djalma de 04/12: folha é do Financeiro e o administrativo acompanha): o Financeiro e o Auxiliar administrativo veem
   como delas; o Gerente e o Administrador global acompanham.
   - **Avisar o funcionário das férias**: aparece 45 dias antes do início, prazo 30 dias antes; sai sozinha com o aviso
     registrado.
   - **Pagar as férias**: aparece 7 dias antes, prazo 2 dias antes; sai com o pagamento registrado.
   - **Marcar as férias**: aparece 45 dias antes do último dia em que as férias ainda podem começar sem passar do
     concessivo (prazo: 30 dias antes desse dia); sai quando os dias são marcados.
   O link abre a tela já no condomínio do funcionário.
5. **Espelho do Ponto**: os dias de férias aparecem como "Férias" no espelho do mês (também sem marcação), e a API do
   espelho devolve `vacations` e `vacation_dates`.
6. **API REST** `/api/v1/employee-vacations` (listar, marcar, anteriores, ver, aviso, pagamento, cancelar) e permissões
   `erp.vacations.view` / `.manage` para developer, super_admin, manager, financial e admin_assistant.
7. Auditoria em toda mudança (`Audit::record`); escopo por `condominium_id` (fora do escopo = 404); LGPD: operação 24.

## Fora do escopo (PENDENTE)

- Cálculo do valor das férias, do 1/3 e do abono (a folha continua fora do ERP); férias coletivas; férias proporcionais
  na rescisão; aviso por e-mail ou WhatsApp ao funcionário (o aviso é o papel assinado).
- Escala de descanso de cada funcionário (para trocar o aviso do §3º por uma regra que barra).
