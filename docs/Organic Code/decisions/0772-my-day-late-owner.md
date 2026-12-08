# ADR 0772 — Quem está com cada item do "Ficou para trás" no Meu Dia

- Situação: Aceito
- Data: 06/12/2026
- Pedido: Djalma (06/12/2026): mostrar o avatar do responsável em cada item atrasado, "para saber quem deixou para trás e poder cobrar". Entre três desenhos, escolheu o **B**.

## Decisão

- `MyDay::withResponsible` acrescenta `responsible` {id, name, role, initials, photo} a cada item do que ficou para trás (`GET /my-day`, `GET /my-day/overdue`, `team_late`): é a própria pessoa do Meu Dia (o item está ali porque é dela), com o papel "Responsável"; na **manutenção**, que é da equipe toda (ADR 0750), é quem agendou (`erp_maintenances.created_by`, papel "Agendou") ou "Equipe" quando não há.
- Desenho B no ERP (`partials/owner.php`): foto à direita do título; nome e botões numa linha de baixo, depois de um tracejado. Conta a pagar mantém o valor à direita e leva a foto pequena na linha de baixo. "Ficou para trás na equipe" ganha a foto de cada pessoa.
- App Meu Dia: o mesmo cartão (foto à direita, "Responsável: nome" na linha tracejada).
- Foto: `Source\Support\Avatar` (ADR 0699); sem foto, as iniciais.

## Consequências

- Sem tabela nova; migration só registra a versão (ERP 1.9.35).
- O botão "Cobrar" do desenho não foi feito nesta etapa (o nome já mostra de quem cobrar).
