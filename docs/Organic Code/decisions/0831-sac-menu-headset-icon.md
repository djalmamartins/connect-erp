# 0831 — Ícone de atendimento (headset) no grupo SAC do menu do ERP (ERP 1.11.18)

Data: 11/12/2026 · Situação: Aceito

## Contexto
Em 06/12 o grupo "Agenda" do menu novo do ERP virou "SAC" (ADR 0770), mas manteve o ícone de agenda (`calendar`).
O Djalma pediu em 11/12: "troca o icon do sac no menu do ERP".

## Decisão
1. Novo ícone `headset` no conjunto do ERP (`container/erp/connect/v1/components/layout/icons.php`), no mesmo traço
   24×24 dos demais (o mesmo desenho já usado pela Central de Ajuda e pelo alternador de sistemas no SAC).
2. `ErpNav::NEW_GROUPS`: o grupo `agenda` (rótulo SAC) passa a usar `headset`. A chave interna continua `agenda`.
3. `calendar` continua nos lugares que de fato são datas (manutenções, reservas, competência, a vencer).
4. Teste: `ErpNavTest` confere o ícone do SAC e que todo ícone de grupo existe no conjunto do ERP.

## Consequências
Só visual; sem migration, rota ou permissão nova. Sem página nova, então a Central de Ajuda não muda.
