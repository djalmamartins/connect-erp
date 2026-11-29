# 0703 — Minha empresa: o financeiro da própria Connect (etapa 1)

- Status: Aceito
- Data: 29/11/2026
- Pedido: Djalma, 29/11/2026 08:04 (Brasília): "criar uma parte no ERP onde a gente consiga controlar isso, cadastrar
  todos os impostos que a gente tem que pagar ... saber quanto a gente está ganhando, quanto a gente está gastando ...
  cadastrar água, luz, telefone ... um balanço de empresa mesmo". Proposta com prévias aprovada às 08:11 ("ok
  aprovado", "vamos construir"). Exemplos e regras sempre de Minas Gerais (08:10).
- Número: 0702 é dos arquivos dos apps regravados pelo Expo (na main) e também está em uso no branch da abertura padrão dos apps.

## Contexto

A Connect não controlava o próprio caixa. Os honorários de cada condomínio já existem (CN-008, ADR 0402), mas não havia
onde lançar o que a Connect paga nem ver o que sobra. Connect ERP não é SaaS (ADR-002): é uma administradora só, então o
"financeiro da empresa" é um caixa único, sem `condominium_id` e sem `tenant_id`.

## Decisão

1. **Menu novo "Minha empresa"** (grupo `minha-empresa`, prefixo `/minha-empresa`, logo antes de Configurações), com
   três telas: **Painel do mês** (CN-016), **Entradas e saídas** (CN-017) e **Contas fixas e impostos** (CN-018).
2. **Acesso só do Administrador global**: permissões `erp.company_finance.view` e `.manage` (migration
   `20261129_1300_company_finance`, dadas só a `developer` e `super_admin`) e, além delas, acesso a todos os
   condomínios (`CondominiumScope::hasGlobalAccess`), porque o painel soma os honorários de todos. O menu esconde as
   telas de quem não tem a permissão (ADR 0685).
3. **Tabelas próprias**, separadas do financeiro dos condomínios: `company_bills` (contas fixas) e `company_entries`
   (entradas e saídas). Dinheiro em centavos (`bigint`), como os honorários.
4. **Geração do mês ao abrir**: ao ler um mês, o `CompanyFinance::prepare` cria as contas das contas fixas ativas e as
   entradas dos honorários ativos, com `source_key` único (`bill:ID:AAAA-MM`, `fee:ID:AAAA-MM`): abrir de novo não
   duplica, e o que foi cancelado não volta. Só até o mês seguinte ao atual. Sem cron nesta etapa.
5. **Competência = mês do vencimento** (visão de caixa). Vencimento 29 a 31 cai no último dia dos meses curtos.
6. **Honorário acompanha o contrato** enquanto em aberto (valor e dia); contrato não ativo no mês cancela o em aberto.
   **Conta fixa alterada** atualiza as em aberto do mês atual em diante; pausada ou encerrada cancela as em aberto.
7. **Valor que varia** (Cemig, Copasa): a conta nasce sem valor e aparece em "Precisa de atenção" até ser confirmada;
   pagar sem valor é recusado.
8. **Pagar / desfazer / cancelar**: pagar com data (não no futuro) e valor efetivo; pago não muda sem desfazer; cancelar
   pede motivo. Toda gravação feita por pessoa é auditada; a geração automática não.
9. **API REST junto**: `/api/v1/company-finance/summary`, `/entries` (+ `/{id}`, `/pay`, `/reopen`, `/cancel`) e `/bills`
   (+ `/{id}`), no OpenAPI. Mesmo serviço da tela.
10. Sugestões de nome de Minas Gerais (Cemig, Copasa, ISS do município, CRA-MG). Nenhum imposto é calculado: cada guia é
    cadastrada como conta fixa até o regime tributário ser informado.

## Consequências

- O Administrador global vê entrou, saiu e sobrou da Connect sem planilha. Não substitui a contabilidade oficial.
- Etapa 2 (pendente): sócios com CRA-MG (obrigatório para o sócio administrador), pró-labore, regra da sobra (reserva de
  capital de giro e distribuição) e relatório A4/CSV. Etapa 3: responsável técnico, CRA-MG e sócios no site.
- O aviso da conta no Meu Dia fica para o tipo "conta" combinado com a thread das contas recorrentes dos condomínios.
- Testes: `ErpCompanyFinanceTest` (regras puras), `ErpCompanyFinanceScreensTest` (menu, rotas, CSRF, permissões),
  `CompanyFinanceTest` (integração no MariaDB) e o smoke de renderização das três telas.
